<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\CaptchaSetting;
use App\Models\EditorSetting;
use App\Models\ImageEnhancementSetting;
use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Seeder 31: AI Image Enhancement, Self-Hosted TinyMCE Editor & Multi-Method CAPTCHA Defaults */
class ImageEnhancementSettingsSeeder extends Seeder
{
    public function run(): void
    {
        ImageEnhancementSetting::current();
        if (Schema::hasTable('image_enhancement_settings') && Schema::hasColumn('image_enhancement_settings', 'plate_blur_enabled')) {
            DB::table('image_enhancement_settings')->update(['plate_blur_enabled' => false, 'updated_at' => now()]);
        }
        EditorSetting::current();

        $forms = [
            ['login', 'User Account Login', 'honeypot', 1],
            ['register', 'Account Registration', 'math', 2],
            ['lead', 'Service Enquiry Form', 'honeypot', 2],
            ['contact', 'Contact Us Form', 'math', 2],
            ['forgot_password', 'Password Reset Request', 'time', 2],
            ['import_quote', 'Project Scope Request', 'honeypot', 2],
            ['review', 'Client Review Form', 'honeypot', 2],
        ];
        foreach ($forms as [$key, $label, $method, $minSec]) {
            CaptchaSetting::query()->firstOrCreate(
                ['form_key' => $key],
                [
                    'label' => $label,
                    'method' => 'none',
                    'min_submit_seconds' => $minSec,
                    'v3_score_threshold' => 0.50,
                    'is_enabled' => false,
                ]
            );
        }
        app(\App\Services\CaptchaService::class)->ensureAllFormsSeeded();

        // Existing rows retain their security configuration, while their visible labels are refreshed.
        foreach ([
            'login' => 'User Account Login',
            'lead' => 'Service Enquiry Form',
            'import_quote' => 'Project Scope Request',
            'review' => 'Client Review Form',
        ] as $formKey => $label) {
            CaptchaSetting::query()->where('form_key', $formKey)->update(['label' => $label]);
        }

        $secDefaults = [
            ['security.require_2fa_admin', '0', 'security', 'boolean'],
            ['security.require_2fa_organization', '0', 'security', 'boolean'],
            ['security.require_2fa_dealer', '0', 'security', 'boolean'],
            ['security.2fa_allow_email_fallback', '1', 'security', 'boolean'],
            ['security.2fa_allow_sms_fallback', '1', 'security', 'boolean'],
            ['security.password_min_length', '8', 'security', 'integer'],
            ['security.password_require_upper', '1', 'security', 'boolean'],
            ['security.password_require_number', '1', 'security', 'boolean'],
            ['security.password_require_symbol', '0', 'security', 'boolean'],
            ['security.password_history_count', '5', 'security', 'integer'],
            ['security.password_hibp_check', '0', 'security', 'boolean'],
            ['security.captcha_recaptcha_site_key', '', 'security', 'string'],
            ['security.captcha_recaptcha_secret_key', '', 'security', 'secret'],
            ['security.captcha_hcaptcha_site_key', '', 'security', 'string'],
            ['security.captcha_hcaptcha_secret_key', '', 'security', 'secret'],
            ['security.captcha_turnstile_site_key', '', 'security', 'string'],
            ['security.captcha_turnstile_secret_key', '', 'security', 'secret'],
            ['security.waf_enabled', '1', 'security', 'boolean'],
        ];
        foreach ($secDefaults as [$k, $v, $g, $t]) {
            if (Setting::query()->where('key', $k)->doesntExist()) {
                if ($k === 'security.require_2fa_organization') {
                    $v = (string) Setting::getValue('security.require_2fa_dealer', $v);
                }
                Setting::setValue($k, $v, $g, $t, $t === 'secret');
            }
        }
    }
}
