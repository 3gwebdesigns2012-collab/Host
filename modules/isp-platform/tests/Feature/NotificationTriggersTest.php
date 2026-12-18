<?php
namespace Tests\Feature;

use App\Services\Notifications\TriggerRunner;
use App\Services\Platform\PlatformSettings;
use App\Services\Routeros\RouterGatewayFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Factory;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

/**
 * Admin-maintained notification triggers: 72/48/24 h package warnings to the reseller owner (most urgent
 * one only, exactly once), grace period before suspension, expired/suspended notices, and the CRUD API.
 */
final class NotificationTriggersTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,int|string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp(); PlatformSettings::flush();
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'subscription_ends_at' => $now->copy()->addDays(10), 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sms_provider_settings')->insert(['scope_key' => 'reseller:'.$reseller, 'provider' => 'africas_talking', 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'sandbox', 'api_key' => 'key', 'sender_id' => 'NETBILL'])), 'enabled' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $plan = (int)DB::table('platform_plans')->where('code', 'growth')->value('id');
        $subscription = DB::table('platform_subscriptions')->insertGetId(['reseller_id' => $reseller, 'platform_plan_id' => $plan, 'status' => 'active', 'starts_at' => $now, 'ends_at' => $now->copy()->addDays(10), 'created_at' => $now, 'updated_at' => $now]);
        $this->ids = ['reseller' => $reseller, 'owner' => $owner, 'plan' => $plan, 'subscription' => $subscription, 'ownerToken' => \App\Models\User::find($owner)->createToken('owner')->plainTextToken];
        Http::swap(new Factory());
        Http::fake(['api.africastalking.com/*' => fn () => Http::response(['SMSMessageData' => ['Recipients' => []]], 200)]);
        $this->app->instance(RouterGatewayFactory::class, new FakeRouterGatewayFactory(new FakeRouterGateway()));
    }

    private function adminToken(): string
    {
        $id = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@netbill.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'two_factor_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        return \App\Models\User::find($id)->createToken('admin')->plainTextToken;
    }

    private function setEnds(string $modify): void
    {
        $ends = now()->modify($modify);
        DB::table('resellers')->where('id', $this->ids['reseller'])->update(['subscription_ends_at' => $ends, 'updated_at' => now()]);
        DB::table('platform_subscriptions')->where('id', $this->ids['subscription'])->update(['ends_at' => $ends, 'updated_at' => now()]);
    }

    /** @return array<int, object> */
    private function logs(string $event): array { return DB::table('notification_log')->where('reseller_id', $this->ids['reseller'])->where('event', $event)->orderBy('id')->get()->all(); }

    private function sweep(): array { return app(TriggerRunner::class)->run(); }

    private function triggerId(string $code): int { return (int)DB::table('notification_triggers')->where('code', $code)->value('id'); }

    public function test_owner_gets_72_48_24_hour_warnings_exactly_once_and_only_the_most_urgent_when_late(): void
    {
        $r = $this->ids['reseller'];
        self::assertCount(20, DB::table('notification_triggers')->where('built_in', true)->get());
        $this->setEnds('+70 hours'); $this->sweep();
        $h72 = $this->logs('reseller_subscription_expiring_72h');
        self::assertCount(1, $h72); self::assertSame('sent', $h72[0]->status);
        self::assertStringStartsWith('sub:'.$r.':', $h72[0]->subject); self::assertMatchesRegularExpression('/:4320(:u\d+)?$/', $h72[0]->subject);
        self::assertSame('owner@kahawa.test', $h72[0]->recipient);
        $detail = json_decode((string)$h72[0]->detail, true);
        self::assertSame('sent', $detail['channels']['email']['status']);
        self::assertSame('sent', $detail['channels']['sms']['status']);
        self::assertStringContainsString('about 72 hours from now', $detail['body']);
        self::assertStringContainsString('Growth package', $detail['body']);
        self::assertSame([], $this->logs('reseller_subscription_expiring_48h')); self::assertSame([], $this->logs('reseller_subscription_expiring_24h'));
        // Idempotent: a second scheduler pass changes nothing.
        $this->sweep(); self::assertCount(1, $this->logs('reseller_subscription_expiring_72h'));
        self::assertSame(1, DB::table('sms_logs')->where('campaign', 'reseller_subscription_expiring_72h')->count());

        $this->setEnds('+40 hours'); $this->sweep();
        self::assertSame('sent', $this->logs('reseller_subscription_expiring_48h')[0]->status);
        $this->setEnds('+20 hours'); $this->sweep();
        self::assertSame('sent', $this->logs('reseller_subscription_expiring_24h')[0]->status);
        self::assertStringContainsString('hours of grace to pay', json_decode((string)$this->logs('reseller_subscription_expiring_24h')[0]->detail, true)['body']);

        // A reseller first seen inside the 24 h window gets only the most urgent reminder; later thresholds are marked as covered.
        $late = DB::table('resellers')->insertGetId(['name' => 'Late ISP', 'slug' => 'late-isp', 'status' => 'trial', 'subscription_ends_at' => now()->addHours(10), 'created_at' => now(), 'updated_at' => now()]);
        $lateOwner = DB::table('users')->insertGetId(['name' => 'Late Owner', 'email' => 'late@isp.test', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reseller_members')->insert(['reseller_id' => $late, 'user_id' => $lateOwner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => now(), 'updated_at' => now()]);
        $this->sweep();
        self::assertSame('sent', DB::table('notification_log')->where('reseller_id', $late)->where('event', 'reseller_subscription_expiring_24h')->value('status'));
        self::assertSame('superseded', DB::table('notification_log')->where('reseller_id', $late)->where('event', 'reseller_subscription_expiring_48h')->value('status'));
        self::assertSame('superseded', DB::table('notification_log')->where('reseller_id', $late)->where('event', 'reseller_subscription_expiring_72h')->value('status'));
    }

    public function test_admin_can_disable_and_reword_a_warning_and_the_runner_follows(): void
    {
        $this->app['auth']->forgetGuards();
        $token = $this->adminToken();
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$this->triggerId('reseller_subscription_expiring_48h'), ['enabled' => false])->assertStatus(200);
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$this->triggerId('reseller_subscription_expiring_24h'), ['body' => 'Pay now for {{business}}: {{pay_url}} — {{plan}} ends {{expires_at}}.', 'subject' => 'Final notice'])->assertStatus(200);

        $this->setEnds('+40 hours'); $this->sweep();
        self::assertSame([], $this->logs('reseller_subscription_expiring_48h'));
        $this->setEnds('+20 hours'); $this->sweep();
        $detail = json_decode((string)$this->logs('reseller_subscription_expiring_24h')[0]->detail, true);
        self::assertStringStartsWith('Pay now for Kahawa WiFi: http://localhost/reseller/billing — Growth ends ', (string)($detail['body'] ?? ''));
        self::assertSame('Final notice', $detail['subject'] ?? '');
        // Disabling the 72 h warning after it was sent changes nothing retroactively; before, nothing is sent.
        DB::table('notification_log')->where('event', 'like', 'reseller_subscription_expiring%')->delete();
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$this->triggerId('reseller_subscription_expiring_72h'), ['enabled' => false])->assertStatus(200);
        $this->setEnds('+70 hours'); $this->sweep();
        self::assertSame([], $this->logs('reseller_subscription_expiring_72h'));
    }

    public function test_package_expiry_uses_the_grace_period_before_suspension_and_notifies_the_owner(): void
    {
        // Ended 10 hours ago: inside the 72 h grace period the console keeps working and nothing is suspended.
        $this->setEnds('-10 hours');
        Artisan::call('platform:reconcile');
        self::assertSame('active', DB::table('resellers')->where('id', $this->ids['reseller'])->value('status'));
        self::assertSame('active', DB::table('platform_subscriptions')->where('id', $this->ids['subscription'])->value('status'));
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$this->ids['ownerToken'])->getJson('/api/reseller/summary')->assertStatus(200);
        $this->sweep();
        $expired = $this->logs('reseller_subscription_expired');
        self::assertCount(1, $expired);
        $detail = json_decode((string)$expired[0]->detail, true);
        self::assertStringContainsString('62 more hours', $detail['body']);
        self::assertSame([], $this->logs('reseller_suspended'));

        // Grace set to zero: the next reconcile suspends and the owner is told.
        PlatformSettings::put('lifecycle', ['grace_hours' => 0]);
        Artisan::call('platform:reconcile');
        self::assertSame('suspended', DB::table('resellers')->where('id', $this->ids['reseller'])->value('status'));
        self::assertSame('expired', DB::table('platform_subscriptions')->where('id', $this->ids['subscription'])->value('status'));
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$this->ids['ownerToken'])->getJson('/api/reseller/summary')->assertStatus(423);
        $this->sweep();
        self::assertSame('sent', $this->logs('reseller_suspended')[0]->status);

        // Automatic suspension switched off: an expired reseller is left alone (the admin suspends manually).
        PlatformSettings::put('lifecycle', ['auto_suspend' => false]);
        $free = DB::table('resellers')->insertGetId(['name' => 'Free ISP', 'slug' => 'free-isp', 'status' => 'active', 'subscription_ends_at' => now()->subHours(100), 'created_at' => now(), 'updated_at' => now()]);
        Artisan::call('platform:reconcile');
        self::assertSame('active', DB::table('resellers')->where('id', $free)->value('status'));
    }

    public function test_trigger_api_is_main_admin_only_and_supports_add_edit_delete(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->ids['ownerToken'])->getJson('/api/admin/notification-triggers')->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $token = $this->adminToken();
        $listed = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/notification-triggers')->assertStatus(200);
        self::assertGreaterThanOrEqual(20, count($listed->json('triggers')));
        self::assertArrayHasKey('router_offline', $listed->json('kinds'));
        self::assertSame('reseller_owner', collect($listed->json('triggers'))->firstWhere('code', 'router_offline')['audience']);
        self::assertSame('customer', collect($listed->json('triggers'))->firstWhere('code', 'payment_receipt')['audience']);

        $created = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/admin/notification-triggers', [
            'name' => 'Router down (WhatsApp only)', 'kind' => 'router_offline', 'channels' => ['whatsapp'], 'body' => '{{router}} at {{business}} is down since {{since}}', 'description' => 'Night shift',
        ])->assertStatus(201);
        $id = (int)$created->json('trigger.id');
        self::assertStringStartsWith('custom-router-down-', (string)$created->json('trigger.code'));
        $this->assertDatabaseHas('notification_triggers', ['id' => $id, 'built_in' => false, 'audience' => 'reseller_owner', 'enabled' => true]);
        self::assertSame(['router', 'business', 'since'], $created->json('trigger.variables'));

        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$id, ['enabled' => false, 'sort_order' => 5])->assertStatus(200);
        $this->assertDatabaseHas('notification_triggers', ['id' => $id, 'enabled' => false, 'sort_order' => 5, 'name' => 'Router down (WhatsApp only)']);
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$id, ['kind' => 'payment_receipt', 'channels' => ['sms']])->assertStatus(200);
        $this->assertDatabaseHas('notification_triggers', ['id' => $id, 'kind' => 'payment_receipt', 'audience' => 'customer']);

        $builtin = $this->triggerId('payment_receipt');
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$builtin, ['kind' => 'router_offline'])->assertStatus(422);
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$builtin, ['body' => ''])->assertStatus(422);
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$this->triggerId('session_expiring_60m'), ['offset_minutes' => 30])->assertStatus(422);
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$builtin, ['body' => 'KES {{amount}} received for {{package}} — {{business}}'])->assertStatus(200);
        $this->assertDatabaseHas('notification_triggers', ['id' => $builtin, 'body' => 'KES {{amount}} received for {{package}} — {{business}}', 'built_in' => true]);
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/admin/notification-triggers', ['name' => 'No body', 'kind' => 'router_offline'])->assertStatus(422);
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/admin/notification-triggers', ['name' => 'Bad kind', 'kind' => 'nope', 'body' => 'x'])->assertStatus(422);

        $this->withHeader('Authorization', 'Bearer '.$token)->deleteJson('/api/admin/notification-triggers/'.$builtin)->assertStatus(422);
        $this->withHeader('Authorization', 'Bearer '.$token)->deleteJson('/api/admin/notification-triggers/'.$id)->assertStatus(200);
        $this->assertDatabaseMissing('notification_triggers', ['id' => $id]);
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.notification_trigger_created', 'subject_id' => (string)$id]);
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.notification_trigger_updated', 'subject_id' => (string)$builtin]);
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.notification_trigger_deleted', 'subject_id' => (string)$id]);
    }

    public function test_customer_payment_messages_use_the_trigger_wording_and_disabled_triggers_stay_quiet(): void
    {
        $now = now(); $r = $this->ids['reseller'];
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $r, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 11600, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $r, 'name' => 'Ann', 'phone' => '254712345678', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $failed = DB::table('billing_payments')->insertGetId(['reseller_id' => $r, 'isp_client_id' => $client, 'internet_package_id' => $package, 'provider' => 'mpesa_stk', 'reference' => 'MP-FAIL1', 'amount_minor' => 11600, 'currency' => 'KES', 'status' => 'failed', 'created_at' => $now->copy()->subMinutes(6), 'updated_at' => $now->copy()->subMinutes(6)]);
        $abandoned = DB::table('billing_payments')->insertGetId(['reseller_id' => $r, 'isp_client_id' => $client, 'internet_package_id' => $package, 'provider' => 'mpesa_stk', 'reference' => 'MP-EXP1', 'amount_minor' => 11600, 'currency' => 'KES', 'status' => 'expired', 'created_at' => $now->copy()->subMinutes(7), 'updated_at' => $now->copy()->subMinutes(7)]);

        $this->app['auth']->forgetGuards();
        $token = $this->adminToken();
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/notification-triggers/'.$this->triggerId('payment_abandoned'), ['enabled' => false])->assertStatus(200);

        $report = $this->sweep();
        self::assertSame('ran', $report['payment_failed']['status'] ?? null);
        $log = DB::table('notification_log')->where('reseller_id', $r)->where('event', 'payment_failed')->where('subject', 'payment:'.$failed.':failed')->first();
        self::assertNotNull($log); self::assertSame('sent', $log->status);
        self::assertSame(1, DB::table('sms_logs')->where('campaign', 'payment_failed')->count());
        self::assertStringContainsString('KES 116 for Daily 10M did not complete', DB::table('sms_logs')->where('campaign', 'payment_failed')->value('message'));
        self::assertFalse(DB::table('notification_log')->where('event', 'payment_abandoned')->where('subject', 'payment:'.$abandoned.':abandoned')->exists());
        $this->sweep();
        self::assertSame(1, DB::table('sms_logs')->where('campaign', 'payment_failed')->count(), 'exactly once');
    }
}
