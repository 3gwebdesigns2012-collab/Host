<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\JobApplicationSetting;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Seeder 101 — Per-tenant free careers application settings and AI sorting defaults (regional settings).
 */
class JobApplicationSettingsSeeder extends Seeder
{
    /**
     * Regional currency and referral-partner payout defaults for supported African markets.
     *
     * @var array<string, array{currency:string,fee:float,min_w:float,cycle:string,dow:int,dom:int,tz:string,wht:float,gateways:string[]}>
     */
    public const COUNTRY_MATRIX = [
        'KE' => ['currency' => 'KES', 'fee' => 100,   'min_w' => 1000,   'cycle' => 'weekly',   'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Nairobi',       'wht' => 5.0,  'gateways' => ['mpesa_stk', 'snapcashpay', 'airtel_money', 'intasend', 'paystack']],
        'UG' => ['currency' => 'UGX', 'fee' => 3000,  'min_w' => 30000,  'cycle' => 'weekly',   'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Kampala',       'wht' => 6.0,  'gateways' => ['mtn_momo', 'airtel_money', 'flutterwave']],
        'TZ' => ['currency' => 'TZS', 'fee' => 2000,  'min_w' => 20000,  'cycle' => 'biweekly', 'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Dar_es_Salaam', 'wht' => 10.0, 'gateways' => ['vodacom_mpesa', 'tigo_pesa', 'airtel_money', 'flutterwave']],
        'RW' => ['currency' => 'RWF', 'fee' => 1500,  'min_w' => 10000,  'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Kigali',        'wht' => 15.0, 'gateways' => ['mtn_momo', 'airtel_money', 'flutterwave']],
        'ZA' => ['currency' => 'ZAR', 'fee' => 15,    'min_w' => 150,    'cycle' => 'biweekly', 'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Johannesburg',  'wht' => 0.0,  'gateways' => ['payfast', 'paystack', 'stripe', 'bank_transfer']],
        'NG' => ['currency' => 'NGN', 'fee' => 1500,  'min_w' => 15000,  'cycle' => 'weekly',   'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Lagos',         'wht' => 10.0, 'gateways' => ['paystack', 'flutterwave', 'bank_transfer']],
        'GH' => ['currency' => 'GHS', 'fee' => 15,    'min_w' => 150,    'cycle' => 'weekly',   'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Accra',         'wht' => 7.5,  'gateways' => ['mtn_momo', 'paystack', 'flutterwave']],
        'EG' => ['currency' => 'EGP', 'fee' => 50,    'min_w' => 500,    'cycle' => 'biweekly', 'dow' => 4, 'dom' => 1, 'tz' => 'Africa/Cairo',         'wht' => 5.0,  'gateways' => ['fawry', 'paystack', 'stripe']],
        'MA' => ['currency' => 'MAD', 'fee' => 10,    'min_w' => 150,    'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Casablanca',    'wht' => 10.0, 'gateways' => ['stripe', 'bank_transfer']],
        'ET' => ['currency' => 'ETB', 'fee' => 100,   'min_w' => 1500,   'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Addis_Ababa',   'wht' => 2.0,  'gateways' => ['telebirr', 'bank_transfer']],
        'ZM' => ['currency' => 'ZMW', 'fee' => 25,    'min_w' => 250,    'cycle' => 'biweekly', 'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Lusaka',        'wht' => 15.0, 'gateways' => ['mtn_momo', 'airtel_money', 'flutterwave']],
        'ZW' => ['currency' => 'USD', 'fee' => 1,     'min_w' => 15,     'cycle' => 'biweekly', 'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Harare',        'wht' => 10.0, 'gateways' => ['ecocash', 'stripe', 'bank_transfer']],
        'BW' => ['currency' => 'BWP', 'fee' => 15,    'min_w' => 150,    'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Gaborone',      'wht' => 7.5,  'gateways' => ['orange_money', 'stripe', 'bank_transfer']],
        'NA' => ['currency' => 'NAD', 'fee' => 15,    'min_w' => 150,    'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Windhoek',      'wht' => 10.0, 'gateways' => ['payfast', 'bank_transfer']],
        'MZ' => ['currency' => 'MZN', 'fee' => 65,    'min_w' => 650,    'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Maputo',        'wht' => 10.0, 'gateways' => ['vodacom_mpesa', 'bank_transfer']],
        'MW' => ['currency' => 'MWK', 'fee' => 1500,  'min_w' => 15000,  'cycle' => 'biweekly', 'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Blantyre',      'wht' => 10.0, 'gateways' => ['airtel_money', 'flutterwave']],
        'BI' => ['currency' => 'BIF', 'fee' => 3000,  'min_w' => 30000,  'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Bujumbura',     'wht' => 10.0, 'gateways' => ['bank_transfer', 'manual_till']],
        'CD' => ['currency' => 'USD', 'fee' => 1,     'min_w' => 15,     'cycle' => 'biweekly', 'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Kinshasa',      'wht' => 14.0, 'gateways' => ['vodacom_mpesa', 'orange_money', 'airtel_money']],
        'SN' => ['currency' => 'XOF', 'fee' => 600,   'min_w' => 6000,   'cycle' => 'biweekly', 'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Dakar',         'wht' => 5.0,  'gateways' => ['wave', 'orange_money', 'flutterwave']],
        'CI' => ['currency' => 'XOF', 'fee' => 600,   'min_w' => 6000,   'cycle' => 'biweekly', 'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Abidjan',       'wht' => 7.5,  'gateways' => ['wave', 'orange_money', 'mtn_momo', 'paystack']],
        'CM' => ['currency' => 'XAF', 'fee' => 600,   'min_w' => 6000,   'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Douala',        'wht' => 5.5,  'gateways' => ['mtn_momo', 'orange_money', 'flutterwave']],
        'AO' => ['currency' => 'AOA', 'fee' => 900,   'min_w' => 9000,   'cycle' => 'monthly',  'dow' => 5, 'dom' => 1, 'tz' => 'Africa/Luanda',        'wht' => 6.5,  'gateways' => ['bank_transfer', 'stripe']],
    ];

    public static function forCountry(string $iso2): array
    {
        return self::COUNTRY_MATRIX[strtoupper($iso2)] ?? self::COUNTRY_MATRIX['KE'];
    }

    public function run(): void
    {
        $tenants = Tenant::query()->get();
        foreach ($tenants as $tenant) {
            $cfg = self::forCountry((string) $tenant->country_code);
            JobApplicationSetting::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenant->id],
                [
                    'application_fee_amount' => 0,
                    'application_fee_currency' => $tenant->default_currency ?: $cfg['currency'],
                    'fee_min_amount' => 0,
                    'fee_max_amount' => 0,
                    'fee_required' => false,
                    'fee_refundable_for_applications' => false,
                    'fee_refundable_for_agents' => true,
                    'fee_payment_gateways_json' => [],
                    'fee_description_html' => '<p>Remitova never charges candidates to apply for employment.</p>',
                    'fee_acknowledgment_required' => false,
                    'auto_create_account_on_application' => true,
                    'auto_approve_sales_agent_after_verification' => true,
                    'require_otp_on_first_login' => true,
                    'application_status_default' => 'pending',
                    'invoice_prefix' => 'APP-'.strtoupper($tenant->country_code ?: 'KE'),
                    'invoice_sequence' => 1000,
                    'ai_resume_parsing_enabled' => true,
                    'ai_resume_model' => 'gpt-4o-mini',
                    'ai_resume_token_limit' => 4000,
                    'ai_redact_pii' => true,
                    'ai_sort_enabled' => true,
                    'ai_sort_model' => 'gpt-4o-mini',
                    'ai_sort_prompt' => JobApplicationSetting::DEFAULT_AI_SORT_PROMPT,
                    'shortlist_threshold_score' => 70,
                    'maybe_threshold_score' => 40,
                    'retention_years' => 7,
                ]
            );

        }
    }
}
