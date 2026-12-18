<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\AgentPayoutSetting;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Seeder 102 — Per-Tenant Sales Agent Verification Deposit & Payout Cycle Settings (All 22 Countries).
 */
class AgentPayoutSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Tenant::query()->get() as $tenant) {
            $cfg = JobApplicationSettingsSeeder::forCountry((string) $tenant->country_code);
            $cur = $tenant->default_currency ?: $cfg['currency'];

            AgentPayoutSetting::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenant->id],
                [
                    'currency' => $cur,
                    'verification_fee_required' => true,
                    'verification_fee_amount' => $cfg['fee'],
                    'verification_fee_credit_to_wallet' => true,
                    'auto_approve_after_verification' => true,
                    'verification_fee_description_html' => AgentPayoutSetting::DEFAULT_VERIFICATION_HTML,
                    'verification_gateways_json' => $cfg['gateways'],
                    'payout_cycle' => $cfg['cycle'],
                    'payout_day_of_week' => $cfg['dow'],
                    'payout_day_of_month' => $cfg['dom'],
                    'payout_time' => '09:00',
                    'payout_timezone' => $tenant->timezone ?: $cfg['tz'],
                    'minimum_withdrawal_amount' => $cfg['min_w'],
                    'maximum_withdrawal_amount' => $cfg['min_w'] * 150,
                    'daily_withdrawal_limit' => $cfg['min_w'] * 100,
                    'monthly_withdrawal_limit' => $cfg['min_w'] * 600,
                    'withdrawal_processing_days' => 3,
                    'withdrawal_fee_amount' => 0,
                    'withdrawal_fee_percentage' => 0,
                    'min_commission_before_withdrawal' => null,
                    'withholding_tax_percent' => $cfg['wht'],
                    'vat_percent' => 0,
                    'require_2fa_for_withdrawal' => false,
                    'require_kyc_for_withdrawal' => true,
                    'auto_payout_enabled' => false,
                    'auto_payout_threshold' => $cfg['min_w'] * 5,
                    'wallet_spend_enabled' => true,
                    'wallet_topup_enabled' => true,
                ]
            );
        }
    }
}
