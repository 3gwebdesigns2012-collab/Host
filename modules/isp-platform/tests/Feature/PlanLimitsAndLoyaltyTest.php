<?php
namespace Tests\Feature;

use App\Services\Billing\TenantLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Factory;
use Tests\TestCase;

final class PlanLimitsAndLoyaltyTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken = '';
    private string $ownerToken = '';
    private int $reseller = 0;
    private int $plan = 0;
    private int $package = 0;
    private int $ann = 0;
    private int $buySeq = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $admin = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@netbill.test', 'phone' => '+254700000009', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'two_factor_enabled' => true, 'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->adminToken = \App\Models\User::find($admin)->createToken('admin')->plainTextToken;
        $this->plan = DB::table('platform_plans')->insertGetId(['code' => 'tiny', 'name' => 'Tiny', 'price_minor' => 99900, 'currency' => 'KES', 'billing_period' => 'monthly', 'limits' => json_encode(['clients' => 2, 'sales_points' => 1, 'routers' => 1, 'sms_monthly' => 100]), 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('platform_subscriptions')->insert(['reseller_id' => $reseller, 'platform_plan_id' => $this->plan, 'status' => 'active', 'starts_at' => $now, 'ends_at' => $now->copy()->addMonth(), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sms_provider_settings')->insert(['scope_key' => 'reseller:'.$reseller, 'provider' => 'africas_talking', 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'sandbox', 'api_key' => 'key', 'sender_id' => 'KAHAWA'])), 'enabled' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        app(\App\Services\Billing\InvoiceService::class)->updateSettings($reseller, ['business_name' => 'Kahawa WiFi Ltd']);
        $this->package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'bonus_after_purchases' => 3, 'bonus_minutes' => 120, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->ann = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000011', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    /** @return array{payment:int, session:int, paid_until:string} */
    private function buy(int $client, int $package): array
    {
        $now = now(); $seq = ++$this->buySeq;
        $paidUntil = $now->copy()->addDay()->addSeconds($seq);
        $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'internet_package_id' => $package, 'provider' => 'mpesa_stk', 'reference' => 'NB-buy-'.$seq, 'provider_reference' => 'MP-buy-'.$seq, 'idempotency_key' => 'idem-buy-'.$seq, 'amount_minor' => 1000, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);
        $session = DB::table('client_sessions')->insertGetId(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', 'tok-buy-'.$seq), 'status' => 'active', 'paid_until' => $paidUntil, 'created_at' => $now, 'updated_at' => $now]);
        return ['payment' => $payment, 'session' => $session, 'paid_until' => $paidUntil->format('Y-m-d H:i:s')];
    }

    private function reconcile(): array
    {
        Http::swap(new Factory());
        Http::fake(['api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Recipients' => []]], 200)]);
        Artisan::call('platform:reconcile');
        $out = Artisan::output();
        preg_match('/loyalty_bonuses: (\d+)/', $out, $m);
        return ['output' => $out, 'bonuses' => (int)($m[1] ?? -1)];
    }

    public function test_plan_limits_are_enforced_and_editable_by_the_admin(): void
    {
        // Ann (seeded) already counts: the plan allows two clients
        $this->as($this->ownerToken)->postJson('/api/reseller/clients', ['phone' => '254700000021', 'name' => 'A'])->assertStatus(201);
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/clients', ['phone' => '254700000022', 'name' => 'B']);
        $this->assertSame(429, $r->status(), $r->content());
        $this->assertStringContainsString('Plan limit reached for clients', $r->json('message'));

        $r = $this->as($this->adminToken)->putJson('/api/admin/plans/'.$this->plan, ['limits' => ['clients' => 3], 'price_minor' => 79900]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(79900, (int)$r->json('price_minor'));
        $limits = json_decode((string)$r->json('limits'), true);
        $this->assertEquals(['clients' => 3, 'sales_points' => 1, 'routers' => 1, 'sms_monthly' => 100], $limits, 'other limits survive the edit (MySQL stores JSON objects in its own key order)');
        $this->assertSame('platform.plan_updated', DB::table('audit_events')->where('event', 'platform.plan_updated')->value('event'));

        $this->as($this->ownerToken)->postJson('/api/reseller/clients', ['phone' => '254700000022', 'name' => 'B'])->assertStatus(201);
        $this->as($this->ownerToken)->postJson('/api/reseller/clients', ['phone' => '254700000023', 'name' => 'C'])->assertStatus(429);

        // Removing a limit falls back to the platform default (100 clients); sales points stay limited
        $r = $this->as($this->adminToken)->putJson('/api/admin/plans/'.$this->plan, ['limits' => ['clients' => null]]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertEquals(['sales_points' => 1, 'routers' => 1, 'sms_monthly' => 100], json_decode((string)$r->json('limits'), true));
        $this->as($this->ownerToken)->postJson('/api/reseller/clients', ['phone' => '254700000023', 'name' => 'C'])->assertStatus(201);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(TenantLimitService::class)->assertCan($this->reseller, 'sales_points', 2);
    }

    public function test_plan_updates_are_validated_and_admin_only(): void
    {
        $this->as($this->ownerToken)->putJson('/api/admin/plans/'.$this->plan, ['limits' => ['clients' => 50]])->assertStatus(403);
        $this->withHeaders(['Accept' => 'application/json'])->putJson('/api/admin/plans/'.$this->plan, ['limits' => ['clients' => 50]])->assertStatus(403, 'guests are rejected before the handler runs');
        $admin = $this->as($this->adminToken);
        $admin->putJson('/api/admin/plans/9999', ['limits' => ['clients' => 50]])->assertStatus(404);
        $admin->putJson('/api/admin/plans/'.$this->plan, ['limits' => ['clients' => -1]])->assertStatus(422);
        $admin->putJson('/api/admin/plans/'.$this->plan, ['limits' => ['unicorns' => 5]])->assertStatus(422);
        $admin->putJson('/api/admin/plans/'.$this->plan, ['billing_period' => 'weekly'])->assertStatus(422);
        $admin->putJson('/api/admin/plans/'.$this->plan, ['name' => ''])->assertStatus(422);
        $this->assertSame('Tiny', DB::table('platform_plans')->where('id', $this->plan)->value('name'), 'nothing changed');
        $r = $admin->putJson('/api/admin/plans/'.$this->plan, ['enabled' => false, 'name' => 'Tiny (legacy)']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('Tiny (legacy)', $r->json('name'));
        $this->assertFalse((bool)$r->json('enabled'));
    }

    public function test_every_nth_purchase_of_a_package_adds_bonus_minutes_once(): void
    {
        $this->buy($this->ann, $this->package);
        $this->buy($this->ann, $this->package);
        $this->assertSame(0, $this->reconcile()['bonuses']);
        $this->assertSame(0, DB::table('audit_events')->where('event', 'session.loyalty_bonus')->count(), 'nothing recorded before the third purchase');

        $third = $this->buy($this->ann, $this->package);
        $this->assertSame(1, $this->reconcile()['bonuses']);
        $session = DB::table('client_sessions')->where('id', $third['session'])->first();
        $expected = \Illuminate\Support\Carbon::parse($third['paid_until'])->addMinutes(120)->format('Y-m-d H:i:s');
        $this->assertSame($expected, \Illuminate\Support\Carbon::parse($session->paid_until)->format('Y-m-d H:i:s'), 'live bundle extended by the bonus minutes');
        $audit = DB::table('audit_events')->where('event', 'session.loyalty_bonus')->get();
        $this->assertCount(1, $audit);
        $this->assertSame('billing_payment', $audit[0]->subject_type);
        $this->assertSame((string)$third['payment'], $audit[0]->subject_id);
        $this->assertSame(3, json_decode((string)$audit[0]->metadata, true)['purchase_count']);
        $log = DB::table('sms_logs')->where('campaign', 'loyalty_bonus')->first();
        $this->assertNotNull($log);
        $this->assertSame('254700000011', $log->recipient);
        $this->assertStringContainsString('Asante Ann! 120 bonus minutes added to your Kahawa WiFi Ltd Daily 10M bundle', $log->message);
        $this->assertStringContainsString('New expiry:', $log->message);

        $this->assertSame(0, $this->reconcile()['bonuses'], 'idempotent');
        $this->assertSame(1, DB::table('client_sessions')->where('id', $third['session'])->count());
        $this->assertSame($expected, \Illuminate\Support\Carbon::parse(DB::table('client_sessions')->where('id', $third['session'])->value('paid_until'))->format('Y-m-d H:i:s'), 'not extended twice');

        $this->buy($this->ann, $this->package);
        $this->buy($this->ann, $this->package);
        $this->assertSame(0, $this->reconcile()['bonuses'], 'purchases four and five earn nothing');
        $sixth = $this->buy($this->ann, $this->package);
        $this->assertSame(1, $this->reconcile()['bonuses']);
        $this->assertSame(2, DB::table('audit_events')->where('event', 'session.loyalty_bonus')->count());
        $this->assertSame(2, DB::table('sms_logs')->where('campaign', 'loyalty_bonus')->count());
        $this->assertNotSame($sixth['paid_until'], DB::table('client_sessions')->where('id', $sixth['session'])->value('paid_until'));
    }

    public function test_packages_expose_the_loyalty_rule_with_validation(): void
    {
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/packages', ['name' => 'Weekly 10M', 'speed_mbps' => 10, 'price_minor' => 70000, 'validity_minutes' => 10080, 'bonus_after_purchases' => 4, 'bonus_minutes' => 1440]);
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertSame(4, (int)$r->json('bonus_after_purchases'));
        $this->assertSame(1440, (int)$r->json('bonus_minutes'));
        $this->as($this->ownerToken)->postJson('/api/reseller/packages', ['name' => 'Bad', 'speed_mbps' => 10, 'price_minor' => 100, 'validity_minutes' => 60, 'bonus_after_purchases' => 1])->assertStatus(422);
        $this->as($this->ownerToken)->postJson('/api/reseller/packages', ['name' => 'Bad', 'speed_mbps' => 10, 'price_minor' => 100, 'validity_minutes' => 60, 'bonus_minutes' => 0])->assertStatus(422);
        $r = $this->as($this->ownerToken)->putJson('/api/reseller/packages/'.$this->package, ['bonus_after_purchases' => null, 'bonus_minutes' => null]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertNull($r->json('bonus_after_purchases'));
        $this->buy($this->ann, $this->package); $this->buy($this->ann, $this->package); $this->buy($this->ann, $this->package);
        $this->assertSame(0, $this->reconcile()['bonuses'], 'rule removed → no bonuses even after three purchases');
    }
}
