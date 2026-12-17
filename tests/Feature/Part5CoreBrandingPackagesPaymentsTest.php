<?php

namespace Tests\Feature;

use App\Mail\AccountVerificationOtpMail;
use App\Models\AdminAuditLog;
use App\Models\PaymentGateway;
use App\Models\SecurityWafLog;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\VerifiedDocument;
use App\Services\AccountVerificationService;
use App\Services\DocumentVerificationService;
use App\Services\ImageWatermarkService;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\BarcodeSvgGenerator;
use App\Support\BrandingConfig;
use Database\Seeders\PaymentGatewaysSeeder;
use Database\Seeders\SettingsAndCmsSeeder;
use Database\Seeders\SubscriptionPackagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Part 5 (PR #6) Enterprise Test Suite:
 *  - Smart SMS-balance-aware Registration OTP + channel switcher + independent admin toggles
 *  - Unified Email Master Template (3-col header, reorderable sections, unsubscribe link)
 *  - Unified PDF Branding, Digital Signature, QR & Code-39 Barcode Document Verification Registry
 *  - GD Bottom-Left Logo Watermark & Diagonal SOLD Ribbon Overlay
 *  - WAF Security Middleware, Hardened .htaccess / uploads/.htaccess / robots.txt
 *  - Part 18: Dealer Subscription Packages (Seeder 21), Proration, Mark-as-Sold & Unmark
 *  - Part 19: Multi-Gateway Payment Engine (Seeder 22: M-Pesa, SnapCashPay, IntaSend, Paystack),
 *    Encrypted Credentials, Idempotency, HMAC SHA-512 Webhooks, Receipts PDF, Manual Entry, Refunds & CSV Export
 */
class Part5CoreBrandingPackagesPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsAndCmsSeeder::class);
        $this->seed(SubscriptionPackagesSeeder::class);
        $this->seed(PaymentGatewaysSeeder::class);
    }

    private function makeAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin',
            'email' => 'admin-p5-'.Str::random(5).'@kenyaautodeals.co.ke',
            'phone' => '+254700111222',
            'password' => Hash::make('AdminPass!2026'),
            'role' => 'admin',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'is_active' => true,
        ]);
    }

    private function makeDealer(bool $verified = true): User
    {
        return User::query()->create([
            'name' => 'Nairobi Auto Motors',
            'email' => 'dealer-p5-'.Str::random(5).'@kenyaautodeals.co.ke',
            'phone' => '+254712345678',
            'password' => Hash::make('DealerPass!2026'),
            'role' => 'dealer',
            'email_verified_at' => $verified ? now() : null,
            'account_verified_at' => $verified ? now() : null,
            'is_active' => true,
            'unsubscribe_token' => Str::random(32),
        ]);
    }

    public function test_retired_subscription_seeder_archives_legacy_plans_and_preserves_payment_gateways(): void
    {
        \Illuminate\Support\Facades\DB::table('subscription_packages')->insert([
            'name' => 'Premium Dealer',
            'slug' => 'legacy-premium-dealer',
            'description' => 'Automotive marketplace listing subscription.',
            'features_json' => json_encode(['vehicle listings']),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(SubscriptionPackagesSeeder::class);
        $this->seed(PaymentGatewaysSeeder::class);

        $this->assertDatabaseHas('subscription_packages', [
            'slug' => 'legacy-premium-dealer',
            'name' => 'Retired legacy plan',
            'is_active' => 0,
        ]);
        $this->assertDatabaseHas('payment_gateways', ['slug' => 'mpesa']);
        $this->assertDatabaseHas('payment_gateways', ['slug' => 'snapcashpay']);
        $this->assertDatabaseHas('payment_gateways', ['slug' => 'intasend']);
        $this->assertDatabaseHas('payment_gateways', ['slug' => 'paystack']);
    }

    public function test_smart_otp_sends_email_only_when_sms_balance_is_empty_and_respects_channel_switch_and_toggles(): void
    {
        Mail::fake();

        $user = $this->makeDealer(verified: false);

        // 1. SMS balance = 0 (force_empty) -> email OTP only with fallback_reason recorded
        Setting::setValue('security.phone_otp_enabled', true);
        Setting::setValue('security.email_otp_enabled', true, 'security', 'boolean');
        Setting::setValue('security.otp_check_sms_balance', true);
        Setting::setValue('sms.balance_override_mode', 'force_empty');

        $svc = app(AccountVerificationService::class);
        $record = $svc->sendUnifiedCode($user);

        $this->assertSame('email', $record->primary_channel);
        $this->assertTrue((bool) $record->email_sent);
        $this->assertFalse((bool) $record->sms_sent);
        $this->assertNotEmpty($record->fallback_reason);
        Mail::assertSent(AccountVerificationOtpMail::class);

        // 2. Verification notice screen loads cleanly for unverified user
        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('6-digit', false);

        // 3. Switch to email OTP via HTTP endpoint reuses active code & succeeds
        $this->actingAs($user)
            ->postJson(route('verification.switch'), ['channel' => 'email'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('channel', 'email');

        // 4. Independent admin toggle OFF for email OTP blocks switching to email
        Setting::setValue('security.email_otp_enabled', false, 'security', 'boolean');
        Setting::clearCache();
        $this->assertFalse($svc->isEmailOtpEnabled());
        $blocked = $svc->switchChannel($user, 'email');
        $this->assertFalse($blocked['success']);
        $this->assertStringContainsString('disabled', strtolower($blocked['message']));

        // 5. Verify account with the 6-digit code
        $verifyRes = $svc->verifyCode($user, $record->code);
        $this->assertTrue($verifyRes['verified']);
        $this->assertNotNull($user->fresh()->account_verified_at);
    }

    public function test_unified_email_master_template_reordering_preview_and_unsubscribe_work(): void
    {
        $admin = $this->makeAdmin();
        $dealer = $this->makeDealer();

        // Admin saves custom header/footer order & content
        $this->actingAs($admin)->post(route('admin.settings.emails.save'), [
            'company_name' => 'Kenya Auto Deals Ltd',
            'tagline' => 'Verified Cars Nationwide',
            'primary_color' => '#0b1325',
            'accent_color' => '#dc2626',
            'phone' => '+254 700 999 888',
            'email' => 'hello@kenyaautodeals.co.ke',
            'website' => 'https://kenyaautodeals.co.ke',
            'office_address' => 'Delta Corner, Westlands',
            'office_city' => 'Nairobi, Kenya',
            'header_order_1' => 'location',
            'header_order_2' => 'logo',
            'header_order_3' => 'contacts',
            'footer_order_1' => 'links',
            'footer_order_2' => 'about',
            'footer_order_3' => 'unsubscribe',
            'footer_order_4' => 'copyright',
            'footer_sentences' => 'Licensed vehicle importer across all 47 Kenyan counties.',
            'footer_links_lines' => "Browse Cars | https://kenyaautodeals.co.ke/cars\nVerify Document | https://kenyaautodeals.co.ke/verify-document",
            'unsubscribe_text' => 'Stop receiving promotional emails here.',
            'copyright_text' => '© 2026 Kenya Auto Deals Ltd.',
            'show_unsubscribe' => '1',
            'phone_otp_enabled' => '1',
            'email_otp_enabled' => '1',
            'otp_check_sms_balance' => '1',
            'otp_min_sms_balance' => '1',
            'otp_expiry_minutes' => '15',
            'sms_balance_override_mode' => 'live',
        ])->assertRedirect();

        $eb = BrandingConfig::email();
        $this->assertSame(['location', 'logo', 'contacts'], $eb['header_order']);
        $this->assertSame(['links', 'about', 'unsubscribe', 'copyright'], $eb['footer_order']);

        // Live preview renders with saved content & ordered header columns
        $previewHtml = $this->actingAs($admin)
            ->get(route('admin.settings.emails.preview'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Delta Corner, Westlands', $previewHtml);
        $this->assertStringContainsString('+254 700 999 888', $previewHtml);
        $this->assertStringContainsString('Stop receiving promotional emails here.', $previewHtml);
        $this->assertLessThan(
            strpos($previewHtml, '+254 700 999 888'),
            strpos($previewHtml, 'Delta Corner, Westlands')
        );

        // OTP email template extends master layout cleanly
        $otpHtml = view('emails.account-verification-otp', [
            'user' => $dealer,
            'code' => '654321',
            'expiresMinutes' => 15,
            'siteName' => 'Kenya Auto Deals Ltd',
            'verifyUrl' => url('/verify-account'),
        ])->render();
        $this->assertStringContainsString('654321', $otpHtml);
        $this->assertStringContainsString('/emails/unsubscribe/', $otpHtml);

        // Unsubscribe link marks user unsubscribed
        $this->get(route('emails.unsubscribe', $dealer->unsubscribe_token))
            ->assertOk();
        $this->assertNotNull($dealer->fresh()->email_unsubscribed_at);
    }

    public function test_pdf_branding_barcode_qr_document_registry_and_public_verification(): void
    {
        $admin = $this->makeAdmin();

        // Save PDF branding settings
        $this->actingAs($admin)->post(route('admin.settings.documents.branding'), [
            'company_name' => 'Kenya Auto Deals Limited',
            'reg_no' => 'PVT-KAD2026',
            'kra_pin' => 'P051928374K',
            'signatory_name' => 'James Mwangi',
            'signatory_title' => 'Managing Director',
            'header_order_1' => 'contacts',
            'header_order_2' => 'logo',
            'header_order_3' => 'location',
            'footer_order_1' => 'about',
            'footer_order_2' => 'links',
            'footer_order_3' => 'verification',
            'footer_order_4' => 'copyright',
            'footer_sentences' => 'Official verified company document.',
            'footer_links_lines' => 'Verify | https://kenyaautodeals.co.ke/verify-document',
            'copyright_text' => '© 2026 Kenya Auto Deals Limited',
            'show_qr_code' => '1',
            'show_barcode' => '1',
            'watermark_enabled' => '1',
            'protect_images' => '1',
        ])->assertRedirect();

        // Code-39 SVG barcode generation
        $barcodeSvg = BarcodeSvgGenerator::renderSvg('KAD-DOC-2026-TEST01');
        $this->assertStringContainsString('<svg', $barcodeSvg);
        $this->assertStringContainsString('KAD-DOC-2026-TEST01', $barcodeSvg);

        // Idempotent seal registration
        $docSvc = app(DocumentVerificationService::class);
        $seal1 = $docSvc->makeSeal([
            'document_type' => 'import_contract',
            'title' => 'Vehicle Import Contract #IMP-9001',
            'reference_number' => 'IMP-9001',
            'holder_name' => 'Grace Wanjiku',
            'amount_kes' => 4500000,
        ]);
        $seal2 = $docSvc->makeSeal([
            'document_type' => 'import_contract',
            'title' => 'Vehicle Import Contract #IMP-9001',
            'reference_number' => 'IMP-9001',
            'holder_name' => 'Grace Wanjiku',
            'amount_kes' => 4500000,
        ]);

        $this->assertSame($seal1['code'], $seal2['code']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $seal1['qr_uri']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $seal1['barcode_uri']);

        // Public verification portal increments scan counter
        $this->get(route('documents.verify.show', $seal1['code']))
            ->assertOk()
            ->assertSee('Grace Wanjiku')
            ->assertSee($seal1['code']);

        $doc = VerifiedDocument::query()->where('verification_code', $seal1['code'])->firstOrFail();
        $this->assertSame(1, (int) $doc->scan_count);

        // Admin revokes document and audit log records valid -> revoked transition
        $this->actingAs($admin)
            ->post(route('admin.documents.registry.toggle', $doc))
            ->assertRedirect();

        $this->assertSame('revoked', $doc->fresh()->status);
        $audit = AdminAuditLog::query()->where('setting_key', 'verified_document.'.$doc->verification_code)->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('valid', $audit->old_value);
        $this->assertSame('revoked', $audit->new_value);
    }

    public function test_gd_bottom_left_branding_and_security_hardening(): void
    {
        if (extension_loaded('gd')) {
            $tmp = tempnam(sys_get_temp_dir(), 'kad_wm_').'.png';
            $im = imagecreatetruecolor(640, 420);
            $bg = imagecolorallocate($im, 40, 80, 120);
            imagefill($im, 0, 0, $bg);
            imagepng($im, $tmp);
            imagedestroy($im);

            $wm = app(ImageWatermarkService::class);
            $this->assertTrue($wm->stampBottomLeftLogo($tmp));
            @unlink($tmp);
        }

        // Security hardening files exist & disable PHP execution inside uploads
        $this->assertStringContainsString('Options -Indexes', file_get_contents(base_path('.htaccess')));
        $this->assertStringContainsString('php_flag engine off', file_get_contents(public_path('uploads/.htaccess')));
        $this->assertFileExists(public_path('js/kad-media-guard.js'));

        // Hardened robots.txt response
        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Disallow: /admin/')
            ->assertSee('GPTBot');

        // WAF blocks SQLi probe & logs event
        $this->get('/?q=1+union+select+username,password+from+users')
            ->assertStatus(403);
        $this->assertGreaterThan(0, SecurityWafLog::query()->where('rule', 'sqli_probe')->count());
    }

    public function test_multi_gateway_payments_idempotency_paystack_hmac_webhook_receipt_and_admin_pages(): void
    {
        $admin = $this->makeAdmin();
        $dealer = $this->makeDealer();

        // Admin views return HTTP 200
        $this->actingAs($admin)->get(route('admin.settings.emails'))->assertOk();
        $this->actingAs($admin)->get(route('admin.settings.documents'))->assertOk()->assertSee('Digital Signature');
        $this->actingAs($admin)->get(route('admin.documents.registry'))->assertOk();
        $this->actingAs($admin)->get('/admin/settings/packages')
            ->assertRedirect('/admin/remitova/catalog');
        $this->actingAs($admin)->get(route('admin.settings.payments'))
            ->assertOk()
            ->assertSee('Global Test / Sandbox Mode');

        // Enable KRA eTIMS invoice numbering for verified receipt assertion
        Setting::setValue('payments.etims_enabled', true);

        // Configure Paystack encrypted secret key
        $paystack = PaymentGateway::query()->where('slug', 'paystack')->firstOrFail();
        $paystack->update([
            'is_active' => true,
            'credentials_json' => ['secret_key' => 'sk_test_supersecret_kad_2026', 'public_key' => 'pk_test_123'],
        ]);
        $this->assertSame('sk_test_supersecret_kad_2026', $paystack->fresh()->credential('secret_key'));

        // Idempotency deduplicates repeated payment initiations (activate M-Pesa first — disabled gateways are rejected)
        PaymentGateway::query()->where('slug', 'mpesa')->update(['is_active' => true]);
        $mgr = app(PaymentGatewayManager::class);
        $idem = 'idem-'.Str::random(12);
        $first = $mgr->initiate('mpesa', 5000, 'KES', 'subscription', ['phone' => '+254712345678', 'email' => $dealer->email], $dealer->id, $idem);
        $second = $mgr->initiate('mpesa', 5000, 'KES', 'subscription', ['phone' => '+254712345678', 'email' => $dealer->email], $dealer->id, $idem);
        $this->assertSame($first['transaction']->id, $second['transaction']->id);

        // Create pending Paystack transaction & test HMAC SHA-512 webhook verification
        $tx = Transaction::query()->create([
            'user_id' => $dealer->id,
            'reference' => 'KAD-PSTK-'.strtoupper(Str::random(8)),
            'gateway' => 'paystack',
            'purpose' => 'subscription',
            'amount' => 15000,
            'currency' => 'KES',
            'status' => 'pending',
            'payer_name' => $dealer->name,
            'payer_email' => $dealer->email,
            'is_test' => true,
        ]);

        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'reference' => $tx->reference,
                'status' => 'success',
                'amount' => 1500000,
            ],
        ], JSON_THROW_ON_ERROR);

        // Invalid signature rejected (401)
        $badResp = $this->call('POST', '/api/v1/payments/paystack/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => 'invalid_signature',
        ], $payload);
        $this->assertSame(401, $badResp->getStatusCode());
        $this->assertSame('pending', $tx->fresh()->status);

        // Valid HMAC SHA-512 marks transaction success + auto-registers verified_documents receipt
        $validSig = hash_hmac('sha512', $payload, 'sk_test_supersecret_kad_2026');
        $this->call('POST', '/api/v1/payments/paystack/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $validSig,
        ], $payload)->assertOk();

        $tx->refresh();
        $this->assertSame('success', $tx->status);
        $this->assertNotNull($tx->etims_invoice_no);
        $this->assertNotNull($tx->verification_code);
        $this->assertDatabaseHas('verified_documents', ['verification_code' => $tx->verification_code]);

        // Branded PDF receipt downloads cleanly
        $this->actingAs($dealer)
            ->get(route('checkout.receipt.pdf', $tx->reference))
            ->assertOk();

        // Record a manual payment against a Remitova service invoice through the operations workflow.
        $dealer->tenant_id = 1;
        $dealer->save();
        $invoiceId = \Illuminate\Support\Facades\DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-TEST-'.Str::upper(Str::random(8)),
            'user_id' => $dealer->id,
            'tenant_id' => 1,
            'status' => 'due',
            'total' => 30000,
            'amount_paid' => 0,
            'currency' => 'KES',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($admin)->post(route('admin.remitova.operations.invoices.payment', $invoiceId), [
            'gateway' => 'manual',
            'reference' => 'EFT-998877',
            'amount' => 30000,
            'note' => 'Manual settlement for digital service delivery',
        ])->assertRedirect();
        $this->assertDatabaseHas('remitova_transactions', ['gateway_reference' => 'EFT-998877', 'status' => 'completed']);
        $this->assertDatabaseHas('remitova_invoices', ['id' => $invoiceId, 'status' => 'paid', 'currency' => 'KES']);

        // The active Remitova billing workflow resolves to a controller action, not a placeholder closure.
        $paymentRoute = Route::getRoutes()->getByName('admin.remitova.operations.invoices.payment');
        $this->assertNotNull($paymentRoute);
        $this->assertIsString($paymentRoute->getAction('uses'));
    }
}
