<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ReportBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private string $ownerToken = '';
    /** @var array<string,int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $other = DB::table('resellers')->insertGetId(['name' => 'Other ISP', 'slug' => 'other-isp', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $daily = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 11600, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $hourly = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Hourly 5M', 'speed_mbps' => 5, 'price_minor' => 2000, 'currency' => 'KES', 'validity_minutes' => 60, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $point = DB::table('sales_points')->insertGetId(['reseller_id' => $reseller, 'name' => 'Kahawa Mall', 'slug' => 'kahawa-mall', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $r1 = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'sales_point_id' => $point, 'name' => 'Mall-R1', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
        $r2 = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Street-R2', 'vendor' => 'mikrotik', 'host' => '10.0.0.2', 'enabled' => true, 'health' => 'online', 'created_at' => $now, 'updated_at' => $now]);
        $ann = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254712345670', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $ben = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ben', 'phone' => '254712345671', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->ids = ['reseller' => $reseller, 'daily' => $daily, 'hourly' => $hourly, 'r1' => $r1, 'r2' => $r2, 'ann' => $ann, 'ben' => $ben];

        $pay = static function (int $tenant, int $client, int $package, string $provider, string $status, string $when, ?int $router = null) use ($reseller, $now, $hourly): int {
            $at = $now->copy()->modify($when);
            $id = DB::table('billing_payments')->insertGetId(['reseller_id' => $tenant, 'isp_client_id' => $client, 'provider' => $provider, 'reference' => 'REF-'.bin2hex(random_bytes(5)), 'amount_minor' => $package === $hourly ? 2000 : 11600, 'currency' => 'KES', 'status' => $status, 'internet_package_id' => $package, 'created_at' => $at, 'updated_at' => $at]);
            if ($router) { DB::table('client_sessions')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $client, 'isp_router_id' => $router, 'billing_payment_id' => $id, 'session_token_hash' => hash('sha256', 'ref-'.$id), 'status' => 'active', 'paid_until' => $at->copy()->addDay(), 'created_at' => $at, 'updated_at' => $at]); }
            return $id;
        };
        $pay($reseller, $ann, $daily, 'mpesa_stk', 'succeeded', 'today 09:10', $r1);
        $pay($reseller, $ben, $daily, 'mpesa_stk', 'succeeded', 'today 09:40', $r1);
        $pay($reseller, $ann, $hourly, 'voucher', 'succeeded', 'today 21:05', $r2);
        $pay($reseller, $ben, $hourly, 'mpesa_paybill', 'pending', 'today 09:20');           // not collected
        $pay($reseller, $ann, $daily, 'mpesa_stk', 'succeeded', 'yesterday 10:00', $r1);
        $pay($other, $ann, $daily, 'mpesa_stk', 'succeeded', 'today 09:15', $r1);              // another tenant's books
    }

    private function as(): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->ownerToken, 'Accept' => 'application/json']);
    }

    private function rows(string $groupBy): array
    {
        $r = $this->as()->getJson('/api/reseller/reports/revenue/breakdown?group_by='.$groupBy);
        $this->assertSame(200, $r->status(), $r->content());
        return $r->json('rows');
    }

    public function test_revenue_breaks_down_by_router_sales_point_package_provider_and_time(): void
    {
        $this->assertSame([['label' => 'Mall-R1', 'payment_count' => 3, 'collected_minor' => 34800], ['label' => 'Street-R2', 'payment_count' => 1, 'collected_minor' => 2000]], $this->rows('router'));
        $this->assertSame([['label' => 'Kahawa Mall', 'payment_count' => 3, 'collected_minor' => 34800], ['label' => 'Unassigned', 'payment_count' => 1, 'collected_minor' => 2000]], $this->rows('sales_point'));
        $this->assertSame([['label' => 'Daily 10M', 'payment_count' => 3, 'collected_minor' => 34800], ['label' => 'Hourly 5M', 'payment_count' => 1, 'collected_minor' => 2000]], $this->rows('package'));
        $this->assertSame([['label' => 'mpesa_stk', 'payment_count' => 3, 'collected_minor' => 34800], ['label' => 'voucher', 'payment_count' => 1, 'collected_minor' => 2000]], $this->rows('provider'));
        $this->assertSame([['label' => '09:00', 'payment_count' => 2, 'collected_minor' => 23200], ['label' => '10:00', 'payment_count' => 1, 'collected_minor' => 11600], ['label' => '21:00', 'payment_count' => 1, 'collected_minor' => 2000]], $this->rows('hour'));
        $this->assertSame(4, array_sum(array_column($this->rows('weekday'), 'payment_count')));

        $r = $this->as()->getJson('/api/reseller/reports/revenue/breakdown?group_by=router');
        $this->assertSame(36800, $r->json('totals.collected_minor'));
        $this->assertSame(4, $r->json('totals.payment_count'));
        $this->assertArrayHasKey('sales_point', $r->json('dimensions'));

        // Date windows filter everything consistently
        $from = now()->toDateString();
        $r = $this->as()->getJson('/api/reseller/reports/revenue/breakdown?group_by=router&from='.$from.'&to='.$from);
        $this->assertSame(25200, $r->json('totals.collected_minor'), 'yesterday\'s payment excluded');
    }

    public function test_payment_history_is_tenant_scoped_and_shows_only_linked_webhook_summary(): void
    {
        $payment = DB::table('billing_payments')->where('reseller_id', $this->ids['reseller'])->where('status', 'pending')->first();
        $eventAt = now()->subMinute();
        DB::table('webhook_inbox')->insert([
            'provider' => $payment->provider,
            'event_key' => 'history-event-1',
            'scope' => 'kahawa-wifi',
            'billing_payment_id' => $payment->id,
            'raw_body' => '{"reference":"'.$payment->reference.'","secret":"never expose this"}',
            'headers' => json_encode(['x-secret' => 'never expose this']),
            'signature_valid' => true,
            'processing_status' => 'processed',
            'processed_at' => $eventAt,
            'created_at' => $eventAt,
            'updated_at' => $eventAt,
        ]);

        $r = $this->as()->getJson('/api/reseller/reports/payments?per_page=100');
        $this->assertSame(200, $r->status(), $r->content());
        $rows = $r->json('data');
        $this->assertCount(5, $rows, 'The other reseller\'s payment is excluded.');
        $linked = collect($rows)->firstWhere('reference', $payment->reference);
        $this->assertSame(1, (int) $linked['webhook_count']);
        $this->assertSame('processed', $linked['latest_webhook_status']);
        $this->assertSame($payment->provider, $linked['provider']);
        $this->assertArrayNotHasKey('raw_body', $linked);
        $this->assertArrayNotHasKey('headers', $linked);
        $this->assertStringNotContainsString('never expose this', $r->content());

        $filtered = $this->as()->getJson('/api/reseller/reports/payments?provider=mpesa_paybill&status=pending&search=254712345671');
        $this->assertSame(1, $filtered->json('total'));
        $this->assertSame($payment->reference, $filtered->json('data.0.reference'));

        $csv = $this->as()->get('/api/reseller/reports/payments.csv?status=pending');
        $csv->assertOk();
        $this->assertStringContainsString('latest_webhook_status', $csv->streamedContent());
        $this->assertStringNotContainsString('never expose this', $csv->streamedContent());
    }

    public function test_breakdown_validation_and_csv_export(): void
    {
        $this->as()->getJson('/api/reseller/reports/revenue/breakdown')->assertStatus(422);
        $this->as()->getJson('/api/reseller/reports/revenue/breakdown?group_by=client')->assertStatus(422);
        $this->as()->getJson('/api/reseller/reports/revenue/breakdown?group_by=router&from=2020-01-01&to=2021-06-01')->assertStatus(422);

        $r = $this->as()->get('/api/reseller/reports/revenue/breakdown.csv?group_by=router');
        $r->assertStatus(200);
        $this->assertStringStartsWith('text/csv', (string)$r->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=revenue-breakdown-router.csv', (string)$r->headers->get('Content-Disposition'));
        $lines = array_filter(explode("\n", trim($r->streamedContent())));
        $this->assertCount(3, $lines);
        $this->assertSame('period_from,period_to,group_by,label,payment_count,collected_minor', $lines[0]);
        $this->assertStringStartsWith(now()->subDays(29)->toDateString().','.now()->toDateString().',router,Mall-R1,3,34800', $lines[1]);
    }

    public function test_top_report_lists_best_sellers_peak_hours_top_clients_and_routers(): void
    {
        $r = $this->as()->getJson('/api/reseller/reports/top');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('Daily 10M', $r->json('best_selling_packages.0.package'));
        $this->assertSame(3, (int)$r->json('best_selling_packages.0.sold'));
        $this->assertSame(34800, (int)$r->json('best_selling_packages.0.collected_minor'));
        $this->assertSame(9, (int)$r->json('peak_hour.hour'));
        $this->assertSame(2, (int)$r->json('peak_hour.payment_count'));
        $this->assertCount(3, $r->json('hours'));
        $this->assertSame('Ann', $r->json('top_clients.0.client'));
        $this->assertSame(3, (int)$r->json('top_clients.0.payment_count'));
        $this->assertSame(25200, (int)$r->json('top_clients.0.collected_minor'));
        $this->assertSame('Mall-R1', $r->json('routers.0.router'));
        $this->assertSame(34800, (int)$r->json('routers.0.collected_minor'));
    }
}
