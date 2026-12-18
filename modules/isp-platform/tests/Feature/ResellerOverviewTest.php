<?php

namespace Tests\Feature;

use App\Services\Platform\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Reseller overview (13.03): the overview page is analysis + system health only. The endpoint
 * returns revenue/session/client analytics, the six router-monitoring facts (online count,
 * heartbeat age, CPU, memory, uptime, sessions/bandwidth) and service status — and none of the
 * management lists that already have their own pages.
 */
final class ResellerOverviewTest extends TestCase
{
    use RefreshDatabase;

    private string $ownerToken = '';
    private int $reseller = 0;
    private int $point = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.password_breach_check' => false, 'hashing.driver' => 'argon']);
        PlatformSettings::flush();
        $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'subscription_ends_at' => $now->copy()->addDays(20), 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->point = DB::table('sales_points')->insertGetId(['reseller_id' => $reseller, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    public function test_overview_requires_a_reseller_session(): void
    {
        $this->assertSame(401, $this->getJson('/api/reseller/overview')->status());
    }

    public function test_overview_returns_analytics_and_router_health_without_management_lists(): void
    {
        $now = now();
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Daily', 'speed_mbps' => 10, 'price_minor' => 8000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Ann', 'phone' => '+254700123456', 'created_at' => $now, 'updated_at' => $now]);
        $clientOld = DB::table('isp_clients')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Bob', 'phone' => '+254700123457', 'created_at' => $now->copy()->subDays(40), 'updated_at' => $now]);
        $routerOnline = DB::table('isp_routers')->insertGetId(['reseller_id' => $this->reseller, 'sales_point_id' => $this->point, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'enabled' => true, 'health' => 'online', 'telemetry' => json_encode(['cpu_percent' => 30, 'memory_percent' => 50, 'uptime_seconds' => 200000]), 'heartbeat_at' => $now->copy()->subSeconds(30), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('isp_routers')->insert(['reseller_id' => $this->reseller, 'name' => 'Shop router', 'vendor' => 'mikrotik', 'host' => '10.0.0.2', 'api_port' => 8728, 'enabled' => true, 'health' => 'offline', 'telemetry' => json_encode(['cpu_percent' => 92, 'memory_percent' => 88, 'uptime_seconds' => 600]), 'heartbeat_at' => $now->copy()->subSeconds(120), 'created_at' => $now, 'updated_at' => $now]);
        $reseller = $this->reseller;
        $pay = static function (int $amount, string $when, int $clientId, string $status = 'succeeded') use ($package, $now, $reseller) {
            DB::table('billing_payments')->insert(['reseller_id' => $reseller, 'isp_client_id' => $clientId, 'provider' => 'mpesa_stk', 'reference' => 'ref-'.bin2hex(random_bytes(4)), 'internet_package_id' => $package, 'amount_minor' => $amount, 'currency' => 'KES', 'status' => $status, 'created_at' => $when, 'updated_at' => $now]);
        };
        $pay(8000, $now->toDateTimeString(), $client);           // today
        $pay(5000, $now->copy()->subDay()->toDateTimeString(), $client);
        $pay(12000, $now->copy()->subDays(3)->toDateTimeString(), $clientOld);
        $pay(9000, $now->copy()->subDays(10)->toDateTimeString(), $client);
        $pay(7000, $now->copy()->subDays(40)->toDateTimeString(), $clientOld); // previous 30 days
        $pay(3000, $now->copy()->subDays(2)->toDateTimeString(), $client, 'failed');
        DB::table('client_sessions')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $client, 'isp_router_id' => $routerOnline, 'status' => 'active', 'session_token_hash' => str_repeat('a', 64), 'paid_until' => $now->copy()->addHour(), 'bytes_in' => 2000, 'bytes_out' => 1000, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('client_sessions')->insert(['reseller_id' => $this->reseller, 'isp_client_id' => $clientOld, 'isp_router_id' => $routerOnline, 'status' => 'ended', 'session_token_hash' => str_repeat('b', 64), 'paid_until' => $now->copy()->subHour(), 'bytes_in' => 4000, 'bytes_out' => 500, 'created_at' => $now->copy()->subDays(2), 'updated_at' => $now->copy()->subHour()]);
        $catalog = DB::table('payment_method_catalog')->insertGetId(['code' => 'mpesa_stk', 'name' => 'M-Pesa STK push', 'category' => 'mobile_money', 'globally_enabled' => true, 'configuration_schema' => '{}', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_payment_methods')->insert(['reseller_id' => $this->reseller, 'payment_method_catalog_id' => $catalog, 'credentials_encrypted' => Crypt::encryptString('{}'), 'fee_routing' => 'reseller', 'priority' => 1, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);

        $r = $this->as($this->ownerToken)->getJson('/api/reseller/overview');
        $r->assertOk();

        $rev = $r->json('analytics.revenue');
        $this->assertSame(8000, $rev['today_minor']);
        $this->assertSame(5000, $rev['yesterday_minor']);
        $this->assertSame(8000 + 5000 + 12000 + 9000, $rev['last_30_days_minor']);
        $this->assertSame(7000, $rev['previous_30_days_minor']);
        $this->assertSame(386, $rev['trend_percent'], '34000 vs 7000 = +386%');
        $this->assertCount(30, $rev['by_day']);
        $this->assertSame($now->toDateString(), end($rev['by_day'])['date']);
        $this->assertSame(8000, end($rev['by_day'])['minor']);
        $this->assertSame(8500, $rev['average_payment_minor']);

        $paym = $r->json('analytics.payments');
        $this->assertSame(4, $paym['succeeded_30d']);
        $this->assertSame(1, $paym['failed_30d']);
        $this->assertSame(2, $paym['paying_clients_30d']);

        $ses = $r->json('analytics.sessions');
        $this->assertSame(1, $ses['active_now']);
        $this->assertSame(1, $ses['expiring_48h']);
        $this->assertSame(2, $ses['started_7d']);
        $this->assertCount(14, $ses['by_day']);

        $cli = $r->json('analytics.clients');
        $this->assertSame(2, $cli['total']);
        $this->assertSame(1, $cli['new_7d']);
        $this->assertSame(0, $cli['new_previous_7d']);

        $this->assertSame('Daily', $r->json('analytics.top_packages.0.name'));
        $this->assertSame(4, $r->json('analytics.top_packages.0.sales'));
        $this->assertSame([['label' => 'Kahawa Stage', 'sessions_14d' => 2]], $r->json('analytics.by_site'));
        $this->assertSame(1, $r->json('analytics.packages_live'));

        $health = $r->json('health');
        $this->assertSame(2, $health['routers']['summary']['total']);
        $this->assertSame(1, $health['routers']['summary']['online']);
        $this->assertSame(1, $health['routers']['summary']['offline']);
        $this->assertSame(2, $health['routers']['summary']['reporting']);
        $this->assertSame(1, $health['routers']['summary']['active_sessions']);
        $rows = collect($health['routers']['rows'])->keyBy('name');
        $this->assertSame(30, $rows['Estate AP']['telemetry']['cpu_percent']);
        $this->assertSame(200000, $rows['Estate AP']['telemetry']['uptime_seconds']);
        $this->assertSame(7500, $rows['Estate AP']['traffic_bytes_24h']);
        $this->assertSame('Kahawa Stage', $rows['Estate AP']['sales_point']);
        $this->assertSame('offline', $rows['Shop router']['health']);
        $this->assertSame(92, $rows['Shop router']['telemetry']['cpu_percent']);
        $this->assertSame('M-Pesa STK push', $health['payments']['methods'][0]['label']);
        $this->assertSame('active', $health['platform']['status']);
        $this->assertGreaterThanOrEqual(19, $health['platform']['days_left']);
        $this->assertLessThanOrEqual(20, $health['platform']['days_left']);
        $this->assertArrayHasKey('sms_provider', $health['messaging']);

        foreach (['packages', 'vouchers', 'invoices', 'routers_list', 'sms_logs', 'templates'] as $absent) {
            $this->assertArrayNotHasKey($absent, $r->json(), 'the overview does not duplicate the '.$absent.' page');
        }
    }

    public function test_overview_is_tenant_scoped(): void
    {
        $now = now();
        $other = DB::table('resellers')->insertGetId(['name' => 'Other ISP', 'slug' => 'other-isp', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('isp_routers')->insert(['reseller_id' => $other, 'name' => 'Foreign router', 'vendor' => 'mikrotik', 'host' => '10.9.9.9', 'api_port' => 8728, 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/overview');
        $r->assertOk();
        $this->assertSame(0, $r->json('health.routers.summary.total'));
        $this->assertSame(0, $r->json('analytics.clients.total'));
    }
}
