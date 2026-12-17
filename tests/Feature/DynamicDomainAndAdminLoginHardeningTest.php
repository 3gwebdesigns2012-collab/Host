<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\SeoSetting;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\CaptchaService;
use App\Services\TenantManager;
use App\Support\SiteUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DynamicDomainAndAdminLoginHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantManager::class)->clearDomainCache();
    }

    protected function makeAdminUser(array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'name' => 'Site Admin',
            'email' => 'admin.'.Str::random(6).'@remitova.co.ke',
            'password' => Hash::make('StrongAdminPass#2026'),
            'role' => 'admin',
            'status' => 'active',
            'phone' => '+254710000'.random_int(100, 999),
            'county' => 'Nairobi',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ], $overrides));
    }

    public function test_site_url_helpers_validate_session_domains_and_safe_intended_urls(): void
    {
        $this->assertTrue(SiteUrl::isSessionDomainCompatible(null, 'remitova.co.ke'));
        $this->assertTrue(SiteUrl::isSessionDomainCompatible('', 'remitova.co.ke'));
        $this->assertTrue(SiteUrl::isSessionDomainCompatible('remitova.co.ke', 'remitova.co.ke'));
        $this->assertTrue(SiteUrl::isSessionDomainCompatible('.remitova.co.ke', 'www.remitova.co.ke'));
        $this->assertFalse(SiteUrl::isSessionDomainCompatible('motors.2bd.net', 'remitova.co.ke'));
        $this->assertFalse(SiteUrl::isSessionDomainCompatible('.kenyaautodeals.co.ke', 'remitova.co.ke'));

        $this->assertSame(
            'https://future-domain.example/sitemap.xml',
            SiteUrl::expandPlaceholders('{url}/sitemap.xml', 'https://future-domain.example')
        );
        $this->assertSame(
            'Sitemap: https://remitova.co.ke/sitemap.xml',
            SiteUrl::expandPlaceholders('Sitemap: https://kenyaautodeals.co.ke/sitemap.xml', 'https://remitova.co.ke', true)
        );
        $this->assertSame(
            'Sitemap: https://remitova.co.ke/sitemap.xml',
            SiteUrl::expandPlaceholders('Sitemap: https://motors.2bd.net/sitemap.xml', 'https://remitova.co.ke', true)
        );

        $req = Request::create('https://remitova.co.ke/admin/login', 'POST');
        $this->assertSame('/admin', SiteUrl::safeIntendedUrl('https://motors.2bd.net/admin/settings', '/admin', $req));
        $this->assertSame('https://remitova.co.ke/admin/settings', SiteUrl::safeIntendedUrl('https://remitova.co.ke/admin/settings', '/admin', $req));
        $this->assertSame('/admin/listings', SiteUrl::safeIntendedUrl('/admin/listings', '/admin', $req));
        $this->assertSame('/admin', SiteUrl::safeIntendedUrl('//evil.example/phish', '/admin', $req));
    }

    public function test_login_forms_use_relative_post_actions(): void
    {
        $this->get('https://remitova.co.ke/admin/login')
            ->assertOk()
            ->assertSee('action="/admin/login"', false);

        $this->get('https://remitova.co.ke/support/login')
            ->assertOk()
            ->assertSee('action="/support/login"', false);

        $this->get('https://remitova.co.ke/login')
            ->assertOk()
            ->assertSee('action="/login"', false);
    }

    public function test_stale_session_domain_and_secure_cookie_are_normalized_for_active_host(): void
    {
        Config::set('session.domain', 'motors.2bd.net');
        Config::set('session.secure', true);

        $response = $this->get('http://remitova.co.ke/admin/login');
        $response->assertOk();

        $this->assertNull(config('session.domain'));
        $this->assertFalse((bool) config('session.secure'));
        $this->assertSame('http://remitova.co.ke', config('app.url'));
        $this->assertSame('http://remitova.co.ke/storage', config('filesystems.disks.public.url'));
    }

    public function test_admin_login_succeeds_for_admin_superadmin_editor_and_global_super_admin_with_stale_session_domain(): void
    {
        Config::set('session.domain', 'motors.2bd.net');

        $variants = [
            ['role' => 'admin'],
            ['role' => 'superadmin'],
            ['role' => 'editor'],
            ['role' => 'user', 'is_global_super_admin' => true],
        ];

        foreach ($variants as $attrs) {
            $admin = $this->makeAdminUser($attrs);

            $res = $this->withSession(['url.intended' => 'https://motors.2bd.net/admin/settings'])
                ->post('https://remitova.co.ke/admin/login', [
                    'email' => $admin->email,
                    'password' => 'StrongAdminPass#2026',
                ]);

            $res->assertRedirect();
            $location = (string) $res->headers->get('Location');
            $this->assertStringNotContainsString('motors.2bd.net', $location);
            $destination = parse_url($location, PHP_URL_PATH);
            $this->assertContains($destination, ['/admin/remitova', '/admin/dashboard']);

            $adminHome = $this->get('https://remitova.co.ke/admin')->assertRedirect();
            $this->assertContains(parse_url((string) $adminHome->headers->get('Location'), PHP_URL_PATH), ['/admin/remitova', '/admin/dashboard']);
            $this->get('https://remitova.co.ke/admin/dashboard')->assertRedirect('/admin/remitova');
            $adminLanding = $this->get('https://remitova.co.ke/admin/remitova');
            if ($admin->role === 'admin' || $admin->is_global_super_admin) {
                $adminLanding->assertOk();
            } else {
                $adminLanding->assertForbidden();
            }
            $this->post('https://remitova.co.ke/logout');
        }
    }

    public function test_admin_login_handles_non_bcrypt_password_hash_without_500(): void
    {
        $admin = $this->makeAdminUser();
        DB::table('users')->where('id', $admin->id)->update(['password' => 'legacy-plaintext-or-md5-hash']);

        $res = $this->from('https://remitova.co.ke/admin/login')
            ->post('https://remitova.co.ke/admin/login', [
                'email' => $admin->email,
                'password' => 'StrongAdminPass#2026',
            ]);

        $res->assertRedirect();
        $res->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_captcha_network_outage_does_not_throw_http_500(): void
    {
        if (! Schema::hasTable('captcha_settings')) {
            $this->markTestSkipped('captcha_settings table not present');
        }

        DB::table('captcha_settings')->updateOrInsert(
            ['form_key' => 'admin_login'],
            [
                'label' => 'Admin Login',
                'is_enabled' => true,
                'method' => 'turnstile',
                'min_submit_seconds' => 2,
                'v3_score_threshold' => 0.5,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        Setting::setValue('security.captcha_turnstile_secret_key', 'test-secret-key', 'security', 'string');

        Http::fake([
            'challenges.cloudflare.com/*' => static function () {
                throw new ConnectionException('DNS lookup failed');
            },
        ]);

        $request = Request::create('https://remitova.co.ke/admin/login', 'POST', [
            'cf-turnstile-response' => 'dummy-token',
        ]);

        $result = app(CaptchaService::class)->verify($request, 'admin_login');
        $this->assertFalse($result['passed']);
        $this->assertNotEmpty($result['message']);
    }

    public function test_dynamic_robots_manifest_security_txt_llms_and_redirects(): void
    {
        Setting::setValue(
            'seo.robots_txt',
            "User-agent: *\nDisallow: /admin/\n\nUser-agent: GPTBot\nDisallow: /\n\nSitemap: https://kenyaautodeals.co.ke/sitemap.xml\n",
            'seo',
            'text'
        );

        $robots = $this->get('https://remitova.co.ke/robots.txt');
        $robots->assertOk();
        $robots->assertSee('Sitemap: https://remitova.co.ke/sitemap.xml', false);
        $robots->assertDontSee('kenyaautodeals.co.ke', false);
        $robots->assertSee('GPTBot', false);

        // Register a hypothetical future primary domain alias to prove zero hardcoding
        $primary = Tenant::query()->where('is_primary', true)->first();
        if ($primary) {
            TenantDomain::query()->firstOrCreate(
                ['domain' => 'future-primary.example'],
                ['tenant_id' => $primary->id, 'is_primary' => false, 'dns_verified' => true, 'status' => 'active']
            );
            app(TenantManager::class)->clearDomainCache();

            $movedRobots = $this->get('https://future-primary.example/robots.txt');
            $movedRobots->assertOk();
            $movedRobots->assertSee('Sitemap: https://future-primary.example/sitemap.xml', false);
            $movedRobots->assertDontSee('remitova.co.ke', false);
        }

        $manifest = $this->get('https://remitova.co.ke/manifest.json');
        $manifest->assertOk();
        $json = $manifest->json();
        $this->assertIsArray($json['icons'] ?? null);
        foreach ($json['icons'] as $icon) {
            if (str_ends_with((string) ($icon['src'] ?? ''), '.svg')) {
                $this->assertSame('image/svg+xml', $icon['type'] ?? '');
            }
        }

        $sec = $this->get('https://remitova.co.ke/.well-known/security.txt');
        $sec->assertOk();
        $sec->assertSee('Canonical: https://remitova.co.ke/.well-known/security.txt', false);
        $sec->assertDontSee('noreply@kenyaautodeals.co.ke', false);

        $llms = $this->get('https://remitova.co.ke/llms.txt');
        $llms->assertOk();
        $llms->assertSee('https://remitova.co.ke', false);
        $llms->assertDontSee('noreply@kenyaautodeals.co.ke', false);
        $llms->assertDontSee('/contact-us', false);

        // /sitemap.xml is now a <sitemapindex> capped at 50 child sitemaps; the page URLs
        // themselves live in the paginated page sitemap, which is also capped at 50 URLs.
        $sitemapIndex = $this->get('https://remitova.co.ke/sitemap.xml');
        $sitemapIndex->assertOk();
        $sitemapIndex->assertSee('<sitemapindex', false);
        $sitemapIndex->assertSee('https://remitova.co.ke/sitemap-pages-1.xml', false);

        $sitemap = $this->get('https://remitova.co.ke/sitemap-pages-1.xml');
        $sitemap->assertOk();
        $sitemap->assertSee('https://remitova.co.ke/about</loc>', false);
        $sitemap->assertSee('https://remitova.co.ke/contact</loc>', false);
        $sitemap->assertDontSee('/about-us</loc>', false);
        $sitemap->assertDontSee('/contact-us</loc>', false);
        $this->assertLessThanOrEqual(50, substr_count($sitemap->getContent(), '<url>'));

        $this->get('https://remitova.co.ke/about-us')->assertStatus(301)->assertRedirect('/about');
        $this->get('https://remitova.co.ke/contact-us')->assertStatus(301)->assertRedirect('/contact');
        $this->get('https://remitova.co.ke/sell')->assertStatus(302)->assertRedirect('/services');
        $this->get('https://remitova.co.ke/finance')->assertStatus(302)->assertRedirect('/services');
    }

    public function test_cleanup_migration_cleans_primary_legacy_data_and_preserves_non_primary_tenants(): void
    {
        $primary = Tenant::query()->where('is_primary', true)->first();
        $this->assertNotNull($primary);

        // Seed a non-primary tenant with custom domain & settings that MUST NOT be modified
        $uganda = Tenant::query()->firstOrCreate(
            ['slug' => 'uganda-preserve-test'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'Remitova Uganda',
                'country_code' => 'UG',
                'country_name' => 'Uganda',
                'primary_domain' => 'uganda-preserve.test',
                'is_primary' => false,
                'status' => 'active',
                'default_currency' => 'UGX',
                'default_locale' => 'en',
                'timezone' => 'Africa/Kampala',
            ]
        );
        TenantDomain::query()->firstOrCreate(
            ['domain' => 'uganda-preserve.test'],
            ['tenant_id' => $uganda->id, 'is_primary' => true, 'dns_verified' => true, 'status' => 'active']
        );
        TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $uganda->id, 'group' => 'general', 'key' => 'app_url'],
            ['value' => 'https://uganda-preserve.test', 'type' => 'string']
        );
        TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $uganda->id, 'group' => 'seo', 'key' => 'robots_txt'],
            ['value' => "User-agent: *\nSitemap: https://uganda-preserve.test/sitemap.xml", 'type' => 'text']
        );

        // Seed stale legacy values on primary site + one explicit custom email that must survive
        Setting::setValue('general.app_url', 'https://motors.2bd.net', 'general', 'string');
        Setting::setValue('brand.email_noreply', 'noreply@kenyaautodeals.co.ke', 'brand', 'string');
        Setting::setValue('brand.email_primary', 'hello@kenyaautodeals.co.ke', 'brand', 'string');
        Setting::setValue('seo.robots_txt', "User-agent: *\nSitemap: https://kenyaautodeals.co.ke/sitemap.xml", 'seo', 'text');
        Setting::setValue('social.google_redirect_uri', 'https://motors.2bd.net/auth/google/callback', 'social_login', 'string');

        SeoSetting::query()->updateOrCreate(
            ['key' => 'home'],
            [
                'label' => 'Homepage',
                'meta_title' => 'Kenya Auto Deals — Buy & Sell Cars',
                'meta_description' => 'About Kenya Auto Deals Limited cars.',
                'robots' => 'index, follow',
            ]
        );

        Config::set('app.url', 'https://remitova.co.ke');
        $migration = require database_path('migrations/2026_12_06_000002_dynamic_domain_and_seo_cleanup.php');
        $migration->up();

        $this->assertNotSame('https://motors.2bd.net', Setting::getValue('general.app_url'));
        $this->assertStringNotContainsString('kenyaautodeals.co.ke', (string) Setting::getValue('brand.email_noreply'));
        // Explicit custom non-default email preserved
        $this->assertSame('hello@kenyaautodeals.co.ke', Setting::getValue('brand.email_primary'));
        $this->assertStringContainsString('{url}/sitemap.xml', (string) Setting::getValue('seo.robots_txt'));
        $this->assertSame('{url}/auth/google/callback', Setting::getValue('social.google_redirect_uri'));

        $homeSeo = SeoSetting::query()->where('key', 'home')->first();
        $this->assertStringNotContainsString('Kenya Auto Deals', (string) $homeSeo?->meta_title);
        $this->assertStringContainsString('Remitova Technologies Limited', (string) $homeSeo?->meta_description);

        // Non-primary tenant completely unchanged
        $uganda->refresh();
        $this->assertSame('uganda-preserve.test', $uganda->primary_domain);
        $this->assertSame(
            'https://uganda-preserve.test',
            TenantSetting::query()->where('tenant_id', $uganda->id)->where('group', 'general')->where('key', 'app_url')->value('value')
        );

        app(TenantManager::class)->clearDomainCache();
        $this->get('http://uganda-preserve.test/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: https://uganda-preserve.test/sitemap.xml', false);
    }

    public function test_support_admin_requires_explicit_password_and_captcha_forms_default_to_disabled(): void
    {
        $previousPassword = getenv('SUPPORT_ADMIN_PASSWORD');
        $hadEnvPassword = array_key_exists('SUPPORT_ADMIN_PASSWORD', $_ENV);
        $envPassword = $_ENV['SUPPORT_ADMIN_PASSWORD'] ?? null;
        $hadServerPassword = array_key_exists('SUPPORT_ADMIN_PASSWORD', $_SERVER);
        $serverPassword = $_SERVER['SUPPORT_ADMIN_PASSWORD'] ?? null;
        putenv('SUPPORT_ADMIN_PASSWORD');
        unset($_ENV['SUPPORT_ADMIN_PASSWORD'], $_SERVER['SUPPORT_ADMIN_PASSWORD']);

        try {
            $this->seed(\Database\Seeders\SupportAdminSeeder::class);
            $this->seed(\Database\Seeders\SupportAdminSeeder::class);

            $this->assertSame(0, User::query()->where('email', \Database\Seeders\SupportAdminSeeder::ADMIN_EMAIL)->count());
            $this->assertSame(count(\App\Services\CaptchaService::FORM_CATALOG), \App\Models\CaptchaSetting::query()->whereIn('form_key', array_keys(\App\Services\CaptchaService::FORM_CATALOG))->count());
            foreach (['admin_login', 'support_login', 'login', 'register', 'forgot_password', 'contact'] as $formKey) {
                $captcha = \App\Models\CaptchaSetting::query()->where('form_key', $formKey)->first();
                $this->assertNotNull($captcha, "Missing captcha_settings slot: {$formKey}");
                $this->assertSame('none', $captcha->method);
                $this->assertFalse((bool) $captcha->is_enabled);
            }
        } finally {
            if ($previousPassword !== false) {
                putenv('SUPPORT_ADMIN_PASSWORD='.$previousPassword);
            } else {
                putenv('SUPPORT_ADMIN_PASSWORD');
            }
            if ($hadEnvPassword) {
                $_ENV['SUPPORT_ADMIN_PASSWORD'] = $envPassword;
            }
            if ($hadServerPassword) {
                $_SERVER['SUPPORT_ADMIN_PASSWORD'] = $serverPassword;
            }
        }
    }

    public function test_future_non_primary_tenant_domain_uses_db_url_allows_auth_in_maintenance_and_passes_scam_scanner(): void
    {
        $zambia = Tenant::query()->create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Remitova Zambia',
            'slug' => 'remitova-zambia-future',
            'country_code' => 'ZM',
            'country_name' => 'Zambia',
            'primary_domain' => 'remitova-lusaka.test',
            'is_primary' => false,
            'status' => 'maintenance',
            'default_currency' => 'ZMW',
            'default_locale' => 'en',
            'timezone' => 'Africa/Lusaka',
        ]);
        TenantDomain::query()->create([
            'tenant_id' => $zambia->id,
            'domain' => 'remitova-lusaka.test',
            'is_primary' => true,
            'dns_verified' => true,
            'status' => 'active',
        ]);
        TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $zambia->id, 'group' => 'general', 'key' => 'app_url'],
            ['value' => 'https://remitova-lusaka.test', 'type' => 'string']
        );
        app(TenantManager::class)->clearDomainCache();

        // Auth & CAPTCHA refresh endpoints remain accessible even while the new tenant is in maintenance mode
        Config::set('session.domain', 'remitova.co.ke');
        $this->get('https://remitova-lusaka.test/admin/login')
            ->assertOk()
            ->assertSee('action="/admin/login"', false);
        $this->assertNull(config('session.domain'));

        $this->get('https://remitova-lusaka.test/support/login')
            ->assertOk()
            ->assertSee('action="/support/login"', false);

        $this->get('https://remitova-lusaka.test/forgot-password')
            ->assertOk()
            ->assertSee('action="/forgot-password"', false);

        $this->getJson('https://remitova-lusaka.test/captcha/refresh/admin_login')
            ->assertOk();

        // Global super admin can sign in on the new future tenant domain seamlessly
        $globalAdmin = $this->makeAdminUser(['role' => 'admin', 'is_global_super_admin' => true]);
        $this->post('https://remitova-lusaka.test/admin/login', [
            'email' => $globalAdmin->email,
            'password' => 'StrongAdminPass#2026',
        ])->assertRedirect();
        $this->get('https://remitova-lusaka.test/admin/remitova')->assertOk();
        $this->post('https://remitova-lusaka.test/logout');

        // Activate tenant and confirm robots.txt, sitemap.xml & security.txt strictly use DB domain
        $zambia->update(['status' => 'active']);
        app(TenantManager::class)->clearDomainCache();

        $this->get('http://remitova-lusaka.test/robots.txt')
            ->assertOk()
            ->assertSee('https://remitova-lusaka.test/sitemap.xml', false)
            ->assertDontSee('remitova.co.ke', false)
            ->assertDontSee('kenyaautodeals.co.ke', false);

        // Page URLs now live in the 50-URL page sitemap; the root is a tenant-scoped index.
        $this->get('http://remitova-lusaka.test/sitemap.xml')
            ->assertOk()
            ->assertSee('<sitemapindex', false)
            ->assertSee('https://remitova-lusaka.test/sitemap-pages-1.xml', false)
            ->assertDontSee('remitova.co.ke', false);

        $this->get('http://remitova-lusaka.test/sitemap-pages-1.xml')
            ->assertOk()
            ->assertSee('https://remitova-lusaka.test/services</loc>', false)
            ->assertDontSee('remitova.co.ke', false);

        $this->get('http://remitova-lusaka.test/.well-known/security.txt')
            ->assertOk()
            ->assertSee('Canonical: https://remitova-lusaka.test/.well-known/security.txt', false);

        $this->get('https://remitova-lusaka.test/register')
            ->assertOk()
            ->assertSee('action="/register"', false);

        // ScamScannerService dynamically trusts future tenant DB domains while still blocking external phishing
        if (Schema::hasTable('fraud_rules')) {
            DB::table('fraud_rules')->updateOrInsert(
                ['code' => 'SCAM_FAKE_ESCROW_LINK'],
                [
                    'name' => 'Suspicious External Payment Link',
                    'target_type' => 'message',
                    'pattern' => '/https?:\/\/(?!remitova\.co\.ke)[^\s]*(pay|mpesa|escrow|verify)/i',
                    'risk_weight' => 70,
                    'action' => 'block',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
            $scanner = app(\App\Services\ScamScannerService::class);
            $clean = $scanner->scan('Please complete payment at https://remitova-lusaka.test/checkout/pay', 'message');
            $this->assertSame('clean', $clean['verdict']);

            $phish = $scanner->scan('Send deposit to https://evil-phish.example/mpesa-pay right now', 'message');
            $this->assertSame('blocked', $phish['verdict']);
        }
    }
}
