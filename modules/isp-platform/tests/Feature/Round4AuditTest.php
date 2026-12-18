<?php
namespace Tests\Feature;

use App\Services\Platform\ResellerAutomationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Round 4 audit: the extended-spec gaps the feature audit found (SCIM endpoints, undo, scheduler steps for scheduled
 * actions / alert rules / onboarding sequences) and the two hardening items from the live-site review (permanent
 * one-trial-per-device, sandbox checkouts never open the router).
 */
final class Round4AuditTest extends TestCase
{
    use RefreshDatabase;

    private string $ownerToken = '';
    private int $reseller = 0;
    private int $trial = 0;
    private int $regular = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);   // the device loops redeem more than the public limit
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Eva Julius', 'email' => 'owner@kahawa.test', 'phone' => '254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->trial = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Free 30 min trial', 'speed_mbps' => 5, 'price_minor' => 0, 'currency' => 'KES', 'validity_minutes' => 30, 'is_trial' => true, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->regular = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 100000, 'currency' => 'KES', 'validity_minutes' => 1440, 'is_trial' => false, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('payment_method_catalog')->insert(['code' => 'snapcashpay', 'name' => 'SnapCashPay', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->ownerToken, 'Accept' => 'application/json']);
    }

    private function redeem(string $code, string $phone, ?string $mac = null, ?string $device = null)
    {
        $body = array_filter(['code' => $code, 'phone' => $phone, 'mac_address' => $mac, 'device_id' => $device], static fn($v) => $v !== null);
        return $this->withHeader('Accept', 'application/json')->postJson('/api/portal/kahawa-wifi/redeem-voucher', $body);
    }

    /** @return string[] */
    private function issue(int $package, int $quantity): array
    {
        $r = $this->as()->postJson('/api/reseller/vouchers', ['package_id' => $package, 'quantity' => $quantity]);
        $this->assertSame(201, $r->status(), $r->content());
        return array_column($r->json('vouchers'), 'code');
    }

    // -------------------------------------------------------------------------------- trials: once per device, forever
    public function test_a_trial_is_claimed_permanently_for_phone_mac_and_browser_even_after_history_is_deleted(): void
    {
        [$one, $two, $three, $four] = $this->issue($this->trial, 4);
        $this->assertSame(201, $this->redeem($one, '254700000011', 'AA:BB:CC:DD:EE:01', 'dev-aaaaaaaa-01')->status());
        $this->assertSame(3, DB::table('trial_device_claims')->count(), 'phone + MAC + browser id are each claimed');

        // "30 years later": every session and client row is gone — the claim table is never pruned.
        DB::table('client_sessions')->delete(); DB::table('isp_clients')->delete();

        $this->assertSame(409, $this->redeem($two, '254700000099', 'AA:BB:CC:DD:EE:01')->status(), 'other number, same device MAC');
        $this->assertSame(409, $this->redeem($two, '254700000011', 'AA:BB:CC:DD:EE:FF')->status(), 'same number, other MAC');
        $this->assertSame(409, $this->redeem($two, '254700000098', null, 'dev-aaaaaaaa-01')->status(), 'other number and no MAC, same browser id');
        $this->assertSame(409, $this->redeem($two, '0700000011', null)->status(), 'local number format resolves to the same claimed number');
        $this->assertSame(3, DB::table('trial_device_claims')->count(), 'a refused trial never writes a claim');

        // The same device may still buy a normal bundle: only trials are single-use.
        [$paid] = $this->issue($this->regular, 1);
        $this->assertSame(201, $this->redeem($paid, '254700000011', 'AA:BB:CC:DD:EE:01')->status());
        $this->assertSame(409, $this->redeem($three, '254700000011', 'AA:BB:CC:DD:EE:01')->status(), 'a second trial voucher on the same device is still refused');
    }

    public function test_trial_checkout_refuses_a_claimed_device_and_sandbox_sessions_never_open_the_router(): void
    {
        DB::table('resellers')->where('id', $this->reseller)->update(['sandbox_mode' => true]);
        $first = $this->withHeader('Accept', 'application/json')->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->trial, 'phone' => '0700000021', 'method' => 'snapcashpay', 'mac_address' => 'aa:bb:cc:dd:ee:02', 'device_id' => 'dev-bbbbbbbb-02', 'idempotency_key' => 'r4-checkout-0001']);
        $this->assertSame(201, $first->status(), $first->content());
        $this->assertTrue($first->json('sandbox'));
        $this->assertSame(3, DB::table('trial_device_claims')->count());

        $second = $this->withHeader('Accept', 'application/json')->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->trial, 'phone' => '0700000022', 'method' => 'snapcashpay', 'mac_address' => 'AA:BB:CC:DD:EE:02', 'device_id' => 'dev-cccccccc-03', 'idempotency_key' => 'r4-checkout-0002']);
        $this->assertSame(409, $second->status(), 'a second number on the same device is refused at checkout, not only at vouchers');
        $this->assertStringContainsString('already used a free trial', $second->json('message'));

        // A sandbox checkout is a simulation: it can never obtain hotspot credentials while the platform itself is live.
        $token = (string)$first->json('session_token');
        $this->assertNotSame('', $token);
        $login = $this->withHeader('Accept', 'application/json')->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/portal/router-login');
        $this->assertSame(409, $login->status());
        $this->assertStringContainsString('Sandbox checkouts are simulations', $login->json('message'));
    }

    // -------------------------------------------------------------------------------- no free internet: a paid bundle always has a price
    public function test_only_a_flagged_trial_may_cost_nothing_at_creation_update_and_checkout(): void
    {
        $base = ['name' => 'Free-ish', 'speed_mbps' => 5, 'validity_minutes' => 60, 'price_minor' => 0];
        $this->assertSame(422, $this->as()->postJson('/api/reseller/packages', $base)->status(), 'a paid bundle with no price is refused');
        $this->assertSame(201, $this->as()->postJson('/api/reseller/packages', $base + ['is_trial' => true, 'name' => 'Free trial'])->status(), 'a flagged trial may be free');
        $this->assertSame(422, $this->as()->putJson('/api/reseller/packages/'.$this->regular, ['price_minor' => 0])->status(), 'dropping a paid bundle to zero is refused');
        $this->assertSame(422, $this->as()->putJson('/api/reseller/packages/'.$this->regular, ['price_minor' => 0, 'is_trial' => false])->status());
        $this->assertSame(200, $this->as()->putJson('/api/reseller/packages/'.$this->regular, ['price_minor' => 250000])->status());

        // Legacy row that already costs nothing: checkout refuses to "sell" it, even through a sandbox checkout.
        $zero = DB::table('internet_packages')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Legacy zero', 'speed_mbps' => 5, 'price_minor' => 0, 'currency' => 'KES', 'validity_minutes' => 60, 'is_trial' => false, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('resellers')->where('id', $this->reseller)->update(['sandbox_mode' => true]);
        $r = $this->withHeader('Accept', 'application/json')->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $zero, 'phone' => '0700000041', 'method' => 'snapcashpay', 'idempotency_key' => 'r4-zero-checkout-1']);
        $this->assertSame(409, $r->status(), $r->content());
        $this->assertStringContainsString('no price', $r->json('message'));
        $this->assertSame(0, DB::table('client_sessions')->count(), 'no session was created for the free bundle');
    }

    // -------------------------------------------------------------------------------- item 12: resellers see the platform packages in their portal and buy from there
    public function test_the_portal_lists_the_platform_packages_and_choosing_one_opens_an_invoice_to_pay(): void
    {
        $now = now();
        $starter = (int)DB::table('platform_plans')->where('code', 'starter')->value('id');
        if (! $starter) {
            $starter = DB::table('platform_plans')->insertGetId(['code' => 'starter', 'name' => 'Starter', 'price_minor' => 199900, 'currency' => 'KES', 'billing_period' => 'monthly', 'limits' => json_encode(['clients' => 500, 'sales_points' => 2, 'routers' => 5]), 'features' => json_encode(['Branded captive portal']), 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $overview = $this->as()->getJson('/api/reseller/subscription')->assertStatus(200);
        $cards = collect($overview->json('plans'))->values();
        $this->assertGreaterThanOrEqual(1, $cards->count(), 'the platform packages are listed for the reseller');
        $card = $cards->firstWhere('code', 'starter');
        $this->assertSame($starter, $card['id']);
        $this->assertSame('monthly', $card['billing_period']);
        $this->assertSame(500, $card['limits']['clients']);
        $this->assertSame(\App\Support\BillingPackageCatalog::money((int)$card['price_minor'], (string)$card['currency']), $card['price_label']);
        $this->assertFalse((bool)$card['current'], 'nothing chosen yet');

        $chosen = $this->as()->postJson('/api/reseller/platform/choose-plan', ['plan' => 'starter']);
        $this->assertSame(201, $chosen->status(), $chosen->content());
        $invoice = $chosen->json('invoice');
        $this->assertSame('pending', $invoice['status']);
        $this->assertSame((int)$card['price_minor'], (int)$invoice['amount_minor'], 'the invoice is for the listed price');

        $after = $this->as()->getJson('/api/reseller/subscription')->assertStatus(200);
        $this->assertSame('starter', $after->json('subscription.plan_code'));
        $this->assertTrue((bool)collect($after->json('plans'))->firstWhere('code', 'starter')['current'], 'the chosen package is marked as the current one');
        $this->assertSame((int)$invoice['id'], (int)$after->json('invoices.0.id'), 'its invoice is listed to pay');
    }

    // -------------------------------------------------------------------------------- charts on the dashboards
    public function test_overview_and_admin_summary_carry_the_chart_series(): void
    {
        $now = now();
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Ann', 'phone' => '254700000031', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('billing_payments')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'internet_package_id' => $this->regular, 'provider' => 'mpesa', 'reference' => 'R4-CHART-1', 'amount_minor' => 100000, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);
        $ov = $this->as()->getJson('/api/reseller/overview')->assertStatus(200);
        $this->assertSame([['label' => 'mpesa', 'minor' => 100000]], $ov->json('analytics.revenue.by_provider'));
        $this->assertCount(24, $ov->json('analytics.sessions.by_hour'));
        $this->assertSame([['label' => 'active', 'count' => 1]], $ov->json('analytics.clients.by_status'));

        $admin = DB::table('users')->insertGetId(['name' => 'Main', 'email' => 'main@platform.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'two_factor_enabled' => false, 'created_at' => $now, 'updated_at' => $now]);
        $this->app['auth']->forgetGuards();
        $summary = $this->withHeaders(['Authorization' => 'Bearer '.\App\Models\User::find($admin)->createToken('admin')->plainTextToken, 'Accept' => 'application/json'])->getJson('/api/admin/summary')->assertStatus(200);
        $this->assertIsArray($summary->json('revenue_by_month'));
        $this->assertSame([['label' => 'active', 'value' => 1]], $summary->json('resellers_by_status'));
        $this->assertIsArray($summary->json('sessions_by_hour'));
    }

    // -------------------------------------------------------------------------------- router label QR ("scan for details")
    public function test_a_router_label_qr_is_issued_per_router_and_the_password_only_on_request(): void
    {
        $created = $this->as()->postJson('/api/reseller/routers', ['name' => 'Stage CCR', 'host' => '41.90.10.21', 'api_port' => 8728, 'vendor' => 'mikrotik', 'credentials' => ['username' => 'netbill', 'password' => 's3cret-pass']]);
        $this->assertSame(201, $created->status(), $created->content());
        $id = (int)$created->json('router.id');

        $plain = $this->as()->get('/api/reseller/ext/qr/router.svg?router='.$id);
        $plain->assertStatus(200)->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', $plain->getContent());
        $secret = $this->as()->get('/api/reseller/ext/qr/router.svg?router='.$id.'&secret=1');
        $secret->assertStatus(200);
        $this->assertNotSame($plain->getContent(), $secret->getContent(), 'the password variant is a different code');
        $this->assertSame(404, $this->as()->get('/api/reseller/ext/qr/router.svg?router=999999')->status());

        $labels = DB::table('audit_events')->where('event', 'router.label_qr')->where('subject_id', (string)$id)->orderBy('id')->pluck('metadata')->all();
        $this->assertCount(2, $labels);
        $this->assertFalse(json_decode($labels[0], true)['includes_password']);
        $this->assertTrue(json_decode($labels[1], true)['includes_password']);
        $this->assertStringNotContainsString('s3cret-pass', implode(' ', $labels), 'the audit row never carries the password');
    }

    // -------------------------------------------------------------------------------- scheduler steps for the AP/AO records
    public function test_scheduled_actions_alert_rules_and_onboarding_sequences_run_from_the_automation_service(): void
    {
        $now = now(); $svc = app(ResellerAutomationService::class);

        DB::table('reseller_scheduled_actions')->insert(['reseller_id' => $this->reseller, 'action' => 'price_change', 'target' => (string)$this->regular, 'payload' => '250000', 'run_at' => $now->copy()->subMinute(), 'status' => 'scheduled', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_scheduled_actions')->insert(['reseller_id' => $this->reseller, 'action' => 'end_package', 'target' => (string)$this->regular, 'run_at' => $now->copy()->subMinute(), 'status' => 'scheduled', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_scheduled_actions')->insert(['reseller_id' => $this->reseller, 'action' => 'price_change', 'target' => '999', 'payload' => '1', 'run_at' => $now->copy()->subMinute(), 'status' => 'scheduled', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_scheduled_actions')->insert(['reseller_id' => $this->reseller, 'action' => 'price_change', 'target' => (string)$this->regular, 'payload' => '1', 'run_at' => $now->copy()->addDay(), 'status' => 'scheduled', 'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame(['done' => 2, 'failed' => 1], $svc->runScheduledActions());
        $this->assertSame(250000, (int)DB::table('internet_packages')->where('id', $this->regular)->value('price_minor'));
        $this->assertFalse((bool)DB::table('internet_packages')->where('id', $this->regular)->value('enabled'));
        $this->assertSame('scheduled', DB::table('reseller_scheduled_actions')->where('run_at', '>', $now)->value('status'), 'a future action is left alone');

        $rule = DB::table('reseller_alert_rules')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Nobody online', 'metric' => 'sessions_active', 'operator' => 'below', 'threshold' => 1, 'channels' => 'email,push', 'cooldown_minutes' => 60, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $fired = $svc->evaluateResellerAlertRules();
        $this->assertCount(1, $fired);
        $this->assertNotNull(DB::table('reseller_alert_rules')->where('id', $rule)->value('last_fired_at'));
        $this->assertGreaterThan(0, DB::table('notifications')->where('reseller_id', $this->reseller)->count(), 'the reseller is told in-app');
        $this->assertCount(0, $svc->evaluateResellerAlertRules(), 'the cooldown keeps a rule from firing twice in a minute');

        $seq = DB::table('client_onboarding_sequences')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'New clients', 'welcome_message' => 'Karibu {name}! Your first bundle is live.', 'tip_messages' => json_encode(['Tip one', 'Tip two']), 'first_purchase_coupon' => 'WELCOME10', 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Ann', 'phone' => '254700000031', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('billing_payments')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'internet_package_id' => $this->regular, 'provider' => 'voucher', 'reference' => 'VCH-R4-1', 'amount_minor' => 100000, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame(1, $svc->applyOnboardingSequences());
        $this->assertSame(1, DB::table('audit_events')->where('event', 'client.onboarding_step')->where('subject_id', (string)$client)->count());
        $this->assertSame(0, $svc->applyOnboardingSequences(), 'the welcome is sent once; the first tip waits for tomorrow');
        $this->assertSame(1, DB::table('audit_events')->where('event', 'client.onboarding_step')->where('subject_id', (string)$client)->count());
    }

    // -------------------------------------------------------------------------------- undo (AP.230)
    public function test_undo_reverts_the_callers_last_record_change_within_ten_minutes(): void
    {
        $created = $this->as()->postJson('/api/reseller/records/saved-views', ['name' => 'Active clients', 'filters' => 'status=active', 'page' => 'customers']);
        $this->assertSame(201, $created->status(), $created->content());
        $id = (int)$created->json('id');

        $this->withoutExceptionHandling();
        $updated = $this->as()->putJson('/api/reseller/records/saved-views/'.$id, ['name' => 'Renamed', 'filters' => 'status=active', 'page' => 'payments']);
        $this->withExceptionHandling();
        $this->assertSame(200, $updated->status(), $updated->content());
        $this->assertSame('payments', DB::table('saved_views')->where('id', $id)->value('page'));

        $undo = $this->as()->postJson('/api/reseller/ext/undo');
        $this->assertSame(200, $undo->status(), $undo->content());
        $this->assertTrue($undo->json('undone'));
        $this->assertSame('Active clients', DB::table('saved_views')->where('id', $id)->value('name'));
        $this->assertSame('customers', DB::table('saved_views')->where('id', $id)->value('page'));

        // Toggles are undone too; a change older than ten minutes is not.
        $toggle = $this->as()->patchJson('/api/reseller/records/saved-views/'.$id.'/toggle', []);
        $this->assertSame(200, $toggle->status(), $toggle->content());
        $this->assertTrue((bool)DB::table('saved_views')->where('id', $id)->value('default'));
        $this->assertTrue($this->as()->postJson('/api/reseller/ext/undo')->json('undone'));
        $this->assertFalse((bool)DB::table('saved_views')->where('id', $id)->value('default'));

        DB::table('audit_events')->where('event', 'like', 'record.%')->update(['created_at' => now()->subMinutes(11)]);
        $stale = $this->as()->postJson('/api/reseller/ext/undo');
        $this->assertSame(404, $stale->status(), 'nothing reversible in the window');
    }

    // -------------------------------------------------------------------------------- SCIM v2 (AM.163)
    public function test_scim_users_and_groups_are_managed_with_a_directory_token(): void
    {
        $now = now(); $token = 'scim_'.str_repeat('k', 40);
        $dir = DB::table('scim_directories')->insertGetId(['tenant' => $this->reseller, 'base_url_hint' => 'kahawa.onmicrosoft.com', 'token_hint' => '…'.substr($token, -4), 'token_hash' => hash('sha256', $token), 'sync_direction' => 'inbound', 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);

        $this->assertSame(401, $this->getJson('/api/scim/v2/Users', ['Authorization' => 'Bearer scim_'.str_repeat('x', 40)])->status(), 'an unknown token is refused');
        $list = $this->getJson('/api/scim/v2/Users', ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/scim+json']);
        $list->assertStatus(200)->assertJsonPath('totalResults', 1)->assertJsonPath('Resources.0.userName', 'owner@kahawa.test');
        $this->assertSame(200, $this->getJson('/api/scim/v2/Groups', ['Authorization' => 'Bearer '.$token])->status());

        $created = $this->postJson('/api/scim/v2/Users', ['schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User'], 'userName' => 'staff@kahawa.test', 'name' => ['givenName' => 'Staff', 'familyName' => 'One'], 'phoneNumbers' => [['value' => '254700000077']], 'active' => true, 'roles' => [['value' => 'operator']]], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/scim+json']);
        $created->assertStatus(201);
        $userId = (int)$created->json('id');
        $this->assertSame('Staff One', DB::table('users')->where('id', $userId)->value('name'));
        $this->assertSame('operator', DB::table('reseller_members')->where('user_id', $userId)->where('reseller_id', $this->reseller)->value('role'));

        $patched = $this->patchJson('/api/scim/v2/Users/'.$userId, ['schemas' => ['urn:ietf:params:scim:api:messages:2.0:PatchOp'], 'Operations' => [['op' => 'replace', 'path' => 'active', 'value' => false]]], ['Authorization' => 'Bearer '.$token]);
        $patched->assertStatus(200)->assertJsonPath('active', false);
        $this->assertSame(0, DB::table('reseller_members')->where('user_id', $userId)->count(), 'deactivated users lose the workspace');
        $this->getJson('/api/scim/v2/Users/'.$userId, ['Authorization' => 'Bearer '.$token])->assertStatus(200)->assertJsonPath('active', false);   // still visible to the directory

        $back = $this->patchJson('/api/scim/v2/Users/'.$userId, ['Operations' => [['op' => 'replace', 'path' => 'active', 'value' => true]]], ['Authorization' => 'Bearer '.$token]);
        $back->assertStatus(200)->assertJsonPath('active', true);
        $this->assertSame(1, DB::table('reseller_members')->where('user_id', $userId)->count());
        $this->assertSame('operator', DB::table('reseller_members')->where('user_id', $userId)->value('role'), 'reactivation keeps the role the user had');
        $this->assertSame('inbound', DB::table('scim_directories')->where('id', $dir)->value('sync_direction'));

        $group = $this->patchJson('/api/scim/v2/Groups/'.$this->reseller, ['Operations' => [['op' => 'remove', 'path' => 'members', 'value' => [['value' => (string)$userId]]]]], ['Authorization' => 'Bearer '.$token]);
        $group->assertStatus(200);
        $this->assertSame(0, DB::table('reseller_members')->where('user_id', $userId)->count());
        $this->assertSame(200, $this->getJson('/api/scim/v2/ServiceProviderConfig', ['Authorization' => 'Bearer '.$token])->status());

        DB::table('scim_directories')->where('id', $dir)->update(['enabled' => false]);
        $this->assertSame(401, $this->getJson('/api/scim/v2/Users', ['Authorization' => 'Bearer '.$token])->status(), 'a disabled directory is refused');
    }

    public function test_issuing_a_scim_token_stores_its_hash_for_the_v2_endpoints(): void
    {
        $now = now();
        $admin = DB::table('users')->insertGetId(['name' => 'Main', 'email' => 'main@platform.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'two_factor_enabled' => false, 'created_at' => $now, 'updated_at' => $now]);
        $dir = DB::table('scim_directories')->insertGetId(['tenant' => null, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $token = \App\Models\User::find($admin)->createToken('admin')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $r = $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->postJson('/api/admin/ext/scim/token', ['directory_id' => $dir]);
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertSame(hash('sha256', $r->json('token')), DB::table('scim_directories')->where('id', $dir)->value('token_hash'));
        $this->assertSame(200, $this->getJson('/api/scim/v2/Users', ['Authorization' => 'Bearer '.$r->json('token')])->status());
    }
}
