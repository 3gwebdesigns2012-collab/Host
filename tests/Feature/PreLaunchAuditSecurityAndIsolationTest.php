<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\CmsPage;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class PreLaunchAuditSecurityAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $slug, string $currency = 'KES', bool $primary = false): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => ucfirst($slug).' Auto Deals',
            'slug' => $slug,
            'country_code' => $primary ? 'KE' : 'UG',
            'country_name' => $primary ? 'Kenya' : 'Uganda',
            'primary_domain' => "{$slug}.example.test",
            'default_currency' => $currency,
            'default_locale' => 'en',
            'timezone' => 'Africa/Nairobi',
            'is_primary' => $primary,
            'status' => 'active',
        ]);
    }

    public function test_admin_tenant_show_view_contains_csrf_on_ai_brand_apply_form(): void
    {
        $blade = file_get_contents(resource_path('views/admin/tenants/show.blade.php'));
        $this->assertIsString($blade);
        $this->assertMatchesRegularExpression(
            '/action="\{\{\s*route\(\'admin\.tenants\.ai-brand\.apply\',\s*\$tenant\)\s*\}\}"[^>]*>\s*@csrf/s',
            $blade
        );
    }

    public function test_secondary_tenant_does_not_inherit_primary_ga4_tracking_id(): void
    {
        config()->set('services.analytics.ga4_id', 'G-PRIMARYONLY99');
        $ke = $this->createTenant('kenya-ga4', 'KES', true);
        $ug = $this->createTenant('uganda-ga4', 'UGX', false);
        app(TenantManager::class)->clearDomainCache();

        $ugResp = $this->get("http://{$ug->primary_domain}/");
        $ugResp->assertOk();
        $ugResp->assertDontSee('G-PRIMARYONLY99', false);

        $keResp = $this->get("http://{$ke->primary_domain}/");
        $keResp->assertOk();
        $keResp->assertSee('G-PRIMARYONLY99', false);
    }

    public function test_retired_google_shopping_feed_is_not_exposed_after_the_it_services_migration(): void
    {
        $this->get('/feeds/google-shopping.xml')->assertNotFound();
    }

    public function test_cms_page_cache_key_is_namespaced_per_tenant(): void
    {
        Cache::flush();
        $ke = $this->createTenant('kenya-cms', 'KES', true);
        $ug = $this->createTenant('uganda-cms', 'UGX', false);

        app(TenantManager::class)->setCurrent($ke);
        CmsPage::create([
            'tenant_id' => $ke->id,
            'page_key' => 'about-us-audit',
            'title' => 'About Kenya Audit',
            'slug' => 'about-us-audit',
            'content' => '<p>Kenya content</p>',
            'is_published' => true,
        ]);

        $loaded = CmsPage::forKey('about-us-audit');
        $this->assertNotNull($loaded);
        $this->assertTrue(Cache::has("tenant:{$ke->id}:cms_page_about-us-audit"));
        $this->assertFalse(Cache::has("tenant:{$ug->id}:cms_page_about-us-audit"));
    }

    public function test_tenant_gateway_webhook_enforces_hmac_signature_when_secret_is_set(): void
    {
        $tenant = $this->createTenant('ke-webhook', 'KES', true);
        $secret = 'whsec_test_secret_123456';

        TenantPaymentGateway::create([
            'tenant_id' => $tenant->id,
            'gateway_slug' => 'paystack',
            'display_name' => 'Paystack',
            'provider' => 'paystack',
            'is_active' => true,
            'is_test_mode' => true,
            'priority' => 1,
            'webhook_secret' => $secret,
        ]);

        $payload = json_encode(['event' => 'charge.success', 'reference' => 'REF-001']);

        // Missing signature -> 401
        $this->call(
            'POST',
            "/api/v1/tenants/{$tenant->slug}/gateways/paystack/webhook",
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $payload
        )->assertStatus(401);

        // Wrong signature -> 401
        $this->call(
            'POST',
            "/api/v1/tenants/{$tenant->slug}/gateways/paystack/webhook",
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_SIGNATURE' => 'deadbeef'],
            $payload
        )->assertStatus(401);

        // Valid HMAC-SHA256 signature -> 200
        $validSig = hash_hmac('sha256', (string) $payload, $secret);
        $this->call(
            'POST',
            "/api/v1/tenants/{$tenant->slug}/gateways/paystack/webhook",
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_SIGNATURE' => $validSig],
            $payload
        )->assertOk()->assertJson(['ok' => true]);
    }

    public function test_sync_currencies_rejects_ssrf_metadata_endpoint(): void
    {
        $admin = User::create([
            'name' => 'Audit Admin',
            'email' => 'audit-admin@kenyaautodeals.co.ke',
            'password' => Hash::make('StrongPass!2026'),
            'role' => 'admin',
            'is_verified' => true,
            'otp_verified_at' => now(),
        ]);

        Setting::updateOrCreate(
            ['key' => 'api.fx_api_endpoint'],
            ['group' => 'api', 'value' => 'http://169.254.169.254/latest/meta-data/', 'type' => 'string']
        );
        Setting::clearCache();

        $resp = $this->actingAs($admin)->post(route('admin.settings.currencies.sync'));
        $resp->assertRedirect();
        $resp->assertSessionHas('error');
    }

    public function test_auth_routes_apply_rate_limiting_middleware(): void
    {
        $routes = app('router')->getRoutes();

        $twoFactor = $routes->getByName('two-factor.verify');
        $this->assertNotNull($twoFactor);
        $this->assertContains('throttle:6,1', $twoFactor->gatherMiddleware());

        $reset = $routes->getByName('password.update');
        $this->assertNotNull($reset);
        $this->assertContains('throttle:6,1', $reset->gatherMiddleware());

        $apiLogin = $routes->match(Request::create('/api/v1/auth/login', 'POST'));
        $this->assertContains('throttle:10,1', $apiLogin->gatherMiddleware());

        $apiRegister = $routes->match(Request::create('/api/v1/auth/register', 'POST'));
        $this->assertContains('throttle:8,1', $apiRegister->gatherMiddleware());
    }

    public function test_config_app_exposes_seed_profile_and_session_encrypt_defaults_true(): void
    {
        $this->assertNotEmpty(config('app.seed_profile'));
        $this->assertTrue((bool) config('session.encrypt'));
    }

    public function test_homepage_does_not_leak_conversion_widget_js_outside_script_tags(): void
    {
        $resp = $this->get('/');
        $resp->assertOk();

        $html = (string) $resp->getContent();
        $withoutScripts = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);

        $this->assertStringNotContainsString('this.waitlistOpen = false', $withoutScripts);
        $this->assertStringNotContainsString('claimExit()', $withoutScripts);
        $this->assertStringNotContainsString('tickerItems: [', $withoutScripts);
        $this->assertStringNotContainsString('x-data="window.kadConversionWidget(window.__kadConvWidgetCfg)"', $withoutScripts);
    }

    public function test_guest_menu_surfaces_careers_even_with_legacy_seeded_rows_and_respects_admin_disable(): void
    {
        \App\Models\NavigationMenuItem::query()->delete();
        \App\Models\NavigationMenuItem::create([
            'location' => 'header',
            'label' => 'Home',
            'url' => '/',
            'route_name' => 'home',
            'sort_order' => 1,
            'is_active' => true,
            'visibility' => 'all',
        ]);
        \App\Models\NavigationMenuItem::create([
            'location' => 'drawer',
            'group_label' => 'Marketplace',
            'label' => 'Browse Vehicles',
            'url' => '/cars',
            'route_name' => 'cars.index',
            'sort_order' => 1,
            'is_active' => true,
            'visibility' => 'all',
        ]);
        \App\Models\NavigationMenuItem::clearCache();

        // Legacy table lacks a careers row -> guest still sees /careers in header & drawer
        $headerRoutes = \App\Models\NavigationMenuItem::forLocation('header', null)->pluck('route_name')->all();
        $drawerRoutes = \App\Models\NavigationMenuItem::forLocation('drawer', null)->pluck('route_name')->all();
        $this->assertContains('careers', $headerRoutes);
        $this->assertContains('careers', $drawerRoutes);
        $this->assertContains('trust.center', $drawerRoutes);

        // If an admin explicitly creates & disables careers, it remains hidden
        \App\Models\NavigationMenuItem::create([
            'location' => 'header',
            'label' => 'Careers',
            'url' => '/careers',
            'route_name' => 'careers',
            'sort_order' => 10,
            'is_active' => false,
            'visibility' => 'all',
        ]);
        \App\Models\NavigationMenuItem::clearCache();
        $headerAfterDisable = \App\Models\NavigationMenuItem::forLocation('header', null)->pluck('route_name')->all();
        $this->assertNotContains('careers', $headerAfterDisable);
    }

    public function test_admin_can_edit_business_address_maps_url_and_regional_offices(): void
    {
        $admin = User::create([
            'name' => 'Brand Admin',
            'email' => 'brand-admin@kenyaautodeals.co.ke',
            'password' => Hash::make('StrongPass!2026'),
            'role' => 'admin',
            'is_verified' => true,
            'otp_verified_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.settings.brand.save'), [
            'brand__trade_name' => 'Kenya Auto Deals',
            'brand__phone_primary' => '+254710496209',
            'brand__email_primary' => 'hello@kenyaautodeals.co.ke',
            'brand__physical_address' => 'Kilimani Trade Tower, Floor 5, Nairobi',
            'brand__postal_address' => 'P.O. Box 12345-00100, Nairobi',
            'brand__county' => 'Nairobi',
            'brand__working_hours' => 'Mon–Sat: 8:00 AM – 6:30 PM',
            'brand__maps_url' => 'https://maps.google.com/?q=-1.2921,36.8219',
            'offices_submitted' => '1',
            'offices' => [
                [
                    'city' => 'Nairobi — Kilimani',
                    'label' => 'Head Office',
                    'address' => 'Kilimani Trade Tower, Floor 5',
                    'phone' => '+254710496209',
                    'whatsapp' => '+254710496209',
                    'email' => 'nairobi@kenyaautodeals.co.ke',
                    'hours' => 'Mon–Sat: 8am–6pm',
                    'maps_url' => 'https://maps.google.com/?q=-1.2921,36.8219',
                    'is_hq' => '1',
                ],
                [
                    'city' => 'Mombasa — Port Desk',
                    'label' => 'Port Clearing',
                    'address' => 'Moi Avenue Harbour Plaza, Suite 4',
                    'phone' => '+254700000222',
                    'email' => 'mombasa@kenyaautodeals.co.ke',
                    'hours' => 'Mon–Fri: 8am–5pm',
                    'maps_url' => 'javascript:alert(1)',
                ],
            ],
        ])->assertRedirect();

        $this->assertSame('Kilimani Trade Tower, Floor 5, Nairobi', Setting::getValue('general.address'));
        $this->assertSame('Kilimani Trade Tower, Floor 5, Nairobi', Setting::getValue('email_branding.office_address'));

        $contactResp = $this->get('/contact');
        $contactResp->assertOk();
        $contactResp->assertSee('Kilimani Trade Tower, Floor 5, Nairobi');
        $contactResp->assertDontSee('Westlands, Nairobi &amp; Nyali, Mombasa', false);

        $officesResp = $this->get('/contact/offices');
        $officesResp->assertOk();
        $officesResp->assertSee('Nairobi — Kilimani');
        $officesResp->assertSee('Mombasa — Port Desk');
        $officesResp->assertSee('Moi Avenue Harbour Plaza, Suite 4');
        $officesResp->assertDontSee('javascript:alert(1)', false);
    }

    public function test_secondary_tenant_office_locations_are_isolated_from_primary(): void
    {
        $ke = $this->createTenant('kenya-off', 'KES', true);
        $ug = $this->createTenant('uganda-off', 'UGX', false);
        app(TenantManager::class)->clearDomainCache();

        Setting::setValue('contact.offices_json', json_encode([
            ['city' => 'Nairobi Primary HQ', 'address' => 'Upper Hill Plaza'],
        ]), 'contact', 'json');

        \App\Models\TenantSetting::create([
            'tenant_id' => $ug->id,
            'group' => 'contact',
            'key' => 'offices_json',
            'value' => json_encode([
                ['city' => 'Kampala Central HQ', 'address' => 'Plot 14 Nakasero Road', 'phone' => '+256700111222', 'is_hq' => true],
            ]),
            'type' => 'json',
            'inherit_from_primary' => false,
        ]);

        $ugResp = $this->get("http://{$ug->primary_domain}/contact/offices");
        $ugResp->assertOk();
        $ugResp->assertSee('Our Offices in Uganda');
        $ugResp->assertSee('Kampala Central HQ');
        $ugResp->assertDontSee('Nairobi Primary HQ');

        $keResp = $this->get("http://{$ke->primary_domain}/contact/offices");
        $keResp->assertOk();
        $keResp->assertSee('Nairobi Primary HQ');
        $keResp->assertDontSee('Kampala Central HQ');
    }

    public function test_core_ai_providers_seeder_satisfies_system_health_required_slugs_without_missing_ollama(): void
    {
        $this->seed(\Database\Seeders\AIProvidersSeeder::class);

        $specs = \App\Services\DeploymentUpgradeService::coreSeederSpecs();
        $aiSpec = collect($specs)->firstWhere('seeder', 'AIProvidersSeeder');
        $this->assertNotNull($aiSpec);
        $this->assertContains('local-llama', $aiSpec['required_slugs']);
        $this->assertNotContains('ollama', $aiSpec['required_slugs']);

        $existing = \Illuminate\Support\Facades\DB::table('ai_providers')
            ->whereIn('slug', $aiSpec['required_slugs'])
            ->pluck('slug')
            ->all();
        $this->assertSame([], array_values(array_diff($aiSpec['required_slugs'], $existing)));
    }

    public function test_security_txt_and_trust_center_respect_admin_visibility_toggles_and_policy_email(): void
    {
        $ke = \App\Models\Tenant::query()->where('is_primary', true)->first()
            ?? \App\Models\Tenant::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'slug' => 'ke-sec',
                'name' => 'Kenya Auto Deals',
                'country_name' => 'Kenya',
                'country_code' => 'KE',
                'primary_domain' => 'motors.2bd.net',
                'default_currency' => 'KES',
                'default_locale' => 'en',
                'timezone' => 'Africa/Nairobi',
                'status' => 'active',
                'is_primary' => true,
            ]);

        \App\Models\TenantSecurityPolicy::updateOrCreate(
            ['tenant_id' => $ke->id],
            ['security_contact_email' => 'secops@example.org', 'audit_retention_years' => 10]
        );
        \App\Models\TenantPerformanceBudget::updateOrCreate(
            ['tenant_id' => $ke->id],
            ['target_lcp_ms' => 1400]
        );

        // Default: security.txt is published with TenantSecurityPolicy email; Trust Center hides raw link
        $this->get("http://{$ke->primary_domain}/.well-known/security.txt")
            ->assertOk()
            ->assertSee('Contact: mailto:secops@example.org')
            ->assertSee('Canonical:');

        $this->get("http://{$ke->primary_domain}/trust-center")
            ->assertOk()
            ->assertSee('1400ms LCP target')
            ->assertDontSee('Sub-1-second')
            ->assertSee('secops@example.org')
            ->assertDontSee('RFC 9116 security.txt');

        // Toggle hide_email_in_security_txt + show_security_txt_on_trust_center
        \App\Models\TenantSetting::updateOrCreate(
            ['tenant_id' => $ke->id, 'group' => 'security', 'key' => 'hide_email_in_security_txt'],
            ['value' => '1', 'type' => 'boolean', 'inherit_from_primary' => false]
        );
        \App\Models\TenantSetting::updateOrCreate(
            ['tenant_id' => $ke->id, 'group' => 'security', 'key' => 'show_security_txt_on_trust_center'],
            ['value' => '1', 'type' => 'boolean', 'inherit_from_primary' => false]
        );

        $this->get("http://{$ke->primary_domain}/.well-known/security.txt")
            ->assertOk()
            ->assertDontSee('mailto:secops@example.org')
            ->assertSee('/trust-center#disclosure');

        $this->get("http://{$ke->primary_domain}/trust-center")
            ->assertOk()
            ->assertSee('RFC 9116 security.txt');

        // Toggle publish_security_txt OFF => 404 and Trust Center button hidden automatically
        \App\Models\TenantSetting::updateOrCreate(
            ['tenant_id' => $ke->id, 'group' => 'security', 'key' => 'publish_security_txt'],
            ['value' => '0', 'type' => 'boolean', 'inherit_from_primary' => false]
        );

        $this->get("http://{$ke->primary_domain}/.well-known/security.txt")->assertNotFound();
        $this->get("http://{$ke->primary_domain}/trust-center")
            ->assertOk()
            ->assertDontSee('RFC 9116 security.txt');
    }

    public function test_career_applications_remain_free_even_with_legacy_fee_settings(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('account.application-verify'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('careers.apply.check-waiver'));

        $job = \App\Models\JobPosting::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'title' => 'IT Support Specialist',
            'slug' => 'it-support-specialist-free-test',
            'department' => 'IT Services',
            'location' => 'Remote',
            'work_mode' => 'remote',
            'employment_type' => 'full_time',
            'application_fee_override' => 650.00,
            'description' => 'Support business technology systems.',
            'is_active' => true,
        ]);
        \App\Models\JobApplicationSetting::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => 1],
            ['application_fee_amount' => 650.00, 'application_fee_currency' => 'KES', 'fee_required' => true]
        );

        $fee = app(\App\Services\CareerFeeAndOnboardingService::class)->calculateApplicationFee($job);
        $this->assertFalse((bool) $fee['fee_required']);
        $this->assertSame(0.0, (float) $fee['total_payable']);
        $this->assertSame(0.0, (float) $fee['base_fee']);

        $this->get(route('careers.fee-policy'))->assertOk()->assertSee('always free')->assertDontSee('650.00');
        $this->get(route('careers.fee-faq'))->assertOk()->assertSee('always free')->assertDontSee('650.00');
    }

    public function test_agent_verification_deposit_99_auto_verifies_and_redeposits_idempotently_while_application_is_free(): void
    {
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin99@example.test',
            'phone' => '+254700000099',
            'role' => 'super_admin',
            'password' => Hash::make('AdminPass123!'),
            'is_verified' => true,
            'otp_verified_at' => now(),
            'email_verified_at' => now(),
        ]);

        // Seed a stale job row with application_fee_override = 100.00 + default agent setting 100.00
        \App\Models\JobApplicationSetting::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => 1],
            ['application_fee_amount' => 100.00, 'application_fee_currency' => 'KES', 'fee_required' => true, 'require_otp_on_first_login' => true, 'auto_create_account_on_application' => true]
        );
        \App\Models\AgentPayoutSetting::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => 1],
            ['currency' => 'KES', 'verification_fee_required' => true, 'verification_fee_amount' => 99.00, 'verification_fee_credit_to_wallet' => true, 'auto_approve_after_verification' => true]
        );
        $job = \App\Models\JobPosting::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'title' => 'Field Sales Agent 99',
            'slug' => 'field-sales-agent-99-test',
            'department' => 'Sales',
            'location' => 'Remote',
            'work_mode' => 'remote',
            'employment_type' => 'commission',
            'target_user_type' => 'sales_agent',
            'auto_create_account' => true,
            'application_fee_override' => 100.00,
            'description' => 'Refer business clients to our IT service packages.',
            'is_active' => true,
        ]);

        // Admin saves careers settings; applicant fees are forced off and partner deposits remain independently configured.
        $this->actingAs($admin)->post(route('admin.settings.careers.save'), [
            'application_fee_amount' => 99,
            'application_fee_currency' => 'KES',
            'fee_required' => '1',
            'auto_create_account_on_application' => '1',
            'require_otp_on_first_login' => '1',
            'auto_approve_sales_agent_after_verification' => '1',
            'application_status_default' => 'pending',
            'shortlist_threshold_score' => 70,
            'maybe_threshold_score' => 45,
        ])->assertRedirect();

        $this->assertNull($job->fresh()->application_fee_override);
        $this->assertEquals(0.0, (float) \App\Models\JobApplicationSetting::forCurrentTenant(false)->application_fee_amount);
        $this->assertFalse((bool) \App\Models\JobApplicationSetting::forCurrentTenant(false)->fee_required);
        $this->assertEquals(99.0, (float) \App\Models\AgentPayoutSetting::forCurrentTenant(false)->verification_fee_amount);

        // Policy page shows strictly KES 99.00, public wizard hides it completely
        auth()->logout();
        $this->get(route('careers.fee-policy'))->assertOk()->assertSee('KES 99.00')->assertDontSee('KES 100.00');
        $this->get(route('careers.apply.wizard', $job->slug))->assertOk()->assertDontSee('KES 99.00')->assertDontSee('KES 100.00');

        // Agent applies smoothly with zero upfront payment
        $cv = \Illuminate\Http\UploadedFile::fake()->createWithContent('agent-cv.txt', 'Sales agent resume 3 years experience.');
        $this->post(route('careers.apply', $job->slug), [
            'applicant_name' => 'Peter Kamau',
            'applicant_email' => 'peter99@example.test',
            'applicant_phone' => '+254722111099',
            'resume' => $cv,
            'terms_accepted' => '1',
        ])->assertRedirect();

        $agentUser = User::where('email', 'peter99@example.test')->firstOrFail();
        $this->assertTrue((bool) $agentUser->must_confirm_otp_on_first_login);
        $otp = (string) $agentUser->first_login_otp_code;

        // Confirm OTP -> set password -> redirected directly to Verification Window showing strictly KES 99.00!
        $this->actingAs($agentUser)->post(route('account.first-login-otp.verify'), ['otp_code' => $otp])
            ->assertRedirect(route('account.force-password'));
        $this->actingAs($agentUser)->post(route('account.force-password.update'), [
            'password' => 'NewSecurePass99!',
            'password_confirmation' => 'NewSecurePass99!',
        ])->assertRedirect(route('sales-agent.verify'));

        $this->actingAs($agentUser)->get(route('sales-agent.verify'))
            ->assertOk()
            ->assertSee('KES 99.00')
            ->assertDontSee('KES 100.00');

        // Simulate gateway payment confirmation via markPaid() (strictly 99.00) + duplicate webhook idempotency check
        $profile = $agentUser->salesAgentProfile()->firstOrFail();
        $tx = \App\Models\Transaction::create([
            'tenant_id' => 1,
            'user_id' => $agentUser->id,
            'gateway' => 'paystack',
            'purpose' => 'sales_agent_verification_fee',
            'fee_type' => 'sales_agent_verification_fee',
            'amount' => 99.00,
            'currency' => 'KES',
            'reference' => 'KAD-TX-VER99-TEST',
            'status' => 'pending',
            'payer_phone' => '+254722111099',
            'payer_email' => $agentUser->email,
            'payer_name' => $agentUser->name,
            'metadata_json' => ['agent_id' => $profile->id, 'credited_to_wallet' => true],
        ]);

        $gwMgr = app(\App\Services\Payments\PaymentGatewayManager::class);
        $gwMgr->markPaid($tx, 'GW-REF-99');
        // Second call (e.g. duplicate webhook + polling) MUST NOT double-credit wallet!
        $gwMgr->fulfillPaidTransaction($tx->fresh());

        $profile->refresh();
        $this->assertTrue($profile->isGateVerified());
        $this->assertEquals(99.0, (float) $profile->verification_fee_amount);

        $wallet = \App\Models\AgentWallet::where('agent_id', $profile->id)->firstOrFail();
        $this->assertEquals(99.0, (float) $wallet->balance);
        $this->assertSame(1, \App\Models\AgentWalletTransaction::where('wallet_id', $wallet->id)->where('type', 'verification_credit')->count());

        $app = \App\Models\JobApplication::where('applicant_email', 'peter99@example.test')->firstOrFail();
        $this->assertFalse((bool) $app->application_fee_paid);
        $this->assertEquals(0.0, (float) $app->application_fee_amount);

        // Now unlocked to update profile & access dashboard!
        $this->actingAs($agentUser)->get(route('sales-agent.onboarding'))->assertOk();
        $this->actingAs($agentUser)->get(route('sales-agent.dashboard'))->assertOk();
    }

    public function test_all_payment_sections_show_and_accept_only_active_system_payment_gateways(): void
    {
        $this->seed(\Database\Seeders\PaymentGatewaysSeeder::class);

        // Activate ONLY Paystack; keep M-Pesa, SnapCashPay, IntaSend INACTIVE
        \App\Models\PaymentGateway::query()->update(['is_active' => false]);
        \App\Models\PaymentGateway::query()->where('slug', 'paystack')->update(['is_active' => true, 'is_default' => true]);

        $agentUser = User::create([
            'name' => 'Active Gw Agent',
            'email' => 'gwagent@example.test',
            'phone' => '+254711222333',
            'role' => 'sales_agent',
            'password' => Hash::make('SecretPass123!'),
            'is_verified' => true,
            'otp_verified_at' => now(),
            'email_verified_at' => now(),
        ]);
        \App\Models\AgentPayoutSetting::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => 1],
            ['currency' => 'KES', 'verification_fee_required' => true, 'verification_fee_amount' => 99.00, 'wallet_topup_enabled' => true]
        );

        // Verification page renders ONLY Paystack (not SnapCashPay / IntaSend / M-Pesa Daraja)
        $verifyResp = $this->actingAs($agentUser)->get(route('sales-agent.verify'))->assertOk();
        $verifyResp->assertSee('Paystack');
        $verifyResp->assertDontSee('M-Pesa Daraja');
        $verifyResp->assertDontSee('SnapCashPay');
        $verifyResp->assertDontSee('IntaSend');

        // Wallet page withdrawal & top-up selectors render ONLY Paystack
        $walletResp = $this->actingAs($agentUser)->get(route('sales-agent.wallet'))->assertOk();
        $walletResp->assertSee('Paystack');
        $walletResp->assertDontSee('M-Pesa Daraja');
        $walletResp->assertDontSee('IntaSend (Instant B2C)');
        $walletResp->assertDontSee('MTN MoMo');

        // Submitting an INACTIVE gateway is rejected by validation
        $this->actingAs($agentUser)->post(route('sales-agent.verify.submit'), [
            'payment_gateway' => 'intasend',
            'payer_phone' => '+254711222333',
            'verification_acknowledged' => '1',
        ])->assertSessionHasErrors('payment_gateway');

        // Unverified agent attempting wallet top-up is directed to verification window first
        $this->actingAs($agentUser)->post(route('sales-agent.wallet.topup'), [
            'amount' => 200,
            'gateway' => 'snapcashpay',
        ])->assertRedirect(route('sales-agent.verify'));

        // Once verified, submitting INACTIVE gateways on top-up & withdrawal is rejected by validation
        $agentUser->salesAgentProfile()->firstOrFail()->update(['verification_gate_status' => 'verified']);
        $this->actingAs($agentUser)->post(route('sales-agent.wallet.topup'), [
            'amount' => 200,
            'gateway' => 'snapcashpay',
        ])->assertSessionHasErrors('gateway');

        $this->actingAs($agentUser)->post(route('sales-agent.wallet.withdraw'), [
            'amount' => 1500,
            'channel' => 'intasend',
        ])->assertSessionHasErrors('channel');

        // CareerFeeAndOnboardingService::enabledGateways() returns ONLY active Paystack
        $enabled = app(\App\Services\CareerFeeAndOnboardingService::class)->enabledGateways(null, null, 'KES');
        $this->assertSame(['paystack'], array_column($enabled, 'key'));

        // Payment methods are offered only in the relevant checkout flow, not as a global footer badge.
        $this->get('/')->assertOk()->assertDontSee('Paystack')->assertDontSee('M-Pesa Daraja');
    }

    public function test_career_wizard_submit_never_500s_on_broken_smtp_binary_pdf_or_secondary_tenant_agent_code_collision(): void
    {
        // Seed an existing sales agent on tenant 1 with SA-00001
        $t1User = User::create([
            'tenant_id' => 1,
            'name' => 'Tenant One Agent',
            'email' => 't1agent@example.test',
            'phone' => '+254700111222',
            'county' => 'Nairobi',
            'role' => 'sales_agent',
            'password' => Hash::make('SecretPass123!'),
            'is_verified' => true,
        ]);
        $t1Profile = app(\App\Services\SalesAgentService::class)->provisionAgentProfile($t1User);

        // Create a secondary tenant domain (mirrors live subdomain deployments)
        $t2 = \App\Models\Tenant::query()->create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'slug' => 'motors-sub',
            'name' => 'Motors Subdomain',
            'country_code' => 'KE',
            'country_name' => 'Kenya',
            'primary_domain' => 'motors-sub.example.test',
            'default_currency' => 'KES',
            'default_locale' => 'en',
            'timezone' => 'Africa/Nairobi',
            'is_primary' => false,
            'status' => 'active',
        ]);
        \App\Models\JobApplicationSetting::withoutGlobalScopes()->create([
            'tenant_id' => $t2->id,
            'application_fee_amount' => 99.00,
            'application_fee_currency' => 'KES',
            'fee_required' => true,
            'auto_create_account_on_application' => true,
            'require_otp_on_first_login' => true,
        ]);
        $job = \App\Models\JobPosting::withoutGlobalScopes()->create([
            'tenant_id' => $t2->id,
            'title' => 'Independent Sales Agent (All 47 Counties)',
            'slug' => 'independent-sales-agent-resilience',
            'department' => 'Sales',
            'location' => 'Nationwide',
            'work_mode' => 'remote',
            'employment_type' => 'commission',
            'target_user_type' => 'sales_agent',
            'auto_create_account' => true,
            'parse_resume_enabled' => true,
            'description' => 'Sell vehicles across Kenya.',
            'is_active' => true,
        ]);

        // Force an intentionally unreachable SMTP server (port 1 on localhost, 1s timeout)
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.encryption' => null,
            'mail.mailers.smtp.timeout' => 1,
            'mail.from.address' => 'noreply@motors-sub.example.test',
        ]);
        app('mail.manager')->purge('smtp');

        // Craft a PDF resume containing raw invalid UTF-8 / binary stream bytes & NUL characters
        $binaryPdf = "%PDF-1.4\n1 0 obj\n<< /Length 64 >>\nstream\n(Eva Julius Sales Agent \xFF\xFE\x80\xC3\x28\x00 Nairobi 5 years experience B2B)\nendstream\nendobj\n%%EOF";
        $pdfFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('eva-cv.pdf', $binaryPdf);

        $resp = $this->post("http://{$t2->primary_domain}/careers/{$job->slug}/apply", [
            'applicant_name' => 'Eva Julius',
            'applicant_email' => 'eva.resilience@example.test',
            'applicant_phone' => '0710496209',
            'resume' => $pdfFile,
            'cover_letter' => 'Experienced independent IT services sales consultant.',
            'terms_accepted' => '1',
        ]);

        // MUST succeed (302 -> /careers/track) with success banner + non-blocking email warning, NEVER 500!
        $resp->assertRedirect();
        $resp->assertSessionHas('success');
        $resp->assertSessionHas('warning');

        $app = \App\Models\JobApplication::withoutGlobalScopes()->where('applicant_email', 'eva.resilience@example.test')->firstOrFail();
        $this->assertNotNull($app->user_id);

        $newUser = User::where('email', 'eva.resilience@example.test')->firstOrFail();
        $newProfile = \App\Models\SalesAgentProfile::withoutGlobalScopes()->where('user_id', $newUser->id)->firstOrFail();
        $this->assertNotSame($t1Profile->agent_code, $newProfile->agent_code);
        $this->assertNotSame($t1Profile->referral_code, $newProfile->referral_code);

        // Tracking page renders cleanly with 200 OK
        $this->get("http://{$t2->primary_domain}/careers/track?code={$app->application_code}&email={$app->applicant_email}")
            ->assertOk()
            ->assertSee($app->application_code)
            ->assertSee('Eva Julius');
    }

    public function test_job_applications_skip_legacy_payment_gate_and_are_marked_free(): void
    {
        \App\Models\JobApplicationSetting::withoutGlobalScopes()->updateOrCreate(
            ['tenant_id' => 1],
            ['application_fee_amount' => 99.00, 'application_fee_currency' => 'KES', 'fee_required' => true]
        );
        $job = \App\Models\JobPosting::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'title' => 'IT Support Specialist',
            'slug' => 'it-support-free-application',
            'department' => 'IT Services',
            'location' => 'Remote',
            'work_mode' => 'remote',
            'employment_type' => 'full_time',
            'application_fee_override' => 99.00,
            'description' => 'Help customers resolve IT issues.',
            'is_active' => true,
        ]);

        $cv = \Illuminate\Http\UploadedFile::fake()->createWithContent('candidate.txt', 'Experienced IT support specialist.');
        $this->post(route('careers.apply', $job->slug), [
            'applicant_name' => 'Free Applicant',
            'applicant_email' => 'free.applicant@example.test',
            'applicant_phone' => '+254711000101',
            'resume' => $cv,
            'terms_accepted' => '1',
        ])->assertRedirect();

        $application = \App\Models\JobApplication::where('applicant_email', 'free.applicant@example.test')->firstOrFail();
        $this->assertFalse((bool) $application->application_fee_paid);
        $this->assertSame(0.0, (float) $application->application_fee_amount);

        $legacyTx = \App\Models\Transaction::query()->create([
            'tenant_id' => 1,
            'purpose' => 'job_application_fee',
            'fee_type' => 'job_application_fee',
            'gateway' => 'manual',
            'amount' => 99.00,
            'currency' => 'KES',
            'reference' => 'LEGACY-APP-FEE-'.strtoupper(\Illuminate\Support\Str::random(8)),
            'status' => 'pending',
            'metadata_json' => ['application_id' => $application->id],
        ]);
        $gatewayManager = app(\App\Services\Payments\PaymentGatewayManager::class);
        $gatewayManager->markPaid($legacyTx, 'LEGACY-GW-REF');
        $gatewayManager->fulfillPaidTransaction($legacyTx->fresh());
        $this->assertFalse((bool) $application->fresh()->application_fee_paid, 'Legacy fee callbacks must never mark free applications paid.');

        $this->get(route('careers.receipt', ['code' => $application->application_code, 'email' => $application->applicant_email]))
            ->assertOk()
            ->assertDontSee('PENDING PAYMENT')
            ->assertDontSee('KES 99.00')
            ->assertSee('NO HISTORICAL FEE');
    }

}
