<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\AdminUserCreationSetting;
use Illuminate\Database\Seeder;

class AdminUserCreationSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'welcome_email_subject' => 'Welcome to {company_name} — Your Account Credentials',
            'welcome_email_template' => AdminUserCreationSetting::defaultEnglishTemplate(),
            'welcome_email_template_sw' => AdminUserCreationSetting::defaultSwahiliTemplate(),
            'default_send_welcome_email' => true,
            'default_send_welcome_sms' => false,
            'default_send_welcome_whatsapp' => false,
            'default_force_password_change' => true,
            'default_otp_bypass' => true,
            'default_account_expiry_days' => 30,
            'password_length' => 12,
            'max_creations_per_hour' => 100,
            'require_2fa_for_bulk' => false,
            'auto_generate_referral_code' => true,
            'auto_generate_agent_coupon' => true,
            'default_agent_coupon_percent' => 10.00,
        ];

        $settings = AdminUserCreationSetting::query()->first();
        if (! $settings) {
            AdminUserCreationSetting::create($defaults);

            return;
        }

        $legacyContent = '/\b(automotive|vehicles?|cars?|showrooms?|motor\s+vehicles?|car\s+dealers?|vehicle\s+listings?|sales\s+agents?)\b/i';
        $updates = [];
        foreach (['welcome_email_template', 'welcome_email_template_sw'] as $column) {
            $current = (string) ($settings->{$column} ?? '');
            if ($current === '' || preg_match($legacyContent, $current)) {
                $updates[$column] = $defaults[$column];
            }
        }
        $subject = (string) ($settings->welcome_email_subject ?? '');
        if ($subject === '' || preg_match($legacyContent, $subject)) {
            $updates['welcome_email_subject'] = $defaults['welcome_email_subject'];
        }

        if ($updates !== []) {
            $settings->forceFill($updates)->save();
        }
    }
}
