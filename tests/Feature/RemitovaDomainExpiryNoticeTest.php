<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Remitova\DomainExpiryNoticeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaDomainExpiryNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_expiry_stages_are_persisted_once_and_do_not_change_domain_or_renewal_state(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $user = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Domain Expiry Client',
            'email' => 'domain-expiry@example.test', 'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $insert = function (string $domain, string $status, string $expiresAt) use ($user, $tenantId): int {
            return DB::table('remitova_domains')->insertGetId([
                'tenant_id' => $tenantId, 'user_id' => $user->id, 'domain' => $domain,
                'status' => $status, 'expires_at' => $expiresAt, 'auto_renew' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $dueThirty = $insert('thirty-day.example', 'active', '2027-01-10');
        $dueSeven = $insert('seven-day.example', 'active', '2026-12-20');
        $dueOne = $insert('one-day.example', 'active', '2026-12-17');
        $expired = $insert('expired.example', 'active', '2026-12-15');
        $farAway = $insert('far.example', 'active', '2027-02-01');
        $pending = $insert('pending.example', 'pending', '2026-12-16');

        $service = app(DomainExpiryNoticeService::class);
        $this->assertSame(4, $service->sendDueNotices());
        $this->assertSame(0, $service->sendDueNotices(), 'Daily scheduler retry must not duplicate a domain stage.');
        $this->assertDatabaseHas('remitova_domain_expiry_notices', ['domain_id' => $dueThirty, 'stage' => 'expires_30_days', 'delivery_status' => 'sent']);
        $this->assertDatabaseHas('remitova_domain_expiry_notices', ['domain_id' => $dueSeven, 'stage' => 'expires_7_days']);
        $this->assertDatabaseHas('remitova_domain_expiry_notices', ['domain_id' => $dueOne, 'stage' => 'expires_1_day']);
        $this->assertDatabaseHas('remitova_domain_expiry_notices', ['domain_id' => $expired, 'stage' => 'expired']);
        $this->assertDatabaseMissing('remitova_domain_expiry_notices', ['domain_id' => $farAway]);
        $this->assertDatabaseMissing('remitova_domain_expiry_notices', ['domain_id' => $pending]);
        $this->assertDatabaseHas('remitova_domains', ['id' => $dueThirty, 'status' => 'active', 'auto_renew' => true]);
        $this->assertSame(4, DB::table('user_notifications')->where('user_id', $user->id)->where('category', 'domains')->count());
    }

    public function test_user_notification_preferences_are_respected_and_suppression_is_recorded(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $user = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Quiet Domain Client',
            'email' => 'quiet-domain@example.test', 'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        DB::table('notification_preferences')->insert([
            'user_id' => $user->id, 'channel_in_app' => false, 'channel_email' => true,
            'channel_sms' => false, 'channel_whatsapp' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $domainId = DB::table('remitova_domains')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $user->id, 'domain' => 'quiet-expiry.example',
            'status' => 'active', 'expires_at' => '2026-12-17', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(1, app(DomainExpiryNoticeService::class)->sendDueNotices());
        $this->assertDatabaseHas('remitova_domain_expiry_notices', [
            'domain_id' => $domainId, 'stage' => 'expires_1_day', 'delivery_status' => 'suppressed', 'sent_at' => null,
        ]);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $user->id, 'category' => 'domains']);
    }
}
