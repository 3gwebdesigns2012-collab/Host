<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Country;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\TenantAiBrandSuggestion;
use App\Models\TenantBranding;
use App\Models\TenantCurrency;
use App\Models\TenantDomain;
use App\Models\TenantLanguage;
use App\Models\TenantLegalPage;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use App\Services\CountryContentSeederService;
use App\Services\TenantAiBrandingService;
use App\Services\TenantManager;
use App\Services\TenantProvisioningService;
use Database\Seeders\CountriesSeeder;
use Database\Seeders\TenantsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Pr29MultiTenancySupportStaffAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $overrides = []): User
    {
        static $seq = 1;
        $seq++;

        return User::create(array_merge([
            'tenant_id' => 1,
            'name' => 'Test User '.$seq,
            'email' => "pr29_user_{$seq}@example.test",
            'password' => Hash::make('Password#2026'),
            'role' => 'user',
            'status' => 'active',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'is_verified' => true,
        ], $overrides));
    }

    private function createBlogPostForTenant(int $tenantId, User $author, string $title, string $slug): BlogPost
    {
        return BlogPost::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'author_id' => $author->id,
            'title' => $title,
            'slug' => $slug,
            'category' => 'Cloud & Infrastructure',
            'excerpt' => 'Practical guidance for secure cloud operations.',
            'content' => '<p>Document access, recovery and ownership before a cloud migration.</p>',
            'is_published' => false,
            'published_at' => null,
        ]);
    }

    public function test_primary_kenya_tenant_is_auto_seeded_by_migration(): void
    {
        $primary = Tenant::query()->find(1);
        $this->assertNotNull($primary);
        $this->assertSame('kenya', $primary->slug);
        $this->assertSame('KE', $primary->country_code);
        $this->assertTrue((bool) $primary->is_primary);
        $this->assertSame('active', $primary->status);
    }

    public function test_get_admin_redirects_to_admin_dashboard_and_careers_email_typo_is_fixed(): void
    {
        $admin = $this->createUser(['role' => 'admin', 'is_global_super_admin' => true]);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertRedirect('/admin/remitova');

        $seederCode = file_get_contents(database_path('seeders/CareersPageSeeder.php'));
        $this->assertStringNotContainsString('kenyaautodealers.co.ke', (string) $seederCode);
        $this->assertStringContainsString('Build the Future of Digital Services with Remitova', (string) $seederCode);
    }

    public function test_support_staff_can_access_listings_users_and_tickets_but_is_blocked_from_settings_payments_and_tenants(): void
    {
        $support = $this->createUser(['role' => 'support', 'name' => 'Support Agent']);
        $buyer = $this->createUser(['role' => 'user', 'name' => 'Regular Buyer']);
        $admin = $this->createUser(['role' => 'admin', 'name' => 'Boss Admin', 'is_global_super_admin' => true]);

        $ticket = SupportTicket::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'ticket_no' => 'TKT-PR29-001',
            'user_id' => $buyer->id,
            'subject' => 'Need help approving listing',
            'category' => 'listings',
            'priority' => 'high',
            'sla_hours' => 4,
            'status' => 'open',
            'message' => 'Please help verify my listing.',
        ]);

        // Support staff use the scoped support desk and permitted account tools, not the admin overview.
        $this->actingAs($support)
            ->get('/admin/support-ops')
            ->assertOk()
            ->assertSee('Support Staff Desk')
            ->assertDontSee('Export Revenue CSV');

        $this->actingAs($support)->get('/admin/users')->assertOk();
        $this->actingAs($support)->get('/admin/support-ops')->assertOk()->assertSee('TKT-PR29-001');

        // Support staff CAN assign & reply/resolve ticket
        $this->actingAs($support)
            ->post(route('admin.ops.support.assign', $ticket))
            ->assertRedirect();
        $this->assertSame($support->id, $ticket->fresh()->assigned_admin_id);

        $this->actingAs($support)
            ->post(route('admin.ops.support.resolve', $ticket), [
                'reply_body' => 'Your listing has been reviewed and verified.',
                'status' => 'resolved',
            ])
            ->assertRedirect();
        $this->assertSame('resolved', $ticket->fresh()->status);

        // Support staff CANNOT access settings, payments, transactions, packages, roles, cron, backups, revenue export, or tenants
        foreach ([
            '/admin/settings',
            '/admin/settings/payments',
            '/admin/transactions',
            '/admin/subscriptions',
            '/admin/payouts',
            '/admin/revenue/export',
            '/admin/tenants',
            '/admin/tenants/create',
            '/admin/cron-jobs',
            '/admin/menus',
            '/admin/roles',
        ] as $forbiddenUrl) {
            $resp = $this->actingAs($support)->get($forbiddenUrl);
            if ($resp->isRedirect()) {
                $redirectPath = parse_url((string) $resp->headers->get('Location'), PHP_URL_PATH);
                $redirectResponse = $this->actingAs($support)->get((string) $redirectPath);
                $this->assertContains($redirectResponse->getStatusCode(), [403, 404], "Support must not reach the redirect target for {$forbiddenUrl}.");
                continue;
            }
            $this->assertContains($resp->getStatusCode(), [403, 404], "Expected 403/404 for support on {$forbiddenUrl}, got {$resp->getStatusCode()}");
            if ($resp->getStatusCode() !== 404) {
                $resp->assertForbidden();
            }
        }
        $this->actingAs($support)->post('/admin/settings/general', [])->assertForbidden();

        // Support staff CANNOT modify or suspend an Administrator account
        $this->actingAs($support)
            ->patch(route('admin.users.suspend', $admin->id), ['reason' => 'Unauthorized attempt'])
            ->assertForbidden();
        $this->assertSame('active', $admin->fresh()->status);

        // Support staff CANNOT promote a regular user to admin
        $this->actingAs($support)
            ->put(route('admin.users.update', $buyer->id), [
                'name' => $buyer->name,
                'email' => $buyer->email,
                'role' => 'admin',
                'status' => 'active',
                'kyc_status' => 'verified',
            ])
            ->assertForbidden();
        $this->assertSame('user', $buyer->fresh()->role);
    }

    public function test_countries_and_tenants_seeders_create_all_22_markets_with_only_kenya_active(): void
    {
        $this->seed(CountriesSeeder::class);
        $this->seed(TenantsSeeder::class);

        $this->assertSame(22, Country::query()->count());
        $this->assertSame(22, Tenant::query()->count());
        $this->assertSame(1, Tenant::query()->where('status', 'active')->count());
        $this->assertSame('KE', Tenant::query()->where('status', 'active')->value('country_code'));

        // Arabic RTL markets flagged correctly (Egypt defaults to ar RTL; Morocco includes ar RTL option)
        $this->assertTrue((bool) Country::query()->where('code', 'EG')->value('is_rtl'));
        $maLangs = (array) Country::query()->where('code', 'MA')->firstOrFail()->languages_json;
        $this->assertTrue(collect($maLangs)->contains(fn ($l) => ($l['code'] ?? '') === 'ar' && ! empty($l['rtl'])));
    }

    public function test_13_step_wizard_provisions_tenant_branding_gateways_currencies_languages_and_admin(): void
    {
        $this->seed(CountriesSeeder::class);
        $superAdmin = $this->createUser(['role' => 'admin', 'is_global_super_admin' => true]);

        $this->actingAs($superAdmin)->get('/admin/tenants')->assertOk();
        $this->actingAs($superAdmin)->get('/admin/tenants/create')->assertOk()->assertSee('13-Step');

        $resp = $this->actingAs($superAdmin)->post(route('admin.tenants.store'), [
            'country_code' => 'UG',
            'name' => 'Uganda Auto Deals',
            'slug' => 'uganda-live',
            'primary_domain' => 'ugandaautodeals.ug',
            'additional_domains' => 'cars.ugandaautodeals.ug',
            'status' => 'active',
            'subscription_plan' => 'enterprise',
            'default_currency' => 'UGX',
            'currency_name' => 'Ugandan Shilling',
            'currency_symbol' => 'UGX',
            'exchange_rate_to_usd' => 3700,
            'brand_name' => 'Pearl Auto Uganda',
            'tagline' => 'Trusted Cars Across Uganda',
            'primary_color' => '#111827',
            'secondary_color' => '#fcdc04',
            'accent_color' => '#d90000',
            'mark_dns_verified' => '1',
            'gateways' => ['mtn_momo', 'airtel_money', 'flutterwave'],
            'languages' => ['en', 'sw', 'lg'],
            'seed_sample_data' => '1',
            'admin_name' => 'Sarah Nakato',
            'admin_email' => 'sarah@ugandaautodeals.ug',
        ]);

        $ugTenant = Tenant::query()->where('slug', 'uganda-live')->first();
        $this->assertNotNull($ugTenant);
        $resp->assertRedirect(route('admin.tenants.show', $ugTenant));

        // Verify branding, domains, currencies, gateways, languages, legal pages, AI suggestions, and tenant-locked admin
        $this->assertSame('Pearl Auto Uganda', $ugTenant->branding->brand_name);
        $this->assertTrue(TenantDomain::query()->where('tenant_id', $ugTenant->id)->where('domain', 'ugandaautodeals.ug')->exists());
        $this->assertTrue(TenantDomain::query()->where('tenant_id', $ugTenant->id)->where('domain', 'cars.ugandaautodeals.ug')->exists());
        $this->assertTrue(TenantCurrency::query()->where('tenant_id', $ugTenant->id)->where('currency_code', 'UGX')->exists());
        $this->assertTrue(TenantCurrency::query()->where('tenant_id', $ugTenant->id)->where('currency_code', 'USD')->exists());
        $this->assertTrue(TenantPaymentGateway::query()->where('tenant_id', $ugTenant->id)->where('gateway_slug', 'mtn_momo')->exists());
        $this->assertTrue(TenantLanguage::query()->where('tenant_id', $ugTenant->id)->where('language_code', 'lg')->exists());
        $this->assertGreaterThanOrEqual(3, TenantLegalPage::query()->where('tenant_id', $ugTenant->id)->count());
        $this->assertGreaterThan(0, TenantAiBrandSuggestion::query()->where('tenant_id', $ugTenant->id)->count());

        $countryAdmin = User::query()->where('email', 'sarah@ugandaautodeals.ug')->first();
        $this->assertNotNull($countryAdmin);
        $this->assertSame($ugTenant->id, (int) $countryAdmin->tenant_id);
        $this->assertFalse($countryAdmin->isGlobalSuperAdmin());

        // Country-locked admin MUST change temp password first, and even after changing MUST NOT access global /admin/tenants
        $this->assertTrue((bool) $countryAdmin->must_change_password);
        $countryAdmin->update(['must_change_password' => false]);
        $this->actingAs($countryAdmin)->get('/admin/tenants')->assertForbidden();

        // Clone tenant works without Undefined array key bug
        $cloned = app(TenantProvisioningService::class)->cloneTenant(
            $ugTenant,
            'Tanzania Auto Deals',
            'tanzania-clone',
            'tanzaniaautodeals.co.tz',
            'TZ',
            $superAdmin
        );
        $this->assertSame('tanzania-clone', $cloned->slug);
        $this->assertSame('TZ', $cloned->country_code);
    }

    public function test_strict_cross_tenant_data_and_seo_isolation(): void
    {
        $this->seed(CountriesSeeder::class);
        $superAdmin = $this->createUser(['role' => 'admin', 'is_global_super_admin' => true]);

        $res = app(TenantProvisioningService::class)->createFromWizard([
            'country_code' => 'UG',
            'name' => 'Remitova Uganda',
            'slug' => 'uganda-iso',
            'primary_domain' => 'uganda-iso.test',
            'status' => 'active',
            'brand_name' => 'Remitova Uganda',
            'tagline' => 'Digital services for growing teams.',
            'mark_dns_verified' => true,
            'seed_sample_data' => false,
        ], $superAdmin);
        $ug = $res['tenant'];

        $keAuthor = $this->createUser(['tenant_id' => 1, 'role' => 'user']);
        $ugAuthor = $this->createUser(['tenant_id' => $ug->id, 'role' => 'user']);
        $this->createBlogPostForTenant(1, $keAuthor, 'Kenya Cloud Operations Guide', 'kenya-cloud-operations-guide');
        $this->createBlogPostForTenant($ug->id, $ugAuthor, 'Uganda Cloud Operations Guide', 'uganda-cloud-operations-guide');

        // Domain resolution + tenant-scoped IT newsroom isolation.
        $tm = app(TenantManager::class);
        $tm->setCurrent($ug);
        $ugSlugs = BlogPost::query()->pluck('slug')->all();
        $this->assertContains('uganda-cloud-operations-guide', $ugSlugs);
        $this->assertNotContains('kenya-cloud-operations-guide', $ugSlugs);

        $tm->setCurrent(Tenant::find(1));
        $keSlugs = BlogPost::query()->pluck('slug')->all();
        $this->assertContains('kenya-cloud-operations-guide', $keSlugs);
        $this->assertNotContains('uganda-cloud-operations-guide', $keSlugs);

        // Legacy automotive sitemap is retired; the tenant service sitemap remains live.
        $legacySitemap = $this->get('http://uganda-iso.test/sitemap-cars.xml');
        $legacySitemap->assertRedirect();
        $this->assertSame('/sitemap.xml', parse_url((string) $legacySitemap->headers->get('Location'), PHP_URL_PATH));
        $sitemapResp = $this->get('http://uganda-iso.test/sitemap-services.xml');
        $sitemapResp->assertOk()->assertHeader('X-Tenant-Slug', 'uganda-iso');

        $robotsResp = $this->get('http://uganda-iso.test/robots.txt');
        $robotsResp->assertOk()->assertSee('https://uganda-iso.test/sitemap.xml');

        $manifestResp = $this->get('http://uganda-iso.test/manifest.json');
        $manifestResp->assertOk()->assertJsonFragment(['name' => 'Remitova Uganda']);

        $legalResp = $this->get('http://uganda-iso.test/legal/privacy');
        $legalResp->assertOk()
            ->assertSee('<link rel="canonical" href="https://uganda-iso.test/legal/privacy">', false)
            ->assertSee('Uganda');
    }

    public function test_encrypted_payment_gateway_credentials_and_tenant_webhook_isolation(): void
    {
        $this->seed(CountriesSeeder::class);
        $superAdmin = $this->createUser(['role' => 'admin', 'is_global_super_admin' => true]);
        $ug = app(TenantProvisioningService::class)->createFromWizard([
            'country_code' => 'UG',
            'name' => 'Uganda Pay',
            'slug' => 'uganda-pay',
            'primary_domain' => 'uganda-pay.test',
            'status' => 'active',
            'mark_dns_verified' => true,
            'gateways' => ['mtn_momo'],
            'seed_sample_data' => false,
        ], $superAdmin)['tenant'];

        $this->actingAs($superAdmin)->post(route('admin.tenants.gateways.save', $ug), [
            'gateway_slug' => 'mtn_momo',
            'public_key' => 'pk_live_ug_12345678',
            'secret_key' => 'sk_live_ug_topsecret_999',
            'merchant_id' => 'MOMO-UG-77',
            'is_active' => '1',
            'is_default' => '1',
            'is_test_mode' => '1',
        ])->assertRedirect();

        $gw = TenantPaymentGateway::query()->where('tenant_id', $ug->id)->where('gateway_slug', 'mtn_momo')->firstOrFail();
        // Raw DB column MUST NOT contain plaintext secret
        $this->assertStringNotContainsString('sk_live_ug_topsecret_999', (string) $gw->credentials_encrypted);
        $this->assertSame('sk_live_ug_topsecret_999', $gw->getDecryptedCredentials()['secret_key'] ?? null);
        $this->assertStringContainsString('***', $gw->maskedCredentials()['secret_key'] ?? '');
        $this->assertStringNotContainsString('topsecret', $gw->maskedCredentials()['secret_key'] ?? '');

        // Unsigned webhook is rejected with 401 when webhook_secret is configured
        $this->postJson('/api/v1/tenants/uganda-pay/gateways/mtn_momo/webhook', ['event' => 'charge.success'])
            ->assertStatus(401);

        // Signed tenant-isolated webhook succeeds for configured gateway and 404s for another tenant
        $webhookPayload = json_encode(['event' => 'charge.success']);
        $webhookSig = hash_hmac('sha256', (string) $webhookPayload, (string) $gw->webhook_secret);
        $this->call(
            'POST',
            '/api/v1/tenants/uganda-pay/gateways/mtn_momo/webhook',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_SIGNATURE' => $webhookSig],
            $webhookPayload
        )->assertOk()
            ->assertJson(['ok' => true, 'tenant' => 'uganda-pay', 'gateway' => 'mtn_momo']);

        $this->postJson('/api/v1/tenants/kenya/gateways/mtn_momo/webhook', ['event' => 'charge.success'])
            ->assertNotFound();
    }

    public function test_ai_branding_studio_and_rtl_language_support(): void
    {
        $this->seed(CountriesSeeder::class);
        $superAdmin = $this->createUser(['role' => 'admin', 'is_global_super_admin' => true]);
        $eg = app(TenantProvisioningService::class)->createFromWizard([
            'country_code' => 'EG',
            'name' => 'Egypt Auto Deals',
            'slug' => 'egypt-rtl',
            'primary_domain' => 'egypt-rtl.test',
            'status' => 'active',
            'default_locale' => 'ar',
            'languages' => ['ar', 'en'],
            'mark_dns_verified' => true,
            'seed_sample_data' => false,
        ], $superAdmin)['tenant'];

        $ai = app(TenantAiBrandingService::class);
        $this->assertCount(20, $ai->suggestBrandNames('Egypt'));
        $this->assertCount(10, $ai->suggestTaglines('Egypt', 'Egypt Auto Deals'));
        $this->assertCount(5, $ai->suggestPalettes($eg->country));

        $zipPath = $ai->buildBrandAssetsZip($eg);
        $this->assertFileExists($zipPath);
        @unlink($zipPath);

        // Legal page on Arabic Egypt domain renders dir="rtl"
        $this->get('http://egypt-rtl.test/legal/terms')
            ->assertOk()
            ->assertSee('dir="rtl"', false);

        // Tenant status gate renders branded coming_soon page on inactive/coming_soon tenant
        $eg->update(['status' => 'coming_soon']);
        app(TenantManager::class)->clearDomainCache();
        $this->get('http://egypt-rtl.test/legal/terms')
            ->assertStatus(503)
            ->assertSee('Launching Soon');
    }
}
