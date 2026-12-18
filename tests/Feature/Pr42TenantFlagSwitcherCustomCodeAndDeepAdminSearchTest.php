<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\CustomCodeSnippet;
use App\Models\FeatureFlag;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantManager;
use App\Services\TenantProvisioningService;
use Database\Seeders\CountriesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr42TenantFlagSwitcherCustomCodeAndDeepAdminSearchTest extends TestCase
{
    use RefreshDatabase;

    private function makeSuperAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin PR42',
            'email' => 'super-pr42-'.Str::random(5).'@example.test',
            'phone' => '+254700001001',
            'county' => 'Nairobi',
            'role' => 'admin',
            'is_global_super_admin' => true,
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function makeSupportStaff(): User
    {
        return User::query()->create([
            'name' => 'Support PR42',
            'email' => 'support-pr42-'.Str::random(5).'@example.test',
            'phone' => '+254700001002',
            'county' => 'Nairobi',
            'role' => 'support_staff',
            'is_global_super_admin' => false,
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function provisionUgandaTenant(User $superAdmin): Tenant
    {
        $this->seed(CountriesSeeder::class);

        return app(TenantProvisioningService::class)->createFromWizard([
            'country_code' => 'UG',
            'name' => 'Remitova Uganda',
            'slug' => 'remitova-uganda-pr42',
            'primary_domain' => 'uganda-pr42.example',
            'status' => 'active',
            'mark_dns_verified' => true,
            'gateways' => [],
            'seed_sample_data' => false,
        ], $superAdmin)['tenant'];
    }

    public function test_country_flag_emoji_helper_resolves_iso_codes_and_prefers_stored_emoji(): void
    {
        $this->assertSame('🇰🇪', TenantManager::flagEmojiFor('KE'));
        $this->assertSame('🇺🇬', TenantManager::flagEmojiFor('ug'));
        $this->assertSame('🇹🇿', TenantManager::flagEmojiFor('TZ'));
        $this->assertSame('🇷🇼', TenantManager::flagEmojiFor('RW'));
        $this->assertSame('🇳🇬', TenantManager::flagEmojiFor('NG', '🇳🇬'));
        $this->assertSame('🌍', TenantManager::flagEmojiFor(''));
    }

    public function test_switching_tenant_on_real_primary_domain_never_traps_urls_cross_origin_and_flag_returns_to_dashboard(): void
    {
        $admin = $this->makeSuperAdmin();
        $primary = app(TenantManager::class)->primary();
        $this->assertNotNull($primary);
        $ug = $this->provisionUgandaTenant($admin);

        // 1. Switch into Uganda while hosted on the real primary domain (https://remitova.co.ke)
        $switchToUg = $this->actingAs($admin)
            ->post('https://remitova.co.ke/admin/tenants/switch', ['tenant' => $ug->slug]);

        $switchToUg->assertStatus(302)
            ->assertSessionHas(TenantManager::SESSION_SWITCH_KEY, $ug->slug);
        $this->assertSame('/admin/remitova', parse_url((string) $switchToUg->headers->get('Location'), PHP_URL_PATH));
        $this->assertStringNotContainsString('uganda-pr42.example', (string) $switchToUg->headers->get('Location'));

        // 2. Loading /admin/dashboard on remitova.co.ke while scoped to Uganda MUST keep relative / same-origin
        //    switch links (NEVER rewrite form actions to https://uganda-pr42.example/admin/tenants/switch!)
        $ugDash = $this->actingAs($admin)->get('https://remitova.co.ke/admin/remitova');
        $ugDash->assertOk()
            ->assertHeader('X-Tenant-Slug', $ug->slug)
            ->assertSee('Remitova Uganda')
            ->assertSee('/admin/tenants/switch?tenant='.urlencode($primary->slug), false)
            ->assertDontSee('action="https://uganda-pr42.example/admin/tenants/switch"', false);
        // 3. Clicking the Kenya flag (GET /admin/tenants/switch?tenant=<primary_slug>) returns directly to Kenya's /admin/dashboard
        $backToKe = $this->actingAs($admin)
            ->get('https://remitova.co.ke/admin/tenants/switch?tenant='.urlencode($primary->slug));
        $backToKe->assertStatus(302)
            ->assertSessionHas(TenantManager::SESSION_SWITCH_KEY, $primary->slug);

        // Location header MUST stay on remitova.co.ke/admin/dashboard (NOT poisoned to uganda-pr42.example!)
        $this->assertSame('/admin/remitova', parse_url((string) $backToKe->headers->get('Location'), PHP_URL_PATH));
        $this->assertStringNotContainsString('uganda-pr42.example', (string) $backToKe->headers->get('Location'));

        $this->actingAs($admin)
            ->get('https://remitova.co.ke/admin/remitova')
            ->assertOk()
            ->assertHeader('X-Tenant-Slug', $primary->slug);

        // 4. Switching by ISO country code (`tenant=UG`) and `tenant=primary` shortcuts also land on /admin/dashboard
        $ugByIso = $this->actingAs($admin)
            ->get('https://remitova.co.ke/admin/tenants/switch?tenant=UG');
        $ugByIso->assertStatus(302)
            ->assertSessionHas(TenantManager::SESSION_SWITCH_KEY, $ug->slug);
        $this->assertSame('/admin/remitova', parse_url((string) $ugByIso->headers->get('Location'), PHP_URL_PATH));

        $backPrimary = $this->actingAs($admin)
            ->get('https://remitova.co.ke/admin/tenants/switch?tenant=primary');
        $backPrimary->assertStatus(302)
            ->assertSessionHas(TenantManager::SESSION_SWITCH_KEY, $primary->slug);
        $this->assertSame('/admin/remitova', parse_url((string) $backPrimary->headers->get('Location'), PHP_URL_PATH));

        // 5. Once the primary tenant is active, the admin switch flow remains on the same domain.
        $this->actingAs($admin)->get('/')->assertOk();

        auth()->logout();
        $this->get('/')->assertOk();

        // 6. Non-global tenant-scoped admin cannot switch tenants
        $tenantAdmin = User::query()->create([
            'tenant_id' => $ug->id,
            'name' => 'UG Local Admin',
            'email' => 'ug-local-'.Str::random(5).'@example.test',
            'phone' => '+256700112233',
            'county' => 'Kampala',
            'role' => 'admin',
            'is_global_super_admin' => false,
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($tenantAdmin)
            ->get('/admin/tenants/switch?tenant='.$primary->slug)
            ->assertForbidden();
    }

    public function test_dedicated_custom_code_header_and_footer_console_saves_clears_cache_isolates_tenants_and_protects_admin(): void
    {
        $admin = $this->makeSuperAdmin();
        $support = $this->makeSupportStaff();
        $ug = $this->provisionUgandaTenant($admin);

        // Support staff blocked
        $this->actingAs($support)->get(route('admin.settings.custom-code'))->assertForbidden();

        // Console renders cleanly with all 3 code editors
        $this->actingAs($admin)
            ->get(route('admin.settings.custom-code'))
            ->assertOk()
            ->assertSee('Custom Code — Header (&lt;head&gt;), Body &amp; Footer (&lt;/body&gt;)', false)
            ->assertSee('id="header-code"', false)
            ->assertSee('id="body-start-code"', false)
            ->assertSee('id="footer-code"', false)
            ->assertSee('Admin Lockout Protection');

        // Warm homepage cache BEFORE saving custom code (proves instant cache invalidation!)
        $this->get('/')->assertOk()->assertDontSee('PR42_HEAD_MARKER');

        // Save primary tenant (ID 1) header, body-start & footer custom code
        $this->actingAs($admin)
            ->post(route('admin.settings.custom-code.save-global'), [
                'tenant_id' => 1,
                'custom_code_enabled' => '1',
                'inject_in_portals' => '0',
                'custom_head_code' => '<!-- PR42_HEAD_MARKER -->',
                'custom_body_start_code' => '<!-- PR42_BODY_START_MARKER -->',
                'custom_body_end_code' => '<!-- PR42_FOOTER_MARKER -->',
            ])
            ->assertRedirect(route('admin.settings.custom-code', ['tenant_id' => 1]))
            ->assertSessionHas('success');

        // Immediately visible on public homepage
        $this->get('/')
            ->assertOk()
            ->assertSee('<!-- PR42_HEAD_MARKER -->', false)
            ->assertSee('<!-- PR42_BODY_START_MARKER -->', false)
            ->assertSee('<!-- PR42_FOOTER_MARKER -->', false);

        // NEVER injected inside /admin/dashboard (lockout protection!)
        $this->actingAs($admin)
            ->get('/admin/remitova')
            ->assertOk()
            ->assertDontSee('<!-- PR42_HEAD_MARKER -->', false)
            ->assertDontSee('<!-- PR42_FOOTER_MARKER -->', false);

        // Safe-mode ?no_custom_code=1 bypasses custom code for logged-in admin
        $this->actingAs($admin)
            ->get('/?no_custom_code=1')
            ->assertOk()
            ->assertDontSee('<!-- PR42_HEAD_MARKER -->', false)
            ->assertDontSee('<!-- PR42_FOOTER_MARKER -->', false);

        // Save different code on Uganda tenant -> must NOT leak onto primary homepage
        $this->actingAs($admin)
            ->post(route('admin.settings.custom-code.save-global'), [
                'tenant_id' => $ug->id,
                'custom_code_enabled' => '1',
                'custom_head_code' => '<!-- PR42_UG_ONLY_HEAD -->',
                'custom_body_end_code' => '<!-- PR42_UG_ONLY_FOOTER -->',
            ])
            ->assertRedirect(route('admin.settings.custom-code', ['tenant_id' => $ug->id]));

        $this->get('/')
            ->assertOk()
            ->assertSee('<!-- PR42_HEAD_MARKER -->', false)
            ->assertDontSee('<!-- PR42_UG_ONLY_HEAD -->', false);

        // Pausing custom_code_enabled suppresses output immediately
        $this->actingAs($admin)
            ->post(route('admin.settings.custom-code.save-global'), [
                'tenant_id' => 1,
                'custom_head_code' => '<!-- PR42_HEAD_MARKER -->',
                'custom_body_end_code' => '<!-- PR42_FOOTER_MARKER -->',
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertDontSee('<!-- PR42_HEAD_MARKER -->', false)
            ->assertDontSee('<!-- PR42_FOOTER_MARKER -->', false);

        // Page-scoped snippet create + delete immediately clears snippet cache
        $this->actingAs($admin)
            ->post(route('admin.settings.custom-code.save-global'), [
                'tenant_id' => 1,
                'custom_code_enabled' => '1',
                'custom_head_code' => '',
                'custom_body_end_code' => '',
            ])->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.settings.advertising.snippets.store'), [
                'tenant_id' => 1,
                'name' => 'PR42 Test Pixel',
                'placement' => 'footer',
                'page_scope' => 'all',
                'code' => '<!-- PR42_SNIPPET_LIVE -->',
                'is_active' => '1',
            ])->assertRedirect();

        $this->get('/')->assertOk()->assertSee('<!-- PR42_SNIPPET_LIVE -->', false);

        $snippet = CustomCodeSnippet::query()->where('name', 'PR42 Test Pixel')->firstOrFail();
        $this->actingAs($admin)
            ->delete(route('admin.settings.advertising.snippets.destroy', $snippet))
            ->assertRedirect();

        $this->get('/')->assertOk()->assertDontSee('<!-- PR42_SNIPPET_LIVE -->', false);
    }

    public function test_deep_admin_search_traces_every_setting_tab_section_db_key_flag_snippet_and_tenant(): void
    {
        $admin = $this->makeSuperAdmin();
        $support = $this->makeSupportStaff();
        $ug = $this->provisionUgandaTenant($admin);

        // Seed a custom DB setting row & feature flag to verify live DB tracing
        Setting::query()->updateOrCreate(
            ['key' => 'fees.custom_port_wharfage_kes'],
            [
                'group' => 'fee_schedules',
                'value' => '12500',
                'type' => 'integer',
                'label' => 'Mombasa Wharfage Handling Levy',
                'description' => 'Extra port clearance wharfage charge in KES',
            ]
        );

        FeatureFlag::query()->updateOrCreate(
            ['key' => 'pr42.telemetry_probe'],
            [
                'pillar' => 'CX',
                'name' => 'Quantum Telemetry Probe',
                'description' => 'Diagnostic probe switch',
                'is_enabled' => true,
            ]
        );

        // 1. Tracing "footer code" -> finds Custom Code (Head & Footer) #footer-code with exact breadcrumb
        $resp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'footer code']))->assertOk();
        $urls = array_column($resp->json('results'), 'url');
        $crumbs = implode(' | ', array_column($resp->json('results'), 'breadcrumb'));
        $this->assertTrue(
            collect($urls)->contains(fn ($u) => str_contains((string) $u, '/admin/settings/custom-code') && str_contains((string) $u, '#footer-code')),
            'Expected custom-code#footer-code hit, got: '.json_encode($urls)
        );
        $this->assertStringContainsString('7. Branding, Menus & Settings', $crumbs);

        // 2. Tracing "gtag" / "pixel" -> finds Custom Header Code (#header-code)
        $headResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'gtag']))->assertOk();
        $this->assertTrue(
            collect($headResp->json('results'))->contains(fn ($r) => str_contains((string) ($r['url'] ?? ''), '/admin/settings/custom-code'))
        );

        // 3. Tracing "mpesa b2c" -> finds M-Pesa Daraja Card (#gw-mpesa) inside Group 4
        $b2cResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'mpesa']))->assertOk();
        $this->assertTrue(
            collect($b2cResp->json('results'))->contains(fn ($r) => str_contains((string) ($r['url'] ?? ''), '/admin/settings/payments'))
        );

        // 4. Tracing "withholding tax" -> finds Agent Verification & Payouts inside Group 4
        $whtResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'withholding tax']))->assertOk();
        $this->assertTrue(
            collect($whtResp->json('results'))->contains(fn ($r) => str_contains((string) ($r['url'] ?? ''), '/admin/settings/agents'))
        );

        // 5. Tracing "smtp" -> finds inline group=smtp tab in All DB Settings
        $smtpResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'smtp']))->assertOk();
        $this->assertTrue(
            collect($smtpResp->json('results'))->contains(fn ($r) => str_contains((string) ($r['url'] ?? ''), 'group=smtp')
                && str_contains((string) ($r['breadcrumb'] ?? ''), 'All DB Settings'))
        );

        // 6. Tracing "turnstile" -> finds CAPTCHA section inside Security, 2FA & CAPTCHA
        $capResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'turnstile']))->assertOk();
        $this->assertTrue(
            collect($capResp->json('results'))->contains(fn ($r) => str_contains((string) ($r['url'] ?? ''), '/admin/settings/security'))
        );

        // 7. Trace current domain pricing controls to the Remitova service catalog.
        $domainResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'domain pricing']))->assertOk();
        $this->assertTrue(
            collect($domainResp->json('results'))->contains(fn ($r) => str_contains((string) ($r['url'] ?? ''), '/admin/remitova/catalog'))
        );

        // 8. Tracing live DB setting key/label ("wharfage") -> traces right to ?group=fee_schedules
        $dbResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'wharfage']))->assertOk();
        $this->assertTrue(
            collect($dbResp->json('results'))->contains(fn ($r) => ($r['group'] ?? '') === 'DB Settings'
                && str_contains((string) ($r['url'] ?? ''), 'group=fee_schedules')
                && str_contains((string) ($r['breadcrumb'] ?? ''), 'IT Service Rate References tab'))
        );

        // 9. Tracing live feature flag ("Quantum Telemetry") -> traces to Part 7 flags Pillar CX
        $flagResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'Quantum Telemetry']))->assertOk();
        $this->assertTrue(
            collect($flagResp->json('results'))->contains(fn ($r) => ($r['group'] ?? '') === 'Feature Flags'
                && str_contains((string) ($r['url'] ?? ''), 'pillar=CX'))
        );

        // 10. Tracing country tenant ("uganda-pr42") -> returns direct /admin/tenants/switch?tenant=... dashboard link
        $tenResp = $this->actingAs($admin)->getJson(route('admin.global-search', ['q' => 'uganda-pr42']))->assertOk();
        $this->assertTrue(
            collect($tenResp->json('results'))->contains(fn ($r) => ($r['group'] ?? '') === 'Country Tenants'
                && ($r['url'] ?? '') === '/admin/tenants/switch?tenant='.urlencode($ug->slug))
        );

        // 11. Support staff receives ZERO restricted settings hits
        $supResp = $this->actingAs($support)->getJson(route('admin.global-search', ['q' => 'smtp']));
        if ($supResp->status() === 200) {
            $this->assertFalse(
                collect($supResp->json('results'))->contains(fn ($r) => str_contains((string) ($r['url'] ?? ''), '/admin/settings'))
            );
        } else {
            $this->assertSame(403, $supResp->status());
        }

        // 12. Admin sidebar embeds deep instant tracer index & Custom Code link
        $this->actingAs($admin)
            ->get('/admin/remitova')
            ->assertOk()
            ->assertSee('__KAD_ADMIN_SEARCH_INDEX', false)
            ->assertSee('Find any setting, tab, code...')
            ->assertSee('Custom Code (Head &amp; Footer)', false);
    }
}
