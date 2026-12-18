<?php

namespace Tests\Feature;

use App\Models\PaymentGateway;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\SnapCashPayGateway;
use Database\Seeders\PaymentGatewaysSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr23SnapCashPayCollectionsAndNetworkSelectorTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'dealer', string $phone = '+254712345678'): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::query()->create([
            'name' => ucfirst($role).' '.$suffix,
            'email' => "{$role}-{$suffix}@example.com",
            'phone' => $phone,
            'password' => Hash::make('StrongPass#2026!'),
            'role' => $role,
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'county' => 'Nairobi',
            'listing_limit' => 3,
        ]);
    }

    private function enableSnapCashPay(string $apiKey = 'sk_live_kad_999', string $secret = 'whsec_test_secret_1', string $env = 'production', string $baseUrl = ''): PaymentGateway
    {
        $snap = PaymentGateway::query()->where('slug', 'snapcashpay')->firstOrFail();
        $snap->update([
            'is_active' => true,
            'is_default' => true,
            'environment' => $env,
        ]);
        $snap->setEncryptedCredentials([
            'api_key' => $apiKey,
            'api_secret' => $secret,
            'merchant_id' => '',
            'base_url' => $baseUrl,
        ]);
        $snap->save();

        return $snap->fresh();
    }

    public function test_service_checkout_selects_the_requested_mobile_network_and_archived_provider_packages_are_gone(): void
    {
        $this->seed(PaymentGatewaysSeeder::class);
        $this->enableSnapCashPay('sk_live_real_001', 'whsec_live_1', 'production');
        $client = $this->makeUser('user', '+254712345678');
        $captured = [];

        Http::fake(function (HttpClientRequest $req) use (&$captured) {
            $captured[] = [
                'url' => $req->url(),
                'method' => $req->method(),
                'auth' => $req->header('Authorization')[0] ?? '',
                'idem' => $req->header('Idempotency-Key')[0] ?? '',
                'body' => $req->data(),
            ];
            $ref = count($captured) === 1 ? 'SNP-MPESA-1001' : 'SNP-AIRTEL-2002';

            return Http::response([
                'object' => 'collection',
                'reference' => $ref,
                'client_reference' => $req->data()['client_reference'] ?? '',
                'status' => 'processing',
                'amount' => $req->data()['amount'] ?? 0,
                'currency' => 'KES',
                'network' => $req->data()['network'] ?? 'mpesa_ke',
            ], 202);
        });

        $manager = app(PaymentGatewayManager::class);
        $mpesa = $manager->initiate('snapcashpay', 1290, 'KES', 'service_package', [
            'phone' => '+254712345678', 'snapcashpay_channel' => 'mpesa', 'service_package' => 'business-hosting',
        ], $client->id);
        $airtel = $manager->initiate('snapcashpay', 1290, 'KES', 'service_package', [
            'phone' => '+254733123456', 'snapcashpay_channel' => 'airtel', 'service_package' => 'business-hosting',
        ], $client->id);

        $this->assertTrue($mpesa['result']['success']);
        $this->assertTrue($airtel['result']['success']);
        $this->assertSame('mpesa_ke', $mpesa['transaction']->fresh()->metadata_json['snapcashpay_network']);
        $this->assertSame('airtel_ke', $airtel['transaction']->fresh()->metadata_json['snapcashpay_network']);
        $this->assertCount(2, $captured);
        $this->assertSame('https://snapcashpay.com/api/v1/collections', $captured[0]['url']);
        $this->assertSame('POST', $captured[0]['method']);
        $this->assertSame('Bearer sk_live_real_001', $captured[0]['auth']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{8,64}$/', $captured[0]['idem']);
        $this->assertSame('1290', (string) $captured[0]['body']['amount']);
        $this->assertSame('KES', $captured[0]['body']['currency']);
        $this->assertSame('254712345678', $captured[0]['body']['phone']);
        $this->assertSame($mpesa['transaction']->reference, $captured[0]['body']['client_reference']);
        $this->assertSame('mpesa_ke', $captured[0]['body']['network']);
        $this->assertSame('254733123456', $captured[1]['body']['phone']);
        $this->assertSame('airtel_ke', $captured[1]['body']['network']);

        $this->actingAs($client)->post('/professionals/packages/1/subscribe', [
            'gateway' => 'snapcashpay', 'snapcashpay_channel' => 'mpesa',
        ])->assertStatus(410);
    }

    public function test_snapcashpay_never_reports_false_prompt_sent_on_html_200_empty_json_or_refused_202(): void
    {
        $this->seed([PaymentGatewaysSeeder::class]);
        $snap = $this->enableSnapCashPay('sk_live_strict_01', '', 'production');
        $dealer = $this->makeUser('dealer');
        $manager = app(PaymentGatewayManager::class);

        Http::fake([
            'https://snapcashpay.com/api/v1/collections' => Http::sequence()
                ->push('<!doctype html><html><body>OK Redirect</body></html>', 200, ['Content-Type' => 'text/html'])
                ->push([], 200)
                ->push([
                    'object' => 'collection',
                    'reference' => 'SNP-REFUSED-1',
                    'status' => 'failed',
                    'failure_code' => 'not_registered',
                    'failure_reason' => 'Phone number is not registered for Airtel Money.',
                ], 202)
                ->push([
                    'error' => 'webhook_required',
                    'message' => 'Set a webhook URL in the merchant portal before initiating collections.',
                ], 403),
        ]);

        // 1. HTML 200 OK -> MUST fail (old driver treated this as success!)
        $r1 = $manager->initiate('snapcashpay', 2500, 'KES', 'general', ['phone' => '0712345678', 'snapcashpay_channel' => 'mpesa'], $dealer->id);
        $this->assertFalse($r1['result']['success']);
        $this->assertSame('failed', $r1['transaction']->status);
        $this->assertStringNotContainsString('prompt sent', strtolower($r1['result']['message']));
        $this->assertStringContainsString('non-JSON response', (string) $snap->fresh()->last_error_message);

        // 2. Empty JSON 200 {} -> MUST fail (no reference / redirect URL)
        $r2 = $manager->initiate('snapcashpay', 2500, 'KES', 'general', ['phone' => '0712345678', 'snapcashpay_channel' => 'mpesa'], $dealer->id);
        $this->assertFalse($r2['result']['success']);
        $this->assertSame('failed', $r2['transaction']->status);

        // 3. HTTP 202 Accepted with status: "failed" -> MUST fail & display safe network reason
        $r3 = $manager->initiate('snapcashpay', 2500, 'KES', 'general', ['phone' => '0733123456', 'snapcashpay_channel' => 'airtel'], $dealer->id);
        $this->assertFalse($r3['result']['success']);
        $this->assertSame('failed', $r3['transaction']->status);
        $this->assertStringContainsString('not registered for Airtel Money', $r3['result']['message']);

        // 4. HTTP 403 webhook_required -> customer gets clean text (no merchant portal jargon), admin gets exact guide
        $r4 = $manager->initiate('snapcashpay', 2500, 'KES', 'general', ['phone' => '0712345678', 'snapcashpay_channel' => 'mpesa'], $dealer->id);
        $this->assertFalse($r4['result']['success']);
        $this->assertStringNotContainsString('merchant portal', strtolower($r4['result']['message']));
        $this->assertStringContainsString('webhook_required', (string) $snap->fresh()->last_error_message);
        $this->assertStringContainsString('WooCommerce & API', (string) $snap->fresh()->last_error_message);
    }

    public function test_snapcashpay_verify_uses_gateway_reference_and_supports_client_reference_fallback(): void
    {
        $this->seed([PaymentGatewaysSeeder::class]);
        $this->enableSnapCashPay('sk_test_uat_99', '', 'production'); // key prefix routes to uat.snapcashpay.com
        $dealer = $this->makeUser('dealer');

        $tx = Transaction::query()->create([
            'user_id' => $dealer->id,
            'gateway' => 'snapcashpay',
            'purpose' => 'general',
            'amount' => 5000,
            'currency' => 'KES',
            'reference' => 'KAD-TX-20261205-FALLBK',
            'gateway_reference' => null,
            'status' => 'pending',
        ]);

        Http::fake([
            'https://uat.snapcashpay.com/api/v1/collections/KAD-TX-20261205-FALLBK' => Http::response(['error' => 'not_found'], 404),
            'https://uat.snapcashpay.com/api/v1/collections?client_reference=KAD-TX-20261205-FALLBK&per_page=10' => Http::response([
                'data' => [
                    ['reference' => 'SNP-OLD-FAIL', 'status' => 'failed', 'amount' => 5000, 'currency' => 'KES'],
                    ['reference' => 'SNP-WIN-777', 'status' => 'succeeded', 'amount' => 5000, 'currency' => 'KES', 'network_receipt' => 'TGH9988ABC'],
                ],
            ], 200),
        ]);

        $res = app(PaymentGatewayManager::class)->verifyAndFulfill($tx);
        $this->assertTrue($res['ok']);
        $this->assertSame('success', $tx->fresh()->status);
        $this->assertSame('SNP-WIN-777', $tx->fresh()->gateway_reference);
        $this->assertSame('TGH9988ABC', $tx->fresh()->metadata_json['network_receipt'] ?? null);
    }

    public function test_snapcashpay_webhook_v2_signature_rotation_test_ping_late_approval_and_no_success_downgrade(): void
    {
        $this->seed(PaymentGatewaysSeeder::class);
        $this->enableSnapCashPay('sk_live_wh_01', 'whsec_new_key,whsec_old_key', 'production');

        $client = $this->makeUser('user');
        $servicePriceKes = 1290.00;

        $tx = Transaction::query()->create([
            'user_id' => $client->id,
            'gateway' => 'snapcashpay',
            'purpose' => 'service_package',
            'amount' => $servicePriceKes,
            'currency' => 'KES',
            'reference' => 'KAD-TX-20261205-WHV2',
            'gateway_reference' => 'SNP-WHV2-555',
            'status' => 'pending',
            'metadata_json' => ['service_package' => 'business-hosting', 'service_name' => 'Business Hosting'],
        ]);

        $now = time();

        // 1. Official `webhook.test` ping returns 200 OK with valid X-Snap-Signature-V2
        $pingBody = json_encode(['event' => 'webhook.test', 'event_id' => 'evt_ping_1', 'data' => []], JSON_THROW_ON_ERROR);
        $pingSig = 't='.$now.',v1='.hash_hmac('sha256', $now.'.'.$pingBody, 'whsec_new_key');
        $this->call('POST', '/api/v1/payments/snapcashpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SNAP_SIGNATURE_V2' => $pingSig,
        ], $pingBody)->assertOk();

        // 2. Expired timestamp (>300s old) is rejected with 401
        $staleT = $now - 600;
        $staleSig = 't='.$staleT.',v1='.hash_hmac('sha256', $staleT.'.'.$pingBody, 'whsec_new_key');
        $this->call('POST', '/api/v1/payments/snapcashpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SNAP_SIGNATURE_V2' => $staleSig,
        ], $pingBody)->assertStatus(401);

        // 3. `payment.expired` marks tx failed initially (signed with legacy `X-Snap-Signature: sha256=...`)
        $expBody = json_encode([
            'event' => 'payment.expired',
            'event_id' => 'evt_exp_1',
            'data' => [
                'object' => 'collection',
                'reference' => 'SNP-WHV2-555',
                'client_reference' => 'KAD-TX-20261205-WHV2',
                'status' => 'expired',
                'event_status' => 'expired',
                'failure_reason' => 'Prompt expired awaiting PIN.',
            ],
        ], JSON_THROW_ON_ERROR);
        $expSig = 'sha256='.hash_hmac('sha256', $expBody, 'whsec_old_key');
        $this->call('POST', '/api/v1/payments/snapcashpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SNAP_SIGNATURE' => $expSig,
        ], $expBody)->assertOk();
        $this->assertSame('failed', $tx->fresh()->status);

        // 4. Late approval: `payment.succeeded` after `payment.expired` (dual `v1=` rotation header) MUST honour without changing the successful service payment!
        $okBody = json_encode([
            'event' => 'payment.succeeded',
            'event_id' => 'evt_ok_1',
            'data' => [
                'object' => 'collection',
                'reference' => 'SNP-WHV2-555',
                'client_reference' => 'KAD-TX-20261205-WHV2',
                'status' => 'succeeded',
                'event_status' => 'succeeded',
                'amount' => (int) round($servicePriceKes),
                'currency' => 'KES',
                'network' => 'mpesa_ke',
                'network_receipt' => 'SGH7XK2M9Q',
            ],
        ], JSON_THROW_ON_ERROR);
        $rotSig = 't='.$now.',v1=deadbeef,v1='.hash_hmac('sha256', $now.'.'.$okBody, 'whsec_old_key');
        $this->call('POST', '/api/v1/payments/snapcashpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SNAP_SIGNATURE_V2' => $rotSig,
        ], $okBody)->assertOk();

        $paid = $tx->fresh();
        $this->assertSame('success', $paid->status);
        $this->assertSame('SGH7XK2M9Q', $paid->metadata_json['network_receipt'] ?? null);

        // Status page displays Mobile Money Receipt once paid
        $this->actingAs($client)->get(route('checkout.status', $tx->reference))
            ->assertOk()
            ->assertSee('SGH7XK2M9Q');

        // 5. Out-of-order `payment.failed` MUST NOT downgrade already-succeeded payment!
        $lateFail = json_encode([
            'event' => 'payment.failed',
            'event_id' => 'evt_late_fail',
            'data' => [
                'reference' => 'SNP-WHV2-555',
                'client_reference' => 'KAD-TX-20261205-WHV2',
                'status' => 'failed',
            ],
        ], JSON_THROW_ON_ERROR);
        $lateSig = 't='.$now.',v1='.hash_hmac('sha256', $now.'.'.$lateFail, 'whsec_new_key');
        $this->call('POST', '/api/v1/payments/snapcashpay/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SNAP_SIGNATURE_V2' => $lateSig,
        ], $lateFail)->assertOk();
        $this->assertSame('success', $tx->fresh()->status);
    }

    public function test_admin_settings_warns_about_legacy_api_host_and_sandbox_no_real_phone_prompts(): void
    {
        $this->seed([PaymentGatewaysSeeder::class]);
        $this->enableSnapCashPay('sk_test_sandbox_abc', '', 'sandbox', 'https://api.snapcashpay.com/api/v1');

        $this->assertTrue(SnapCashPayGateway::isLegacyWrongHost('https://api.snapcashpay.com/api/v1'));
        $this->assertFalse(SnapCashPayGateway::isLegacyWrongHost('https://snapcashpay.com/api/v1'));

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.settings.payments'))
            ->assertOk()
            ->assertSee('Wrong Base URL saved')
            ->assertSee('no prompt is ever sent to a real phone in sandbox')
            ->assertSee('https://snapcashpay.com/api/v1')
            ->assertSee('https://uat.snapcashpay.com/api/v1');
    }
}
