<?php
namespace Tests\Feature;

use App\Services\Platform\RetentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class RetentionTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken = '';
    private string $ownerToken = '';
    private int $reseller = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $admin = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@netbill.test', 'phone' => '+254700000009', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'two_factor_enabled' => true, 'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->adminToken = \App\Models\User::find($admin)->createToken('admin')->plainTextToken;
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000011', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);

        $old = static fn(int $days) => now()->subDays($days);
        // sms_logs: two old (pruned), one recent (kept)
        foreach ([200, 400, 10] as $days) { DB::table('sms_logs')->insert(['reseller_id' => $reseller, 'provider' => 'africas_talking', 'recipient' => '254700000011', 'message' => 'm', 'status' => 'sent', 'type' => 'single', 'created_at' => $old($days), 'updated_at' => $old($days)]); }
        // client_sessions: old ended (pruned), old but still active (kept), recent ended (kept)
        DB::table('client_sessions')->insert(['reseller_id' => $reseller, 'isp_client_id' => $client, 'session_token_hash' => hash('sha256', 'ended-old'), 'status' => 'revoked', 'paid_until' => $old(400), 'created_at' => $old(400), 'updated_at' => $old(400)]);
        $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $client, 'provider' => 'mpesa_stk', 'reference' => 'MP-OLD000001', 'amount_minor' => 11600, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $old(1), 'updated_at' => $old(1)]);
        DB::table('client_sessions')->insert(['reseller_id' => $reseller, 'isp_client_id' => $client, 'billing_payment_id' => $payment, 'session_token_hash' => hash('sha256', 'active-old'), 'status' => 'active', 'paid_until' => now()->addDay(), 'created_at' => $old(400), 'updated_at' => $old(1)]);
        DB::table('client_sessions')->insert(['reseller_id' => $reseller, 'isp_client_id' => $client, 'session_token_hash' => hash('sha256', 'ended-new'), 'status' => 'expired', 'paid_until' => $old(5), 'created_at' => $old(5), 'updated_at' => $old(5)]);
        // webhook_inbox: processed old (pruned), unprocessed old (kept — still needs handling)
        DB::table('webhook_inbox')->insert(['provider' => 'mpesa', 'event_key' => 'k-old', 'raw_body' => '{}', 'processing_status' => 'processed', 'processed_at' => $old(40), 'created_at' => $old(40), 'updated_at' => $old(40)]);
        DB::table('webhook_inbox')->insert(['provider' => 'mpesa', 'event_key' => 'k-pending', 'raw_body' => '{}', 'processing_status' => 'received', 'created_at' => $old(40), 'updated_at' => $old(40)]);
        // audit + notification log
        DB::table('audit_events')->insert(['reseller_id' => $reseller, 'actor_id' => $owner, 'event' => 'x', 'created_at' => $old(500)]);
        DB::table('audit_events')->insert(['reseller_id' => $reseller, 'actor_id' => $owner, 'event' => 'y', 'created_at' => $old(30)]);
        DB::table('notification_log')->insert(['reseller_id' => $reseller, 'event' => 'payment_receipt', 'subject' => 'payment:1', 'recipient' => '254700000011', 'status' => 'sent', 'created_at' => $old(400)]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    public function test_reconcile_prunes_according_to_the_policy_and_keeps_live_data(): void
    {
        $this->assertSame(2, app(RetentionService::class)->purgeable()['sms_logs']);
        $this->assertSame(['sms_logs' => 2, 'client_sessions' => 1, 'webhook_inbox' => 1, 'notification_log' => 1, 'audit_events' => 1], app(RetentionService::class)->purgeable());

        $exit = Artisan::call('platform:reconcile');
        $output = Artisan::output();
        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('pruned_sms_logs: 2', $output);
        $this->assertStringContainsString('pruned_ended_sessions: 1', $output);
        $this->assertStringContainsString('pruned_webhook_inbox: 1', $output);

        $this->assertSame(1, DB::table('sms_logs')->count());
        $this->assertSame(2, DB::table('client_sessions')->count(), 'active and recently ended sessions stay');
        $this->assertSame('active', DB::table('client_sessions')->where('session_token_hash', hash('sha256', 'active-old'))->value('status'));
        $this->assertSame(1, DB::table('webhook_inbox')->count());
        $this->assertSame('received', DB::table('webhook_inbox')->value('processing_status'));
        $this->assertSame(1, DB::table('audit_events')->count());
        $this->assertSame(0, DB::table('notification_log')->count());
        $this->assertSame(1, DB::table('isp_clients')->count(), 'customers are never pruned');

        // Second pass: nothing left to prune
        $this->assertSame(0, array_sum(app(RetentionService::class)->purgeable()));
    }

    public function test_rules_can_be_disabled_and_windows_are_configurable(): void
    {
        $this->assertSame(180, app(RetentionService::class)->policy()['sms_logs'], 'defaults come from config/platform.php');
        $this->assertSame(400, app(RetentionService::class)->policy()['audit_events']);
        config(['platform.retention.sms_logs_days' => 0, 'platform.retention.audit_events_days' => 7]);
        $purgeable = app(RetentionService::class)->purgeable();
        $this->assertSame(0, $purgeable['sms_logs'], '0 disables the rule');
        $this->assertSame(2, $purgeable['audit_events'], 'a shorter window prunes more');
        $this->assertSame(0, app(RetentionService::class)->policy()['sms_logs']);
    }

    public function test_admin_can_inspect_the_policy_and_backlog(): void
    {
        $r = $this->as($this->ownerToken)->getJson('/api/admin/retention');
        $this->assertSame(403, $r->status(), $r->content());
        $r = $this->as($this->adminToken)->getJson('/api/admin/retention');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(180, $r->json('policy_days.sms_logs'));
        $this->assertSame(365, $r->json('policy_days.client_sessions'));
        $this->assertSame(2, $r->json('purgeable_now.sms_logs'));
        $this->assertSame(1, $r->json('purgeable_now.client_sessions'));
        $this->assertStringContainsString('RETENTION_', $r->json('note'));
    }
}
