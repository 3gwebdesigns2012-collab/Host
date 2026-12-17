<?php

namespace Tests\Feature;

use App\Services\Platform\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Admin console drawer → Monitoring pages (13.02): system health, router health across every
 * reseller, platform-wide activity log (+ CSV), queue status and storage/backup status are
 * main-admin only, read-only and describe what is actually in the database.
 */
final class AdminMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken = '';
    private int $adminId = 0;
    private int $reseller = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.password_breach_check' => false, 'hashing.driver' => 'argon']);
        PlatformSettings::flush();
        $now = now();
        $adminId = DB::table('users')->insertGetId(['name' => 'Platform Administrator', 'email' => 'owner@netbill.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'two_factor_enabled' => false, 'created_at' => $now, 'updated_at' => $now]);
        $this->adminId = $adminId;
        $this->adminToken = \App\Models\User::find($adminId)->createToken('admin')->plainTextToken;
        $this->reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function resellerToken(): string
    {
        $now = now();
        $user = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $this->reseller, 'user_id' => $user, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        return \App\Models\User::find($user)->createToken('owner')->plainTextToken;
    }

    public function test_monitoring_endpoints_are_main_admin_only(): void
    {
        $uris = ['/api/admin/monitoring/system', '/api/admin/monitoring/routers', '/api/admin/monitoring/jobs', '/api/admin/monitoring/storage', '/api/admin/monitoring/audit', '/api/admin/monitoring/audit.csv'];
        foreach ($uris as $uri) { $this->assertSame(401, $this->getJson($uri)->status(), $uri.' without a token'); }
        $this->as($this->resellerToken());
        foreach ($uris as $uri) { $this->assertSame(403, $this->getJson($uri)->status(), $uri.' as a reseller'); }
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->assertSame(200, $this->as($this->adminToken)->getJson('/api/admin/monitoring/system')->status());
    }

    public function test_system_monitoring_reports_application_queue_storage_log_and_counts(): void
    {
        $logPath = storage_path('logs/laravel.log');
        $createdLog = ! is_file($logPath);
        if ($createdLog) {
            if (! is_dir(dirname($logPath))) { mkdir(dirname($logPath), 0775, true); }
            file_put_contents($logPath, "[2026-12-02 23:59:59] testing.ERROR: Hostinger SQLSTATE blip {\"exception\":\"…\"}\n#0 stack\n[2026-12-02 10:00:00] testing.INFO: something fine\n");
            touch($logPath, time());
        }
        try {
            DB::table('failed_jobs')->insert(['uuid' => 'f-1', 'connection' => 'sync', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\DeliverUnifiedOtpJob']), 'exception' => "RuntimeException: Timeout\n#0 frame", 'failed_at' => now()]);
            DB::table('audit_events')->insert(['reseller_id' => $this->reseller, 'actor_id' => $this->adminId, 'event' => 'reseller.created', 'subject_type' => 'reseller', 'subject_id' => (string) $this->reseller, 'metadata' => '{}', 'ip_address' => '127.0.0.1', 'created_at' => now()]);

            $r = $this->as($this->adminToken)->getJson('/api/admin/monitoring/system');
            $r->assertOk();
            $this->assertSame(config('app.name'), $r->json('application.name'));
            $this->assertSame('testing', $r->json('application.environment'));
            $this->assertSame(PHP_VERSION, $r->json('application.php'));
            $this->assertSame(1, $r->json('queue.failed'));
            $this->assertSame('DeliverUnifiedOtpJob', $r->json('queue.failed_recent.0.name'));
            $this->assertStringContainsString('Timeout', $r->json('queue.failed_recent.0.exception'));
            $this->assertSame(1, $r->json('counts.resellers'));
            $this->assertIsArray($r->json('retention.policy_days'));
            $this->assertArrayHasKey('last_audit_event', $r->json('activity'));
            $this->assertNotEmpty($r->json('storage.directories'));
            $this->assertIsInt($r->json('storage.log.size_bytes'));
            $this->assertIsArray($r->json('integrations.gateways'));
            $this->assertNotEmpty($r->json('integrations.gateways'), 'every platform gateway is listed with its configured/enabled state');
        } finally {
            if ($createdLog && is_file($logPath)) { @unlink($logPath); }
        }
    }

    public function test_router_health_lists_every_router_with_telemetry_sessions_and_stale_heartbeats(): void
    {
        $now = now();
        DB::table('isp_routers')->insert([
            ['reseller_id' => $this->reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'enabled' => true, 'health' => 'online', 'telemetry' => json_encode(['cpu_percent' => 42.5, 'memory_percent' => 61, 'uptime_seconds' => 90000]), 'heartbeat_at' => $now->copy()->subSeconds(60), 'created_at' => $now, 'updated_at' => $now],
            ['reseller_id' => $this->reseller, 'name' => 'Shop router', 'vendor' => 'mikrotik', 'host' => '10.0.0.2', 'api_port' => 8728, 'enabled' => true, 'health' => 'online', 'telemetry' => null, 'heartbeat_at' => $now->copy()->subSeconds(7200), 'created_at' => $now, 'updated_at' => $now],
            ['reseller_id' => $this->reseller, 'name' => 'Old tower', 'vendor' => 'tp_link', 'host' => '10.0.0.3', 'api_port' => 8728, 'enabled' => false, 'health' => 'offline', 'telemetry' => null, 'heartbeat_at' => $now->copy()->subSeconds(30), 'created_at' => $now, 'updated_at' => $now],
            ['reseller_id' => $this->reseller, 'name' => 'No agent', 'vendor' => 'mikrotik', 'host' => '10.0.0.4', 'api_port' => 8728, 'enabled' => true, 'health' => 'unknown', 'telemetry' => null, 'heartbeat_at' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $routerId = (int) DB::table('isp_routers')->where('name', 'Estate AP')->value('id');
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Ann', 'phone' => '+254700123456', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('client_sessions')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'isp_router_id' => $routerId, 'status' => 'active', 'session_token_hash' => str_repeat('a', 64), 'paid_until' => $now->copy()->addHour(), 'bytes_in' => 1000, 'bytes_out' => 500, 'created_at' => $now, 'updated_at' => $now]);

        $r = $this->as($this->adminToken)->getJson('/api/admin/monitoring/routers');
        $r->assertOk();
        $summary = $r->json('summary');
        $this->assertSame(4, $summary['total']);
        $this->assertSame(1, $summary['online']);
        $this->assertSame(1, $summary['stale']);
        $this->assertSame(1, $summary['disabled']);
        $this->assertSame(1, $summary['unknown']);
        $this->assertSame(1, $summary['reporting']);
        $this->assertSame(1, $summary['active_sessions']);
        $rows = collect($r->json('routers'))->keyBy('name');
        $this->assertSame('online', $rows['Estate AP']['health']);
        $this->assertSame(42.5, $rows['Estate AP']['telemetry']['cpu_percent']);
        $this->assertSame(90000, $rows['Estate AP']['telemetry']['uptime_seconds']);
        $this->assertSame(1, $rows['Estate AP']['active_sessions']);
        $this->assertSame(1500, $rows['Estate AP']['traffic_bytes_24h']);
        $this->assertSame('Kahawa WiFi', $rows['Estate AP']['reseller_name']);
        $this->assertSame('stale', $rows['Shop router']['health']);
        $this->assertTrue($rows['Shop router']['stale']);
        $this->assertNull($rows['Shop router']['telemetry']['cpu_percent']);
        $this->assertSame('disabled', $rows['Old tower']['health']);
        $this->assertSame('unknown', $rows['No agent']['health']);
        $this->assertNull($rows['No agent']['heartbeat_age_seconds']);
    }

    public function test_activity_log_filters_searches_paginates_and_exports_csv(): void
    {
        $now = now();
        foreach ([['router.snapshot_captured', 'isp_router', '7'], ['reseller.settings_updated', 'reseller', '2'], ['payment.marked_paid', 'platform_invoice', '9']] as $i => [$event, $type, $id]) {
            DB::table('audit_events')->insert(['reseller_id' => $this->reseller, 'actor_id' => $this->adminId, 'event' => $event, 'subject_type' => $type, 'subject_id' => $id, 'metadata' => json_encode(['i' => $i]), 'ip_address' => '197.232.0.'.$i, 'created_at' => $now->copy()->subMinutes($i)]);
        }
        $all = $this->as($this->adminToken)->getJson('/api/admin/monitoring/audit?per_page=2');
        $all->assertOk();
        $this->assertSame(2, count($all->json('data')));
        $this->assertSame(3, $all->json('total'));
        $this->assertSame('payment.marked_paid', $all->json('data.0.event'), 'newest first');

        $filtered = $this->as($this->adminToken)->getJson('/api/admin/monitoring/audit?event=router.snapshot_captured');
        $this->assertSame(1, $filtered->json('total'));
        $this->assertSame('isp_router', $filtered->json('data.0.subject_type'));
        $this->assertSame('Kahawa WiFi', $filtered->json('data.0.reseller_name'));

        $search = $this->as($this->adminToken)->getJson('/api/admin/monitoring/audit?search=197.232.0.2');
        $this->assertSame(1, $search->json('total'));
        $this->assertSame('payment.marked_paid', $search->json('data.0.event'));

        $bad = $this->as($this->adminToken)->getJson('/api/admin/monitoring/audit?from=2026-12-05&to=2026-12-01');
        $this->assertSame(422, $bad->status());

        $csv = $this->as($this->adminToken)->get('/api/admin/monitoring/audit.csv?event=payment.marked_paid');
        $csv->assertOk();
        $this->assertStringContainsString('attachment; filename=', (string) $csv->headers->get('Content-Disposition'));
        $body = $csv->streamedContent();
        $this->assertStringContainsString('id,created_at,reseller,actor,event,subject_type,subject_id,ip_address', $body);
        $this->assertStringContainsString('payment.marked_paid,platform_invoice,9,197.232.0.2', $body);
    }

    public function test_jobs_and_storage_pages_describe_queue_failures_snapshots_and_retention(): void
    {
        $now = now();
        DB::table('failed_jobs')->insert(['uuid' => 'f-2', 'connection' => 'sync', 'queue' => 'webhooks', 'payload' => json_encode(['displayName' => 'App\\Jobs\\ProcessSnapCashWebhookJob']), 'exception' => "Exception: bad signature\n#0 x", 'failed_at' => $now]);
        $jobs = $this->as($this->adminToken)->getJson('/api/admin/monitoring/jobs');
        $jobs->assertOk();
        $this->assertSame(config('queue.default'), $jobs->json('driver'));
        $this->assertSame(1, $jobs->json('failed'));
        $this->assertSame(1, $jobs->json('failed_last_24h'));
        $this->assertSame('ProcessSnapCashWebhookJob', $jobs->json('failed_recent.0.name'));
        $this->assertArrayHasKey('last_payment', $jobs->json('activity'));

        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('router_config_snapshots')->insert(['reseller_id' => $this->reseller, 'isp_router_id' => $router, 'trigger' => 'schedule', 'content_hash' => str_repeat('b', 64), 'size_bytes' => 2048, 'lines' => 40, 'summary' => '{}', 'changed' => true, 'content' => '/export', 'created_by' => null, 'created_at' => $now, 'updated_at' => $now]);
        $storage = $this->as($this->adminToken)->getJson('/api/admin/monitoring/storage');
        $storage->assertOk();
        $this->assertSame(1, $storage->json('router_snapshots.count'));
        $this->assertSame(2048, $storage->json('router_snapshots.bytes'));
        $this->assertSame(1, $storage->json('router_snapshots.routers_with_snapshot'));
        $this->assertNotEmpty($storage->json('directories'));
        $this->assertArrayHasKey('audit_events', $storage->json('retention.policy_days'));
        $this->assertNotEmpty($storage->json('notes'));
    }

    public function test_admin_console_renders_the_drawer_with_every_monitoring_page(): void
    {
        $html = $this->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('data-console-section="overview"', $html);
        $this->assertStringContainsString('id="adminDrawer"', $html);
        $this->assertStringContainsString('id="drawerToggle"', $html);
        foreach (['monitoring', 'routers', 'audit', 'jobs', 'webhooks', 'storage'] as $section) {
            $this->assertStringContainsString('data-section="'.$section.'"', $html, $section.' is in the drawer');
            $this->assertStringContainsString('data-panel-section="'.$section.'"', $html, $section.' has its own panel');
            $this->assertStringContainsString('body[data-console-section="'.$section.'"]', $html, $section.' has a hide rule');
        }
        foreach (['overview', 'resellers', 'plans', 'payments', 'messaging', 'operations', 'settings'] as $section) {
            $this->assertStringContainsString('data-section="'.$section.'"', $html, $section.' stays in the drawer');
        }
        $this->assertStringContainsString('RemitOva', $html);
        $this->assertSame(1, substr_count($html, 'id="webhookList"'), 'the webhook inbox moved to its own page');
        $this->assertStringContainsString('data-panel-section="jobs"><h2>Queue health</h2>', $html);
    }
}
