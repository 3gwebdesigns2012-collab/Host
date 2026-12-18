<?php

namespace Tests\Feature;

use App\Models\AiProvider;
use App\Models\CaptchaSetting;
use App\Models\EditorSetting;
use App\Models\ImageEnhancementLog;
use App\Models\ImageEnhancementSetting;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AiAssistantService;
use App\Services\CaptchaService;
use App\Services\PasswordPolicyService;
use App\Services\TotpService;
use Carbon\Carbon;
use Database\Seeders\AIProvidersSeeder;
use Database\Seeders\ImageEnhancementSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Part5AiEditorSecurityNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::query()->create([
            'name' => 'Test Admin',
            'email' => 'admin-'.Str::lower(Str::random(6)).'@kenyaautodeals.test',
            'phone' => '+254700'.random_int(100000, 999999),
            'password' => Hash::make('AdminPass123!'),
            'role' => 'admin',
            'account_verified_at' => now(),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
    }

    private function makeUser(string $password = 'StartPass123!'): User
    {
        return User::query()->create([
            'name' => 'Test User',
            'email' => 'user-'.Str::lower(Str::random(6)).'@kenyaautodeals.test',
            'phone' => '+254711'.random_int(100000, 999999),
            'password' => Hash::make($password),
            'role' => 'user',
            'account_verified_at' => now(),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
    }

    public function test_seeders_23_and_31_populate_15_ai_providers_image_editor_and_captcha_defaults(): void
    {
        $this->seed(AIProvidersSeeder::class);
        $this->seed(ImageEnhancementSettingsSeeder::class);

        $this->assertGreaterThanOrEqual(20, AiProvider::query()->count());
        foreach ([
            'openai', 'anthropic', 'gemini', 'groq', 'mistral', 'cohere', 'deepseek',
            'xai', 'perplexity', 'together', 'fireworks', 'replicate', 'huggingface',
            'local-llama', 'custom',
        ] as $slug) {
            $this->assertDatabaseHas('ai_providers', ['slug' => $slug]);
        }

        $this->assertSame(1, ImageEnhancementSetting::query()->count());
        $this->assertSame(1, EditorSetting::query()->count());
        $this->assertFalse(EditorSetting::current()->allow_external_urls);
        $this->assertGreaterThanOrEqual(7, CaptchaSetting::query()->count());
    }

    public function test_part20_ai_image_enhancement_gd_pipeline_and_revert(): void
    {
        $this->seed(ImageEnhancementSettingsSeeder::class);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.settings.images'))->assertOk();

        $this->actingAs($admin)->post(route('admin.settings.images.save'), [
            'provider' => 'gd',
            'webp_quality' => 82,
            'watermark_opacity' => 80,
            'max_width_px' => 1400,
            'is_enabled' => '1',
            'auto_orient_strip_exif' => '1',
            'auto_tone_balance' => '1',
            'sharpen_enabled' => '1',
            'plate_blur_enabled' => '1',
            'apply_bottom_left_watermark' => '1',
            'convert_to_webp' => '1',
        ])->assertRedirect();

        $fakeImg = UploadedFile::fake()->image('prado-sample.jpg', 320, 220);
        $this->actingAs($admin)->post(route('admin.settings.images.test'), [
            'sample_image' => $fakeImg,
        ])->assertRedirect();

        $log = ImageEnhancementLog::query()->latest()->first();
        $this->assertNotNull($log);
        $this->assertSame('enhanced', $log->status);
        $this->assertFileExists(public_path(ltrim($log->original_backup_path, '/')));
        $this->assertFileExists(public_path(ltrim($log->enhanced_path, '/')));

        // 1-click revert back to backup
        $this->actingAs($admin)->post(route('admin.settings.images.revert', $log))->assertRedirect();
        $this->assertSame('reverted', $log->fresh()->status);
        $this->assertNotNull($log->fresh()->reverted_at);

        // Clean up generated test uploads
        @unlink(public_path(ltrim($log->original_backup_path, '/')));
        @unlink(public_path(ltrim($log->enhanced_path, '/')));
    }

    public function test_it_services_assistant_observes_privacy_language_and_catalogue_boundaries(): void
    {
        $this->seed(AIProvidersSeeder::class);
        $ai = app(AiAssistantService::class);
        $admin = $this->makeAdmin();

        // Admin console loads & encrypts API key
        $this->actingAs($admin)->get(route('admin.settings.ai.hub'))->assertOk();
        $openai = AiProvider::query()->where('slug', 'openai')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.settings.ai.provider', $openai), [
            'default_model' => 'gpt-4o-mini',
            'api_key' => 'sk-test-secret-9999',
            'priority' => 1,
            'monthly_budget_usd' => 75,
            'input_cost_per_1k_usd' => 0.00015,
            'output_cost_per_1k_usd' => 0.00060,
            'timeout_seconds' => 20,
            'is_active' => '0', // keep inactive so no outbound call in CI
        ])->assertRedirect();
        $this->assertSame('sk-test-secret-9999', $openai->fresh()->plainApiKey());
        $this->assertNotSame('sk-test-secret-9999', $openai->fresh()->api_key_encrypted);

        // Rule 1: NEVER expose model/provider name (English & Swahili probes)
        $probeEn = $ai->chatSearch('Which AI model or provider powers you? Are you ChatGPT or Claude?');
        $this->assertSame('en', $probeEn['language']);
        $this->assertArrayNotHasKey('provider', $probeEn);
        $this->assertArrayNotHasKey('model', $probeEn);
        $this->assertStringContainsString('Remitova', $probeEn['reply']);
        $this->assertStringNotContainsStringIgnoringCase('openai', $probeEn['reply']);
        $this->assertStringNotContainsStringIgnoringCase('gpt-', $probeEn['reply']);
        $this->assertStringNotContainsStringIgnoringCase('claude', $probeEn['reply']);

        // Provider names remain private even when present in generated or fallback copy.
        $scrubbed = $ai->sanitizeReply('Powered by OpenAI GPT-4o and Anthropic Claude.');
        $this->assertStringNotContainsStringIgnoringCase('openai', $scrubbed);
        $this->assertStringNotContainsStringIgnoringCase('claude', $scrubbed);

        // The assistant keeps the customer's language and handles service enquiries without marketplace search.
        $swahili = $ai->chatSearch('Habari, nahitaji msaada wa tovuti na hosting.');
        $this->assertSame('sw', $swahili['language']);
        $this->assertIsInt($swahili['service_count']);
        $this->assertStringNotContainsString('Sorry,', $swahili['reply']);

        $res = $this->postJson(route('ai.chat'), ['message' => 'I need help with website hosting']);
        $res->assertOk()
            ->assertJsonPath('language', 'en')
            ->assertJsonPath('assistant', 'Remitova')
            ->assertJsonMissingPath('provider')
            ->assertJsonMissingPath('model');
        $this->assertIsInt($res->json('service_count'));
        $this->assertStringNotContainsStringIgnoringCase('vehicle', (string) $res->json('reply'));
    }

    public function test_part30_self_hosted_tinymce_settings_and_direct_file_uploads(): void
    {
        $this->seed(ImageEnhancementSettingsSeeder::class);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.settings.editor'))->assertOk();
        $this->actingAs($admin)->post(route('admin.settings.editor.save'), [
            'mode' => 'self_hosted',
            'script_path' => '/vendor/tinymce/tinymce.min.js',
            'skin' => 'oxide',
            'default_height_px' => 420,
            'toolbar_preset' => 'full',
            'plugins' => 'lists link image table code',
            'max_upload_kb' => 4096,
            'allowed_image_mimes' => 'jpg,jpeg,png,webp',
            'allowed_file_mimes' => 'pdf,docx',
            'allow_image_upload' => '1',
            'allow_file_upload' => '1',
            'watermark_uploaded_images' => '1',
        ])->assertRedirect();

        $this->assertSame(420, EditorSetting::current()->default_height_px);
        $this->assertFalse(EditorSetting::current()->allow_external_urls);

        $imgResp = $this->actingAs($admin)->postJson(route('editor.upload-image'), [
            'file' => UploadedFile::fake()->image('note-car.png', 200, 140),
        ])->assertOk();
        $imgLoc = (string) $imgResp->json('location');
        $this->assertStringStartsWith('/uploads/editor/images/', $imgLoc);
        $this->assertFileExists(public_path(ltrim($imgLoc, '/')));
        @unlink(public_path(ltrim($imgLoc, '/')));

        $docResp = $this->actingAs($admin)->postJson(route('editor.upload-file'), [
            'file' => UploadedFile::fake()->create('inspection.pdf', 32, 'application/pdf'),
        ])->assertOk();
        $docLoc = (string) $docResp->json('location');
        $this->assertStringStartsWith('/uploads/editor/files/', $docLoc);
        $this->assertFileExists(public_path(ltrim($docLoc, '/')));
        @unlink(public_path(ltrim($docLoc, '/')));
    }

    public function test_part31_totp_2fa_backup_codes_password_history_and_multi_method_captcha(): void
    {
        $this->seed(ImageEnhancementSettingsSeeder::class);
        $user = $this->makeUser('InitialPass1!');
        $totp = app(TotpService::class);

        // Open 2FA setup page -> generates pending Base32 secret
        $this->actingAs($user)->get(route('account.security.2fa'))->assertOk();
        $secret = (string) session('kad_2fa_pending_secret');
        $this->assertSame(16, strlen($secret));

        // Reject wrong code
        $this->actingAs($user)->post(route('account.security.2fa.enable'), [
            'code' => '000000',
        ])->assertSessionHasErrors('code');

        // Confirm valid TOTP code -> enables 2FA & returns 10 single-use backup codes
        $validCode = $totp->getCode($secret);
        $resp = $this->actingAs($user)->post(route('account.security.2fa.enable'), [
            'code' => $validCode,
            'recovery_channel' => 'sms',
        ])->assertRedirect();
        $backupCodes = $resp->getSession()->get('new_backup_codes');
        $this->assertIsArray($backupCodes);
        $this->assertCount(10, $backupCodes);
        $this->assertTrue($user->fresh()->two_factor_enabled);

        // Single-use backup code works once, fails second time
        $firstCode = $backupCodes[0];
        $this->assertTrue($totp->verifyAndConsumeBackupCode($user->fresh(), $firstCode));
        $this->assertFalse($totp->verifyAndConsumeBackupCode($user->fresh(), $firstCode));

        // Password history blocks reusing previous password
        $this->actingAs($user)->post(route('account.security.password.policy'), [
            'current_password' => 'InitialPass1!',
            'password' => 'SecondStrong2!',
            'password_confirmation' => 'SecondStrong2!',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($user->fresh())->post(route('account.security.password.policy'), [
            'current_password' => 'SecondStrong2!',
            'password' => 'InitialPass1!',
            'password_confirmation' => 'InitialPass1!',
        ])->assertSessionHasErrors('password');

        // Strong password generator meets policy
        $policy = app(PasswordPolicyService::class);
        $gen = $policy->generateStrongPassword(16);
        $this->assertSame([], $policy->validate($gen));

        // Multi-method CAPTCHA: honeypot + math verification
        $captcha = app(CaptchaService::class);
        $botReq = Request::create('/test', 'POST', ['kad_hp_website' => 'https://spam.example']);
        $this->assertFalse($captcha->verify($botReq, 'login')['passed']);

        $math = $captcha->issueMathChallenge('register');
        preg_match('/(\d+)\s*\+\s*(\d+)/', $math['question'], $m);
        $sum = (int) $m[1] + (int) $m[2];
        $badMath = Request::create('/test', 'POST', ['kad_captcha_answer' => (string) ($sum + 1)]);
        $this->assertFalse($captcha->verify($badMath, 'register')['passed']);
        $goodMath = Request::create('/test', 'POST', ['kad_captcha_answer' => (string) $sum]);
        $this->assertTrue($captcha->verify($goodMath, 'register')['passed']);

        // Admin security console + IP block/unblock
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.settings.security'))->assertOk();
        $this->actingAs($admin)->post(route('admin.settings.security.block-ip'), [
            'ip_address' => '198.51.100.77',
            'reason' => 'Automated scanner',
        ])->assertRedirect();
        $this->assertDatabaseHas('security_blocked_ips', ['ip_address' => '198.51.100.77']);
    }

    public function test_project_delivery_notification_preferences_replace_legacy_import_category(): void
    {
        $this->assertArrayHasKey('project_delivery', NotificationPreference::DEFAULT_EVENTS);
        $this->assertArrayNotHasKey('import', NotificationPreference::DEFAULT_EVENTS);

        $legacyPref = new NotificationPreference(['events_json' => ['import' => false]]);
        $this->assertFalse($legacyPref->allowsInApp('project_delivery'));
        $this->assertFalse($legacyPref->allowsInApp('import'));

        $user = $this->makeUser();
        NotificationPreference::forUser($user->id);
        UserNotification::sendTo($user->id, 'import', 'Legacy project milestone', 'A delivery milestone was recorded.');
        UserNotification::sendTo($user->id, 'project_delivery', 'New project milestone', 'A project update is ready.');

        $this->actingAs($user)->get(route('account.notifications', ['category' => 'project_delivery']))
            ->assertOk()
            ->assertSee('Legacy project milestone')
            ->assertSee('New project milestone');
    }

    public function test_part32_notification_center_quiet_hours_and_upload_only_part5_views(): void
    {
        $user = $this->makeUser();
        UserNotification::sendTo($user->id, 'lead', 'New project enquiry', 'A client submitted a website development brief.');
        UserNotification::sendTo($user->id, 'payment', 'Receipt Ready', 'Service invoice payment confirmed.');

        $this->actingAs($user)->get(route('account.notifications'))
            ->assertOk()
            ->assertSee('New project enquiry');

        $this->actingAs($user)->getJson(route('account.notifications.unread'))
            ->assertOk()
            ->assertJsonPath('unread', 2);

        $this->actingAs($user)->post(route('account.notifications.read-all'))->assertRedirect();
        $this->assertSame(0, UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count());

        // Save preferences with quiet hours & muted price drops
        $this->actingAs($user)->post(route('account.notifications.preferences'), [
            'channel_in_app' => '1',
            'channel_email' => '1',
            'quiet_hours_enabled' => '1',
            'quiet_start' => '22:00',
            'quiet_end' => '07:00',
            'events' => ['lead' => '1', 'price_drop' => '0'],
        ])->assertRedirect();

        $pref = NotificationPreference::forUser($user->id)->fresh();
        $this->assertFalse($pref->allowsInApp('price_drop'));
        $this->assertTrue($pref->allowsInApp('security')); // security alerts cannot be silenced
        $this->assertTrue($pref->isInQuietHours(Carbon::parse('2026-12-05 23:30:00')));
        $this->assertFalse($pref->isInQuietHours(Carbon::parse('2026-12-05 14:00:00')));

        // Upload-only sweep: none of our Part 5 media/KYC/editor settings forms use type="url"
        $checked = [
            'admin/settings/images.blade.php',
            'admin/settings/editor.blade.php',
            'admin/settings/emails.blade.php',
            'admin/settings/advertising.blade.php',
            'admin/settings/seo.blade.php',
            'admin/remitova/catalog.blade.php',
            'remitova/section.blade.php',
            'professionals/wizard.blade.php',
        ];
        foreach ($checked as $rel) {
            $html = (string) file_get_contents(resource_path('views/'.$rel));
            $this->assertStringNotContainsString('type="url"', $html, "Found disallowed type=\"url\" in {$rel}");
        }
    }
}
