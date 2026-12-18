<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Pr40EmailHeaderRedesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_header_png_assets_exist_and_are_non_empty(): void
    {
        $assets = [
            'images/email/header-wave.png',
            'images/email/icon-phone.png',
            'images/email/icon-whatsapp.png',
            'images/email/icon-support.png',
            'images/email/icon-pin.png',
            'images/email/icon-mail.png',
            'images/email/icon-clock.png',
        ];

        foreach ($assets as $rel) {
            $full = public_path($rel);
            $this->assertFileExists($full, "Missing email header asset: {$rel}");
            $this->assertGreaterThan(200, filesize($full), "Email header asset looks empty: {$rel}");
        }
    }

    public function test_master_email_header_renders_wave_card_icons_company_rules_and_pill_banner(): void
    {
        Setting::setValue('email_branding.company_name', 'Votara Holdings Limited', 'email_branding');
        Setting::setValue('email_branding.tagline', 'Drive Your Dreams', 'email_branding');
        Setting::setValue('email_branding.phone', '+254710496209', 'email_branding');
        Setting::setValue('email_branding.whatsapp', '+254710496209', 'email_branding');
        Setting::setValue('email_branding.email', 'Support@voitures.co.ke', 'email_branding');
        Setting::setValue('email_branding.office_address', 'Westlands Commercial Centre, Ring Road, Nairobi, Kenya', 'email_branding');
        Setting::setValue('email_branding.office_city', 'P.O. Box 00100, Nairobi, Kenya', 'email_branding');
        Setting::setValue('email_branding.office_hours', 'Mon - Sat: 8:00 AM – 6:00 PM EAT', 'email_branding');
        Setting::setValue('email_branding.header_order', 'contacts,logo,location', 'email_branding');

        $html = view('emails.raw-html-wrapper', [
            'title' => 'Welcome to voitures.co.ke',
            'banner' => 'WELCOME – ACCOUNT CREDENTIALS',
            'showHeading' => true,
            'htmlBody' => '<p>Body stays untouched.</p>',
        ])->render();

        // Top rounded horizontal brand + contacts bar with wave image & crisp PNG icons (no inline SVG)
        $this->assertStringContainsString('/images/email/header-wave.png', $html);
        $this->assertStringContainsString('/images/email/icon-phone.png', $html);
        $this->assertStringContainsString('/images/email/icon-whatsapp.png', $html);
        $this->assertStringContainsString('/images/email/icon-support.png', $html);
        $this->assertStringContainsString('/images/email/icon-pin.png', $html);
        $this->assertStringContainsString('/images/email/icon-mail.png', $html);
        $this->assertStringContainsString('/images/email/icon-clock.png', $html);
        $this->assertStringNotContainsString('<svg', $html);

        // Single-row contacts stay unstacked on mobile (old stacked .email-header-col removed)
        $this->assertStringNotContainsString('.email-header-col', $html);

        // Exact inline white header style preserved for legacy regression tests
        $this->assertStringContainsString('background-color:#ffffff; padding:22px 24px 18px;', $html);

        // Normalized lowercase support email label + real contacts
        $this->assertStringContainsString('support@voitures.co.ke', $html);
        $this->assertStringContainsString('+254710496209', $html);

        // Company heading, tagline, head office & rounded pill subject banner
        $this->assertStringContainsString('VOTARA HOLDINGS LIMITED', $html);
        $this->assertStringContainsString('Drive Your Dreams', $html);
        $this->assertStringContainsString('HEAD OFFICE', $html);
        $this->assertStringContainsString('border-radius:22px;', $html);
        $this->assertStringContainsString('WELCOME – ACCOUNT CREDENTIALS', $html);

        // Default order: top wave card (contacts) comes BEFORE Head Office, which comes BEFORE pill banner
        $posWave = strpos($html, 'header-wave.png');
        $posOffice = strpos($html, 'Westlands Commercial Centre');
        $posBanner = strpos($html, 'WELCOME – ACCOUNT CREDENTIALS');
        $this->assertNotFalse($posWave);
        $this->assertNotFalse($posOffice);
        $this->assertNotFalse($posBanner);
        $this->assertLessThan($posOffice, $posWave);
        $this->assertLessThan($posBanner, $posOffice);

        // Body & footer preserved
        $this->assertStringContainsString('Body stays untouched.', $html);
        $this->assertStringContainsString('/emails/unsubscribe/', $html);
    }

    public function test_master_email_header_respects_location_before_contacts_order(): void
    {
        Setting::setValue('email_branding.phone', '+254 700 111 222', 'email_branding');
        Setting::setValue('email_branding.office_address', 'Delta Corner, Westlands', 'email_branding');
        Setting::setValue('email_branding.header_order', 'location,logo,contacts', 'email_branding');

        $html = view('emails.preview-sample', ['code' => '123456', 'expiresMinutes' => 10])->render();
        $this->assertLessThan(
            strpos($html, '+254 700 111 222'),
            strpos($html, 'Delta Corner, Westlands')
        );
    }
}
