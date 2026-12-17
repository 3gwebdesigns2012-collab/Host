<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\PaymentGateway;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\PaystackGateway;
use Database\Seeders\PaymentGatewaysSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr19PaystackEmbeddedCardCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'user', ?string $phone = null): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::query()->create([
            'name' => ucfirst($role).' '.$suffix,
            'email' => "{$role}-{$suffix}@example.com",
            'phone' => $phone ?? '+254712'.random_int(100000, 999999),
            'password' => Hash::make('StrongPass#2026!'),
            'role' => $role,
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'county' => 'Nairobi',
        ]);
    }

    private function activatePaystack(string $secret = 'sk_live_secret_must_never_leak_999'): PaymentGateway
    {
        $this->seed(PaymentGatewaysSeeder::class);

        $paystack = PaymentGateway::query()->where('slug', 'paystack')->firstOrFail();
        $paystack->update([
            'is_active' => true,
            'is_default' => true,
            'environment' => 'production',
        ]);
        $paystack->setEncryptedCredentials([
            'public_key' => 'pk_live_test_public_123',
            'secret_key' => $secret,
        ]);
        $paystack->save();

        return $paystack->fresh();
    }

    public function test_verify_keeps_abandoned_and_ongoing_pending_blocks_underpayment_and_redirects_paid_or_failed_pay_page(): void
    {
        $this->activatePaystack();
        $client = $this->makeUser('user');
        $servicePriceUsd = 25.00;
        $expectedCents = (int) round($servicePriceUsd * 100);

        $tx = Transaction::query()->create([
            'user_id' => $client->id,
            'gateway' => 'paystack',
            'purpose' => 'service_package',
            'amount' => (float) $servicePriceUsd,
            'currency' => 'USD',
            'reference' => 'RMV-TX-20261205-ABND01',
            'gateway_reference' => 'RMV-TX-20261205-ABND01',
            'status' => 'pending',
            'payer_email' => $client->email,
            'payer_name' => $client->name,
            'is_test' => false,
            'metadata_json' => [
                'service_package' => 'managed-it-support',
                'service_name' => 'Managed IT Support',
                'paystack_channel' => 'card',
                'paystack_access_code' => 'ac_live_987654',
                'authorization_url' => 'https://checkout.paystack.com/ac_live_987654',
                'redirect_url' => 'https://checkout.paystack.com/ac_live_987654',
                'embedded_checkout' => true,
            ],
        ]);

        Http::fake([
            'https://api.paystack.co/transaction/verify/*' => Http::sequence()
                // 1. Newly initialized card checkout returns `abandoned` -> MUST stay pending
                ->push([
                    'status' => true,
                    'message' => 'Verification successful',
                    'data' => [
                        'status' => 'abandoned',
                        'reference' => $tx->reference,
                        'amount' => $expectedCents,
                        'currency' => 'USD',
                    ],
                ], 200)
                // 2. Customer in 3DS challenge returns `ongoing` -> MUST stay pending
                ->push([
                    'status' => true,
                    'message' => 'Verification successful',
                    'data' => [
                        'status' => 'ongoing',
                        'reference' => $tx->reference,
                        'amount' => $expectedCents,
                        'currency' => 'USD',
                    ],
                ], 200)
                // 3. Underpayment spoof (USD underpayment instead of full price) -> MUST NOT activate
                ->push([
                    'status' => true,
                    'message' => 'Verification successful',
                    'data' => [
                        'status' => 'success',
                        'reference' => $tx->reference,
                        'amount' => 100,
                        'currency' => 'USD',
                        'gateway_response' => 'Approved',
                    ],
                ], 200)
                // 4. Genuine full-amount USD confirmation -> confirms successful payment!
                ->push([
                    'status' => true,
                    'message' => 'Verification successful',
                    'data' => [
                        'status' => 'success',
                        'reference' => $tx->reference,
                        'amount' => $expectedCents,
                        'currency' => 'USD',
                        'gateway_response' => 'Successful',
                    ],
                ], 200)
                // 5. Terminal `failed` on a second transaction -> marks failed!
                ->push([
                    'status' => true,
                    'message' => 'Verification successful',
                    'data' => [
                        'status' => 'failed',
                        'reference' => 'RMV-TX-20261205-FAIL02',
                        'amount' => $expectedCents,
                        'currency' => 'USD',
                        'gateway_response' => 'Insufficient Funds',
                    ],
                ], 200),
        ]);

        // 1. abandoned -> still pending, /checkout/pay still accessible
        $this->actingAs($client)->postJson(route('checkout.status.verify', $tx->reference))
            ->assertOk()
            ->assertJson(['ok' => false, 'status' => 'pending']);
        $this->assertSame('pending', $tx->fresh()->status);
        $this->actingAs($client)->get(route('checkout.pay', $tx->reference))->assertOk();

        // 2. ongoing -> still pending
        $this->actingAs($client)->postJson(route('checkout.status.verify', $tx->reference))
            ->assertOk()
            ->assertJson(['ok' => false, 'status' => 'pending']);
        $this->assertSame('pending', $tx->fresh()->status);

        // 3. Underpayment -> rejected, stays pending, no fulfillment on underpayment
        $this->actingAs($client)->postJson(route('checkout.status.verify', $tx->reference))
            ->assertOk()
            ->assertJson(['ok' => false, 'status' => 'pending']);
        $this->assertSame('pending', $tx->fresh()->status);

        // 4. Genuine full payment -> marks paid, confirms the payment, /checkout/pay redirects to status
        $this->actingAs($client)->postJson(route('checkout.status.verify', $tx->reference))
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'success']);
        $this->assertSame('success', $tx->fresh()->status);
        $this->actingAs($client)->get(route('checkout.pay', $tx->reference))
            ->assertRedirect(route('checkout.status', $tx->reference));

        // 5. Terminal failure -> marks failed and redirects /checkout/pay -> /checkout/status
        $failedTx = Transaction::query()->create([
            'user_id' => $client->id,
            'gateway' => 'paystack',
            'purpose' => 'service_package',
            'amount' => (float) $servicePriceUsd,
            'currency' => 'USD',
            'reference' => 'RMV-TX-20261205-FAIL02',
            'gateway_reference' => 'RMV-TX-20261205-FAIL02',
            'status' => 'pending',
            'payer_email' => $client->email,
            'metadata_json' => [
                'paystack_channel' => 'card',
                'paystack_access_code' => 'ac_fail_000111',
            ],
        ]);
        $this->actingAs($client)->postJson(route('checkout.status.verify', $failedTx->reference))
            ->assertOk()
            ->assertJson(['ok' => false, 'status' => 'failed']);
        $this->assertSame('failed', $failedTx->fresh()->status);
        $this->actingAs($client)->get(route('checkout.pay', $failedTx->reference))
            ->assertRedirect(route('checkout.status', $failedTx->reference));
    }

    public function test_unsafe_fallback_checkout_urls_are_rejected(): void
    {
        $this->activatePaystack();
        $client = $this->makeUser('user');

        $this->assertTrue(PaystackGateway::isSafeCheckoutUrl('https://checkout.paystack.com/nkdks46nymizns7'));
        $this->assertFalse(PaystackGateway::isSafeCheckoutUrl('http://checkout.paystack.com/nkdks46nymizns7'));
        $this->assertFalse(PaystackGateway::isSafeCheckoutUrl('https://evil.example/checkout.paystack.com'));
        $this->assertFalse(PaystackGateway::isSafeCheckoutUrl('javascript:alert(1)'));

        $this->assertTrue(PaystackGateway::isValidAccessCode('nkdks46nymizns7'));
        $this->assertFalse(PaystackGateway::isValidAccessCode('popup'));
        $this->assertFalse(PaystackGateway::isValidAccessCode('<script>alert(1)</script>'));

        $tx = Transaction::query()->create([
            'user_id' => $client->id,
            'gateway' => 'paystack',
            'purpose' => 'general',
            'amount' => 2500,
            'currency' => 'USD',
            'reference' => 'RMV-TX-20261205-SAFE01',
            'status' => 'pending',
            'payer_email' => $client->email,
            'metadata_json' => [
                'paystack_channel' => 'card',
                'paystack_access_code' => 'safeCode12345',
                'authorization_url' => 'https://evil.example/phish',
                'redirect_url' => 'javascript:alert(1)',
            ],
        ]);

        $this->actingAs($client)->get(route('checkout.pay', $tx->reference))
            ->assertOk()
            ->assertSee('safeCode12345')
            ->assertDontSee('evil.example', false)
            ->assertDontSee('javascript:alert', false);
    }

    public function test_test_and_sandbox_labels_are_hidden_from_customer_payment_views_and_visible_only_in_admin(): void
    {
        $this->activatePaystack();

        // Put gateway into sandbox + enable global test mode
        $paystack = PaymentGateway::query()->where('slug', 'paystack')->firstOrFail();
        $paystack->update(['environment' => 'sandbox']);
        \App\Models\Setting::setValue('payments.global_test_mode', true, 'payments', 'boolean');

        $client = $this->makeUser('user');
        $admin = $this->makeUser('admin');
        $servicePriceUsd = 25.00;

        $tx = Transaction::query()->create([
            'user_id' => $client->id,
            'gateway' => 'paystack',
            'purpose' => 'service_package',
            'amount' => (float) $servicePriceUsd,
            'currency' => 'USD',
            'reference' => 'RMV-TX-20261206-HIDE01',
            'gateway_reference' => 'RMV-TX-20261206-HIDE01',
            'status' => 'pending',
            'payer_email' => $client->email,
            'payer_name' => $client->name,
            'is_test' => true,
            'metadata_json' => [
                'service_package' => 'managed-it-support',
                'service_name' => 'Managed IT Support',
                'paystack_channel' => 'card',
                'paystack_access_code' => 'ac_hide_badge_01',
                'authorization_url' => 'https://checkout.paystack.com/ac_hide_badge_01',
                'redirect_url' => 'https://checkout.paystack.com/ac_hide_badge_01',
                'embedded_checkout' => true,
            ],
        ]);

        // 1. /checkout/pay/{ref} hides Test Sandbox pill & floating WhatsApp widget (for both client & admin viewing checkout)
        foreach ([$client, $admin] as $viewer) {
            $this->actingAs($viewer)->get(route('checkout.pay', $tx->reference))
                ->assertOk()
                ->assertDontSee('Test Sandbox')
                ->assertDontSee('TEST SANDBOX')
                ->assertDontSee('Sandbox')
                ->assertDontSee('wa.me/', false);
        }

        // 2. /checkout/status/{ref} hides Sandbox / Live badge
        $this->actingAs($client)->get(route('checkout.status', $tx->reference))
            ->assertOk()
            ->assertDontSee('Sandbox')
            ->assertDontSee('Test Sandbox');

        // 3. Reusable radio payment picker hides amber "Test" badge on sandbox gateways
        $radioHtml = view('partials.active-payment-methods', [
            'gateways' => collect([$paystack->fresh()]),
            'style' => 'radio',
        ])->render();
        $this->assertStringNotContainsString('>Test<', $radioHtml);
        $this->assertStringNotContainsString('Sandbox', $radioHtml);

        // 4. Paid test receipt PDF template & public QR document verification hide test/sandbox flags
        $paidTx = app(PaymentGatewayManager::class)->markPaid($tx->fresh(), 'PS-TEST-REF-99');
        $this->assertTrue((bool) $paidTx->is_test);

        $receiptHtml = view('pdf.payment-receipt', [
            'tx' => $paidTx,
            'brand' => \App\Support\BrandingConfig::pdf(),
            'seal' => app(\App\Services\DocumentVerificationService::class)->makeSeal([
                'document_type' => 'payment_receipt',
                'title' => 'Official Payment Receipt',
                'reference_number' => $paidTx->reference,
                'amount_kes' => (float) $paidTx->amount,
                'currency' => $paidTx->currency,
            ]),
        ])->render();
        $this->assertStringNotContainsString('SANDBOX TEST RECEIPT', $receiptHtml);
        $this->assertStringNotContainsString('Sandbox', $receiptHtml);

        $this->actingAs($client)->get(route('documents.verify.show', $paidTx->verification_code))
            ->assertOk()
            ->assertDontSee('test mode', false)
            ->assertDontSee('Test mode')
            ->assertDontSee('Test Mode');

        // 5. Deep health JSON does not expose sandbox mode string
        $healthResp = $this->actingAs($admin)->getJson('/api/v1/health/deep')->assertOk();
        $this->assertStringNotContainsString('Mode: sandbox', (string) json_encode($healthResp->json()));

        // 6. Admin Payments Console STILL displays full TEST / sandbox visibility for admins
        $this->actingAs($admin)->get(route('admin.settings.payments'))
            ->assertOk()
            ->assertSee('Global Test / Sandbox Mode')
            ->assertSee('sandbox')
            ->assertSee('TEST');

        // 7. SnapCashPay DNS error keeps customer-facing message free of sandbox/admin jargon while preserving admin_error
        $snap = PaymentGateway::query()->where('slug', 'snapcashpay')->firstOrFail();
        $snap->update(['is_active' => true, 'environment' => 'sandbox']);
        $snap->setEncryptedCredentials(['api_key' => 'sk_test_dns_check']);
        $snap->save();

        Http::fake([
            'https://uat.snapcashpay.com/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 6: Could not resolve host: uat.snapcashpay.com'),
        ]);

        $snapRes = app(PaymentGatewayManager::class)->initiate(
            gatewaySlug: 'snapcashpay',
            amount: 1000,
            currency: 'KES',
            purpose: 'general',
            metadata: ['phone' => '+254712345678', 'email' => $client->email],
            userId: $client->id
        );
        $this->assertFalse($snapRes['result']['success']);
        $this->assertStringNotContainsString('Sandbox', (string) $snapRes['result']['message']);
        $this->assertStringNotContainsString('Admin', (string) $snapRes['result']['message']);
        $this->assertStringContainsString('cURL error 6', (string) $snap->fresh()->last_error_message);
    }

    public function test_checkout_pay_sends_3ds_safe_coop_and_permissions_headers_and_supports_direct_hosted_handoff(): void
    {
        $this->seed(PaymentGatewaysSeeder::class);

        $paystack = PaymentGateway::query()->where('slug', 'paystack')->firstOrFail();
        $paystack->update(['is_active' => true, 'is_default' => true, 'environment' => 'production']);
        $paystack->setEncryptedCredentials([
            'public_key' => 'pk_live_3ds_check_123',
            'secret_key' => 'sk_live_3ds_check_123',
            'webhook_secret' => 'whsec_3ds_123',
        ]);
        $paystack->save();

        $client = User::query()->create([
            'name' => '3DS Client',
            'email' => '3ds-client@example.com',
            'phone' => '+254712345601',
            'password' => Hash::make('password'),
            'role' => 'user',
            'status' => 'active',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ]);

        $otherClient = User::query()->create([
            'name' => 'Other User',
            'email' => 'other-3ds@example.com',
            'phone' => '+254712345602',
            'password' => Hash::make('password'),
            'role' => 'user',
            'status' => 'active',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ]);

        $admin = User::query()->create([
            'name' => 'Admin 3DS',
            'email' => 'admin-3ds@example.com',
            'phone' => '+254712345603',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'status' => 'active',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ]);

        $servicePriceUsd = 25.00;
        $tx = Transaction::query()->create([
            'user_id' => $client->id,
            'gateway' => 'paystack',
            'purpose' => 'service_package',
            'amount' => (float) $servicePriceUsd,
            'currency' => 'USD',
            'reference' => 'RMV-TX-20261205-3DS001',
            'gateway_reference' => 'RMV-TX-20261205-3DS001',
            'status' => 'pending',
            'payer_email' => $client->email,
            'payer_name' => $client->name,
            'metadata_json' => [
                'service_package' => 'managed-it-support',
                'service_name' => 'Managed IT Support',
                'paystack_channel' => 'card',
                'paystack_access_code' => 'ac3ds0001',
                'authorization_url' => 'https://checkout.paystack.com/ac3ds0001',
                'embedded_checkout' => true,
            ],
        ]);

        // 1. /checkout/pay/{ref} sends COOP: unsafe-none + Permissions-Policy allowing checkout.paystack.com
        $payResp = $this->actingAs($client)->get(route('checkout.pay', $tx->reference))
            ->assertOk()
            ->assertHeader('Cross-Origin-Opener-Policy', 'unsafe-none')
            ->assertSee('otp-credentials *', false)
            ->assertSee('referrerpolicy', false)
            ->assertSee(route('checkout.pay.hosted', $tx->reference), false)
            ->assertDontSee('TEST SANDBOX')
            ->assertDontSee('Test Mode');
        $permHeader = (string) $payResp->headers->get('Permissions-Policy');
        $this->assertStringContainsString('payment=*', $permHeader);
        $this->assertStringContainsString('otp-credentials=*', $permHeader);

        // Non-checkout route keeps same-origin-allow-popups
        $this->actingAs($client)->get(route('checkout.status', $tx->reference))
            ->assertOk()
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        // 2. Unauthorized user blocked from hosted handoff
        $this->actingAs($otherClient)->post(route('checkout.pay.hosted', $tx->reference))
            ->assertForbidden();

        // 3. Pending reuse + fresh session retry + already-paid duplicate-charge guard + gateway_response persistence
        Http::fake([
            'https://api.paystack.co/transaction/verify/*' => Http::sequence()
                // First handoff (fresh=0): still abandoned -> reuse same authorization_url & persist diagnostic
                ->push([
                    'status' => true,
                    'data' => [
                        'status' => 'abandoned',
                        'reference' => $tx->reference,
                        'amount' => (int) round(((float) $servicePriceUsd) * 100),
                        'currency' => 'USD',
                        'channel' => 'card',
                        'gateway_response' => 'Authorization was abandoned',
                    ],
                ], 200)
                // Second handoff (fresh=1): failed -> create fresh Paystack reference!
                ->push([
                    'status' => true,
                    'data' => [
                        'status' => 'failed',
                        'reference' => $tx->reference,
                        'amount' => (int) round(((float) $servicePriceUsd) * 100),
                        'currency' => 'USD',
                        'channel' => 'card',
                        'gateway_response' => 'The cardholder was not authorised',
                    ],
                ], 200)
                // Standalone failed verify -> updates gateway.last_error_message
                ->push([
                    'status' => true,
                    'data' => [
                        'status' => 'failed',
                        'reference' => 'RMV-TX-20261205-3DSFAIL',
                        'amount' => (int) round(((float) $servicePriceUsd) * 100),
                        'currency' => 'USD',
                        'channel' => 'card',
                        'gateway_response' => 'Cardinal Authentication Required',
                    ],
                ], 200)
                // Third handoff on fresh tx: already succeeded -> redirect to checkout.status & never double charge!
                ->push([
                    'status' => true,
                    'data' => [
                        'status' => 'success',
                        'reference' => 'RMV-FRESH-PAID',
                        'amount' => (int) round(((float) $servicePriceUsd) * 100),
                        'currency' => 'USD',
                        'channel' => 'card',
                        'gateway_response' => 'Approved',
                    ],
                ], 200),
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/ac3dsfresh9',
                    'access_code' => 'ac3dsfresh9',
                    'reference' => 'RMV-FRESH-PAID',
                ],
            ], 200),
        ]);

        // 3a. Reuses existing authorization_url when still pending & abandoned
        $this->actingAs($client)->post(route('checkout.pay.hosted', $tx->reference))
            ->assertRedirect('https://checkout.paystack.com/ac3ds0001');
        $this->assertSame('Authorization was abandoned', $tx->fresh()->metadata_json['last_gateway_response'] ?? null);
        $this->assertSame('abandoned', $tx->fresh()->metadata_json['last_verify_status'] ?? null);

        // 3b. Creates a fresh session when fresh=1 after terminal failed attempt & preserves diagnostic on old tx
        // (gateway.last_error_message is cleared when the subsequent fresh initiate() call succeeds).
        $this->actingAs($client)->post(route('checkout.pay.hosted', $tx->reference), ['fresh' => 1])
            ->assertRedirect('https://checkout.paystack.com/ac3dsfresh9');
        $oldFresh = $tx->fresh();
        $this->assertSame('failed', $oldFresh->status);
        $this->assertSame('The cardholder was not authorised', $oldFresh->metadata_json['last_gateway_response'] ?? null);
        $newRef = (string) ($oldFresh->metadata_json['superseded_by_reference'] ?? '');
        $this->assertNotSame('', $newRef);
        $newTx = Transaction::query()->where('reference', $newRef)->firstOrFail();
        $this->assertSame($tx->reference, $newTx->metadata_json['retry_of_reference'] ?? null);

        // 3b-ii. Standalone failed verify persists diagnostic on both transaction metadata AND gateway.last_error_message
        $standaloneFailTx = Transaction::query()->create([
            'user_id' => $client->id,
            'gateway' => 'paystack',
            'purpose' => 'service_package',
            'amount' => (float) $servicePriceUsd,
            'currency' => 'USD',
            'reference' => 'RMV-TX-20261205-3DSFAIL',
            'status' => 'pending',
            'payer_email' => $client->email,
            'metadata_json' => ['paystack_channel' => 'card'],
        ]);
        $this->actingAs($client)->postJson(route('checkout.status.verify', $standaloneFailTx->reference))
            ->assertOk()
            ->assertJson(['ok' => false, 'status' => 'failed']);
        $this->assertStringContainsString('Cardinal Authentication Required', (string) $paystack->fresh()->last_error_message);

        // 3c. If fresh tx is already paid at Paystack, handoff confirms & redirects to status page instead of Paystack
        $this->actingAs($client)->post(route('checkout.pay.hosted', $newTx->reference))
            ->assertRedirect(route('checkout.status', $newTx->reference));
        $this->assertSame('success', $newTx->fresh()->status);

        // 4. Admin can switch Paystack Card 3DS mode (redirect disables embedded checkout; popup/embedded enable it)
        $this->actingAs($admin)->post(route('admin.settings.payments.gateway', $paystack), [
            'name' => $paystack->name,
            'environment' => 'production',
            'is_active' => 1,
            'is_default' => 1,
            'supported_currencies' => 'KES,USD',
            'min_amount' => 10,
            'max_amount' => 1000000,
            'fee_percent' => 2.9,
            'fee_fixed_kes' => 0,
            'sort_order' => 1,
            'paystack_card_mode' => 'redirect',
        ])->assertRedirect();

        $pendingTx = Transaction::query()->create([
            'user_id' => $client->id,
            'gateway' => 'paystack',
            'purpose' => 'service_package',
            'amount' => 5000,
            'currency' => 'USD',
            'reference' => 'RMV-TX-20261205-MODE01',
            'status' => 'pending',
            'metadata_json' => ['paystack_access_code' => 'acmode001', 'authorization_url' => 'https://checkout.paystack.com/acmode001'],
        ]);
        $mgr = app(PaymentGatewayManager::class);
        $this->assertSame('redirect', $mgr->paystackCardMode());
        $this->assertFalse($mgr->supportsEmbeddedCheckout($pendingTx));

        \App\Models\Setting::setValue('payments.paystack_card_mode', 'popup', 'payments', 'string');
        $this->assertSame('popup', $mgr->paystackCardMode());
        $this->assertTrue($mgr->supportsEmbeddedCheckout($pendingTx));
        $this->actingAs($client)->get(route('checkout.pay', $pendingTx->reference))
            ->assertOk()
            ->assertSee('openNativeOverlay', false);

        // 5. Admin console shows last_gateway_response & sk_test_ warning (admin-only!)
        $paystack->setEncryptedCredentials(['public_key' => 'pk_test_abc', 'secret_key' => 'sk_test_abc']);
        $paystack->save();
        $this->actingAs($admin)->get(route('admin.settings.payments'))
            ->assertOk()
            ->assertSee('Card 3D Secure (3DS) Checkout Mode')
            ->assertSee('The cardholder was not authorised')
            ->assertSee('sk_test_');
    }
}
