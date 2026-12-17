<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\AgentPayoutSetting;
use App\Models\AgentWallet;
use App\Models\AgentWalletTransaction;
use App\Models\PaymentGateway;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AgentPayoutDispatcherService;
use App\Services\AgentWalletService;
use App\Services\Payments\SnapCashPayGateway;
use Database\Seeders\PaymentGatewaysSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use ReflectionProperty;
use Tests\TestCase;

class Pr43SnapCashPayAutoPayoutHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        AgentPayoutDispatcherService::resetSchemaCache();
        parent::tearDown();
    }

    private function configureSnapCashPay(string $apiKey = 'sk_live_pr43_key', string $baseUrl = '', string $webhookSecret = 'whsec_pr43'): PaymentGateway
    {
        $this->seed(PaymentGatewaysSeeder::class);
        $gw = PaymentGateway::query()->where('slug', 'snapcashpay')->firstOrFail();
        $gw->forceFill([
            'is_active' => true,
            'environment' => str_starts_with($apiKey, 'sk_live_') ? 'production' : 'sandbox',
            'supported_currencies' => ['KES', 'UGX'],
        ]);
        $gw->setEncryptedCredentials([
            'api_key' => $apiKey,
            'api_secret' => $webhookSecret,
            'merchant_id' => '',
            'base_url' => $baseUrl,
        ]);
        $gw->save();

        return $gw;
    }

    private function enableAutoPayout(): AgentPayoutSetting
    {
        $settings = AgentPayoutSetting::forCurrentTenant(true);
        $settings->update([
            'minimum_withdrawal_amount' => 100,
            'withholding_tax_percent' => 5.0,
            'withdrawal_fee_amount' => 0,
            'withdrawal_fee_percentage' => 0,
            'vat_percent' => 0,
            'require_kyc_for_withdrawal' => false,
            'require_2fa_for_withdrawal' => false,
            'auto_payout_enabled' => true,
            'auto_payout_threshold' => null,
        ]);

        return $settings->fresh();
    }

    private function makeAgent(string $suffix, float $balance = 5000.0, ?int $tenantId = null): array
    {
        $user = User::query()->create([
            'name' => 'Agent '.$suffix,
            'email' => 'pr43-'.strtolower($suffix).'-'.Str::random(5).'@example.test',
            'phone' => '+25471234'.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'county' => 'Nairobi',
            'role' => 'sales_agent',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $attrs = [
            'user_id' => $user->id,
            'agent_code' => 'SA-P43-'.strtoupper($suffix),
            'referral_code' => 'RP43'.strtoupper($suffix),
            'mpesa_number' => '0712345100',
            'status' => 'active',
            'kyc_status' => 'approved',
            'verification_gate_status' => 'verified',
        ];
        if ($tenantId !== null) {
            $attrs['tenant_id'] = $tenantId;
        }

        $profile = SalesAgentProfile::withoutGlobalScopes()->create($attrs);

        if ($balance > 0) {
            app(AgentWalletService::class)->credit($profile, $balance, 'commission', 'PR43 commission seed');
        }

        return [$user, $profile];
    }

    public function test_payouts_base_url_strips_collections_suffix_and_appends_api_v1(): void
    {
        $driver = app(SnapCashPayGateway::class);

        $gw1 = $this->configureSnapCashPay('sk_live_abc', 'https://snapcashpay.com/api/v1/collections');
        $this->assertSame('https://snapcashpay.com/api/v1', $driver->payoutsBaseUrl($gw1));

        $gw2 = $this->configureSnapCashPay('sk_live_abc', 'https://snapcashpay.com/api/v1/payouts/');
        $this->assertSame('https://snapcashpay.com/api/v1', $driver->payoutsBaseUrl($gw2));

        $gw3 = $this->configureSnapCashPay('sk_live_abc', 'https://snapcashpay.com');
        $this->assertSame('https://snapcashpay.com/api/v1', $driver->payoutsBaseUrl($gw3));

        $gw4 = $this->configureSnapCashPay('sk_test_abc', 'https://uat.snapcashpay.com/');
        $this->assertSame('https://uat.snapcashpay.com/api/v1', $driver->payoutsBaseUrl($gw4));
    }

    public function test_array_error_objects_and_invalid_utf8_html_never_cause_500_on_withdraw(): void
    {
        $this->configureSnapCashPay('sk_live_pr43_err', 'https://snapcashpay.com/api/v1/collections');
        $this->enableAutoPayout();
        [$user, $agent] = $this->makeAgent('ERR1', 4000.0);

        // 1. Nested object in `error` + Laravel 422 `errors` bag -> previously caused PHP 8.3 "Array to string conversion" 500
        Http::fake([
            'https://snapcashpay.com/api/v1/payouts' => Http::sequence()
                ->push([
                    'error' => ['code' => 'validation_failed', 'message' => 'Validation error'],
                    'errors' => ['recipient_phone' => ['Recipient phone must be valid KE mobile.']],
                    'hint' => 'Use 2547XXXXXXXX format.',
                ], 422)
                // 2. HTTP 502 with invalid UTF-8 bytes & large HTML -> previously caused JsonEncodingException 500
                ->push("<html><body>\xFF\xFE Bad Gateway ".str_repeat('X', 4000).'</body></html>', 502, ['Content-Type' => 'text/html'])
                // 3. HTTP 403 payouts_disabled -> stays queued with clear info flash
                ->push([
                    'error' => 'payouts_disabled',
                    'message' => 'API payouts are not yet enabled for this merchant.',
                ], 403),
        ]);

        // Case 1: 422 object error -> cleanly redirects with flattened message & full auto-refund
        $r1 = $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1000,
            'channel' => 'snapcashpay',
            'destination' => '0712345678',
        ]);
        $r1->assertRedirect(route('sales-agent.wallet'))
            ->assertSessionHas('error');
        $this->assertStringContainsString('Recipient phone must be valid KE mobile.', (string) session('error'));
        $this->assertEquals(4000.0, (float) AgentWallet::withoutGlobalScopes()->where('agent_id', $agent->id)->value('balance'));

        // Case 2: 502 non-UTF8 HTML -> safely queued as pending, NO 500!
        $r2 = $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 500,
            'channel' => 'snapcashpay',
            'destination' => '0712345678',
        ]);
        $r2->assertRedirect(route('sales-agent.wallet'))
            ->assertSessionHas('info');
        $pendingPayout = SalesAgentPayout::withoutGlobalScopes()->where('agent_id', $agent->id)->latest('id')->firstOrFail();
        $this->assertSame('pending', $pendingPayout->status);
        $this->assertEquals(3500.0, (float) AgentWallet::withoutGlobalScopes()->where('agent_id', $agent->id)->value('balance'));

        // Case 3: 403 payouts_disabled -> safely queued with info flash, NO 500!
        $r3 = $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 500,
            'channel' => 'snapcashpay',
            'destination' => '0712345678',
        ]);
        $r3->assertRedirect(route('sales-agent.wallet'))
            ->assertSessionHas('info');
        $this->assertStringContainsString('not enabled', (string) session('info'));

        // GET /portal/sales-agent/wallet/withdraw gracefully redirects back to wallet (no 405 on refresh)
        $this->actingAs($user)
            ->get('/portal/sales-agent/wallet/withdraw')
            ->assertRedirect(route('sales-agent.wallet'));
    }

    public function test_cross_tenant_agent_withdrawal_never_hits_null_fresh_500_and_auto_refunds(): void
    {
        $this->configureSnapCashPay('sk_test_pr43_xt');
        $this->enableAutoPayout();

        $otherTenant = Tenant::query()->create([
            'uuid' => (string) Str::uuid(),
            'slug' => 'uganda-pr43-test',
            'name' => 'Voitures Uganda PR43',
            'country_code' => 'UG',
            'country_name' => 'Uganda',
            'primary_domain' => 'ug-pr43.example.test',
            'default_currency' => 'KES',
            'default_locale' => 'en',
            'timezone' => 'Africa/Kampala',
            'is_primary' => false,
            'status' => 'active',
        ]);

        // Agent & wallet belong to secondary tenant while request lands on primary tenant scope
        [$user, $agent] = $this->makeAgent('XT1', 3000.0, $otherTenant->id);

        Http::fake([
            'https://uat.snapcashpay.com/api/v1/payouts' => Http::sequence()
                ->push([
                    'object' => 'payout',
                    'reference' => 'SNP-XT-OK',
                    'status' => 'processing',
                    'amount' => '950.00',
                    'currency' => 'KES',
                    'fee' => '30.00',
                ], 202)
                ->push([
                    'error' => 'insufficient_balance',
                    'message' => 'Not enough in your KES wallet.',
                ], 422),
        ]);

        // 1. Successful dispatch: $payout reload MUST NOT return null under TenantScope
        $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1000,
            'channel' => 'snapcashpay',
            'destination' => '0712345100',
        ])->assertRedirect(route('sales-agent.wallet'))
            ->assertSessionHas('success');

        $this->assertEquals(2000.0, (float) AgentWallet::withoutGlobalScopes()->where('agent_id', $agent->id)->value('balance'));

        // 2. Declined dispatch: auto-refund MUST find cross-tenant agent and credit back full 1000
        $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1000,
            'channel' => 'snapcashpay',
            'destination' => '0712345101',
        ])->assertRedirect(route('sales-agent.wallet'))
            ->assertSessionHas('error');

        $this->assertEquals(2000.0, (float) AgentWallet::withoutGlobalScopes()->where('agent_id', $agent->id)->value('balance'));
    }

    public function test_legacy_schema_column_filter_prevents_500_and_blocks_double_refund(): void
    {
        $this->configureSnapCashPay('sk_test_pr43_leg');
        $this->enableAutoPayout();
        [$user, $agent] = $this->makeAgent('LEG1', 2500.0);

        // Simulate unmigrated sales_agent_payouts table (without the 10 PR #41 columns)
        $prop = new ReflectionProperty(AgentPayoutDispatcherService::class, 'payoutColumns');
        $prop->setAccessible(true);
        $prop->setValue(null, array_fill_keys([
            'id', 'tenant_id', 'agent_id', 'batch_id', 'gross_amount', 'wht_amount',
            'fee_amount', 'amount', 'method', 'gateway', 'destination', 'reference',
            'status', 'failure_reason', 'admin_id', 'notes', 'paid_at', 'created_at', 'updated_at',
        ], true));

        Http::fake([
            'https://uat.snapcashpay.com/api/v1/payouts' => Http::response([
                'error' => 'payout_refused',
                'message' => 'Daily limit reached.',
            ], 422),
        ]);

        $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1000,
            'channel' => 'snapcashpay',
            'destination' => '0712345101',
        ])->assertRedirect(route('sales-agent.wallet'))
            ->assertSessionHas('error');

        $payout = SalesAgentPayout::withoutGlobalScopes()->where('agent_id', $agent->id)->latest('id')->firstOrFail();
        $this->assertSame('failed', $payout->status);
        // Columns omitted when simulated missing
        $this->assertNull($payout->idempotency_key);
        $this->assertEquals(2500.0, (float) AgentWallet::withoutGlobalScopes()->where('agent_id', $agent->id)->value('balance'));

        // Calling refundWalletOnce a second time MUST NOT double-refund even when wallet_refunded_at is null!
        $second = app(AgentPayoutDispatcherService::class)->refundWalletOnce($payout, 'Duplicate callback');
        $this->assertFalse($second);
        $this->assertEquals(1, AgentWalletTransaction::withoutGlobalScopes()
            ->where('reference_type', 'payout_refund')
            ->where('reference_id', $payout->reference)
            ->count());
        $this->assertEquals(2500.0, (float) AgentWallet::withoutGlobalScopes()->where('agent_id', $agent->id)->value('balance'));
    }

    public function test_event_only_snapcashpay_payout_webhook_maps_succeeded_status(): void
    {
        $secret = 'whsec_evt_only_pr43';
        $this->configureSnapCashPay('sk_test_evt_only', '', $secret);
        $this->enableAutoPayout();
        [$user, $agent] = $this->makeAgent('EVT1', 2000.0);

        $payout = SalesAgentPayout::withoutGlobalScopes()->create([
            'tenant_id' => $agent->tenant_id ?: 1,
            'agent_id' => $agent->id,
            'reference' => 'WDR-EVTONLY1',
            'gateway' => 'snapcashpay',
            'method' => 'mobile_money',
            'destination' => '0712345100',
            'gross_amount' => 1000,
            'wht_amount' => 50,
            'fee_amount' => 0,
            'amount' => 950,
            'status' => 'processing',
        ]);

        // Webhook payload where only `event: "payout.succeeded"` indicates status (no nested `data.status`)
        $raw = json_encode([
            'event' => 'payout.succeeded',
            'data' => [
                'object' => 'payout',
                'reference' => 'SNP-EVT99',
                'client_reference' => 'WDR-EVTONLY1',
                'network_receipt' => 'UK8EVT9999',
            ],
        ]);
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts.'.'.$raw, $secret);

        $this->call(
            'POST',
            '/api/v1/payments/snapcashpay/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SNAP_SIGNATURE_V2' => "t={$ts},v1={$sig}",
            ],
            $raw
        )->assertOk();

        $fresh = SalesAgentPayout::withoutGlobalScopes()->findOrFail($payout->id);
        $this->assertSame('success', $fresh->status);
        $this->assertSame('UK8EVT9999', $fresh->network_receipt);
    }
}
