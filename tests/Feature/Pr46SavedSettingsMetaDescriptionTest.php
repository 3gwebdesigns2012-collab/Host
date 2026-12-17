<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use App\Models\SeoSetting;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\TenantSeoConfig;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\TenantManager;
use App\Support\SeoMetaResolver;
use App\Support\SiteUrl;
use Database\Seeders\SeoSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr46SavedSettingsMetaDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private function makeSuperAdmin(): User
    {
        $primaryId = (int) (Tenant::query()->where('is_primary', true)->value('id') ?: 1);

        return User::query()->create([
            'tenant_id' => $primaryId,
            'name' => 'PR46 SEO Admin',
            'email' => 'pr46.seo.'.Str::lower(Str::random(6)).'@example.com',
            'phone' => '+254798000046',
            'role' => 'admin',
            'is_global_super_admin' => true,
            'is_verified' => true,
            'otp_verified_at' => now(),
            'account_verified_at' => now(),
            'email_verified_at' => now(),
            'must_change_password' => false,
            'must_confirm_otp_on_first_login' => false,
            'password' => Hash::make('SecretPass!2026'),
        ]);
    }

    private function ensurePrimaryTenant(): Tenant
    {
        $primary = Tenant::query()->where('is_primary', true)->first();
        if ($primary) {
            return $primary;
        }

        return Tenant::query()->create([
            'uuid' => (string) Str::uuid(),
            'slug' => 'kenya-primary',
            'name' => 'remitova.co.ke',
            'country_code' => 'KE',
            'country_name' => 'Kenya',
            'primary_domain' => 'remitova.co.ke',
            'is_primary' => true,
            'status' => 'active',
            'default_currency' => 'KES',
            'default_locale' => 'en',
            'timezone' => 'Africa/Nairobi',
        ]);
    }

    public function test_temporary_hostinger_preview_domain_never_leaks_into_brand_or_meta_tags(): void
    {
        $this->assertTrue(SiteUrl::isTemporaryHostingDomain('lightblue-wallaby-790514.hostingersite.com'));
        $this->assertTrue(SiteUrl::isTemporaryHostingDomain('https://www.lightblue-wallaby-790514.hostingersite.com/cars'));
        $this->assertFalse(SiteUrl::isTemporaryHostingDomain('remitova.co.ke'));
        $this->assertFalse(SiteUrl::isTemporaryHostingDomain('uganda.remitova.co.ug'));

        // Simulate stale Hostinger preview domain saved across DB rows before PR #46
        Setting::setValue('general.site_name', 'lightblue-wallaby-790514.hostingersite.com', 'general', 'string');
        Setting::setValue('brand.trade_name', 'Remitova Kenya', 'brand', 'string');

        SeoSetting::query()->updateOrCreate(
            ['key' => 'home'],
            [
                'label' => 'Homepage',
                'meta_title' => 'lightblue-wallaby-790514.hostingersite.com — Software, Cloud & IT Services in Kenya',
                'meta_description' => 'lightblue-wallaby-790514.hostingersite.com — Software, Cloud & IT Services in Kenya',
                'og_title' => 'lightblue-wallaby-790514.hostingersite.com — Software, Cloud & IT Services in Kenya',
                'og_description' => 'lightblue-wallaby-790514.hostingersite.com — Software, Cloud & IT Services in Kenya',
                'robots' => 'index, follow',
                'is_active' => true,
            ]
        );
        SeoMetaResolver::forgetCaches();

        $res = $this->get('/');
        $res->assertOk()
            ->assertDontSee('lightblue-wallaby-790514.hostingersite.com', false);
        $html = $res->getContent();
        $this->assertMatchesRegularExpression('/<title>[^<]*Remitova[^<]*<\/title>/i', $html);
        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]+"/i', $html);
        $this->assertMatchesRegularExpression('/<meta property="og:title" content="[^"]+"/i', $html);
        $this->assertMatchesRegularExpression('/<meta property="og:description" content="[^"]+"/i', $html);
        $this->assertMatchesRegularExpression('/<meta name="twitter:description" content="[^"]+"/i', $html);

        $this->get('/manifest.json')
            ->assertOk()
            ->assertDontSee('hostingersite.com', false);
    }

    public function test_already_saved_custom_meta_description_in_any_store_overrides_stale_seeded_home_row(): void
    {
        $primary = $this->ensurePrimaryTenant();
        Setting::setValue('brand.trade_name', 'remitova.co.ke', 'brand', 'string');

        // Seed stale factory home row containing the leaked Hostinger preview hostname
        SeoSetting::query()->updateOrCreate(
            ['key' => 'home'],
            [
                'label' => 'Homepage',
                'meta_title' => 'lightblue-wallaby-790514.hostingersite.com — Software, Cloud & IT Services in Kenya',
                'meta_description' => 'Browse verified cars across all 47 Kenyan counties or import direct from Japan, UK, UAE & Singapore with KRA duty calculator and e-signed PDF contracts.',
                'og_title' => 'lightblue-wallaby-790514.hostingersite.com — Software, Cloud & IT Services in Kenya',
                'og_description' => 'Browse verified cars across all 47 Kenyan counties or import direct from Japan, UK, UAE & Singapore with KRA duty calculator and e-signed PDF contracts.',
                'robots' => 'index, follow',
                'is_active' => true,
            ]
        );

        // 1. Custom saved value in `settings` (`seo.default_description`) — even when seo_settings.home
        //    was seeded with the title template or leaked Hostinger hostname in meta_description
        Setting::setValue('seo.default_title', 'Saved Settings Title — Voitures', 'seo', 'string');
        Setting::setValue('seo.default_description', 'Custom description stored in global settings table.', 'seo', 'text');
        SeoMetaResolver::forgetCaches($primary->id);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('hostingersite.com', false)
            ->assertSee('<title>Saved Settings Title — Voitures</title>', false)
            ->assertSee('<meta name="description" content="Custom description stored in global settings table.">', false)
            ->assertSee('<meta property="og:description" content="Custom description stored in global settings table.">', false)
            ->assertSee('<meta name="twitter:description" content="Custom description stored in global settings table.">', false);

        // Partial save (updating GA4 only on /admin/settings/seo-files) must not clobber saved home SEO
        TenantSeoConfig::query()->updateOrCreate(
            ['tenant_id' => $primary->id],
            [
                'default_meta_title' => 'remitova.co.ke — Verified Cars for Sale, Imports & Escrow in Kenya',
                'default_meta_description' => 'Buy and sell verified local & imported cars in Kenya on remitova.co.ke. Protected by Escrow, pre-purchase inspections & trusted dealers.',
            ]
        );
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin)->post(route('admin.settings.seo-files.config'), [
            'tenant_id' => $primary->id,
            'ga4_id' => 'G-TEST123456',
            'default_meta_title' => 'remitova.co.ke — Verified Cars for Sale, Imports & Escrow in Kenya',
            'default_meta_description' => 'Buy and sell verified local & imported cars in Kenya on remitova.co.ke. Protected by Escrow, pre-purchase inspections & trusted dealers.',
            'crawl_delay' => 1,
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('<meta name="description" content="Custom description stored in global settings table.">', false);

        // Reset global settings to factory default and verify `tenant_settings` (`group=seo`) wins
        Setting::setValue('seo.default_title', 'remitova.co.ke — Find Your Perfect Car in Kenya', 'seo', 'string');
        Setting::setValue('seo.default_description', 'Buy, sell, compare and finance verified new, foreign-used & locally used cars across all 47 Kenyan counties with M-Pesa & KRA import duty tools.', 'seo', 'text');
        TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $primary->id, 'group' => 'seo', 'key' => 'meta_description'],
            ['value' => 'Custom tenant_settings SEO description for Kenya.', 'type' => 'string', 'inherit_from_primary' => false]
        );
        SeoMetaResolver::forgetCaches($primary->id);

        $this->get('/')
            ->assertOk()
            ->assertSee('<meta name="description" content="Custom tenant_settings SEO description for Kenya.">', false);

        // Reset tenant_settings to factory default and verify `tenant_seo_configs` wins
        TenantSetting::query()->where('tenant_id', $primary->id)->where('group', 'seo')->where('key', 'meta_description')
            ->update(['value' => 'Browse verified cars, trusted dealerships & direct vehicle imports across Kenya. Pay in KES.']);
        TenantSeoConfig::query()->updateOrCreate(
            ['tenant_id' => $primary->id],
            [
                'default_meta_title' => 'Tenant SEO Config Title',
                'default_meta_description' => 'Custom tenant_seo_configs meta description takes effect on home.',
            ]
        );
        SeoMetaResolver::forgetCaches($primary->id);

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Tenant SEO Config Title</title>', false)
            ->assertSee('<meta name="description" content="Custom tenant_seo_configs meta description takes effect on home.">', false);
    }

    public function test_saving_meta_description_from_every_admin_seo_screen_enforces_live_output_and_syncs(): void
    {
        $primary = $this->ensurePrimaryTenant();
        $this->seed(SeoSettingsSeeder::class);
        $admin = $this->makeSuperAdmin();

        // Screen A: /admin/settings/seo global form
        $this->actingAs($admin)->post(route('admin.settings.seo.global'), [
            'default_title' => 'Global Form Title A',
            'default_description' => 'Saved via Global SEO form on /admin/settings/seo.',
            'crawl_delay' => 2,
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Global Form Title A</title>', false)
            ->assertSee('<meta name="description" content="Saved via Global SEO form on /admin/settings/seo.">', false)
            ->assertSee('<meta property="og:description" content="Saved via Global SEO form on /admin/settings/seo.">', false);

        // Subpage without its own SeoSetting row inherits saved site default description
        SeoSetting::query()->where('key', 'contact')->delete();
        $this->get('/contact')
            ->assertOk()
            ->assertSee('<meta name="description" content="Saved via Global SEO form on /admin/settings/seo.">', false);

        // Screen B: /admin/settings/seo-files per-tenant head config (including >260 char widened description)
        $longDesc = 'Saved via Per-Tenant SEO Files form with over two hundred sixty characters — verified local and imported cars across Nairobi, Mombasa, Kisumu, Nakuru, Eldoret & all 47 counties with escrow protection, NTSA logbook verification, KRA CRSP duty tool and e-signed PDF contracts.';
        $this->assertGreaterThan(260, mb_strlen($longDesc));
        $this->assertLessThanOrEqual(320, mb_strlen($longDesc));

        $this->actingAs($admin)->post(route('admin.settings.seo-files.config'), [
            'tenant_id' => $primary->id,
            'default_meta_title' => 'Per-Tenant Config Title B',
            'default_meta_description' => $longDesc,
            'crawl_delay' => 1,
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Per-Tenant Config Title B</title>', false)
            ->assertSee($longDesc);

        // Screen C: /admin/tenants/{tenant}?tab=seo
        $this->actingAs($admin)->post(route('admin.tenants.settings.save', $primary), [
            'group' => 'seo',
            'settings' => [
                'meta_title' => 'Tenant Tab Title C',
                'meta_description' => 'Saved via Country Tenant SEO tab.',
            ],
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Tenant Tab Title C</title>', false)
            ->assertSee('<meta name="description" content="Saved via Country Tenant SEO tab.">', false);

        // Screen D: /admin/settings/group/seo (inline settings group)
        $this->actingAs($admin)->post(route('admin.settings.save', ['group' => 'seo']), [
            'settings' => [
                'seo__default_title' => 'Inline Group Title D',
                'seo__default_description' => 'Saved via inline SEO settings group.',
            ],
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Inline Group Title D</title>', false)
            ->assertSee('<meta name="description" content="Saved via inline SEO settings group.">', false);

        // Screen E: /admin/settings/seo per-page home form (with distinct custom og_description)
        $homeSeo = SeoSetting::query()->where('key', 'home')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.settings.seo.page', $homeSeo), [
            'meta_title' => 'Homepage Override Title E',
            'meta_description' => 'Saved via per-page Homepage SEO override.',
            'og_description' => 'Custom WhatsApp card description E.',
            'schema_type' => 'AutoDealer',
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Homepage Override Title E</title>', false)
            ->assertSee('<meta name="description" content="Saved via per-page Homepage SEO override.">', false)
            ->assertSee('<meta property="og:description" content="Custom WhatsApp card description E.">', false);

        // Screen F: /admin/seo dashboard quick editor
        $this->actingAs($admin)->post(route('admin.seo.update'), [
            'key' => 'home',
            'label' => 'Homepage',
            'meta_title' => 'Dashboard SEO Title F',
            'meta_description' => 'Saved via Admin Dashboard SEO editor.',
        ])->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Dashboard SEO Title F</title>', false)
            ->assertSee('<meta name="description" content="Saved via Admin Dashboard SEO editor.">', false)
            ->assertSee('<meta property="og:description" content="Saved via Admin Dashboard SEO editor.">', false);

        // Re-running SeoSettingsSeeder must NOT overwrite admin-saved metadata
        $this->seed(SeoSettingsSeeder::class);
        $this->assertSame('Dashboard SEO Title F', $homeSeo->fresh()->meta_title);
        $this->assertSame('Saved via Admin Dashboard SEO editor.', $homeSeo->fresh()->meta_description);
    }

    public function test_non_primary_tenant_uses_its_own_saved_meta_and_migration_cleans_staging_hosts(): void
    {
        $primary = $this->ensurePrimaryTenant();

        $uganda = Tenant::query()->firstOrCreate(
            ['slug' => 'uganda-seo-pr46'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'voitures.co.ug',
                'country_code' => 'UG',
                'country_name' => 'Uganda',
                'primary_domain' => 'uganda-seo-pr46.test',
                'is_primary' => false,
                'status' => 'active',
                'default_currency' => 'UGX',
                'default_locale' => 'en',
                'timezone' => 'Africa/Kampala',
            ]
        );
        TenantDomain::query()->firstOrCreate(
            ['domain' => 'uganda-seo-pr46.test'],
            ['tenant_id' => $uganda->id, 'is_primary' => true, 'dns_verified' => true, 'status' => 'active']
        );

        TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $uganda->id, 'group' => 'seo', 'key' => 'meta_title'],
            ['value' => 'Voitures Uganda — Verified Kampala Cars', 'type' => 'string', 'inherit_from_primary' => false]
        );
        TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $uganda->id, 'group' => 'seo', 'key' => 'meta_description'],
            ['value' => 'Buy and import verified cars across Uganda in UGX.', 'type' => 'string', 'inherit_from_primary' => false]
        );

        // Primary has leaked Hostinger hostname in seo_settings + custom saved description in settings
        Setting::setValue('brand.trade_name', 'remitova.co.ke', 'brand', 'string');
        Setting::setValue('general.site_name', 'lightblue-wallaby-790514.hostingersite.com', 'general', 'string');
        Setting::setValue('seo.default_description', 'Official Remitova Kenya verified car marketplace description.', 'seo', 'text');

        SeoSetting::query()->updateOrCreate(
            ['key' => 'home'],
            [
                'label' => 'Homepage',
                'meta_title' => 'lightblue-wallaby-790514.hostingersite.com — Software, Cloud & IT Services in Kenya',
                'meta_description' => 'Browse verified cars across all 47 Kenyan counties or import direct from Japan, UK, UAE & Singapore with KRA duty calculator and e-signed PDF contracts.',
                'og_title' => 'lightblue-wallaby-790514.hostingersite.com — Software, Cloud & IT Services in Kenya',
                'og_description' => 'Browse verified cars across all 47 Kenyan counties or import direct from Japan, UK, UAE & Singapore with KRA duty calculator and e-signed PDF contracts.',
                'robots' => 'index, follow',
                'is_active' => true,
            ]
        );

        $migration = require database_path('migrations/2026_12_07_000001_clean_staging_host_and_sync_seo_meta.php');
        $migration->up();

        $this->assertSame('remitova.co.ke', Setting::getValue('general.site_name'));
        $homeSeo = SeoSetting::query()->where('key', 'home')->firstOrFail();
        $this->assertStringNotContainsString('hostingersite.com', (string) $homeSeo->meta_title);
        $this->assertSame('Official Remitova Kenya verified car marketplace description.', $homeSeo->meta_description);
        $this->assertSame(
            'Official Remitova Kenya verified car marketplace description.',
            TenantSeoConfig::query()->where('tenant_id', $primary->id)->value('default_meta_description')
        );

        // Uganda tenant stays completely isolated from Kenya's primary description
        app(TenantManager::class)->clearDomainCache();
        $this->get('http://uganda-seo-pr46.test/')
            ->assertOk()
            ->assertSee('<title>Voitures Uganda — Verified Kampala Cars</title>', false)
            ->assertSee('<meta name="description" content="Buy and import verified cars across Uganda in UGX.">', false)
            ->assertDontSee('Official Remitova Kenya', false);
    }
}
