<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\CustomCodeSnippet;
use App\Models\ImpersonationLog;
use App\Models\ProfessionalKycRequirement;
use App\Models\ProfessionalPortalType;
use App\Models\ProfessionalProfile;
use App\Models\SeoSetting;
use App\Models\Setting;
use App\Models\TrustBadgeTier;
use App\Models\User;
use App\Models\VerificationRequirement;
use App\Models\VisitorSession;
use App\Services\VisitorStatsService;
use Database\Seeders\AddonSettingsSeeder;
use Database\Seeders\AdvertisementsSeeder;
use Database\Seeders\CustomCodeSnippetsSeeder;
use Database\Seeders\ProfessionalKYCRequirementsSeeder;
use Database\Seeders\ProfessionalPortalTypesSeeder;
use Database\Seeders\SeoSettingsSeeder;
use Database\Seeders\SettingsAndCmsSeeder;
use Database\Seeders\TrustBadgeTiersSeeder;
use Database\Seeders\VerificationRequirementsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Part 5 (PR #7) Enterprise Test Suite — Parts 21, 22, 23, 24, 26, 27, 28, 29
 * + Seeders 24, 25, 26, 27, 28, 29, 30, 32.
 */
class Part5GrowthPortalsSeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsAndCmsSeeder::class);
        $this->seed(ProfessionalPortalTypesSeeder::class);
        $this->seed(ProfessionalKYCRequirementsSeeder::class);
        $this->seed(TrustBadgeTiersSeeder::class);
        $this->seed(SeoSettingsSeeder::class);
        $this->seed(CustomCodeSnippetsSeeder::class);
        $this->seed(AdvertisementsSeeder::class);
        $this->seed(AddonSettingsSeeder::class);
        $this->seed(VerificationRequirementsSeeder::class);
    }

    private function makeAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin P7',
            'email' => 'admin-p7-'.Str::random(5).'@example.test',
            'phone' => '+254700000111',
            'password' => Hash::make('AdminPass!2026'),
            'role' => 'admin',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'is_verified' => true,
        ]);
    }

    private function makeBusinessClient(): User
    {
        return User::query()->create([
            'name' => 'Westlands Digital Team',
            'email' => 'client-p7-'.Str::random(5).'@example.test',
            'phone' => '+254712345789',
            'password' => Hash::make('ClientPass!2026'),
            'role' => 'dealer',
            'county' => 'Nairobi',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'is_verified' => true,
        ]);
    }

    public function test_legacy_automotive_verification_keys_are_rekeyed_or_retired(): void
    {
        VerificationRequirement::query()->create([
            'code' => 'import_license',
            'title' => 'Legacy import license',
            'description' => 'Automotive importer authorization.',
            'wizard_step' => 3,
            'applies_to' => 'company',
            'is_required' => false,
            'accepted_mimes' => 'pdf,jpg,png',
            'max_size_kb' => 5120,
            'sort_order' => 7,
            'is_active' => true,
        ]);

        $this->seed(VerificationRequirementsSeeder::class);

        $this->assertDatabaseHas('verification_requirements', [
            'code' => 'technology_partner_authorization',
            'title' => 'Technology Vendor or Cloud Partner Authorization',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('verification_requirements', [
            'code' => 'import_license',
            'title' => 'Retired duplicate verification requirement',
            'is_active' => false,
        ]);
    }

    public function test_all_eight_part7_seeders_populate_idempotently(): void
    {
        $this->seed(ProfessionalPortalTypesSeeder::class);
        $this->seed(TrustBadgeTiersSeeder::class);
        $this->seed(AddonSettingsSeeder::class);
        $this->seed(VerificationRequirementsSeeder::class);

        $this->assertSame(10, ProfessionalPortalType::query()->count());
        $this->assertGreaterThanOrEqual(11, ProfessionalKycRequirement::query()->count());
        $this->assertSame(5, TrustBadgeTier::query()->count());
        $this->assertGreaterThanOrEqual(12, SeoSetting::query()->count());
        $this->assertGreaterThanOrEqual(9, CustomCodeSnippet::query()->count());
        $this->assertGreaterThanOrEqual(4, Advertisement::query()->count());
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('addon_settings')->count());
        $this->assertDatabaseHas('addon_settings', ['slug' => 'custom-domain-storefront', 'is_enabled' => 0]);
        $this->assertGreaterThanOrEqual(9, VerificationRequirement::query()->count());
    }

    public function test_part22_advertising_click_tracking_and_custom_code_snippets(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.settings.advertising'))->assertOk();

        $ad = Advertisement::query()->firstOrFail();
        $this->get(route('ads.click', $ad))->assertRedirect();
        $this->assertSame(1, (int) $ad->fresh()->clicks);

        $this->postJson(route('ads.impression', $ad))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(1, (int) $ad->fresh()->impressions);

        // Activate a head snippet and verify history saved + rendered on homepage
        $snippet = CustomCodeSnippet::query()->where('slug', 'ga4')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.settings.advertising.snippets.update', $snippet), [
            'name' => 'Google Analytics 4 (GA4)',
            'placement' => 'head',
            'page_scope' => 'all',
            'code' => '<!-- KAD_GA4_MARKER_991 -->',
            'is_active' => '1',
        ])->assertRedirect();

        $this->assertNotEmpty($snippet->fresh()->history_json);
        $this->get('/')->assertOk()->assertSee('KAD_GA4_MARKER_991', false);
    }

    public function test_retired_dealer_storefront_is_replaced_by_remitova_domain_services(): void
    {
        $admin = $this->makeAdmin();
        $client = $this->makeBusinessClient();
        $this->seed(AddonSettingsSeeder::class);

        $this->assertDatabaseHas('addon_settings', [
            'slug' => 'custom-domain-storefront',
            'is_enabled' => 0,
        ]);
        $this->actingAs($admin)->get(route('admin.remitova.catalog'))
            ->assertOk()
            ->assertSee('USD is the package base');
        $this->get('/domains')->assertOk()->assertDontSee('Kenya Auto Deals');
        $this->actingAs($client)->get(route('remitova.portal.domains'))
            ->assertOk()
            ->assertDontSee('Kenya Auto Deals');
    }

    public function test_part27_global_search_and_audited_impersonation_guard(): void
    {
        $admin = $this->makeAdmin();
        $otherAdmin = $this->makeAdmin();
        $client = $this->makeBusinessClient();

        // Ctrl+K Global Search returns the organization client account.
        $this->actingAs($admin)
            ->getJson(route('admin.global-search', ['q' => 'Westlands']))
            ->assertOk()
            ->assertJsonPath('results.0.group', 'Users & Organizations');

        // Cannot impersonate another admin
        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', $otherAdmin->id), ['reason' => 'Testing admin block'])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Mandatory reason enforced
        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', $client->id), ['reason' => 'no'])
            ->assertSessionHasErrors('reason');

        // Valid audited read-only impersonation starts, logs & blocks account mutations.
        $this->actingAs($admin)
            ->post(route('admin.users.impersonate', $client->id), [
                'reason' => 'Support ticket #778 — verify client workspace',
                'read_only' => '1',
            ])
            ->assertRedirect();

        $this->assertSame($client->id, auth()->id());
        $log = ImpersonationLog::query()->where('target_user_id', $client->id)->firstOrFail();
        $this->assertTrue($log->is_read_only);
        $this->assertNull($log->ended_at);

        $this->put('/account/profile', ['name' => 'Unauthorized Change'])
            ->assertStatus(403);

        // Exit impersonation cleanly restores admin & closes audit log
        $this->post(route('admin.impersonate.stop'))->assertRedirect(route('admin.users.index'));
        $this->assertSame($admin->id, auth()->id());
        $this->assertSame('manual', $log->fresh()->ended_reason);
    }

    public function test_part28_ten_professional_portals_resume_wizard_cv_pdf_vcard_badges_and_part29_seo(): void
    {
        $admin = $this->makeAdmin();
        $user = User::query()->create([
            'name' => 'Samuel Ochieng',
            'email' => 'pro-p7-'.Str::random(5).'@example.test',
            'phone' => '+254722111333',
            'password' => Hash::make('ProPass!2026'),
            'role' => 'professional',
            'county' => 'Nairobi',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ]);

        $qaType = ProfessionalPortalType::query()->where('slug', 'quality-assurance')->firstOrFail();

        // Walk key steps of 10-step Resume Wizard
        $this->actingAs($user)->get(route('professional.wizard', 1))->assertOk();
        $this->actingAs($user)->post(route('professional.wizard.save', 1), [
            'portal_type_id' => $qaType->id,
            'full_name' => 'Samuel Ochieng',
            'headline' => 'Software Quality Assurance Specialist',
            'organization_name' => 'CloudTest Labs',
            'years_experience' => 9,
        ])->assertRedirect(route('professional.wizard', 2));

        $this->actingAs($user)->post(route('professional.wizard.save', 4), [
            'summary' => 'Software quality assurance specialist testing web applications, APIs and cloud workflows. Produces clear defect reports and practical release recommendations for client teams.',
            'hourly_rate_usd' => 45,
        ])->assertRedirect(route('professional.wizard', 5));

        $this->actingAs($user)->post(route('professional.wizard.save', 8), [
            'skills_lines' => 'Test automation, API testing, accessibility, performance testing, CI/CD, defect reporting',
        ])->assertRedirect(route('professional.wizard', 9));

        $this->actingAs($user)->post(route('professional.wizard.save', 10))->assertRedirect();

        $profile = ProfessionalProfile::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($profile->is_published);

        // Public directory, profile, QR card, .vcf vCard & branded PDF CV (registered in verified_documents)
        $this->get(route('professionals.index'))->assertOk()->assertSee('Samuel Ochieng');
        $this->get(route('professionals.by-type', 'quality-assurance'))->assertOk()->assertSee('Samuel Ochieng');
        $this->get(route('professionals.show', $profile->slug))->assertOk()->assertSee('CloudTest Labs');
        $this->get(route('professionals.card', $profile->slug))->assertOk()->assertSee('VERIFIED PROFESSIONAL');
        $this->get(route('professionals.vcard', $profile->slug))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/vcard; charset=UTF-8')
            ->assertSee('BEGIN:VCARD', false);
        $this->get(route('professionals.cv.pdf', $profile->slug))->assertOk();
        $this->assertNotNull($profile->fresh()->verification_code);

        // Admin approves KYC -> awards points & promotes to Bronze badge (>= 100 pts)
        $this->actingAs($admin)->get(route('admin.settings.professionals'))->assertOk();
        $this->actingAs($admin)->post(route('admin.settings.professionals.review', $profile), [
            'action' => 'verify',
        ])->assertRedirect();

        $profile->refresh();
        $this->assertSame('verified', $profile->kyc_status);
        $this->assertGreaterThanOrEqual(100, (int) $profile->points);
        $this->assertSame('bronze', $profile->badge_tier_slug);

        // The current IT service catalog and SEO controls remain available to admins.
        $this->actingAs($admin)->get(route('admin.remitova.catalog'))->assertOk();
        $this->actingAs($admin)->get(route('admin.settings.seo'))->assertOk();
        $homeSeo = SeoSetting::query()->where('key', 'home')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.settings.seo.page', $homeSeo), [
            'meta_title' => 'Software Quality Assurance & Testing | Remitova',
            'meta_description' => 'Plan reliable software releases with functional, API, accessibility and performance testing from Remitova technology specialists.',
            'schema_type' => 'WebPage',
        ])->assertRedirect();
        $this->assertSame('Software Quality Assurance & Testing | Remitova', $homeSeo->fresh()->meta_title);
    }
}
