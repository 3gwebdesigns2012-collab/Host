<?php

namespace Tests\Feature;

use App\Models\AgentVideo;
use App\Models\AiVoiceProfile;
use App\Models\MessagingProvider;
use App\Models\SalesAgentProfile;
use App\Models\SecurityAuditLog;
use App\Models\Tenant;
use App\Models\TenantSeoConfig;
use App\Models\TenantSeoFile;
use App\Models\User;
use App\Models\VideoExportPreset;
use App\Models\VideoMusicTrack;
use App\Models\VideoTemplate;
use App\Models\VideoTemplateCategory;
use App\Models\WafCustomRule;
use App\Services\SmartMessagingRouterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Pr31Part11Part12EscrowAccompanimentMessagingTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email, string $name = 'Test User'): User
    {
        return User::query()->create([
            'tenant_id' => 1,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('SecretPass!123'),
            'role' => $role,
            'phone' => '+254710000111',
            'county' => 'Nairobi',
            'is_active' => true,
            'is_verified' => true,
            'email_verified_at' => now(),
            'otp_verified_at' => now(),
            'must_change_password' => false,
        ]);
    }

    private function ensurePrimaryTenant(): Tenant
    {
        return Tenant::query()->firstOrCreate(
            ['id' => 1],
            [
                'slug' => 'kenya',
                'name' => 'Remitova',
                'country_code' => 'KE',
                'country_name' => 'Kenya',
                'primary_domain' => 'remitova.co.ke',
                'default_currency' => 'KES',
                'default_locale' => 'en',
                'timezone' => 'Africa/Nairobi',
                'is_primary' => true,
                'status' => 'active',
            ]
        );
    }

    public function test_per_tenant_seo_files_sitemaps_and_head_isolation(): void
    {
        $this->ensurePrimaryTenant();
        $ug = Tenant::query()->create([
            'slug' => 'uganda',
            'name' => 'Uganda Auto Deals',
            'country_code' => 'UG',
            'country_name' => 'Uganda',
            'primary_domain' => 'ugandaautodeals.co.ug',
            'default_currency' => 'UGX',
            'default_locale' => 'en',
            'timezone' => 'Africa/Kampala',
            'is_primary' => false,
            'status' => 'active',
        ]);

        TenantSeoConfig::query()->updateOrCreate(
            ['tenant_id' => 1],
            ['ga4_id' => 'G-KEONLY1111', 'gtm_id' => 'GTM-KE111', 'custom_head_code' => '<!-- KE-ONLY-HEAD -->']
        );
        TenantSeoConfig::query()->updateOrCreate(
            ['tenant_id' => $ug->id],
            ['ga4_id' => 'G-UGONLY2222', 'gtm_id' => 'GTM-UG222', 'custom_head_code' => '<!-- UG-ONLY-HEAD -->']
        );

        $this->get('/sitemap-index.xml')->assertOk()->assertSee('sitemap-services-1.xml');
        $this->get('/sitemap-listings.xml')->assertRedirect('/sitemap.xml');
        $this->get('/sitemap-video.xml')->assertOk();
        $this->get('/sitemap-news.xml')->assertOk();
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap:');
        $this->get('/llms.txt')->assertOk()->assertSee('Canonical Base:');
        $this->get('/.well-known/security.txt')->assertOk()->assertSee('Canonical:');
        $this->get('/trust-center')->assertOk()->assertSee('Trust');

        // Custom per-tenant robots.txt override
        TenantSeoFile::query()->updateOrCreate(
            ['tenant_id' => 1, 'file_type' => 'robots'],
            ['content' => "User-agent: *\nAllow: /\n# CUSTOM-KE-ROBOTS", 'is_custom' => true]
        );
        $this->get('/robots.txt')->assertOk()->assertSee('CUSTOM-KE-ROBOTS');
    }

    public function test_29_whatsapp_and_20_sms_providers_seeded_and_smart_routing_logic(): void
    {
        $this->ensurePrimaryTenant();
        $this->seed(\Database\Seeders\MessagingProvidersSeeder::class);

        $this->assertSame(29, MessagingProvider::query()->where('channel', 'whatsapp')->count());
        $this->assertSame(20, MessagingProvider::query()->where('channel', 'sms')->count());

        // Scenario 1: Highest-priority provider is active BUT exhausted (balance = 0) -> MUST be skipped!
        MessagingProvider::query()->where('slug', 'advanta_sms')->update([
            'is_active' => true,
            'priority' => 1,
            'credit_balance' => 0.00,
            'cost_per_message' => 0.005,
            'supports_international' => false,
            'supported_countries_json' => json_encode(['KE']),
            'supported_telcos_json' => json_encode(['safaricom', 'airtel']),
        ]);
        // Scenario 2: Safaricom-only funded KE local provider
        MessagingProvider::query()->where('slug', 'celcom_sms')->update([
            'is_active' => true,
            'priority' => 2,
            'credit_balance' => 50.00,
            'cost_per_message' => 0.005,
            'supports_international' => false,
            'supported_countries_json' => json_encode(['KE']),
            'supported_telcos_json' => json_encode(['safaricom']),
        ]);
        // Scenario 3: Airtel-supporting funded Pan-African provider
        MessagingProvider::query()->where('slug', 'africastalking_sms')->update([
            'is_active' => true,
            'priority' => 3,
            'credit_balance' => 100.00,
            'cost_per_message' => 0.008,
            'supports_international' => true,
            'supported_countries_json' => json_encode(['KE', 'UG', 'TZ']),
            'supported_telcos_json' => json_encode(['safaricom', 'airtel', 'telkom']),
        ]);
        // Scenario 4: Global international provider (UK/US)
        MessagingProvider::query()->where('slug', 'twilio_sms')->update([
            'is_active' => true,
            'priority' => 4,
            'credit_balance' => 80.00,
            'cost_per_message' => 0.045,
            'supports_international' => true,
            'supported_countries_json' => json_encode(['*']),
            'supported_telcos_json' => json_encode(['*']),
        ]);

        /** @var SmartMessagingRouterService $router */
        $router = app(SmartMessagingRouterService::class);

        // Safaricom KE -> skips exhausted advanta_sms, picks celcom_sms!
        $saf = $router->evaluateRouting('sms', '+254710496209');
        $this->assertSame('KE', $saf['country']);
        $this->assertSame('safaricom', $saf['telco']);
        $this->assertSame('celcom_sms', $saf['selected']?->slug);

        // Airtel KE -> skips exhausted advanta_sms AND safaricom-only celcom_sms, picks africastalking_sms!
        $airtel = $router->evaluateRouting('sms', '+254733123456');
        $this->assertSame('airtel', $airtel['telco']);
        $this->assertSame('africastalking_sms', $airtel['selected']?->slug);

        // UK international -> skips local-only & Africa-only, picks global twilio_sms!
        $uk = $router->evaluateRouting('sms', '+447700900123');
        $this->assertSame('GB', $uk['country']);
        $this->assertTrue($uk['is_international']);
        $this->assertSame('twilio_sms', $uk['selected']?->slug);
    }

    public function test_admin_system_tools_blocked_for_support_staff_and_audit_logs_immutable(): void
    {
        $this->ensurePrimaryTenant();
        $admin = $this->makeUser('admin', 'admin31@example.com', 'Super Admin');
        $support = $this->makeUser('support_staff', 'support31@example.com', 'Support Agent');

        // Support Staff strictly blocked (403) on File Manager, DB Explorer, Settings, Escrow, Video Studio
        $this->actingAs($support)->get(route('admin.system.files'))->assertStatus(403);
        $this->actingAs($support)->get(route('admin.system.database'))->assertStatus(403);
        $this->actingAs($support)->get(route('admin.settings.seo-files'))->assertStatus(403);
        $this->actingAs($support)->get(route('admin.settings.messaging-providers'))->assertStatus(403);
        $this->actingAs($support)->get(route('admin.settings.security-fortress'))->assertStatus(403);
        $this->actingAs($support)->get(route('admin.settings.performance-budgets'))->assertStatus(403);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.settings.escrow'), 'Retired automotive escrow settings must not be routable.');
        $this->actingAs($support)->get(route('admin.video-studio.index'))->assertStatus(403);

        // Support Staff IS allowed on Get an Agent Accompaniment Desk!
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.accompaniment.index'), 'Retired automotive accompaniment tools must not be routable.');

        // Admin can open File Manager & Database Explorer
        $this->actingAs($admin)->get(route('admin.system.files'))->assertOk()->assertSee('Website File Manager');
        $this->actingAs($admin)->get(route('admin.system.database', ['table' => 'tenants']))->assertOk()->assertSee('remitova.co.ke');

        // Immutable SHA-256 audit log blocks update & delete
        $entry = SecurityAuditLog::record('test.immutable', 'info', 'demo', '1');
        $this->assertTrue(SecurityAuditLog::verifyChain()['valid']);
        $this->expectException(\RuntimeException::class);
        $entry->update(['event' => 'tampered']);
    }

    public function test_part11_and_part12_seeders_video_studio_script_save_srt_and_share_tracking(): void
    {
        $this->ensurePrimaryTenant();
        $this->seed(\Database\Seeders\Part11SecuritySeoPerformanceMasterSeeder::class);
        $this->seed(\Database\Seeders\Part12VideoStudioMasterSeeder::class);

        $this->assertGreaterThanOrEqual(12, VideoTemplateCategory::query()->count());
        $this->assertSame(8, VideoTemplate::query()->count());
        $this->assertSame(50, VideoMusicTrack::query()->count());
        $this->assertSame(24, AiVoiceProfile::query()->count());
        $this->assertSame(10, VideoExportPreset::query()->count());
        $this->assertGreaterThanOrEqual(12, WafCustomRule::query()->count());

        // Verify non-breaking-news flagship template exists!
        $this->assertTrue(VideoTemplate::query()->where('headline_template', 'like', '%Digital Services%')->exists());

        // RUM telemetry collector works
        $this->postJson(route('api.rum.collect'), [
            'path' => '/',
            'device_class' => 'mobile',
            'ttfb_ms' => 140,
            'fcp_ms' => 520,
            'lcp_ms' => 810,
            'cls_score' => 0.02,
            'inp_ms' => 65,
        ])->assertOk()->assertJsonPath('ok', true);

        // Verified sales agent opens AI Video Studio, generates 3 scripts, saves video, gets SRT, tracks UTM click
        $agentUser = $this->makeUser('sales_agent', 'studio-agent@example.com', 'Grace Agent');
        $profile = SalesAgentProfile::query()->create([
            'tenant_id' => 1,
            'user_id' => $agentUser->id,
            'agent_code' => 'AGT-VID-01',
            'referral_code' => 'GRACE254',
            'status' => 'active',
            'kyc_status' => 'approved',
            'verification_gate_status' => 'verified',
            'verification_fee_paid' => true,
        ]);

        $this->actingAs($agentUser)->get(route('sales-agent.video-studio'))
            ->assertOk()
            ->assertSee('GRACE254')
            ->assertSee('Auto Remove Real BG');

        $sc = $this->actingAs($agentUser)->postJson(route('sales-agent.video-studio.script'), [
            'topic' => 'Digital Services for Growing Businesses',
            'language' => 'sw',
            'tone' => 'urgent',
            'duration_sec' => 30,
        ]);
        $sc->assertOk()->assertJsonPath('ok', true);
        $this->assertCount(3, (array) $sc->json('variations'));

        $tpl = VideoTemplate::query()->first();
        $saved = $this->actingAs($agentUser)->postJson(route('sales-agent.video-studio.save'), [
            'template_id' => $tpl->id,
            'title' => 'My Best In Africa Promo',
            'headline_text' => 'Digital Services for Growing Businesses',
            'banner_tag' => 'NO. 1 IN AFRICA',
            'aspect_ratio' => '9:16',
            'duration_sec' => 30,
            'language_code' => 'sw',
            'bg_removal_mode' => 'ai_auto',
            'video_ai_enhanced' => true,
            'voice_ai_enhanced' => true,
            'referral_badge_side' => 'left',
            'export_format' => 'webm',
            'script_text' => 'Karibu Remitova! Tumia nambari GRACE254.',
        ]);
        $saved->assertOk()->assertJsonPath('ok', true);
        $video = AgentVideo::query()->where('agent_id', $profile->id)->latest('id')->firstOrFail();

        // Download SRT captions
        $this->actingAs($agentUser)->get(route('sales-agent.video-studio.srt', $video))
            ->assertOk()
            ->assertSee('00:00:00,000 -->', false);

        // Public tracked UTM redirect increments clicks_count and appends ?ref=GRACE254
        $redir = $this->get(route('video.share.redirect', ['token' => $video->share_token, 'src' => 'whatsapp']));
        $redir->assertRedirect();
        $this->assertStringContainsString('ref=GRACE254', (string) $redir->headers->get('Location'));
        $this->assertSame(1, (int) $video->fresh()->clicks_count);
    }
}
