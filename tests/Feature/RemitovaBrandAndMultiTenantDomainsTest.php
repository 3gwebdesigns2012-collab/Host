<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\TenantDomain;
use App\Models\User;
use App\Services\CountryContentSeederService;
use App\Support\BrandingConfig;
use App\Support\RemitovaBrandCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RemitovaBrandAndMultiTenantDomainsTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin',
            'email' => 'admin@remitova.co.ke',
            'phone' => '+254711000111',
            'county' => 'Nairobi',
            'password' => Hash::make('Secret@12345'),
            'role' => 'admin',
            'is_global_super_admin' => true,
            'is_verified' => true,
            'otp_verified_at' => now(),
            'email_verified_at' => now(),
            'must_change_password' => false,
            'must_confirm_otp_on_first_login' => false,
        ]);
    }

    public function test_primary_brand_defaults_to_remitova_in_footer(): void
    {
        Setting::clearCache();
        $site = BrandingConfig::site();

        $this->assertSame('Remitova', $site['trade_name']);
        $this->assertSame('Remitova Technologies Limited', $site['company_legal_name']);
        $this->assertSame(RemitovaBrandCatalog::PRIMARY_DOMAIN, $site['tenant_domain']);
        $this->assertSame('/images/logos/remitova-logo.png', $site['logo_path']);
        $this->assertSame('/images/logos/remitova-logo-dark.png', $site['logo_dark_path']);
        $this->assertSame('/images/logos/remitova-favicon.svg', $site['favicon_path']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Remitova')
            ->assertDontSee('Kenya Auto Deals')
            ->assertDontSee('voitures');
    }

    public function test_public_brand_contacts_and_logo_are_read_from_persisted_admin_settings(): void
    {
        Setting::setValue('general.site_name', 'Remitova Workspace', 'general', 'string');
        Setting::setValue('brand.trade_name', 'Remitova Workspace', 'brand', 'string');
        Setting::setValue('brand.email_primary', 'public-contact@example.test', 'brand', 'string');
        Setting::setValue('brand.phone_primary', '+254700111222', 'brand', 'string');
        Setting::setValue('brand.logo_path', '/images/logos/remitova-logo.png', 'brand', 'string');
        Setting::clearCache();

        $site = BrandingConfig::site();

        $this->assertSame('Remitova Workspace', $site['trade_name']);
        $this->assertSame('public-contact@example.test', $site['email_primary']);
        $this->assertSame('+254700111222', $site['phone_primary']);
        $this->assertSame('/images/logos/remitova-logo.png', $site['logo_path']);
        $this->assertFileExists(public_path('images/logos/remitova-logo.png'));
        $this->assertFileExists(public_path('images/logos/remitova-logo-dark.png'));
    }

    public function test_admin_can_save_company_name_and_registration_number_and_footer_displays_both(): void
    {
        $admin = $this->createSuperAdmin();
        $primaryTenant = Tenant::query()->where('is_primary', true)->first();
        if ($primaryTenant) {
            TenantBranding::query()->firstOrCreate(
                ['tenant_id' => $primaryTenant->id],
                ['brand_name' => 'Remitova']
            );
        }

        $this->actingAs($admin)
            ->get(route('admin.settings.brand'))
            ->assertOk()
            ->assertSee('Company Legal / Trading Name (Footer)')
            ->assertSee('Company Registration No. (Footer');

        $this->actingAs($admin)
            ->post(route('admin.settings.brand.save'), [
                'brand__trade_name' => 'Remitova',
                'brand__company_legal_name' => 'Remitova Technologies Limited',
                'brand__registration_number' => 'REM-2026-001',
                'brand__kra_pin' => 'P051999888K',
                'brand__tagline' => 'Innovate. Develop. Dominate.',
            ])
            ->assertRedirect();

        Setting::clearCache();

        $site = BrandingConfig::site();
        $this->assertSame('Remitova Technologies Limited', $site['company_legal_name']);
        $this->assertSame('REM-2026-001', $site['registration_number']);

        if ($primaryTenant) {
            $tb = TenantBranding::query()->where('tenant_id', $primaryTenant->id)->first();
            $this->assertSame('Remitova Technologies Limited', $tb?->legal_entity_name);
            $this->assertSame('REM-2026-001', $tb?->registration_number);
        }

        $this->get('/')
            ->assertOk()
            ->assertSee('Remitova Technologies Limited')
            ->assertSee('REM-2026-001');
    }

    public function test_active_markets_seed_remitova_domains_and_brand_assets(): void
    {
        $seeder = app(CountryContentSeederService::class);
        $seeder->seedCountries();
        $seeder->seedTenants();

        $markets = RemitovaBrandCatalog::markets();
        $this->assertCount(6, $markets);
        $this->assertCount(6, array_unique(array_column($markets, 'domain')));
        $this->assertSame(22, Country::query()->count());

        foreach (Country::query()->orderBy('sort_order')->get() as $country) {
            $code = $country->code;
            $tenant = Tenant::query()->where('country_code', $code)->first();
            $this->assertNotNull($tenant, "Missing tenant for {$code}");
            $this->assertStringStartsWith('remitova.', $tenant->primary_domain);

            $seeder->seedTenantCoreRecords($tenant);
            $tb = TenantBranding::query()->where('tenant_id', $tenant->id)->first();
            $this->assertNotNull($tb, "Missing tenant branding for {$code}");
            $this->assertSame('Remitova '.$tenant->country_name, $tb->brand_name);
            $this->assertSame('Remitova Technologies Limited', $tb->legal_entity_name);
            $this->assertSame('/images/logos/remitova-logo.png', $tb->logo_path);
            $this->assertSame('/images/logos/remitova-logo-dark.png', $tb->logo_dark_path);
            $this->assertSame('/images/logos/remitova-favicon.svg', $tb->favicon_path);
            $this->assertSame('/images/remitova-og.jpg', $tb->og_image_path);

            foreach (['remitova-logo.png', 'remitova-logo-dark.png', 'remitova-favicon.svg'] as $asset) {
                $abs = public_path('images/logos/'.$asset);
                $this->assertFileExists($abs, "Missing SVG asset: {$abs}");
                if (str_ends_with($asset, '.svg')) {
                    $svg = (string) file_get_contents($abs);
                    $this->assertStringContainsString('<svg', $svg);
                    $this->assertStringContainsString('</svg>', $svg);
                }
            }

            $domRow = TenantDomain::query()->where('domain', $tenant->primary_domain)->first();
            $this->assertNotNull($domRow, "Missing TenantDomain for {$tenant->primary_domain}");
            $this->assertTrue((bool) $domRow->is_primary);
        }

        $this->assertFileExists(public_path('images/logos/remitova-favicon.svg'));
        $this->assertFileExists(public_path('images/logo.png'));
    }

    public function test_admin_can_save_per_tenant_company_registration_number_and_overlay_applies(): void
    {
        $admin = $this->createSuperAdmin();
        $seeder = app(CountryContentSeederService::class);
        $seeder->seedCountries();
        $seeder->seedTenants();

        $ug = Tenant::query()->where('country_code', 'UG')->firstOrFail();
        $ug->update(['status' => 'active']);
        $seeder->seedTenantCoreRecords($ug);

        $this->actingAs($admin)
            ->get(route('admin.tenants.show', [$ug, 'tab' => 'branding']))
            ->assertOk()
            ->assertSee('name="registration_number"', false)
            ->assertSee('remitova.co.ug');

        $this->actingAs($admin)
            ->post(route('admin.tenants.branding.save', $ug), [
                'brand_name' => 'Remitova Uganda',
                'tagline' => 'Digital services, infrastructure and practical support.',
                'legal_entity_name' => 'Remitova Technologies Limited',
                'registration_number' => '8002000445511',
                'tax_pin' => '1019988776',
            ])
            ->assertRedirect();

        app()->instance('tenant', $ug->fresh('branding'));
        $resolved = BrandingConfig::site();

        $this->assertSame('Remitova Uganda', $resolved['trade_name']);
        $this->assertSame('Remitova Technologies Limited', $resolved['company_legal_name']);
        $this->assertSame('8002000445511', $resolved['registration_number']);
        $this->assertSame('1019988776', $resolved['kra_pin']);
        $this->assertSame('/images/logos/remitova-logo.png', $resolved['logo_path']);
        $this->assertSame('/images/logos/remitova-logo-dark.png', $resolved['logo_dark_path']);
    }
}
