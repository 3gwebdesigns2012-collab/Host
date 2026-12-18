<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\PaymentGateway;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Payments\PaystackGateway;
use App\Support\HtmlSanitizer;
use Database\Seeders\PaymentGatewaysSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr24PaystackThreeDsAndDescriptionFormattingTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'dealer'): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::query()->create([
            'name' => ucfirst($role).' '.$suffix,
            'email' => "{$role}-{$suffix}@example.com",
            'phone' => '+254712'.random_int(100000, 999999),
            'password' => Hash::make('StrongPass#2026!'),
            'role' => $role,
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'county' => 'Nairobi',
            'listing_limit' => 5,
        ]);
    }

    public function test_htaccess_preserves_coop_unsafe_none_and_wide_permissions_policy_across_internal_rewrites(): void
    {
        foreach (['.htaccess', 'public/.htaccess'] as $file) {
            $content = (string) file_get_contents(base_path($file));
            $this->assertStringContainsString('RewriteCond %{THE_REQUEST} "^[A-Z]+[[:space:]]+/checkout/(pay|callback)/" [NC]', $content, $file);
            $this->assertStringContainsString('Header always set Cross-Origin-Opener-Policy "unsafe-none" env=KAD_CHECKOUT_3DS', $content, $file);
            $this->assertStringContainsString('Header always set Cross-Origin-Opener-Policy "unsafe-none" env=REDIRECT_KAD_CHECKOUT_3DS', $content, $file);
            $this->assertStringContainsString('Header always set Cross-Origin-Opener-Policy "unsafe-none" env=REDIRECT_REDIRECT_KAD_CHECKOUT_3DS', $content, $file);
            $this->assertStringContainsString('payment=*, otp-credentials=*" env=KAD_CHECKOUT_3DS', $content, $file);
            $this->assertStringContainsString('payment=*, otp-credentials=*" env=REDIRECT_KAD_CHECKOUT_3DS', $content, $file);
        }
    }

    public function test_paystack_checkout_pay_renders_permanent_same_tab_3ds_controls_for_mobile_and_desktop_and_verifies_log_history(): void
    {
        $this->seed(PaymentGatewaysSeeder::class);
        $paystack = PaymentGateway::query()->where('slug', 'paystack')->firstOrFail();
        $paystack->update(['is_active' => true, 'is_default' => true, 'environment' => 'production']);
        $paystack->setEncryptedCredentials([
            'public_key' => 'pk_live_pr24_pub',
            'secret_key' => 'sk_live_pr24_sec',
        ]);
        $paystack->save();

        $dealer = $this->makeUser('dealer');
        $tx = Transaction::query()->create([
            'user_id' => $dealer->id,
            'gateway' => 'paystack',
            'purpose' => 'subscription',
            'amount' => 80000,
            'currency' => 'KES',
            'reference' => 'KAD-TX-20261205-PR24A',
            'gateway_reference' => 'KAD-TX-20261205-PR24A',
            'status' => 'pending',
            'payer_email' => $dealer->email,
            'payer_name' => $dealer->name,
            'metadata_json' => [
                'package_name' => 'Platinum Annual',
                'paystack_channel' => 'card',
                'paystack_access_code' => 'acpr24test1',
                'authorization_url' => 'https://checkout.paystack.com/acpr24test1',
                'embedded_checkout' => true,
            ],
        ]);

        $resp = $this->actingAs($dealer)->get(route('checkout.pay', $tx->reference))
            ->assertOk()
            ->assertHeader('Cross-Origin-Opener-Policy', 'unsafe-none')
            ->assertSee('Same-Tab 3DS', false)
            ->assertSee('direct_recommended', false)
            ->assertSee('detectMobileBrowser', false)
            ->assertSee('checkServerStatus', false)
            ->assertSee('visibilitychange', false)
            ->assertSee('strict-origin-when-cross-origin', false)
            ->assertSee('Overlay Mode')
            ->assertSee('I Approved — Verify Now')
            ->assertDontSee('sk_live_pr24_sec');

        $perm = (string) $resp->headers->get('Permissions-Policy');
        $this->assertStringContainsString('payment=*', $perm);
        $this->assertStringContainsString('otp-credentials=*', $perm);

        // PaystackGateway::verify falls back to data.log.history error entry when gateway_response is empty
        Http::fake([
            'https://api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => [
                    'status' => 'failed',
                    'reference' => 'KAD-TX-20261205-PR24A',
                    'amount' => 8000000,
                    'currency' => 'KES',
                    'gateway_response' => '',
                    'log' => [
                        'history' => [
                            ['type' => 'action', 'message' => 'Attempted to pay with card'],
                            ['type' => 'error', 'message' => '3DS issuer challenge timed out'],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $verify = (new PaystackGateway())->verify($paystack->fresh(), 'KAD-TX-20261205-PR24A');
        $this->assertSame('failed', $verify['status']);
        $this->assertSame('3DS issuer challenge timed out', $verify['message']);
    }

    public function test_html_sanitizer_auto_formats_unformatted_seller_descriptions_into_clean_paragraphs_lists_and_headings(): void
    {
        // 1. Giant unformatted wall of text -> split into balanced paragraphs while keeping Ksh. / decimals / abbreviations intact
        $wall = 'This 2019 Toyota Land Cruiser Prado TX-L 2.8L turbo diesel is freshly imported from Japan with verified low mileage. '
            .'Asking price is Ksh. 6.8M slightly negotiable for serious cash buyers. '
            .'The engine, gearbox, and 4WD suspension are in superb mechanical condition with full service history. '
            .'Approx. 52,000 km driven and inspected by Mr. Kamau at our Westlands yard. '
            .'Inside you get heated leather seats, panoramic sunroof, Apple CarPlay, and 360-degree camera. '
            .'Bank financing up to 80% and clean trade-ins are welcome daily from Monday to Saturday.';

        $formattedWall = HtmlSanitizer::formatDescription($wall);
        $pCount = substr_count($formattedWall, '<p>');
        $this->assertGreaterThanOrEqual(2, $pCount, $formattedWall);
        $this->assertStringContainsString('Ksh. 6.8M', $formattedWall);
        $this->assertStringContainsString('2.8L', $formattedWall);
        $this->assertStringContainsString('Approx. 52,000 km', $formattedWall);
        $this->assertStringContainsString('Mr. Kamau', $formattedWall);

        // 2. Single giant TinyMCE <p>...</p> wall of text -> also auto-broken into multiple <p> blocks
        $tinyMceBlob = '<p>'.$wall.'</p>';
        $this->assertGreaterThanOrEqual(2, substr_count(HtmlSanitizer::formatDescription($tinyMceBlob), '<p>'));

        // 3. WhatsApp-style newline copy with headings, bullets & numbered steps
        $whatsapp = "Clean Mazda CX-5 2018 Petrol\n\nKEY FEATURES\n✅ Sunroof & leather interior\n✅ Bose sound system\n- Reverse camera & parking sensors\n\nFinancing Steps:\n1. Book a viewing in Kilimani\n2. Submit 6-month bank statement\n";
        $formattedWa = HtmlSanitizer::formatDescription($whatsapp);
        $this->assertStringContainsString('<p>Clean Mazda CX-5 2018 Petrol</p>', $formattedWa);
        $this->assertStringContainsString('<h4>Key Features</h4>', $formattedWa);
        $this->assertStringContainsString('<ul><li>Sunroof & leather interior</li><li>Bose sound system</li><li>Reverse camera & parking sensors</li></ul>', $formattedWa);
        $this->assertStringContainsString('<h4>Financing Steps:</h4>', $formattedWa);
        $this->assertStringContainsString('<ol><li>Book a viewing in Kilimani</li><li>Submit 6-month bank statement</li></ol>', $formattedWa);

        // 4. Inline bullet strip -> <h4> + <ul>
        $inline = 'Key Features: Sunroof • Leather seats • Alloy rims • Reverse camera';
        $formattedInline = HtmlSanitizer::formatDescription($inline);
        $this->assertStringContainsString('<h4>Key Features:</h4>', $formattedInline);
        $this->assertStringContainsString('<ul><li>Sunroof</li><li>Leather seats</li><li>Alloy rims</li><li>Reverse camera</li></ul>', $formattedInline);

        // 5. Pasted <div> blocks preserve separate paragraphs
        $divs = '<div>First paragraph about vehicle history.</div><div>Second paragraph about viewing location.</div>';
        $formattedDivs = HtmlSanitizer::formatDescription($divs);
        $this->assertSame(2, substr_count($formattedDivs, '<p>'), $formattedDivs);

        // 6. Existing well-formatted HTML preserved & double <br><br> upgraded to <p>
        $rich = '<h3>Overview</h3><p>Well-kept <strong>Subaru Forester</strong>.<br><br>Accident free with original paint.</p><ul><li>AWD</li></ul>';
        $formattedRich = HtmlSanitizer::formatDescription($rich);
        $this->assertStringContainsString('<h3>Overview</h3>', $formattedRich);
        $this->assertStringContainsString('<strong>Subaru Forester</strong>', $formattedRich);
        $this->assertSame(2, substr_count($formattedRich, '<p>'), $formattedRich);
        $this->assertStringContainsString('<ul><li>AWD</li></ul>', $formattedRich);

        // 7. Inline HTML inside a giant single <p> splits cleanly at depth 0 without broken tags
        $giantInline = '<p>This <strong>2020 Toyota Harrier</strong> is exceptionally clean with genuine low mileage and auction sheet. '
            .'It comes finished in <em>pearl white</em> with immaculate dark leather upholstery throughout the cabin. '
            .'Full mechanical inspection passed with zero faults on engine, hybrid battery, or suspension. '
            .'Flexible bank asset finance and clean local trade-ins are available right at our Nairobi showroom. '
            .'Visit us along Ngong Road or call today to schedule a test drive and logbook verification.</p>';
        $formattedGiantInline = HtmlSanitizer::formatDescription($giantInline);
        $this->assertGreaterThanOrEqual(2, substr_count($formattedGiantInline, '<p>'), $formattedGiantInline);
        $this->assertSame(substr_count($formattedGiantInline, '<strong>'), substr_count($formattedGiantInline, '</strong>'));
        $this->assertSame(substr_count($formattedGiantInline, '<em>'), substr_count($formattedGiantInline, '</em>'));

        // 8. XSS vectors are completely stripped
        $xss = '<script>alert(1)</script><p onclick="evil()">Clean car <a href="javascript:alert(2)">link</a></p>';
        $formattedXss = HtmlSanitizer::formatDescription($xss);
        $this->assertStringNotContainsString('<script', $formattedXss);
        $this->assertStringNotContainsString('onclick', $formattedXss);
        $this->assertStringNotContainsString('javascript:', $formattedXss);
        $this->assertStringContainsString('Clean car', $formattedXss);
    }

    public function test_service_detail_sanitizes_it_description_and_renders_catalogue_content(): void
    {
        $category = ServiceCategory::query()->create([
            'name' => 'Hosting', 'slug' => 'hosting', 'description' => 'Managed hosting services.',
            'is_active' => true, 'sort_order' => 1,
        ]);
        $service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Managed Website Hosting', 'slug' => 'managed-website-hosting',
            'service_type' => 'recurring',
            'summary' => 'Reliable hosting and support for business websites.',
            'description' => '<p>Service includes secure DNS and hosting setup.</p><p>We document recovery steps and support contacts.</p><script>alert(1)</script>',
            'starting_price' => 19, 'currency' => 'USD', 'features' => ['SSL', 'Daily backups'],
            'region_codes' => ['KE', 'US'], 'is_published' => true,
        ]);

        $response = $this->get(route('remitova.service-detail', ['category' => $category->slug, 'service' => $service->slug]))->assertOk();
        $response->assertSee('Managed Website Hosting')
            ->assertSee('<p>Service includes secure DNS and hosting setup.</p>', false)
            ->assertSee('Daily backups')
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->assertSame(2, substr_count(HtmlSanitizer::clean($service->description), '<p>'));
    }
}
