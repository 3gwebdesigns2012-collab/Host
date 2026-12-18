<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\AgentPayoutSetting;
use App\Models\PaymentGateway;
use App\Models\SalesAgentBannerTemplate;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use App\Models\User;
use App\Services\AgentWalletService;
use App\Services\Payments\MpesaDarajaGateway;
use App\Services\Payments\SnapCashPayGateway;
use Database\Seeders\BannerTemplatesSeeder;
use Database\Seeders\PaymentGatewaysSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr41AutoPayoutsVideoStudioAndBannersTest extends TestCase
{
    use RefreshDatabase;

    private function makeVerifiedAgent(string $suffix, float $balance = 5000.0): array
    {
        $user = User::query()->create([
            'name' => 'Agent '.$suffix,
            'email' => 'agent-'.strtolower($suffix).'-'.Str::random(5).'@example.test',
            'phone' => '+25471234'.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'county' => 'Nairobi',
            'role' => 'sales_agent',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $profile = SalesAgentProfile::query()->create([
            'user_id' => $user->id,
            'agent_code' => 'SA-'.strtoupper($suffix),
            'referral_code' => 'REF'.strtoupper($suffix),
            'mpesa_number' => '0712345100',
            'status' => 'active',
            'kyc_status' => 'approved',
            'verification_gate_status' => 'verified',
        ]);

        if ($balance > 0) {
            app(AgentWalletService::class)->credit($profile, $balance, 'commission', 'Seed test commission');
        }

        return [$user, $profile];
    }

    private function configureSnapCashPay(string $apiKey = 'sk_test_sandbox_key_123', string $webhookSecret = 'whsec_test_secret_456'): PaymentGateway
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
            'base_url' => '',
        ]);
        $gw->save();

        return $gw;
    }

    private function enableAutoPayout(?float $threshold = null): AgentPayoutSetting
    {
        $settings = AgentPayoutSetting::forCurrentTenant(true);
        $settings->update([
            'minimum_withdrawal_amount' => 500,
            'withholding_tax_percent' => 5.0,
            'withdrawal_fee_amount' => 0,
            'withdrawal_fee_percentage' => 0,
            'vat_percent' => 0,
            'require_kyc_for_withdrawal' => false,
            'require_2fa_for_withdrawal' => false,
            'auto_payout_enabled' => true,
            'auto_payout_threshold' => $threshold,
        ]);

        return $settings->fresh();
    }

    public function test_snapcashpay_auto_payout_dispatches_and_reconciles_signed_succeeded_webhook(): void
    {
        $webhookSecret = 'whsec_pr41_secret_abc';
        $this->configureSnapCashPay('sk_test_pr41_key', $webhookSecret);
        $this->enableAutoPayout();
        [$user, $agent] = $this->makeVerifiedAgent('SCP1', 5000.0);

        Http::fake([
            'https://uat.snapcashpay.com/api/v1/payouts' => Http::response([
                'object' => 'payout',
                'reference' => 'SNP-AUTO100',
                'status' => 'processing',
                'amount' => '1900.00',
                'currency' => 'KES',
                'fee' => '40.00',
                'total_debited' => '1940.00',
                'network_receipt' => null,
            ], 202),
        ]);

        $this->actingAs($user)
            ->post(route('sales-agent.wallet.withdraw'), [
                'amount' => 2000,
                'channel' => 'snapcashpay',
                'payout_network' => 'mpesa',
                'recipient_type' => 'mobile',
                'destination' => '0712345100',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $payout = SalesAgentPayout::query()->where('agent_id', $agent->id)->latest('id')->firstOrFail();
        $this->assertSame('processing', $payout->status);
        $this->assertSame('SNP-AUTO100', $payout->gateway_reference);
        $this->assertTrue((bool) $payout->auto_disbursed);
        $this->assertEquals(1900.0, (float) $payout->amount); // 2000 - 5% WHT (100)
        $this->assertEquals(40.0, (float) $payout->gateway_fee);
        $this->assertEquals(3000.0, (float) $agent->wallet()->firstOrFail()->balance);

        Http::assertSent(function ($req) use ($payout) {
            return $req->url() === 'https://uat.snapcashpay.com/api/v1/payouts'
                && $req->hasHeader('Idempotency-Key')
                && $req['amount'] === 1900
                && $req['currency'] === 'KES'
                && $req['recipient_phone'] === '254712345100'
                && $req['recipient_country'] === 'KE'
                && $req['network'] === 'mpesa'
                && $req['purpose'] === 'commission'
                && $req['relationship'] === 'agent'
                && $req['client_reference'] === $payout->reference;
        });

        // Send signed X-Snap-Signature-V2 `payout.succeeded` webhook
        $payload = json_encode([
            'event' => 'payout.succeeded',
            'data' => [
                'object' => 'payout',
                'reference' => 'SNP-AUTO100',
                'client_reference' => $payout->reference,
                'status' => 'succeeded',
                'amount' => '1900.00',
                'network_receipt' => 'UK8U373IID',
            ],
        ], JSON_THROW_ON_ERROR);
        $ts = time();
        $sig = 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$payload, $webhookSecret);

        $this->call(
            'POST',
            '/api/v1/payments/snapcashpay/webhook',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SNAP_SIGNATURE_V2' => $sig],
            $payload
        )->assertOk()->assertJsonPath('matched', true);

        $payout->refresh();
        $this->assertSame('success', $payout->status);
        $this->assertSame('UK8U373IID', $payout->network_receipt);
        $this->assertNotNull($payout->paid_at);
        $this->assertNull($payout->wallet_refunded_at);
    }

    public function test_snapcashpay_failed_webhook_auto_refunds_agent_wallet_exactly_once(): void
    {
        $webhookSecret = 'whsec_pr41_fail';
        $this->configureSnapCashPay('sk_test_pr41_key', $webhookSecret);
        $this->enableAutoPayout();
        [$user, $agent] = $this->makeVerifiedAgent('SCP2', 4000.0);

        Http::fake([
            'https://uat.snapcashpay.com/api/v1/payouts' => Http::response([
                'object' => 'payout',
                'reference' => 'SNP-FAIL101',
                'status' => 'processing',
                'amount' => '1425.00',
                'currency' => 'KES',
                'fee' => '30.00',
            ], 202),
        ]);

        $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1500,
            'channel' => 'snapcashpay',
            'destination' => '254712345101',
        ])->assertRedirect()->assertSessionHas('success');

        $payout = SalesAgentPayout::query()->where('agent_id', $agent->id)->latest('id')->firstOrFail();
        $this->assertEquals(2500.0, (float) $agent->wallet()->firstOrFail()->balance);

        $body = json_encode([
            'event' => 'payout.failed',
            'data' => [
                'object' => 'payout',
                'reference' => 'SNP-FAIL101',
                'client_reference' => $payout->reference,
                'status' => 'failed',
                'failure_reason' => 'Recipient number inactive',
            ],
        ], JSON_THROW_ON_ERROR);
        $ts = time();
        $sig = 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, $webhookSecret);

        // Deliver webhook twice to verify idempotent single refund
        for ($i = 0; $i < 2; $i++) {
            $this->call(
                'POST',
                '/api/v1/payments/snapcashpay/webhook',
                [],
                [],
                [],
                ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SNAP_SIGNATURE_V2' => $sig],
                $body
            )->assertOk();
        }

        $payout->refresh();
        $this->assertSame('failed', $payout->status);
        $this->assertNotNull($payout->wallet_refunded_at);
        // Wallet restored from 2500 -> 4000 exactly ONCE (never 5500)
        $this->assertEquals(4000.0, (float) $agent->wallet()->firstOrFail()->balance);
    }

    public function test_snapcashpay_immediate_422_refusal_auto_refunds_and_paybill_schema_works(): void
    {
        $this->configureSnapCashPay('sk_live_pr41_key', 'whsec_live');
        $this->enableAutoPayout();
        [$user, $agent] = $this->makeVerifiedAgent('SCP3', 3000.0);

        Http::fake([
            'https://snapcashpay.com/api/v1/payouts' => Http::sequence()
                ->push(['error' => 'recipient_not_registered', 'message' => 'Not registered on Airtel Money.'], 422)
                ->push(['object' => 'payout', 'reference' => 'Q4M8ZK2P', 'status' => 'processing', 'amount' => '950.00', 'currency' => 'KES', 'fee' => '25.00'], 202),
        ]);

        // 1. Refused payout -> immediate auto-refund back to 3000
        $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1000,
            'channel' => 'snapcashpay',
            'payout_network' => 'airtel',
            'destination' => '0733123456',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertEquals(3000.0, (float) $agent->wallet()->firstOrFail()->balance);

        // 2. Paybill payout -> sends exact paybill_number & account_number to live endpoint
        $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1000,
            'channel' => 'snapcashpay',
            'recipient_type' => 'paybill',
            'paybill_number' => '522522',
            'account_number' => '1234567890',
        ])->assertRedirect()->assertSessionHas('success');

        Http::assertSent(fn ($req) => $req->url() === 'https://snapcashpay.com/api/v1/payouts'
            && ($req['recipient_type'] ?? '') === 'paybill'
            && ($req['paybill_number'] ?? '') === '522522'
            && ($req['account_number'] ?? '') === '1234567890'
        );
    }

    public function test_snapcashpay_status_sync_and_threshold_admin_dispatch(): void
    {
        $this->configureSnapCashPay('sk_test_pr41_sync', 'whsec_sync');
        $this->enableAutoPayout(1000.0); // Only auto-dispatch <= KES 1,000
        [$user, $agent] = $this->makeVerifiedAgent('SCP4', 5000.0);
        $admin = User::query()->create([
            'name' => 'Admin PR41',
            'email' => 'admin-pr41-'.Str::random(5).'@example.test',
            'phone' => '+254700000111',
            'county' => 'Nairobi',
            'role' => 'admin',
            'is_global_super_admin' => true,
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Above threshold (2000 > 1000) -> stays pending without calling HTTP
        Http::fake([
            'https://uat.snapcashpay.com/api/v1/payouts' => Http::response([
                'object' => 'payout',
                'reference' => 'SNP-ADM99',
                'status' => 'processing',
                'amount' => '1900.00',
                'fee' => '40.00',
            ], 202),
            'https://uat.snapcashpay.com/api/v1/payouts/SNP-ADM99' => Http::response([
                'object' => 'payout',
                'reference' => 'SNP-ADM99',
                'status' => 'succeeded',
                'network_receipt' => 'SLK998877',
            ], 200),
        ]);

        $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 2000,
            'channel' => 'snapcashpay',
            'destination' => '0712345100',
        ])->assertRedirect()->assertSessionHas('success');

        $payout = SalesAgentPayout::query()->where('agent_id', $agent->id)->latest('id')->firstOrFail();
        $this->assertSame('pending', $payout->status);
        Http::assertNothingSent();

        // Admin triggers one-click SnapCashPay dispatch
        $this->actingAs($admin)->post(route('admin.sales-agents.payouts.dispatch', $payout), [
            'gateway' => 'snapcashpay',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('processing', $payout->fresh()->status);

        // Agent refreshes live status
        $this->actingAs($user)->post(route('sales-agent.wallet.payout-sync', $payout))
            ->assertRedirect()->assertSessionHas('success');

        $payout->refresh();
        $this->assertSame('success', $payout->status);
        $this->assertSame('SLK998877', $payout->network_receipt);
    }

    public function test_mpesa_daraja_b2c_v3_auto_payout_and_filter_safe_callbacks(): void
    {
        // Callback URLs MUST NOT contain `mpesa`, `m-pesa`, or `safaricom`
        foreach ([MpesaDarajaGateway::defaultB2cResultUrl(), MpesaDarajaGateway::defaultB2cTimeoutUrl()] as $cbUrl) {
            $lower = strtolower($cbUrl);
            $this->assertStringNotContainsString('mpesa', $lower);
            $this->assertStringNotContainsString('m-pesa', $lower);
            $this->assertStringNotContainsString('safaricom', $lower);
        }

        $this->seed(PaymentGatewaysSeeder::class);
        $mpesa = PaymentGateway::query()->where('slug', 'mpesa')->firstOrFail();
        $mpesa->forceFill(['is_active' => true, 'environment' => 'sandbox']);
        $mpesa->setEncryptedCredentials([
            'consumer_key' => 'daraja_ck_123',
            'consumer_secret' => 'daraja_cs_456',
            'shortcode' => '174379',
            'passkey' => 'stk_passkey',
            'b2c_shortcode' => '600986',
            'initiator_name' => 'testapi',
            'security_credential' => base64_encode('encrypted_rsa_blob'),
            'b2c_command_id' => 'BusinessPayment',
        ]);
        $mpesa->save();

        $this->enableAutoPayout();
        [$user, $agent] = $this->makeVerifiedAgent('B2C1', 5000.0);

        Http::fake([
            'https://sandbox.safaricom.co.ke/oauth/v1/generate*' => Http::response(['access_token' => 'tok_abc'], 200),
            'https://sandbox.safaricom.co.ke/mpesa/b2c/v3/paymentrequest' => Http::sequence()
                ->push([
                    'ConversationID' => 'AG_20261206_0001',
                    'OriginatorConversationID' => 'WDR-TEST-1',
                    'ResponseCode' => '0',
                    'ResponseDescription' => 'Accept the service request successfully.',
                ], 200)
                ->push([
                    'ConversationID' => 'AG_20261206_0002',
                    'OriginatorConversationID' => 'WDR-TEST-2',
                    'ResponseCode' => '0',
                    'ResponseDescription' => 'Accept the service request successfully.',
                ], 200),
        ]);

        $this->actingAs($user)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1000,
            'channel' => 'mpesa',
            'destination' => '0722111222',
        ])->assertRedirect()->assertSessionHas('success');

        $payout = SalesAgentPayout::query()->where('agent_id', $agent->id)->latest('id')->firstOrFail();
        $this->assertSame('processing', $payout->status);
        $this->assertSame('AG_20261206_0001', $payout->gateway_reference);

        Http::assertSent(fn ($req) => $req->url() === 'https://sandbox.safaricom.co.ke/mpesa/b2c/v3/paymentrequest'
            && $req['PartyA'] === '600986'
            && $req['PartyB'] === '254722111222'
            && $req['CommandID'] === 'BusinessPayment'
            && $req['Amount'] === 950
            && str_contains($req['ResultURL'], '/api/v1/payouts/daraja-b2c/result')
            && str_contains($req['QueueTimeOutURL'], '/api/v1/payouts/daraja-b2c/timeout')
        );

        // Simulate successful Daraja B2C Result callback
        $this->postJson('/api/v1/payouts/daraja-b2c/result', [
            'Result' => [
                'ResultCode' => 0,
                'ResultDesc' => 'The service request is processed successfully.',
                'OriginatorConversationID' => $payout->reference,
                'ConversationID' => 'AG_20261206_0001',
                'TransactionID' => 'TGL4XYZ789',
                'ResultParameters' => [
                    'ResultParameter' => [
                        ['Key' => 'TransactionReceipt', 'Value' => 'TGL4XYZ789'],
                        ['Key' => 'TransactionAmount', 'Value' => 950],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('matched', true);

        $payout->refresh();
        $this->assertSame('success', $payout->status);
        $this->assertSame('TGL4XYZ789', $payout->network_receipt);

        // Verify QueueTimeout callback auto-refunds another pending payout
        [$user2, $agent2] = $this->makeVerifiedAgent('B2C2', 2000.0);
        $this->actingAs($user2)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1000,
            'channel' => 'mpesa',
            'destination' => '0722333444',
        ])->assertRedirect();
        $payout2 = SalesAgentPayout::query()->where('agent_id', $agent2->id)->latest('id')->firstOrFail();
        $this->assertEquals(1000.0, (float) $agent2->wallet()->firstOrFail()->balance);

        $this->postJson('/api/v1/payouts/daraja-b2c/timeout', [
            'Result' => [
                'OriginatorConversationID' => $payout2->reference,
                'ConversationID' => 'AG_20261206_0002',
                'ResultDesc' => 'Queue timeout',
            ],
        ])->assertOk();

        $this->assertSame('failed', $payout2->fresh()->status);
        $this->assertNotNull($payout2->fresh()->wallet_refunded_at);
        $this->assertEquals(2000.0, (float) $agent2->wallet()->firstOrFail()->balance);
    }

    public function test_video_studio_allows_camera_permissions_and_avoids_hidden_video_black_oval_bug(): void
    {
        [$user] = $this->makeVerifiedAgent('VID1', 0);

        $resp = $this->actingAs($user)->get(route('sales-agent.video-studio'));
        $resp->assertOk();

        $permPolicy = (string) $resp->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=(self)', $permPolicy);
        $this->assertStringContainsString('microphone=(self)', $permPolicy);

        $html = $resp->getContent();
        // Regression guard: <video id="vs-cam-video"> must NEVER use class="hidden" (display:none halts Android frame decoding!)
        $this->assertDoesNotMatchRegularExpression('/<video[^>]*id="vs-cam-video"[^>]*class="[^"]*\bhidden\b/i', $html);
        $this->assertStringContainsString('webkit-playsinline', $html);
        $this->assertStringContainsString('selfie_segmentation', $html);
        $this->assertStringContainsString('destination-in', $html);
        $this->assertStringContainsString('checkNonBlackFrame', $html);
        $this->assertStringContainsString('vs-perm-banner', $html);
        $this->assertStringContainsString('vs-btn-flip', $html);
    }

    public function test_real_photo_branded_marketing_banners_embed_logo_url_and_unique_agent_codes(): void
    {
        foreach ([
            'banner-professionals.jpg',
            'banner-general.jpg',
            'brand-logo.png',
        ] as $asset) {
            $path = public_path('images/banners/'.$asset);
            $this->assertFileExists($path);
            $this->assertGreaterThan(5000, filesize($path));
        }

        $this->seed(BannerTemplatesSeeder::class);
        [$userA, $agentA] = $this->makeVerifiedAgent('ALFA1', 0);
        [$userB, $agentB] = $this->makeVerifiedAgent('BETA2', 0);

        // Test landscape, square, portrait story, leaderboard and medium-rectangle layouts
        $slugs = ['fb-feed-services', 'fb-square-technology', 'fb-story-digital', 'web-service-leaderboard', 'web-business-card'];
        foreach ($slugs as $slug) {
            $tpl = SalesAgentBannerTemplate::query()->where('slug', $slug)->firstOrFail();
            $svg = $this->actingAs($userA)
                ->get(route('sales-agent.banners.svg', $tpl))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8')
                ->getContent();

            $this->assertStringContainsString('data:image/jpeg;base64,', $svg, "Missing embedded photo in {$slug}");
            $this->assertStringContainsString('data:image/svg+xml;base64,', $svg, "Missing embedded Remitova SVG logo in {$slug}");
            $this->assertStringContainsString($agentA->agent_code, $svg, "Missing agent code in {$slug}");
            $this->assertStringContainsString($agentA->referral_code, $svg, "Missing referral code in {$slug}");
            $this->assertStringContainsString('remitova.co.ke', $svg, "Missing Remitova website URL in {$slug}");
            $this->assertDoesNotMatchRegularExpression('/\bdy="[-\d.]+%"/', $svg, "Broken percentage dy attribute found in {$slug}");
            $this->assertStringNotContainsString('rx="999"', $svg, "Invalid football-oval rx=999 found in {$slug}");
            // Must parse as valid XML
            $xml = @simplexml_load_string($svg);
            $this->assertNotFalse($xml, "Invalid SVG XML generated for {$slug}");
        }

        // Verify per-account isolation on the same banner template
        $tpl = SalesAgentBannerTemplate::query()->where('slug', 'fb-feed-services')->firstOrFail();
        $svgB = $this->actingAs($userB)->get(route('sales-agent.banners.svg', $tpl))->assertOk()->getContent();
        $this->assertStringContainsString($agentB->agent_code, $svgB);
        $this->assertStringContainsString($agentB->referral_code, $svgB);
        $this->assertStringNotContainsString($agentA->agent_code, $svgB);

        // Banners gallery page loads cleanly with per-account credentials & HD PNG download controls
        $this->actingAs($userA)
            ->get(route('sales-agent.banners'))
            ->assertOk()
            ->assertSee($agentA->agent_code)
            ->assertSee($agentA->referral_code)
            ->assertSee('Download HD PNG');
    }

    public function test_snapcashpay_payout_network_helper_maps_to_bare_names(): void
    {
        $this->assertSame('mpesa', SnapCashPayGateway::resolvePayoutNetwork('mpesa_ke', '254712345678', 'KE'));
        $this->assertSame('airtel', SnapCashPayGateway::resolvePayoutNetwork('airtel_ke', '254733123456', 'KE'));
        $this->assertSame('airtel', SnapCashPayGateway::resolvePayoutNetwork('', '0733123456', 'KE'));
        $this->assertSame('mpesa', SnapCashPayGateway::resolvePayoutNetwork('', '0712345678', 'KE'));
        $this->assertSame('mtn', SnapCashPayGateway::resolvePayoutNetwork('mtn_ug', '256772123456', 'UG'));
        $this->assertSame('airtel', SnapCashPayGateway::resolvePayoutNetwork('', '0701123456', 'UG'));
    }
}
