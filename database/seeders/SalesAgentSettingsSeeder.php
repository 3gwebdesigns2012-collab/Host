<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\SalesAgentSetting;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class SalesAgentSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $existing = SalesAgentSetting::query()->first();
        if ($existing) {
            if (str_contains(strtolower((string) $existing->support_email), 'kenyaautodealers')
                || str_contains(strtolower((string) $existing->support_email), 'voitures')) {
                $existing->update(['support_email' => Setting::getValue('general.email', 'partners@remitova.com')]);
            }

            return;
        }

        SalesAgentSetting::create([
            'default_coupon_percent' => 10.00,
            'default_coupon_validity_days' => 365,
            'default_coupon_max_uses' => null,
            'coupon_stackable' => false,
            'cookie_duration_days' => 90,
            'attribution_model' => 'last_click',
            'restrict_kenya_only' => false,
            'block_self_referral' => true,
            'block_same_ip' => true,
            'withholding_tax_percent' => 5.00,
            'vat_enabled' => false,
            'vat_percent' => 16.00,
            'payout_threshold_kes' => 1000.00,
            'payout_frequency' => 'weekly',
            'payout_day' => 'Friday',
            'payout_gateway_primary' => 'intasend',
            'payout_gateway_fallback' => 'snapcashpay',
            'fee_bearer' => 'platform',
            'require_kyc_for_referral' => false,
            'require_kra_pin_for_payout' => false,
            'auto_approve_days' => 7,
            'silver_min_signups' => 10,
            'gold_min_signups' => 50,
            'platinum_min_signups' => 200,
            'silver_multiplier' => 1.15,
            'gold_multiplier' => 1.30,
            'platinum_multiplier' => 1.50,
            'agent_can_customize_banners' => true,
            'support_whatsapp' => Setting::getValue('general.whatsapp', '+254710496209'),
            'support_email' => Setting::getValue('general.email', 'partners@remitova.com'),
        ]);
    }
}
