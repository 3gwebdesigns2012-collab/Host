<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\CaptchaSetting;
use App\Models\JobApplicationSetting;
use App\Models\NavigationMenuItem;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CaptchaService;
use Database\Seeders\JobApplicationSettingsSeeder;
use Database\Seeders\NavigationMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Pr30BrandingMenusLoginsCaptchaAndPart10CareersTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $overrides = []): User
    {
        static $seq = 1;
        $seq++;

        return User::create(array_merge([
            'tenant_id' => 1,
            'name' => "User {$seq}",
            'email' => "pr30.user{$seq}@example.com",
            'phone' => '+25470000'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'password' => Hash::make('SecretPass!2026'),
            'role' => 'user',
            'is_verified' => true,
            'otp_verified_at' => now(),
            'email_verified_at' => now(),
            'must_change_password' => false,
            'must_confirm_otp_on_first_login' => false,
        ], $overrides));
    }

    public function test_zero_hardcoded_brand_or_contacts_when_admin_updates_db_settings(): void
    {
        Setting::setValue('brand.trade_name', 'Remitova Demo', 'brand', 'string');
        Setting::setValue('brand.company_legal_name', 'Remitova Demo Ltd', 'brand', 'string');
        Setting::setValue('brand.email_primary', 'hello@remitova-demo.test', 'brand', 'string');
        Setting::setValue('brand.phone_primary', '+254799112233', 'brand', 'string');
        Setting::setValue('brand.physical_address', 'Upper Hill Plaza, Suite 4B', 'brand', 'string');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Remitova Demo')
            ->assertDontSee('Automotive Marketplace');

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Remitova Demo')
            ->assertDontSee('Automotive Marketplace');

        $this->get('/support/login')
            ->assertOk()
            ->assertSee('Remitova Demo')
            ->assertDontSee('Automotive Marketplace');

        $this->get(route('contact.offices'))
            ->assertOk()
            ->assertSee('hello@remitova-demo.test')
            ->assertSee('+254799112233')
            ->assertDontSee('nairobi@kenyaautodeals.co.ke')
            ->assertDontSee('+254 700 123 456');
    }

    public function test_public_navigation_menus_include_careers_and_valid_urls(): void
    {
        $this->seed(NavigationMenuSeeder::class);

        $this->assertTrue(
            NavigationMenuItem::query()->where('location', 'header')->where('route_name', 'careers')->exists()
        );
        $this->assertTrue(
            NavigationMenuItem::query()->where('location', 'drawer')->where('route_name', 'careers.fee-policy')->exists()
        );
        $this->assertTrue(
            NavigationMenuItem::query()->where('location', 'drawer')->where('route_name', 'wallet.faq')->exists()
        );
        // Verify legacy stale URLs are gone
        $this->assertFalse(NavigationMenuItem::query()->where('url', '/calculator/duty')->exists());
        $this->assertFalse(NavigationMenuItem::query()->where('url', '/sell/step-1')->exists());

        $this->get('/careers/fee-policy')->assertOk();
        $this->get('/careers/fee-faq')->assertOk();
        $this->get('/sales-agent/wallet-terms')->assertOk();
        $this->get('/sales-agent/wallet-faq')->assertOk();
    }

    public function test_separated_login_urls_for_admin_support_and_regular_users(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'is_global_super_admin' => true, 'email' => 'boss@example.com']);
        $support = $this->makeUser(['role' => 'support_staff', 'email' => 'desk@example.com']);
        $buyer = $this->makeUser(['role' => 'user', 'email' => 'buyer@example.com']);

        // Unauthenticated /admin redirects to dedicated /admin/login
        $this->get('/admin')->assertRedirect(route('admin.login'));

        // Admin cannot log in on regular /login or /support/login
        $this->post('/login', ['email' => $admin->email, 'password' => 'SecretPass!2026'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/support/login', ['email' => $admin->email, 'password' => 'SecretPass!2026'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Admin CAN log in at /admin/login
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'SecretPass!2026'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->post('/logout')->assertRedirect(route('admin.login'));

        // Support staff rejected at /login and /admin/login, accepted at /support/login
        $this->post('/login', ['email' => $support->email, 'password' => 'SecretPass!2026'])
            ->assertSessionHasErrors('email');
        $this->post('/admin/login', ['email' => $support->email, 'password' => 'SecretPass!2026'])
            ->assertSessionHasErrors('email');
        $this->post('/support/login', ['email' => $support->email, 'password' => 'SecretPass!2026'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($support);
        $this->post('/logout')->assertRedirect(route('support.login'));

        // Regular buyer rejected at /admin/login and /support/login, accepted at /login
        $this->post('/admin/login', ['email' => $buyer->email, 'password' => 'SecretPass!2026'])
            ->assertSessionHasErrors('email');
        $this->post('/support/login', ['email' => $buyer->email, 'password' => 'SecretPass!2026'])
            ->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $buyer->email, 'password' => 'SecretPass!2026'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($buyer);
    }

    public function test_multi_provider_captcha_suite_svg_slider_math_and_bulk_admin_config(): void
    {
        $svc = app(CaptchaService::class);
        $this->assertGreaterThanOrEqual(21, count(CaptchaService::METHODS));
        $this->assertArrayHasKey('image_svg', CaptchaService::METHODS);
        $this->assertArrayHasKey('slider', CaptchaService::METHODS);
        $this->assertArrayHasKey('recaptcha_v2_invisible', CaptchaService::METHODS);
        $this->assertArrayHasKey('friendly_captcha', CaptchaService::METHODS);
        $this->assertArrayHasKey('altcha', CaptchaService::METHODS);
        $this->assertArrayHasKey('geetest', CaptchaService::METHODS);
        $svc->ensureAllFormsSeeded();
        $this->assertSame(count(CaptchaService::FORM_CATALOG), CaptchaSetting::count());

        // SVG alphanumeric image challenge + refresh JSON endpoint
        CaptchaSetting::where('form_key', 'contact')->update(['method' => 'image_svg', 'is_enabled' => true]);
        $refresh = $this->getJson(route('captcha.refresh', 'contact'))->assertOk();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', (string) $refresh->json('svg_data_uri'));

        // Wrong image code blocked
        $this->post(route('contact.submit'), [
            'name' => 'Bot', 'email' => 'bot@example.com', 'subject' => 'Hi', 'message' => 'Test msg',
            'kad_img_answer' => 'WRONG1',
        ])->assertSessionHasErrors('captcha');

        // Correct image code succeeds
        $code = session('captcha_img_contact.code');
        $this->post(route('contact.submit'), [
            'name' => 'Real Person', 'email' => 'real@example.com', 'subject' => 'Hi', 'message' => 'Legit inquiry',
            'kad_img_answer' => $code,
        ])->assertSessionHas('success');

        // Interactive drag-slider enforcement
        CaptchaSetting::where('form_key', 'contact')->update(['method' => 'slider', 'is_enabled' => true]);
        $sl = $svc->generateSliderChallenge('contact');
        $this->post(route('contact.submit'), [
            'name' => 'Half Drag', 'email' => 'h@example.com', 'subject' => 'Hi', 'message' => 'Test',
            'kad_slider_pos' => 50, 'kad_slider_token' => $sl['token'],
        ])->assertSessionHasErrors('captcha');

        $this->post(route('contact.submit'), [
            'name' => 'Full Drag', 'email' => 'f@example.com', 'subject' => 'Hi', 'message' => 'Test',
            'kad_slider_pos' => 100, 'kad_slider_token' => $sl['token'],
        ])->assertSessionHas('success');

        // Admin bulk-apply CAPTCHA method to all 18 forms
        $admin = $this->makeUser(['role' => 'admin', 'is_global_super_admin' => true]);
        $this->actingAs($admin)->post(route('admin.settings.security.save'), [
            'password_min_length' => 8,
            'password_history_count' => 5,
            'bulk_captcha_method' => 'honeypot',
        ])->assertRedirect();
        $this->assertSame(0, CaptchaSetting::where('method', '!=', 'honeypot')->count());
    }

}
