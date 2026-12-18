<?php
namespace Tests\Feature;

use App\Services\Payments\StatementReconciliationService;
use App\Services\Routeros\RouterGatewayFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FakeRouterGateway;
use Tests\Support\FakeRouterGatewayFactory;
use Tests\TestCase;

final class StatementReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private FakeRouterGateway $router;
    /** @var array<string,int> */
    private array $ids = [];
    private string $ownerToken = '';
    private string $agentToken = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->router = new FakeRouterGateway();
        $this->app->instance(RouterGatewayFactory::class, new FakeRouterGatewayFactory($this->router));
        $this->ids = $this->seedNetwork();
    }

    /** @return array<string,int> */
    private function seedNetwork(): array
    {
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode([]), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;

        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Hourly 5M', 'speed_mbps' => 5, 'price_minor' => 10000, 'currency' => 'KES', 'validity_minutes' => 60, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254712345678', 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now]);
        $router = DB::table('isp_routers')->insertGetId(['reseller_id' => $reseller, 'name' => 'Estate AP', 'vendor' => 'mikrotik', 'host' => '10.0.0.1', 'api_port' => 8728, 'credentials_encrypted' => Crypt::encryptString(json_encode(['username' => 'admin', 'password' => 'secret'], JSON_THROW_ON_ERROR)), 'enabled' => true, 'health' => 'online', 'heartbeat_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        $payment = static function (string $provider, string $reference, int $amount, string $phone, string $status, array $extra = []) use ($reseller, $client, $package, $now): int {
            return DB::table('billing_payments')->insertGetId($extra + ['reseller_id' => $reseller, 'isp_client_id' => $client, 'internet_package_id' => $package, 'provider' => $provider, 'reference' => $reference, 'amount_minor' => $amount, 'currency' => 'KES', 'status' => $status, 'provider_metadata' => json_encode(['phone' => $phone]), 'created_at' => $now->copy()->subHours(2), 'updated_at' => $now]);
        };
        $session = static function (int $paymentId, string $status) use ($reseller, $client, $now): int {
            return DB::table('client_sessions')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $client, 'billing_payment_id' => $paymentId, 'session_token_hash' => hash('sha256', \Illuminate\Support\Str::random(64)), 'status' => $status, 'created_at' => $now, 'updated_at' => $now]);
        };

        $byReference = $payment('mpesa_paybill', 'PB-REFMATCH01', 20000, '254799999999', 'pending');
        $byPhone = $payment('mpesa_paybill', 'PB-PHONEMATCH', 10000, '254712345678', 'pending');
        $mismatch = $payment('mpesa_paybill', 'PB-MISMATCH', 50000, '254755555555', 'pending');
        $payment('mpesa', 'MP-ALREADYDONE', 10000, '254700000001', 'succeeded', ['provider_reference' => 'DUP1234567']);
        return ['reseller' => $reseller, 'client' => $client, 'package' => $package, 'router' => $router, 'by_reference' => $byReference, 'by_phone' => $byPhone, 'mismatch' => $mismatch, 'session_by_reference' => $session($byReference, 'pending'), 'session_by_phone' => $session($byPhone, 'pending'), 'session_by_mismatch' => $session($mismatch, 'pending')];
    }

    private function statementCsv(): string
    {
        $t = static fn(int $minutesAgo): string => now()->subMinutes($minutesAgo)->format('Y-m-d H:i:s');
        return "Receipt Number,Completion Time,Details,Paid In,Transaction Status\n"
            . sprintf("DUP1234567,%s,\"Customer Paybill Payment from 254700000001\",100.00,Completed\n", $t(90))
            . sprintf("QGH7REF001,%s,\"Customer Paybill Payment from 254799999999 Account Number PB-REFMATCH01\",200.00,Completed\n", $t(80))
            . sprintf("QGH7PHN002,%s,\"Customer Paybill Payment from 254712345678 Account Number 254712345678\",100.00,Completed\n", $t(70))
            . sprintf("QGH7MIS003,%s,\"Customer Paybill Payment from 254755555555 Account Number PB-MISMATCH\",100.00,Completed\n", $t(60))
            . sprintf("QGH7UNK004,%s,\"Customer Paybill Payment from 254711111111\",100.00,Completed\n", $t(50));
    }

    public function test_dry_run_matches_by_reference_and_phone_amount_without_touching_anything(): void
    {
        $result = $this->service()->reconcile($this->ids['reseller'], $this->statementCsv(), 'statement.csv', true, null);
        self::assertTrue($result['dry_run']);
        self::assertSame(5, $result['rows']);
        self::assertSame(2, $result['matched']);
        self::assertSame(1, $result['duplicates']);
        self::assertSame(2, $result['unmatched']);
        self::assertCount(1, $result['amount_mismatches']);
        self::assertSame(['PB-REFMATCH01' => 'reference', 'PB-PHONEMATCH' => 'phone_amount'], array_column($result['matched_payments'], 'matched_by', 'reference'));
        self::assertSame([], DB::table('billing_payments')->where('status', 'succeeded')->where('provider', 'mpesa_paybill')->pluck('id')->all());
        self::assertSame(0, DB::table('payment_statement_imports')->count());
        self::assertSame([], $this->router->calls);
    }

    public function test_import_activates_matched_payments_sessions_and_router_accounts_once(): void
    {
        $result = $this->service()->reconcile($this->ids['reseller'], $this->statementCsv(), 'statement.csv', false, null);
        self::assertFalse($result['dry_run']);
        self::assertSame(2, $result['matched']);
        self::assertSame(['succeeded', 'succeeded', 'pending'], [
            DB::table('billing_payments')->where('id', $this->ids['by_reference'])->value('status'),
            DB::table('billing_payments')->where('id', $this->ids['by_phone'])->value('status'),
            DB::table('billing_payments')->where('id', $this->ids['mismatch'])->value('status'),
        ]);
        self::assertSame('QGH7REF001', DB::table('billing_payments')->where('id', $this->ids['by_reference'])->value('provider_reference'));
        self::assertSame('active', DB::table('client_sessions')->where('id', $this->ids['session_by_phone'])->value('status'));
        self::assertNotNull(DB::table('client_sessions')->where('id', $this->ids['session_by_phone'])->value('paid_until'));
        self::assertSame('active', DB::table('isp_clients')->where('id', $this->ids['client'])->value('status'));
        self::assertSame('pending', DB::table('client_sessions')->where('billing_payment_id', $this->ids['mismatch'])->value('status'), 'the amount mismatch is left for a human');
        self::assertEqualsCanonicalizing(['nb-s'.$this->ids['session_by_phone'], 'nb-s'.$this->ids['session_by_reference']], array_column($this->router->rows('/ip/hotspot/user'), 'name'));
        $outcomes = []; foreach ($result['matched_payments'] as $matched) { $outcomes = [...$outcomes, ...array_values($matched['router'])]; }
        sort($outcomes);
        self::assertSame(['provisioned', 'provisioned'], $outcomes);
        self::assertSame(['PB-REFMATCH01', 'PB-PHONEMATCH'], array_column($result['matched_payments'], 'reference'));
        self::assertSame('254712345678', $result['matched_payments'][1]['line_reference'], 'the statement\'s own account number is kept beside the payment reference');

        $import = DB::table('payment_statement_imports')->first();
        self::assertSame(5, (int)$import->rows_total);
        self::assertSame(2, (int)$import->matched_count);
        self::assertSame(1, (int)$import->duplicate_count);
        self::assertSame(2, (int)$import->unmatched_count);
        self::assertSame(2, DB::table('audit_events')->where('event', 'payment.statement_matched')->count());
        self::assertSame(1, DB::table('audit_events')->where('event', 'payments.statement_imported')->count());

        // Importing the same statement again activates nothing: every line is now a known receipt.
        $again = $this->service()->reconcile($this->ids['reseller'], $this->statementCsv(), 'statement.csv', false, null);
        self::assertSame(0, $again['matched']);
        self::assertSame(3, $again['duplicates']);
        self::assertCount(2, $this->router->rows('/ip/hotspot/user'));
    }

    public function test_api_requires_a_manager_and_accepts_multipart_csv(): void
    {
        $this->withHeader('Accept', 'application/json')->post('/api/reseller/payments/reconcile', ['statement' => UploadedFile::fake()->createWithContent('statement.csv', $this->statementCsv())])->assertStatus(401);
        $this->as($this->agentToken)
            ->post('/api/reseller/payments/reconcile', ['statement' => UploadedFile::fake()->createWithContent('statement.csv', $this->statementCsv())])
            ->assertStatus(403);

        $garbage = $this->as($this->ownerToken)
            ->post('/api/reseller/payments/reconcile', ['statement' => UploadedFile::fake()->createWithContent('statement.csv', "hello,world\n1,2\n"), 'dry_run' => '1']);
        self::assertSame(422, $garbage->status(), $garbage->content());

        $response = $this->as($this->ownerToken)
            ->post('/api/reseller/payments/reconcile', ['statement' => UploadedFile::fake()->createWithContent('statement.csv', $this->statementCsv()), 'dry_run' => '1']);
        self::assertSame(200, $response->status(), $response->content());
        $response->assertJson(['dry_run' => true, 'matched' => 2, 'duplicates' => 1, 'unmatched' => 2]);
        self::assertSame('pending', DB::table('billing_payments')->where('id', $this->ids['by_phone'])->value('status'));

        $applied = $this->as($this->ownerToken)
            ->post('/api/reseller/payments/reconcile', ['statement' => UploadedFile::fake()->createWithContent('statement.csv', $this->statementCsv())]);
        self::assertSame(201, $applied->status(), $applied->content());
        $applied->assertJson(['dry_run' => false, 'matched' => 2]);
        $this->as($this->ownerToken)->getJson('/api/reseller/payments/reconcile/imports')->assertStatus(200)->assertJsonPath('total', 1);
    }

    public function test_reconcile_keeps_awaiting_paybill_payments_for_seven_days_but_expires_stk_payments_after_five_minutes(): void
    {
        $manual = $this->ids['by_phone'];
        DB::table('billing_payments')->where('id', $manual)->update(['created_at' => now()->subMinutes(10)]);
        $stk = DB::table('billing_payments')->insertGetId(['reseller_id' => $this->ids['reseller'], 'isp_client_id' => $this->ids['client'], 'internet_package_id' => $this->ids['package'], 'provider' => 'mpesa', 'reference' => 'MP-STK0001', 'amount_minor' => 10000, 'currency' => 'KES', 'status' => 'pending', 'created_at' => now()->subMinutes(10), 'updated_at' => now()]);

        self::assertSame(0, Artisan::call('platform:reconcile'));
        self::assertSame('pending', DB::table('billing_payments')->where('id', $manual)->value('status'));
        self::assertSame('pending', DB::table('client_sessions')->where('id', $this->ids['session_by_phone'])->value('status'), 'the session waits with its manual payment');
        self::assertSame('expired', DB::table('billing_payments')->where('id', $stk)->value('status'));

        DB::table('billing_payments')->where('id', $manual)->update(['created_at' => now()->subDays(8)]);
        self::assertSame(0, Artisan::call('platform:reconcile'));
        self::assertSame('expired', DB::table('billing_payments')->where('id', $manual)->value('status'));
        self::assertSame('revoked', DB::table('client_sessions')->where('id', $this->ids['session_by_phone'])->value('status'));
    }

    public function test_portal_exposes_paybill_instructions_and_checkout_waits_for_confirmation(): void
    {
        $catalog = DB::table('payment_method_catalog')->insertGetId(['code' => 'mpesa_paybill', 'name' => 'M-Pesa Paybill / Till (manual confirmation)', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->getJson('/api/portal/kahawa-wifi/packages')->assertStatus(200)->assertJson(['manual_payment' => null]);
        $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->ids['package'], 'phone' => '254712345678', 'method' => 'mpesa_paybill', 'idempotency_key' => 'paybill-0001'])
            ->assertStatus(422);

        DB::table('reseller_payment_methods')->insert(['reseller_id' => $this->ids['reseller'], 'payment_method_catalog_id' => $catalog, 'credentials_encrypted' => Crypt::encryptString(json_encode(['paybill' => '123456', 'till' => '778899'], JSON_THROW_ON_ERROR)), 'enabled' => true, 'priority' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $packages = $this->getJson('/api/portal/kahawa-wifi/packages')->assertStatus(200)->assertJsonPath('manual_payment.paybill', '123456')->assertJsonPath('manual_payment.till', '778899')->assertJsonPath('manual_payment.account_mode', 'phone');
        self::assertStringNotContainsString('credentials', $packages->getContent());

        $checkout = $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->ids['package'], 'phone' => '254712345678', 'method' => 'mpesa_paybill', 'idempotency_key' => 'paybill-0002']);
        $checkout->assertStatus(202)->assertJson(['status' => 'awaiting_payment', 'instructions' => ['paybill' => '123456', 'till' => '778899', 'account_number' => '254712345678', 'amount_minor' => 10000, 'currency' => 'KES']]);
        self::assertStringStartsWith('PB-', $checkout->json('reference'));
        $payment = DB::table('billing_payments')->where('reference', $checkout->json('reference'))->first();
        self::assertSame('mpesa_paybill', $payment->provider);
        self::assertSame('pending', $payment->status);
        self::assertSame('pending', DB::table('client_sessions')->where('billing_payment_id', $payment->id)->value('status'));
    }

    public function test_statement_import_activates_a_portal_paybill_payment_end_to_end(): void
    {
        $catalog = DB::table('payment_method_catalog')->insertGetId(['code' => 'mpesa_paybill', 'name' => 'M-Pesa Paybill / Till (manual confirmation)', 'category' => 'mobile_money', 'globally_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reseller_payment_methods')->insert(['reseller_id' => $this->ids['reseller'], 'payment_method_catalog_id' => $catalog, 'credentials_encrypted' => Crypt::encryptString(json_encode(['paybill' => '123456'], JSON_THROW_ON_ERROR)), 'enabled' => true, 'priority' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $checkout = $this->postJson('/api/portal/kahawa-wifi/checkout', ['package_id' => $this->ids['package'], 'phone' => '254712345678', 'method' => 'mpesa_paybill', 'idempotency_key' => 'paybill-0003'])->assertStatus(202);
        $reference = $checkout->json('reference');

        $csv = "Receipt Number,Completion Time,Details,Paid In,Transaction Status\n".sprintf("QGH7NEW01,%s,\"Customer Paybill Payment from 254712345678 Account Number %s\",100.00,Completed\n", now()->subMinutes(5)->format('Y-m-d H:i:s'), $reference);
        $result = $this->service()->reconcile($this->ids['reseller'], $csv, 'statement.csv');
        self::assertSame(1, $result['matched']);
        self::assertSame('reference', $result['matched_payments'][0]['matched_by']);
        self::assertSame('succeeded', DB::table('billing_payments')->where('reference', $reference)->value('status'));
        $this->withHeader('Authorization', 'Bearer '.$checkout->json('session_token'))->getJson('/api/portal/session')->assertStatus(200)->assertJsonPath('session.status', 'active');
        self::assertSame(1, count($this->router->rows('/ip/hotspot/user')));
    }

    /** Sanctum's RequestGuard caches the first token user for the lifetime of the app instance, so forget the guards before switching identities. */
    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function service(): StatementReconciliationService { return $this->app->make(StatementReconciliationService::class); }
}
