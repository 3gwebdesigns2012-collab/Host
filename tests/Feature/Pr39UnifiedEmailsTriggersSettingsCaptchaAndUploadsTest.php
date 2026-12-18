<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use App\Models\CaptchaSetting;
use App\Models\NotificationTrigger;
use App\Models\Setting;
use App\Models\User;
use App\Services\AvatarUploadService;
use App\Services\CaptchaService;
use Database\Seeders\NotificationTriggersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Pr39UnifiedEmailsTriggersSettingsCaptchaAndUploadsTest extends TestCase
{
    use RefreshDatabase;

    private static int $seq = 1;

    private function makeAdmin(): User
    {
        $n = self::$seq++;

        return User::query()->create([
            'tenant_id' => 1,
            'name' => "PR39 Admin {$n}",
            'email' => "pr39.admin{$n}@example.com",
            'phone' => '+25479900'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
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

    public function test_all_email_templates_extend_master_and_zero_raw_or_standalone_html_mail_calls_remain(): void
    {
        $views = glob(resource_path('views/emails/*.blade.php')) ?: [];
        $this->assertNotEmpty($views);

        foreach ($views as $viewPath) {
            if (basename($viewPath) === 'unsubscribed.blade.php') {
                continue; // Web landing page, not an outbound email
            }
            $src = (string) file_get_contents($viewPath);
            $this->assertStringContainsString(
                "@extends('emails.layouts.master')",
                $src,
                'Email template '.basename($viewPath).' must extend emails.layouts.master for uniform styling.'
            );
        }

        // Verify zero Mail::raw() or Mail::html() remain under app/
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($it as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression(
                '/\bMail::(raw|html)\s*\(/',
                $code,
                'Found non-master Mail::raw/html call in '.$file->getPathname()
            );
        }

        // Verify raw-html-wrapper and package-expiry render inside master layout
        $wrapped = view('emails.raw-html-wrapper', [
            'title' => 'Sample Unified Notice',
            'banner' => 'Official Test',
            'showHeading' => true,
            'htmlBody' => '<p>Unified body content check.</p>',
        ])->render();
        $this->assertStringContainsString('Unified body content check.', $wrapped);
        $this->assertStringContainsString('background-color:#ffffff', $wrapped);
    }

    public function test_forty_multi_channel_triggers_seeded_and_admin_can_toggle_edit_create_and_bulk_toggle(): void
    {
        $this->seed(NotificationTriggersSeeder::class);
        $this->assertGreaterThanOrEqual(40, NotificationTrigger::query()->count());

        // Idempotent re-run must preserve customized message text
        $sample = NotificationTrigger::query()->where('event_key', 'password_reset_requested')->firstOrFail();
        $sample->update(['email_subject' => 'Custom Subject Kept']);
        $this->seed(NotificationTriggersSeeder::class);
        $this->assertSame('Custom Subject Kept', $sample->fresh()->email_subject);

        $admin = $this->makeAdmin();

        // Dedicated trigger admin page renders with KPI stats
        $this->actingAs($admin)
            ->get(route('admin.settings.triggers'))
            ->assertOk()
            ->assertSee('Event Notification Triggers')
            ->assertSee('password_reset_requested')
            ->assertSee('escrow_funded');

        // Independently toggle Email OFF, SMS ON, WhatsApp OFF and edit contents
        $this->actingAs($admin)
            ->post(route('admin.settings.triggers.update', $sample), [
                'is_active' => '1',
                'send_sms' => '1',
                'email_subject' => 'Updated Reset Subject',
                'email_body' => 'Updated Reset Email Body {url}',
                'sms_body' => 'Updated Reset SMS {url}',
                'whatsapp_body' => 'Updated Reset WA {url}',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $sample->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertFalse($fresh->send_email);
        $this->assertTrue($fresh->send_sms);
        $this->assertFalse($fresh->send_whatsapp);
        $this->assertSame('Updated Reset Subject', $fresh->email_subject);
        $this->assertSame('Updated Reset SMS {url}', $fresh->sms_body);

        // Bulk toggle WhatsApp OFF across all triggers
        $this->actingAs($admin)
            ->post(route('admin.settings.triggers.bulk'), [
                'channel' => 'send_whatsapp',
                'enabled' => '0',
            ])
            ->assertRedirect();
        $this->assertSame(0, NotificationTrigger::query()->where('send_whatsapp', true)->count());

        // Create custom trigger
        $this->actingAs($admin)
            ->post(route('admin.settings.triggers.store'), [
                'event_key' => 'custom_vip_alert',
                'name' => 'Custom VIP Alert',
                'is_active' => '1',
                'send_email' => '1',
                'send_sms' => '1',
                'send_whatsapp' => '1',
                'email_subject' => 'VIP Subject',
                'email_body' => 'VIP Email',
                'sms_body' => 'VIP SMS',
                'whatsapp_body' => 'VIP WA',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('notification_triggers', ['event_key' => 'custom_vip_alert']);

        // Send preview test email via unified master template
        Mail::fake();
        $this->actingAs($admin)
            ->post(route('admin.settings.triggers.test', $sample), ['test_email' => 'preview@example.com'])
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_admin_settings_security_group_saves_without_password_min_length_collision(): void
    {
        $admin = $this->makeAdmin();

        Setting::setValue('security.kdpa_notice', 'initial', 'security', 'string');

        // 1. Canonical collision-free route POST /admin/settings/group/security (uses __ field key matching form HTML)
        $this->actingAs($admin)
            ->post(route('admin.settings.save', ['group' => 'security']), [
                'settings' => [
                    'security__kdpa_notice' => 'Updated KDPA notice text',
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('Updated KDPA notice text', Setting::getValue('security.kdpa_notice'));

        // 2. Legacy/cached POST /admin/settings/security with `settings[...]` also delegates cleanly with zero validation error
        $this->actingAs($admin)
            ->post(route('admin.settings.security.save'), [
                'settings' => [
                    'security__kdpa_notice' => 'Delegated KDPA update',
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('Delegated KDPA update', Setting::getValue('security.kdpa_notice'));
    }

    public function test_unified_settings_hub_consolidates_payments_and_ai_to_single_control_points(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Unified Settings')
            ->assertSee('Payments Console (Single Hub)')
            ->assertSee('AI Providers (Single Hub)')
            ->assertSee('CAPTCHA Providers (Google + 11)');

        // Visiting ?group=payments renders single central hub card without duplicate legacy save form
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['group' => 'payments']))
            ->assertOk()
            ->assertSee('Single Central Control Point')
            ->assertSee('Open Payments &amp; SnapCashPay', false)
            ->assertDontSee('Save Payments Settings');

        // Visiting ?group=ai_providers renders single central hub card without duplicate legacy save form
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['group' => 'ai_providers']))
            ->assertOk()
            ->assertSee('Single Central Control Point')
            ->assertSee('Open 26+ AI Providers')
            ->assertDontSee('Save AI Providers Settings');
    }

    public function test_no_hardcoded_math_captcha_google_plus_11_external_providers_and_reset_password_protected(): void
    {
        $svc = app(CaptchaService::class);
        $svc->ensureAllFormsSeeded();

        // Every currently registered form exists including reset_password, and NONE default to math or enabled
        $this->assertSame(count(CaptchaService::FORM_CATALOG), CaptchaSetting::query()->count());
        $this->assertDatabaseHas('captcha_settings', ['form_key' => 'reset_password', 'method' => 'none', 'is_enabled' => false]);
        $this->assertSame(0, CaptchaSetting::query()->where('is_enabled', true)->count());
        $this->assertSame(0, CaptchaSetting::query()->where('method', 'math')->count());

        // 2. Login, register, forgot-password, reset-password do NOT display math CAPTCHA by default
        foreach (['/login', '/register', '/forgot-password', '/reset-password/sample-token?email=a@b.com'] as $url) {
            $resp = $this->get($url)->assertOk();
            $resp->assertDontSee('kad_math_answer');
        }

        // 3. Google reCAPTCHA + 11 additional external providers (12 total keyed providers, 21 total methods)
        $this->assertCount(12, CaptchaService::EXTERNAL_PROVIDERS);
        $this->assertCount(21, CaptchaService::METHODS);

        // 4. Admin can save API keys for external providers (e.g. Friendly Captcha, GeeTest, ALTCHA)
        $admin = $this->makeAdmin();
        $this->actingAs($admin)
            ->get(route('admin.settings.security'))
            ->assertOk()
            ->assertSee('Friendly Captcha')
            ->assertSee('ALTCHA')
            ->assertSee('GeeTest v4 Adaptive')
            ->assertSee('Prosopo Procaptcha')
            ->assertSee('reset_password');

        $this->actingAs($admin)
            ->post(route('admin.settings.security.save'), [
                'password_min_length' => 10,
                'password_history_count' => 6,
                'providers' => [
                    'recaptcha' => ['site_key' => 'rc-site-123', 'secret_key' => 'rc-sec-456'],
                    'friendly_captcha' => ['site_key' => 'FCM_SITE_KEY', 'secret_key' => 'FRC_SECRET'],
                    'altcha' => ['site_key' => 'https://example.com/challenge', 'secret_key' => 'my-hmac-secret'],
                    'mtcaptcha' => ['site_key' => 'MTPublic-abc', 'secret_key' => 'MTPrivate-xyz'],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('rc-site-123', $svc->publicKey('recaptcha'));
        $this->assertTrue($svc->hasSecretKey('recaptcha'));
        $this->assertSame('FCM_SITE_KEY', $svc->publicKey('friendly_captcha'));
        $this->assertTrue($svc->hasSecretKey('friendly_captcha'));
        $this->assertTrue($svc->hasSecretKey('altcha'));

        // 5. Verify reset_password enforces enabled external CAPTCHA (ALTCHA HMAC local proof-of-work!)
        CaptchaSetting::query()->where('form_key', 'reset_password')->update([
            'method' => 'altcha',
            'is_enabled' => true,
        ]);
        auth()->logout();
        $this->get('/reset-password/tok?email=user@example.com')
            ->assertOk()
            ->assertSee('altcha-widget');

        // Missing token is rejected
        $bad = $svc->verify(Request::create('/reset-password', 'POST', []), 'reset_password');
        $this->assertFalse($bad['passed']);

        // Valid ALTCHA HMAC payload passes
        $salt = 'randomsalt123';
        $num = 42;
        $challenge = hash('sha256', $salt.$num);
        $sig = hash_hmac('sha256', $challenge, 'my-hmac-secret');
        $payload = base64_encode(json_encode([
            'algorithm' => 'SHA-256',
            'challenge' => $challenge,
            'salt' => $salt,
            'number' => $num,
            'signature' => $sig,
        ]));
        $good = $svc->verify(Request::create('/reset-password', 'POST', ['altcha' => $payload]), 'reset_password');
        $this->assertTrue($good['passed']);

        // 6. Verify Friendly Captcha HTTP siteverify
        Http::fake([
            'api.friendlycaptcha.com/*' => Http::response(['success' => true], 200),
        ]);
        CaptchaSetting::query()->where('form_key', 'login')->update([
            'method' => 'friendly_captcha',
            'is_enabled' => true,
        ]);
        $frcOk = $svc->verify(Request::create('/login', 'POST', ['frc-captcha-solution' => 'valid-sol']), 'login');
        $this->assertTrue($frcOk['passed']);

        // 7. 1-click Disable CAPTCHA on all forms works
        $this->actingAs($admin)
            ->post(route('admin.settings.security.save'), ['disable_all_captcha' => '1'])
            ->assertRedirect();
        $this->assertSame(0, CaptchaSetting::query()->where('is_enabled', true)->count());
    }

    public function test_avatar_uploads_succeed_and_compress(): void
    {
        $user = $this->makeAdmin();
        $avatarFile = UploadedFile::fake()->image('selfie.jpg', 1200, 1200);
        $storedAvatar = app(AvatarUploadService::class)->store($user, $avatarFile);

        $this->assertStringStartsWith('/uploads/avatars/', $storedAvatar);
        $avatarAbs = public_path(ltrim($storedAvatar, '/'));
        $this->assertFileExists($avatarAbs);
        if (extension_loaded('gd')) {
            $dims = @getimagesize($avatarAbs);
            $this->assertNotFalse($dims);
            $this->assertLessThanOrEqual(512, $dims[0]);
            $this->assertLessThanOrEqual(512, $dims[1]);
        }
        @unlink($avatarAbs);

        // Verify .user.ini limits and client compressor script are present
        $this->assertFileExists(public_path('.user.ini'));
        $this->assertFileExists(public_path('js/kad-image-upload.js'));
    }
}
