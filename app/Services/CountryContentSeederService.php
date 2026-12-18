<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\BlogPost;
use App\Models\Country;
use App\Models\JobPosting;
use App\Models\ProfessionalPortalType;
use App\Models\ProfessionalProfile;
use App\Models\SalesAgentBannerTemplate;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\TenantCurrency;
use App\Models\TenantDomain;
use App\Models\TenantFeatureFlag;
use App\Models\TenantLanguage;
use App\Models\TenantLegalPage;
use App\Models\TenantPaymentGateway;
use App\Models\TenantRegion;
use App\Models\TenantTown;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Part 55 & Part 60: Complete 22-Country Registry & Fast Idempotent Country Content Seeding Engine.
 * Supports SEED_PROFILE=quick (fast lightweight seeding for CI / shared hosting) and
 * SEED_PROFILE=full (expanded regional coverage, technology partners and localized service content).
 */
class CountryContentSeederService
{
    public static function isFullProfile(): bool
    {
        return strtolower((string) config('app.seed_profile', 'quick')) === 'full' && ! app()->runningUnitTests();
    }

    /**
     * Master registry of all 22 target countries (7 EAC + 10 SADC + 5 Others).
     *
     * @return list<array<string, mixed>>
     */
    public static function countriesCatalog(): array
    {
        $countries = [
            // === East African Community (EAC) ===
            [
                'code' => 'KE', 'name' => 'Kenya', 'slug' => 'kenya', 'region_bloc' => 'EAC', 'flag_emoji' => '🇰🇪',
                'flag_colors_json' => ['#0b1325', '#dc2626', '#15803d'], 'capital' => 'Nairobi',
                'suggested_domain' => 'remitova.co.ke', 'currency_code' => 'KES', 'currency_name' => 'Kenyan Shilling',
                'currency_symbol' => 'KES', 'exchange_rate_to_usd' => 129.00, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'sw', 'name' => 'Swahili', 'native' => 'Kiswahili', 'rtl' => false]],
                'kyc_docs_json' => ['National ID / Passport', 'KRA PIN Certificate', 'Certificate of Incorporation', 'Single Business Permit'],
                'payment_gateways_json' => ['mpesa_kenya', 'snapcashpay', 'intasend', 'paystack', 'dpo', 'pesapal', 'kopokopo'],
                'banks_json' => ['KCB Bank', 'Equity Bank', 'NCBA Bank', 'Co-op Bank', 'Stanbic Kenya', 'Absa Kenya'],
                'sort_order' => 1,
            ],
            [
                'code' => 'UG', 'name' => 'Uganda', 'slug' => 'uganda', 'region_bloc' => 'EAC', 'flag_emoji' => '🇺🇬',
                'flag_colors_json' => ['#0b1325', '#facc15', '#dc2626'], 'capital' => 'Kampala',
                'suggested_domain' => 'remitova.co.ug', 'currency_code' => 'UGX', 'currency_name' => 'Ugandan Shilling',
                'currency_symbol' => 'UGX', 'exchange_rate_to_usd' => 3700.00, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'lg', 'name' => 'Luganda', 'native' => 'Luganda', 'rtl' => false], ['code' => 'sw', 'name' => 'Swahili', 'native' => 'Kiswahili', 'rtl' => false]],
                'kyc_docs_json' => ['Uganda National ID (NIN)', 'URA TIN Certificate', 'URSB Business Registration'],
                'payment_gateways_json' => ['mtn_momo', 'airtel_money', 'flutterwave', 'dpo', 'pesapal'],
                'banks_json' => ['Stanbic Uganda', 'Centenary Bank', 'dfcu Bank', 'Absa Uganda', 'Equity Uganda'],
                'sort_order' => 2,
            ],
            [
                'code' => 'TZ', 'name' => 'Tanzania', 'slug' => 'tanzania', 'region_bloc' => 'EAC', 'flag_emoji' => '🇹🇿',
                'flag_colors_json' => ['#15803d', '#facc15', '#0b1325', '#0284c7'], 'capital' => 'Dar es Salaam',
                'suggested_domain' => 'remitova.co.tz', 'currency_code' => 'TZS', 'currency_name' => 'Tanzanian Shilling',
                'currency_symbol' => 'TZS', 'exchange_rate_to_usd' => 2650.00, 'default_language' => 'sw',
                'languages_json' => [['code' => 'sw', 'name' => 'Swahili', 'native' => 'Kiswahili', 'rtl' => false], ['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]],
                'kyc_docs_json' => ['NIDA National ID', 'TRA TIN Certificate', 'BRELA Registration'],
                'payment_gateways_json' => ['mpesa_tanzania', 'tigo_pesa', 'airtel_money', 'halopesa', 'flutterwave', 'dpo', 'pesapal'],
                'banks_json' => ['CRDB Bank', 'NMB Bank', 'NBC Tanzania', 'Stanbic Tanzania', 'Exim Bank'],
                'sort_order' => 3,
            ],
            [
                'code' => 'RW', 'name' => 'Rwanda', 'slug' => 'rwanda', 'region_bloc' => 'EAC', 'flag_emoji' => '🇷🇼',
                'flag_colors_json' => ['#0284c7', '#facc15', '#15803d'], 'capital' => 'Kigali',
                'suggested_domain' => 'remitova.rw', 'currency_code' => 'RWF', 'currency_name' => 'Rwandan Franc',
                'currency_symbol' => 'RWF', 'exchange_rate_to_usd' => 1360.00, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'rw', 'name' => 'Kinyarwanda', 'native' => 'Ikinyarwanda', 'rtl' => false], ['code' => 'fr', 'name' => 'French', 'native' => 'Français', 'rtl' => false]],
                'kyc_docs_json' => ['Rwanda National ID', 'RRA TIN', 'RDB Certificate'],
                'payment_gateways_json' => ['mtn_momo', 'airtel_money', 'irembo', 'flutterwave', 'dpo'],
                'banks_json' => ['Bank of Kigali', 'I&M Bank Rwanda', 'Equity Rwanda', 'BPR Bank'],
                'sort_order' => 4,
            ],
            [
                'code' => 'BI', 'name' => 'Burundi', 'slug' => 'burundi', 'region_bloc' => 'EAC', 'flag_emoji' => '🇧🇮',
                'flag_colors_json' => ['#dc2626', '#15803d', '#0b1325'], 'capital' => 'Gitega',
                'suggested_domain' => 'remitova.bi', 'currency_code' => 'BIF', 'currency_name' => 'Burundian Franc',
                'currency_symbol' => 'BIF', 'exchange_rate_to_usd' => 2890.00, 'default_language' => 'fr',
                'languages_json' => [['code' => 'rn', 'name' => 'Kirundi', 'native' => 'Ikirundi', 'rtl' => false], ['code' => 'fr', 'name' => 'French', 'native' => 'Français', 'rtl' => false], ['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]],
                'kyc_docs_json' => ['National ID (CNI)', 'NIF Tax Certificate'],
                'payment_gateways_json' => ['lumicash', 'ecocash', 'flutterwave'],
                'banks_json' => ['BANCOBU', 'CRDB Burundi', 'KCB Burundi', 'Interbank Burundi'],
                'sort_order' => 5,
            ],
            [
                'code' => 'SS', 'name' => 'South Sudan', 'slug' => 'south-sudan', 'region_bloc' => 'EAC', 'flag_emoji' => '🇸🇸',
                'flag_colors_json' => ['#0b1325', '#dc2626', '#15803d', '#1d4ed8'], 'capital' => 'Juba',
                'suggested_domain' => 'remitova.ss', 'currency_code' => 'SSP', 'currency_name' => 'South Sudanese Pound',
                'currency_symbol' => 'SSP', 'exchange_rate_to_usd' => 1550.00, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'ar', 'name' => 'Arabic', 'native' => 'العربية', 'rtl' => true]],
                'kyc_docs_json' => ['National ID / Nationality Certificate', 'SSRA TIN'],
                'payment_gateways_json' => ['mtn_momo', 'zain_cash', 'flutterwave'],
                'banks_json' => ['KCB South Sudan', 'Equity South Sudan', 'Stanbic Juba', 'Ivory Bank'],
                'sort_order' => 6,
            ],
            [
                'code' => 'CD', 'name' => 'DRC', 'slug' => 'drc', 'region_bloc' => 'EAC', 'flag_emoji' => '🇨🇩',
                'flag_colors_json' => ['#0284c7', '#facc15', '#dc2626'], 'capital' => 'Kinshasa',
                'suggested_domain' => 'remitova.cd', 'currency_code' => 'CDF', 'currency_name' => 'Congolese Franc',
                'currency_symbol' => 'CDF', 'exchange_rate_to_usd' => 2820.00, 'default_language' => 'fr',
                'languages_json' => [['code' => 'fr', 'name' => 'French', 'native' => 'Français', 'rtl' => false], ['code' => 'sw', 'name' => 'Swahili', 'native' => 'Kiswahili', 'rtl' => false], ['code' => 'ln', 'name' => 'Lingala', 'native' => 'Lingála', 'rtl' => false], ['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]],
                'kyc_docs_json' => ['National ID / Carte d\'Électeur', 'Numéro Impôt', 'RCCM'],
                'payment_gateways_json' => ['mpesa_vodacom', 'orange_money', 'airtel_money', 'flutterwave'],
                'banks_json' => ['Rawbank', 'Equity BCDC', 'Trust Merchant Bank', 'FBNBank DRC'],
                'sort_order' => 7,
            ],

            // === SADC ===
            [
                'code' => 'ZA', 'name' => 'South Africa', 'slug' => 'south-africa', 'region_bloc' => 'SADC', 'flag_emoji' => '🇿🇦',
                'flag_colors_json' => ['#15803d', '#facc15', '#dc2626', '#1d4ed8'], 'capital' => 'Johannesburg',
                'suggested_domain' => 'remitova.co.za', 'currency_code' => 'ZAR', 'currency_name' => 'South African Rand',
                'currency_symbol' => 'R', 'exchange_rate_to_usd' => 18.20, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'af', 'name' => 'Afrikaans', 'native' => 'Afrikaans', 'rtl' => false], ['code' => 'zu', 'name' => 'Zulu', 'native' => 'isiZulu', 'rtl' => false], ['code' => 'xh', 'name' => 'Xhosa', 'native' => 'isiXhosa', 'rtl' => false]],
                'kyc_docs_json' => ['SA Smart ID / Green Book', 'SARS Tax Reference Number', 'CIPC Registration'],
                'payment_gateways_json' => ['payfast', 'ozow', 'paystack', 'stripe', 'dpo'],
                'banks_json' => ['First National Bank (FNB)', 'Standard Bank', 'Absa', 'Nedbank', 'Capitec'],
                'sort_order' => 8,
            ],
            [
                'code' => 'ZM', 'name' => 'Zambia', 'slug' => 'zambia', 'region_bloc' => 'SADC', 'flag_emoji' => '🇿🇲',
                'flag_colors_json' => ['#15803d', '#dc2626', '#0b1325', '#ea580c'], 'capital' => 'Lusaka',
                'suggested_domain' => 'remitova.co.zm', 'currency_code' => 'ZMW', 'currency_name' => 'Zambian Kwacha',
                'currency_symbol' => 'K', 'exchange_rate_to_usd' => 26.80, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'bem', 'name' => 'Bemba', 'native' => 'Ichibemba', 'rtl' => false], ['code' => 'ny', 'name' => 'Nyanja', 'native' => 'Chinyanja', 'rtl' => false]],
                'kyc_docs_json' => ['National Registration Card (NRC)', 'ZRA TPIN', 'PACRA Certificate'],
                'payment_gateways_json' => ['mtn_momo', 'airtel_money', 'zamtel', 'flutterwave'],
                'banks_json' => ['Zanaco', 'Stanbic Zambia', 'Absa Zambia', 'FNB Zambia'],
                'sort_order' => 9,
            ],
            [
                'code' => 'ZW', 'name' => 'Zimbabwe', 'slug' => 'zimbabwe', 'region_bloc' => 'SADC', 'flag_emoji' => '🇿🇼',
                'flag_colors_json' => ['#15803d', '#facc15', '#dc2626', '#0b1325'], 'capital' => 'Harare',
                'suggested_domain' => 'remitova.co.zw', 'currency_code' => 'USD', 'currency_name' => 'US Dollar / ZWL',
                'currency_symbol' => 'USD', 'exchange_rate_to_usd' => 1.00, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'sn', 'name' => 'Shona', 'native' => 'chiShona', 'rtl' => false], ['code' => 'nd', 'name' => 'Ndebele', 'native' => 'isiNdebele', 'rtl' => false]],
                'kyc_docs_json' => ['National ID', 'ZIMRA BP Number'],
                'payment_gateways_json' => ['ecocash', 'paynow', 'dpo'],
                'banks_json' => ['CBZ Bank', 'Stanbic Zimbabwe', 'Steward Bank', 'FBC Bank'],
                'sort_order' => 10,
            ],
            [
                'code' => 'MZ', 'name' => 'Mozambique', 'slug' => 'mozambique', 'region_bloc' => 'SADC', 'flag_emoji' => '🇲🇿',
                'flag_colors_json' => ['#15803d', '#0b1325', '#facc15', '#dc2626'], 'capital' => 'Maputo',
                'suggested_domain' => 'remitova.co.mz', 'currency_code' => 'MZN', 'currency_name' => 'Mozambican Metical',
                'currency_symbol' => 'MT', 'exchange_rate_to_usd' => 63.90, 'default_language' => 'pt',
                'languages_json' => [['code' => 'pt', 'name' => 'Portuguese', 'native' => 'Português', 'rtl' => false], ['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]],
                'kyc_docs_json' => ['Bilhete de Identidade (BI)', 'NUIT Tax Number'],
                'payment_gateways_json' => ['mpesa_mozambique', 'emola', 'flutterwave'],
                'banks_json' => ['Millennium bim', 'BCI', 'Standard Bank MZ', 'Absa MZ'],
                'sort_order' => 11,
            ],
            [
                'code' => 'MW', 'name' => 'Malawi', 'slug' => 'malawi', 'region_bloc' => 'SADC', 'flag_emoji' => '🇲🇼',
                'flag_colors_json' => ['#0b1325', '#dc2626', '#15803d'], 'capital' => 'Lilongwe',
                'suggested_domain' => 'remitova.mw', 'currency_code' => 'MWK', 'currency_name' => 'Malawian Kwacha',
                'currency_symbol' => 'MK', 'exchange_rate_to_usd' => 1735.00, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'ny', 'name' => 'Chichewa', 'native' => 'Chichewa', 'rtl' => false]],
                'kyc_docs_json' => ['Malawi National ID', 'MRA TPIN'],
                'payment_gateways_json' => ['tnm_mpamba', 'airtel_money', 'flutterwave'],
                'banks_json' => ['National Bank of Malawi', 'Standard Bank MW', 'FDH Bank', 'NBS Bank'],
                'sort_order' => 12,
            ],
            [
                'code' => 'BW', 'name' => 'Botswana', 'slug' => 'botswana', 'region_bloc' => 'SADC', 'flag_emoji' => '🇧🇼',
                'flag_colors_json' => ['#0284c7', '#0b1325', '#38bdf8'], 'capital' => 'Gaborone',
                'suggested_domain' => 'remitova.co.bw', 'currency_code' => 'BWP', 'currency_name' => 'Botswana Pula',
                'currency_symbol' => 'P', 'exchange_rate_to_usd' => 13.60, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'tn', 'name' => 'Setswana', 'native' => 'Setswana', 'rtl' => false]],
                'kyc_docs_json' => ['Omang National ID', 'BURS Tax ID'],
                'payment_gateways_json' => ['orange_money', 'myzaka', 'stripe', 'dpo'],
                'banks_json' => ['FNB Botswana', 'Stanbic BW', 'Absa Botswana', 'Bank Gaborone'],
                'sort_order' => 13,
            ],
            [
                'code' => 'NA', 'name' => 'Namibia', 'slug' => 'namibia', 'region_bloc' => 'SADC', 'flag_emoji' => '🇳🇦',
                'flag_colors_json' => ['#1d4ed8', '#dc2626', '#15803d', '#facc15'], 'capital' => 'Windhoek',
                'suggested_domain' => 'remitova.com.na', 'currency_code' => 'NAD', 'currency_name' => 'Namibian Dollar',
                'currency_symbol' => 'N$', 'exchange_rate_to_usd' => 18.20, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'af', 'name' => 'Afrikaans', 'native' => 'Afrikaans', 'rtl' => false]],
                'kyc_docs_json' => ['Namibian ID', 'NamRA Tax Number'],
                'payment_gateways_json' => ['ewallet_na', 'blue_wallet', 'stripe', 'dpo'],
                'banks_json' => ['FNB Namibia', 'Bank Windhoek', 'Standard Bank NA', 'Nedbank NA'],
                'sort_order' => 14,
            ],
            [
                'code' => 'LS', 'name' => 'Lesotho', 'slug' => 'lesotho', 'region_bloc' => 'SADC', 'flag_emoji' => '🇱🇸',
                'flag_colors_json' => ['#1d4ed8', '#0b1325', '#15803d'], 'capital' => 'Maseru',
                'suggested_domain' => 'remitova.co.ls', 'currency_code' => 'LSL', 'currency_name' => 'Lesotho Loti',
                'currency_symbol' => 'L', 'exchange_rate_to_usd' => 18.20, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'st', 'name' => 'Sesotho', 'native' => 'Sesotho', 'rtl' => false]],
                'kyc_docs_json' => ['National ID', 'RSL Tax ID'],
                'payment_gateways_json' => ['mpesa_lesotho', 'ecocash', 'dpo'],
                'banks_json' => ['Standard Lesotho Bank', 'FNB Lesotho', 'Nedbank Lesotho'],
                'sort_order' => 15,
            ],
            [
                'code' => 'SZ', 'name' => 'Eswatini', 'slug' => 'eswatini', 'region_bloc' => 'SADC', 'flag_emoji' => '🇸🇿',
                'flag_colors_json' => ['#1d4ed8', '#facc15', '#dc2626'], 'capital' => 'Mbabane',
                'suggested_domain' => 'remitova.co.sz', 'currency_code' => 'SZL', 'currency_name' => 'Swazi Lilangeni',
                'currency_symbol' => 'E', 'exchange_rate_to_usd' => 18.20, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'ss', 'name' => 'Swati', 'native' => 'siSwati', 'rtl' => false]],
                'kyc_docs_json' => ['National ID (PIN)', 'ERS Tax ID'],
                'payment_gateways_json' => ['mtn_momo', 'emali', 'dpo'],
                'banks_json' => ['FNB Eswatini', 'Standard Bank SZ', 'Nedbank SZ', 'EswatiniBank'],
                'sort_order' => 16,
            ],
            [
                'code' => 'AO', 'name' => 'Angola', 'slug' => 'angola', 'region_bloc' => 'SADC', 'flag_emoji' => '🇦🇴',
                'flag_colors_json' => ['#dc2626', '#0b1325', '#facc15'], 'capital' => 'Luanda',
                'suggested_domain' => 'remitova.co.ao', 'currency_code' => 'AOA', 'currency_name' => 'Angolan Kwanza',
                'currency_symbol' => 'Kz', 'exchange_rate_to_usd' => 912.00, 'default_language' => 'pt',
                'languages_json' => [['code' => 'pt', 'name' => 'Portuguese', 'native' => 'Português', 'rtl' => false], ['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]],
                'kyc_docs_json' => ['Bilhete de Identidade (BI)', 'NIF Tax Number'],
                'payment_gateways_json' => ['multicaixa', 'unitel_money', 'dpo'],
                'banks_json' => ['BAI', 'BFA', 'BIC Angola', 'Standard Bank AO'],
                'sort_order' => 17,
            ],

            // === Others ===
            [
                'code' => 'ET', 'name' => 'Ethiopia', 'slug' => 'ethiopia', 'region_bloc' => 'OTHER', 'flag_emoji' => '🇪🇹',
                'flag_colors_json' => ['#15803d', '#facc15', '#dc2626', '#1d4ed8'], 'capital' => 'Addis Ababa',
                'suggested_domain' => 'remitova.com.et', 'currency_code' => 'ETB', 'currency_name' => 'Ethiopian Birr',
                'currency_symbol' => 'ETB', 'exchange_rate_to_usd' => 124.00, 'default_language' => 'am',
                'languages_json' => [['code' => 'am', 'name' => 'Amharic', 'native' => 'አማርኛ', 'rtl' => false], ['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]],
                'kyc_docs_json' => ['Fayda / Kebele ID', 'TIN Certificate'],
                'payment_gateways_json' => ['telebirr', 'cbe_birr', 'chapa'],
                'banks_json' => ['Commercial Bank of Ethiopia', 'Awash Bank', 'Dashen Bank', 'Bank of Abyssinia'],
                'sort_order' => 18,
            ],
            [
                'code' => 'NG', 'name' => 'Nigeria', 'slug' => 'nigeria', 'region_bloc' => 'OTHER', 'flag_emoji' => '🇳🇬',
                'flag_colors_json' => ['#15803d', '#0b1325', '#15803d'], 'capital' => 'Lagos',
                'suggested_domain' => 'remitova.com.ng', 'currency_code' => 'NGN', 'currency_name' => 'Nigerian Naira',
                'currency_symbol' => '₦', 'exchange_rate_to_usd' => 1560.00, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'yo', 'name' => 'Yoruba', 'native' => 'Yorùbá', 'rtl' => false], ['code' => 'ha', 'name' => 'Hausa', 'native' => 'Hausa', 'rtl' => false], ['code' => 'ig', 'name' => 'Igbo', 'native' => 'Igbo', 'rtl' => false]],
                'kyc_docs_json' => ['NIN Slip', 'BVN', 'FIRS TIN', 'CAC Registration'],
                'payment_gateways_json' => ['paystack', 'flutterwave', 'monnify', 'interswitch'],
                'banks_json' => ['Access Bank', 'GTBank', 'Zenith Bank', 'UBA', 'First Bank NG'],
                'sort_order' => 19,
            ],
            [
                'code' => 'GH', 'name' => 'Ghana', 'slug' => 'ghana', 'region_bloc' => 'OTHER', 'flag_emoji' => '🇬🇭',
                'flag_colors_json' => ['#dc2626', '#facc15', '#15803d', '#0b1325'], 'capital' => 'Accra',
                'suggested_domain' => 'remitova.com.gh', 'currency_code' => 'GHS', 'currency_name' => 'Ghanaian Cedi',
                'currency_symbol' => 'GH₵', 'exchange_rate_to_usd' => 15.20, 'default_language' => 'en',
                'languages_json' => [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false], ['code' => 'tw', 'name' => 'Twi', 'native' => 'Twi', 'rtl' => false]],
                'kyc_docs_json' => ['Ghana Card', 'GRA TIN', 'RGD Certificate'],
                'payment_gateways_json' => ['paystack', 'flutterwave', 'mtn_momo', 'hubtel'],
                'banks_json' => ['GCB Bank', 'Ecobank Ghana', 'Stanbic Ghana', 'Absa Ghana', 'Fidelity GH'],
                'sort_order' => 20,
            ],
            [
                'code' => 'EG', 'name' => 'Egypt', 'slug' => 'egypt', 'region_bloc' => 'OTHER', 'flag_emoji' => '🇪🇬',
                'flag_colors_json' => ['#dc2626', '#0b1325', '#d97706'], 'capital' => 'Cairo',
                'suggested_domain' => 'remitova.com.eg', 'currency_code' => 'EGP', 'currency_name' => 'Egyptian Pound',
                'currency_symbol' => 'EGP', 'exchange_rate_to_usd' => 49.50, 'default_language' => 'ar',
                'languages_json' => [['code' => 'ar', 'name' => 'Arabic', 'native' => 'العربية', 'rtl' => true], ['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]],
                'kyc_docs_json' => ['Egyptian National ID', 'Tax Registration Card', 'Commercial Register'],
                'payment_gateways_json' => ['fawry', 'paymob', 'stripe'],
                'banks_json' => ['National Bank of Egypt', 'CIB', 'Banque Misr', 'QNB Alahli'],
                'sort_order' => 21,
            ],
            [
                'code' => 'MA', 'name' => 'Morocco', 'slug' => 'morocco', 'region_bloc' => 'OTHER', 'flag_emoji' => '🇲🇦',
                'flag_colors_json' => ['#dc2626', '#15803d', '#0b1325'], 'capital' => 'Casablanca',
                'suggested_domain' => 'remitova.ma', 'currency_code' => 'MAD', 'currency_name' => 'Moroccan Dirham',
                'currency_symbol' => 'MAD', 'exchange_rate_to_usd' => 9.90, 'default_language' => 'fr',
                'languages_json' => [['code' => 'ar', 'name' => 'Arabic', 'native' => 'العربية', 'rtl' => true], ['code' => 'fr', 'name' => 'French', 'native' => 'Français', 'rtl' => false], ['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]],
                'kyc_docs_json' => ['Carte d\'Identité Nationale (CIN)', 'ICE / Tax ID'],
                'payment_gateways_json' => ['cmi', 'payzone', 'stripe'],
                'banks_json' => ['Attijariwafa Bank', 'Banque Populaire', 'Bank of Africa', 'CIH Bank'],
                'sort_order' => 22,
            ],
        ];

        $regionalMetadata = [
            'KE' => ['is_rtl' => false, 'phone_code' => '+254', 'phone_regex' => '^\+?254[17]\d{8}$', 'timezone' => 'Africa/Nairobi', 'vat_percent' => 16, 'wht_percent' => 5, 'tax_authority_name' => 'Kenya Revenue Authority (KRA)', 'data_protection_law' => 'Kenya Data Protection Act 2019 (KDPA)', 'region_label' => 'County'],
            'UG' => ['is_rtl' => false, 'phone_code' => '+256', 'phone_regex' => '^\+?256[37]\d{8}$', 'timezone' => 'Africa/Kampala', 'vat_percent' => 18, 'wht_percent' => 6, 'tax_authority_name' => 'Uganda Revenue Authority (URA)', 'data_protection_law' => 'Uganda Data Protection & Privacy Act 2019 (DPPA)', 'region_label' => 'District'],
            'TZ' => ['is_rtl' => false, 'phone_code' => '+255', 'phone_regex' => '^\+?255[67]\d{8}$', 'timezone' => 'Africa/Dar_es_Salaam', 'vat_percent' => 18, 'wht_percent' => 5, 'tax_authority_name' => 'Tanzania Revenue Authority (TRA)', 'data_protection_law' => 'Tanzania Personal Data Protection Act 2022 (PDPA)', 'region_label' => 'Region'],
            'RW' => ['is_rtl' => false, 'phone_code' => '+250', 'phone_regex' => '^\+?2507\d{8}$', 'timezone' => 'Africa/Kigali', 'vat_percent' => 18, 'wht_percent' => 15, 'tax_authority_name' => 'Rwanda Revenue Authority (RRA)', 'data_protection_law' => 'Rwanda Data Protection Law No. 058/2021 (DPL)', 'region_label' => 'District'],
            'BI' => ['is_rtl' => false, 'phone_code' => '+257', 'phone_regex' => '^\+?257\d{8}$', 'timezone' => 'Africa/Bujumbura', 'vat_percent' => 18, 'wht_percent' => 10, 'tax_authority_name' => 'OBR Burundi', 'data_protection_law' => 'Burundi Electronic Communications Privacy Rules', 'region_label' => 'Province'],
            'SS' => ['is_rtl' => false, 'phone_code' => '+211', 'phone_regex' => '^\+?2119\d{8}$', 'timezone' => 'Africa/Juba', 'vat_percent' => 15, 'wht_percent' => 5, 'tax_authority_name' => 'South Sudan Revenue Authority (SSRA)', 'data_protection_law' => 'South Sudan National Communications Act', 'region_label' => 'State'],
            'CD' => ['is_rtl' => false, 'phone_code' => '+243', 'phone_regex' => '^\+?243[89]\d{8}$', 'timezone' => 'Africa/Kinshasa', 'vat_percent' => 16, 'wht_percent' => 10, 'tax_authority_name' => 'DGI / DGDA', 'data_protection_law' => 'DRC Digital Code (Ordinance-Law 23/010)', 'region_label' => 'Province'],
            'ZA' => ['is_rtl' => false, 'phone_code' => '+27', 'phone_regex' => '^\+?27[678]\d{8}$', 'timezone' => 'Africa/Johannesburg', 'vat_percent' => 15, 'wht_percent' => 5, 'tax_authority_name' => 'South African Revenue Service (SARS)', 'data_protection_law' => 'Protection of Personal Information Act (POPIA)', 'region_label' => 'Province'],
            'ZM' => ['is_rtl' => false, 'phone_code' => '+260', 'phone_regex' => '^\+?260[79]\d{8}$', 'timezone' => 'Africa/Lusaka', 'vat_percent' => 16, 'wht_percent' => 15, 'tax_authority_name' => 'Zambia Revenue Authority (ZRA)', 'data_protection_law' => 'Zambia Data Protection Act 2021', 'region_label' => 'Province'],
            'ZW' => ['is_rtl' => false, 'phone_code' => '+263', 'phone_regex' => '^\+?2637\d{8}$', 'timezone' => 'Africa/Harare', 'vat_percent' => 15, 'wht_percent' => 10, 'tax_authority_name' => 'ZIMRA', 'data_protection_law' => 'Zimbabwe Cyber & Data Protection Act 2021', 'region_label' => 'Province'],
            'MZ' => ['is_rtl' => false, 'phone_code' => '+258', 'phone_regex' => '^\+?2588\d{8}$', 'timezone' => 'Africa/Maputo', 'vat_percent' => 16, 'wht_percent' => 10, 'tax_authority_name' => 'Autoridade Tributária (AT)', 'data_protection_law' => 'Mozambique Electronic Transactions Law', 'region_label' => 'Province'],
            'MW' => ['is_rtl' => false, 'phone_code' => '+265', 'phone_regex' => '^\+?265[89]\d{8}$', 'timezone' => 'Africa/Blantyre', 'vat_percent' => 16.5, 'wht_percent' => 10, 'tax_authority_name' => 'Malawi Revenue Authority (MRA)', 'data_protection_law' => 'Malawi Data Protection Act 2024', 'region_label' => 'Region'],
            'BW' => ['is_rtl' => false, 'phone_code' => '+267', 'phone_regex' => '^\+?2677\d{7}$', 'timezone' => 'Africa/Gaborone', 'vat_percent' => 14, 'wht_percent' => 5, 'tax_authority_name' => 'BURS', 'data_protection_law' => 'Botswana Data Protection Act 2018', 'region_label' => 'District'],
            'NA' => ['is_rtl' => false, 'phone_code' => '+264', 'phone_regex' => '^\+?2648\d{8}$', 'timezone' => 'Africa/Windhoek', 'vat_percent' => 15, 'wht_percent' => 10, 'tax_authority_name' => 'NamRA', 'data_protection_law' => 'Namibia Data Protection Framework', 'region_label' => 'Region'],
            'LS' => ['is_rtl' => false, 'phone_code' => '+266', 'phone_regex' => '^\+?266[56]\d{7}$', 'timezone' => 'Africa/Maseru', 'vat_percent' => 15, 'wht_percent' => 5, 'tax_authority_name' => 'Revenue Services Lesotho (RSL)', 'data_protection_law' => 'Lesotho Data Protection Act 2011', 'region_label' => 'District'],
            'SZ' => ['is_rtl' => false, 'phone_code' => '+268', 'phone_regex' => '^\+?2687\d{7}$', 'timezone' => 'Africa/Mbabane', 'vat_percent' => 15, 'wht_percent' => 5, 'tax_authority_name' => 'ERS Eswatini', 'data_protection_law' => 'Eswatini Data Protection Act 2022', 'region_label' => 'Region'],
            'AO' => ['is_rtl' => false, 'phone_code' => '+244', 'phone_regex' => '^\+?2449\d{8}$', 'timezone' => 'Africa/Luanda', 'vat_percent' => 14, 'wht_percent' => 6.5, 'tax_authority_name' => 'AGT Angola', 'data_protection_law' => 'Angola Data Protection Law 22/11 (APD)', 'region_label' => 'Province'],
            'ET' => ['is_rtl' => false, 'phone_code' => '+251', 'phone_regex' => '^\+?251[79]\d{8}$', 'timezone' => 'Africa/Addis_Ababa', 'vat_percent' => 15, 'wht_percent' => 2, 'tax_authority_name' => 'Ministry of Revenues (MOR)', 'data_protection_law' => 'Ethiopia Personal Data Protection Proclamation 2024', 'region_label' => 'Region'],
            'NG' => ['is_rtl' => false, 'phone_code' => '+234', 'phone_regex' => '^\+?234[789]\d{9}$', 'timezone' => 'Africa/Lagos', 'vat_percent' => 7.5, 'wht_percent' => 5, 'tax_authority_name' => 'FIRS / Nigeria Customs', 'data_protection_law' => 'Nigeria Data Protection Act 2023 (NDPA / NDPR)', 'region_label' => 'State'],
            'GH' => ['is_rtl' => false, 'phone_code' => '+233', 'phone_regex' => '^\+?233[25]\d{8}$', 'timezone' => 'Africa/Accra', 'vat_percent' => 15, 'wht_percent' => 7.5, 'tax_authority_name' => 'Ghana Revenue Authority (GRA)', 'data_protection_law' => 'Ghana Data Protection Act 2012 (Act 843)', 'region_label' => 'Region'],
            'EG' => ['is_rtl' => true, 'phone_code' => '+20', 'phone_regex' => '^\+?201\d{9}$', 'timezone' => 'Africa/Cairo', 'vat_percent' => 14, 'wht_percent' => 5, 'tax_authority_name' => 'Egyptian Tax Authority (ETA)', 'data_protection_law' => 'Egypt Personal Data Protection Law No. 151/2020', 'region_label' => 'Governorate'],
            'MA' => ['is_rtl' => false, 'phone_code' => '+212', 'phone_regex' => '^\+?212[567]\d{8}$', 'timezone' => 'Africa/Casablanca', 'vat_percent' => 20, 'wht_percent' => 10, 'tax_authority_name' => 'DGI Morocco', 'data_protection_law' => 'Morocco Law No. 09-08 (CNDP)', 'region_label' => 'Region'],
        ];
        return array_map(static function (array $country) use ($regionalMetadata): array {
            return array_merge($country, $regionalMetadata[$country['code']] ?? []);
        }, $countries);
    }

    /**
     * Gateway display metadata lookup.
     *
     * @return array{name:string,provider:string,currencies:list<string>}
     */
    public static function gatewayMeta(string $slug, string $localCurrency): array
    {
        $map = [
            'mpesa_kenya' => ['M-Pesa Daraja (Kenya)', 'Safaricom'],
            'snapcashpay' => ['SnapCashPay (M-Pesa)', 'SnapCashPay'],
            'intasend' => ['IntaSend (M-Pesa & Cards)', 'IntaSend'],
            'paystack' => ['Paystack (Cards & Mobile Money)', 'Paystack'],
            'dpo' => ['DPO Pay (Cards & Wallets)', 'DPO Group'],
            'pesapal' => ['Pesapal (East Africa)', 'Pesapal'],
            'kopokopo' => ['Kopo Kopo (Till / B2C)', 'Kopo Kopo'],
            'mtn_momo' => ['MTN Mobile Money (MoMo)', 'MTN Group'],
            'airtel_money' => ['Airtel Money', 'Airtel Africa'],
            'flutterwave' => ['Flutterwave (Pan-African)', 'Flutterwave'],
            'mpesa_tanzania' => ['M-Pesa Vodacom (Tanzania)', 'Vodacom TZ'],
            'tigo_pesa' => ['Tigo Pesa (Mixx by Yas)', 'Tigo Tanzania'],
            'halopesa' => ['Halopesa', 'Halotel'],
            'irembo' => ['IremboPay', 'Irembo Rwanda'],
            'lumicash' => ['Lumicash', 'Lumitel'],
            'ecocash' => ['EcoCash', 'Econet'],
            'zain_cash' => ['Zain Cash / M-Gurush', 'Zain'],
            'mpesa_vodacom' => ['M-Pesa Vodacom', 'Vodacom'],
            'orange_money' => ['Orange Money', 'Orange Africa'],
            'payfast' => ['PayFast (EFT & Cards)', 'PayFast SA'],
            'ozow' => ['Ozow Instant EFT', 'Ozow'],
            'stripe' => ['Stripe Global Cards', 'Stripe'],
            'zamtel' => ['Zamtel Kwacha', 'Zamtel'],
            'paynow' => ['PayNow Zimbabwe', 'PayNow'],
            'mpesa_mozambique' => ['M-Pesa Vodacom MZ', 'Vodacom MZ'],
            'emola' => ['e-Mola', 'Movitel'],
            'tnm_mpamba' => ['TNM Mpamba', 'TNM Malawi'],
            'myzaka' => ['Mascom MyZaka', 'Mascom'],
            'ewallet_na' => ['FNB eWallet Namibia', 'FNB'],
            'blue_wallet' => ['BlueWallet Standard Bank', 'Standard Bank'],
            'mpesa_lesotho' => ['M-Pesa Vodacom Lesotho', 'Vodacom LS'],
            'emali' => ['Eswatini Mobile e-Mali', 'Eswatini Mobile'],
            'multicaixa' => ['Multicaixa Express', 'EMIS Angola'],
            'unitel_money' => ['Unitel Money', 'Unitel'],
            'telebirr' => ['Telebirr', 'Ethio Telecom'],
            'cbe_birr' => ['CBE Birr', 'CBE'],
            'chapa' => ['Chapa Payments', 'Chapa ET'],
            'monnify' => ['Monnify', 'Moniepoint'],
            'interswitch' => ['Interswitch WebPAY', 'Interswitch'],
            'hubtel' => ['Hubtel Mobile Money', 'Hubtel'],
            'fawry' => ['Fawry Pay', 'Fawry'],
            'paymob' => ['Paymob Egypt', 'Paymob'],
            'cmi' => ['CMI Morocco Cards', 'CMI'],
            'payzone' => ['Payzone Maroc', 'Payzone'],
        ];

        $meta = $map[$slug] ?? [Str::title(str_replace('_', ' ', $slug)), Str::title(str_replace('_', ' ', $slug))];

        return [
            'name' => $meta[0],
            'provider' => $meta[1],
            'currencies' => array_values(array_unique([$localCurrency, 'USD'])),
        ];
    }

    /**
     * Authoritative region lists per country code (135 Uganda, 31 Tanzania, 30 Rwanda, 9 SA, 37 Nigeria, 16 Ghana, + remaining 15 countries).
     *
     * @return list<string>
     */
    public static function regionsForCountry(string $code): array
    {
        return match (strtoupper($code)) {
            'UG' => [
                'Kampala', 'Wakiso', 'Mukono', 'Jinja', 'Mbarara', 'Gulu', 'Lira', 'Mbale', 'Masaka', 'Entebbe',
                'Arua', 'Fort Portal (Kabarole)', 'Hoima', 'Soroti', 'Tororo', 'Kabale', 'Kasese', 'Iganga', 'Busia', 'Luweero',
                'Abim', 'Adjumani', 'Agago', 'Alebtong', 'Amolatar', 'Amudat', 'Amuria', 'Amuru', 'Apac', 'Budaka',
                'Bududa', 'Bugiri', 'Bugweri', 'Buhweju', 'Buikwe', 'Bukedea', 'Bukomansimbi', 'Bukwo', 'Bulambuli', 'Buliisa',
                'Bundibugyo', 'Bunyangabu', 'Bushenyi', 'Butaleja', 'Butambala', 'Butebo', 'Buvuma', 'Buyende', 'Dokolo', 'Gomba',
                'Ibanda', 'Isingiro', 'Kaabong', 'Kaberamaido', 'Kagadi', 'Kakumiro', 'Kalaki', 'Kalangala', 'Kaliro', 'Kalungu',
                'Kamuli', 'Kamwenge', 'Kanungu', 'Kapchorwa', 'Kapelebyong', 'Karenga', 'Kasanda', 'Katakwi', 'Kayunga', 'Kazo',
                'Kibaale', 'Kiboga', 'Kibuku', 'Kikuube', 'Kiruhura', 'Kiryandongo', 'Kisoro', 'Kitagwenda', 'Kitgum', 'Koboko',
                'Kole', 'Kotido', 'Kumi', 'Kwania', 'Kween', 'Kyankwanzi', 'Kyegegwa', 'Kyenjojo', 'Kyotera', 'Lamwo',
                'Luuka', 'Lwengo', 'Lyantonde', 'Madi-Okollo', 'Manafwa', 'Maracha', 'Masindi', 'Mayuge', 'Mitooma', 'Mityana',
                'Moroto', 'Moyo', 'Mpigi', 'Mubende', 'Nabilatuk', 'Nakapiripirit', 'Nakaseke', 'Nakasongola', 'Namayingo', 'Namisindwa',
                'Namutumba', 'Napak', 'Nebbi', 'Ngora', 'Ntoroko', 'Ntungamo', 'Nwoya', 'Obongi', 'Omoro', 'Otuke',
                'Oyam', 'Pader', 'Pakwach', 'Pallisa', 'Rakai', 'Rubanda', 'Rubirizi', 'Rukiga', 'Rukungiri', 'Rwampara',
                'Sembabule', 'Serere', 'Sheema', 'Sironko', 'Terego', 'Yumbe', 'Zombo',
            ],
            'TZ' => [
                'Dar es Salaam', 'Arusha', 'Dodoma', 'Mwanza', 'Kilimanjaro', 'Mbeya', 'Morogoro', 'Tanga', 'Zanzibar Urban/West',
                'Geita', 'Iringa', 'Kagera', 'Katavi', 'Kigoma', 'Lindi', 'Manyara', 'Mara', 'Mtwara', 'Njombe',
                'Pemba North', 'Pemba South', 'Pwani', 'Rukwa', 'Ruvuma', 'Shinyanga', 'Simiyu', 'Singida', 'Songwe',
                'Tabora', 'Zanzibar Central/South', 'Zanzibar North',
            ],
            'RW' => [
                'Gasabo', 'Kicukiro', 'Nyarugenge', 'Bugesera', 'Gatsibo', 'Kayonza', 'Kirehe', 'Ngoma', 'Nyagatare', 'Rwamagana',
                'Burera', 'Gakenke', 'Gicumbi', 'Musanze', 'Rulindo', 'Gisagara', 'Huye', 'Kamonyi', 'Muhanga', 'Nyamagabe',
                'Nyanza', 'Nyaruguru', 'Ruhango', 'Karongi', 'Ngororero', 'Nyabihu', 'Nyamasheke', 'Rubavu', 'Rusizi', 'Rutsiro',
            ],
            'ZA' => [
                'Gauteng', 'Western Cape', 'KwaZulu-Natal', 'Eastern Cape', 'Free State',
                'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape',
            ],
            'NG' => [
                'Lagos', 'FCT Abuja', 'Rivers', 'Kano', 'Oyo', 'Kaduna', 'Enugu', 'Delta', 'Ogun', 'Anambra',
                'Abia', 'Adamawa', 'Akwa Ibom', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Ebonyi', 'Edo',
                'Ekiti', 'Gombe', 'Imo', 'Jigawa', 'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Nasarawa', 'Niger',
                'Ondo', 'Osun', 'Plateau', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara',
            ],
            'GH' => [
                'Greater Accra', 'Ashanti', 'Western', 'Central', 'Eastern', 'Northern', 'Volta', 'Bono',
                'Bono East', 'Ahafo', 'Upper East', 'Upper West', 'North East', 'Savannah', 'Oti', 'Western North',
            ],
            'BI' => ['Bujumbura Mairie', 'Gitega', 'Ngozi', 'Muyinga', 'Bururi', 'Kayanza', 'Makamba', 'Rumonge', 'Rutana', 'Cibitoke'],
            'SS' => ['Central Equatoria (Juba)', 'Eastern Equatoria', 'Western Equatoria', 'Jonglei', 'Lakes', 'Northern Bahr el Ghazal', 'Unity', 'Upper Nile', 'Warrap', 'Western Bahr el Ghazal'],
            'CD' => ['Kinshasa', 'Haut-Katanga (Lubumbashi)', 'Nord-Kivu (Goma)', 'Sud-Kivu (Bukavu)', 'Kongo Central', 'Tshopo (Kisangani)', 'Lualaba', 'Kasaï-Oriental', 'Ituri', 'Équateur'],
            'ZM' => ['Lusaka', 'Copperbelt', 'Southern', 'Central', 'Eastern', 'Northern', 'North-Western', 'Western', 'Luapula', 'Muchinga'],
            'ZW' => ['Harare', 'Bulawayo', 'Manicaland', 'Mashonaland Central', 'Mashonaland East', 'Mashonaland West', 'Masvingo', 'Matabeleland North', 'Matabeleland South', 'Midlands'],
            'MZ' => ['Maputo City', 'Maputo Province', 'Sofala (Beira)', 'Nampula', 'Tete', 'Zambézia', 'Gaza', 'Inhambane', 'Manica', 'Cabo Delgado', 'Niassa'],
            'MW' => ['Central (Lilongwe)', 'Southern (Blantyre)', 'Northern (Mzuzu)', 'Zomba', 'Mangochi', 'Kasungu'],
            'BW' => ['South-East (Gaborone)', 'North-East (Francistown)', 'Central', 'Kweneng', 'Ngamiland (Maun)', 'Southern', 'Kgatleng', 'Ghanzi', 'Kgalagadi', 'Chobe'],
            'NA' => ['Khomas (Windhoek)', 'Erongo (Walvis Bay)', 'Oshana', 'Otjozondjupa', 'Omusati', 'Kavango East', 'Hardap', 'Karas', 'Ohangwena', 'Zambezi'],
            'LS' => ['Maseru', 'Leribe', 'Berea', 'Mafeteng', 'Mohale\'s Hoek', 'Quthing', 'Mokhotlong', 'Butha-Buthe', 'Qacha\'s Nek', 'Thaba-Tseka'],
            'SZ' => ['Hhohho (Mbabane)', 'Manzini', 'Lubombo', 'Shiselweni'],
            'AO' => ['Luanda', 'Benguela', 'Huambo', 'Huíla (Lubango)', 'Cabinda', 'Cuanza Sul', 'Lunda Sul', 'Namibe', 'Uíge', 'Malanje'],
            'ET' => ['Addis Ababa', 'Oromia', 'Amhara', 'Dire Dawa', 'Sidama', 'Tigray', 'Somali', 'Afar', 'Harari', 'SNNPR'],
            'EG' => ['Cairo', 'Giza', 'Alexandria', 'Sharqia', 'Dakahlia', 'Qalyubia', 'Red Sea', 'South Sinai', 'Luxor', 'Aswan', 'Port Said', 'Suez'],
            'MA' => ['Casablanca-Settat', 'Rabat-Salé-Kénitra', 'Marrakech-Safi', 'Tanger-Tétouan-Al Hoceïma', 'Fès-Meknès', 'Souss-Massa (Agadir)', 'Oriental', 'Béni Mellal-Khénifra'],
            default => ['Nairobi', 'Mombasa', 'Kisumu', 'Nakuru', 'Kiambu', 'Uasin Gishu', 'Machakos', 'Kajiado'],
        };
    }

    public function seedCountries(): int
    {
        $count = 0;
        foreach (self::countriesCatalog() as $row) {
            Country::query()->updateOrCreate(['code' => $row['code']], $row + ['is_active' => true]);
            $count++;
        }

        return $count;
    }

    public function seedTenants(): int
    {
        $count = 0;
        foreach (Country::query()->orderBy('sort_order')->get() as $c) {
            $isPrimary = $c->code === 'KE';
            $domain = $isPrimary ? (string) config('app.remitova_primary_domain', 'remitova.co.ke') : ($c->suggested_domain ?: "remitova.{$c->slug}");
            $aliases = $isPrimary ? ['www.'.$domain, 'localhost', '127.0.0.1'] : ['www.'.$domain];
            $tenant = Tenant::withTrashed()->where('slug', $c->slug)->first();
            if ($tenant && preg_match('/automotive|vehicles?|cars?|dealership|voitures|kenyaautodeals|motors\\.2bd/i', (string) ($tenant->name.' '.$tenant->primary_domain))) {
                $preservedAliases = array_filter((array) ($tenant->additional_domains_json ?? []), static fn ($alias): bool => is_string($alias) && ! preg_match('/voitures|kenyaautodeals|motors\\.2bd/i', $alias));
                $aliases = array_values(array_unique(array_merge($aliases, $preservedAliases)));
                if (Schema::hasTable('tenant_domains')) {
                    DB::table('tenant_domains')->where('tenant_id', $tenant->id)->where(function ($query): void {
                        $query->where('domain', 'like', '%voitures%')->orWhere('domain', 'like', '%kenyaautodeals%')->orWhere('domain', 'like', '%motors.2bd%');
                    })->update(['is_primary' => false, 'dns_verified' => false, 'status' => 'pending', 'ssl_status' => 'pending', 'updated_at' => now()]);
                }
                $tenant->forceFill([
                    'name' => 'Remitova '.$c->name,
                    'primary_domain' => $domain,
                    'additional_domains_json' => $aliases,
                ])->save();
            }
            if (! $tenant) {
                Tenant::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'name' => 'Remitova '.$c->name,
                    'slug' => $c->slug,
                    'country_code' => $c->code,
                    'country_name' => $c->name,
                    'primary_domain' => $domain,
                    'additional_domains_json' => $aliases,
                    'is_primary' => $isPrimary,
                    'status' => $isPrimary ? 'active' : 'inactive', // Kenya active; 21 others inactive by default until domain DNS points
                    'subscription_plan' => $isPrimary ? 'enterprise' : 'default',
                    'timezone' => $c->timezone,
                    'default_locale' => $c->default_language ?: 'en',
                    'default_currency' => $c->currency_code,
                    'is_pinned' => in_array($c->code, ['KE', 'UG', 'TZ', 'ZA', 'NG'], true),
                ]);
                $count++;
            }
        }

        return $count;
    }

    public function seedTenantCoreRecords(Tenant $tenant, ?Country $country = null): void
    {
        $c = $country ?? Country::query()->where('code', $tenant->country_code)->first();
        if (! $c) {
            return;
        }

        if (preg_match('/automotive|vehicles?|cars?|dealership|voitures|kenyaautodeals|motors\\.2bd/i', (string) ($tenant->name.' '.$tenant->primary_domain))) {
            $oldDomain = strtolower((string) $tenant->primary_domain);
            $suffix = str_contains($oldDomain, '.') ? substr($oldDomain, strpos($oldDomain, '.')) : '.'.$tenant->slug;
            $domain = $tenant->country_code === 'KE'
                ? (string) config('app.remitova_primary_domain', 'remitova.co.ke')
                : 'remitova'.$suffix;
            $preservedAliases = array_filter((array) ($tenant->additional_domains_json ?? []), static fn ($alias): bool => is_string($alias) && ! preg_match('/voitures|kenyaautodeals|motors\\.2bd/i', $alias));
            $aliases = array_values(array_unique(array_merge(['www.'.$domain], $preservedAliases)));
            if (Schema::hasTable('tenant_domains')) {
                DB::table('tenant_domains')->where('tenant_id', $tenant->id)->where(function ($query): void {
                    $query->where('domain', 'like', '%voitures%')->orWhere('domain', 'like', '%kenyaautodeals%')->orWhere('domain', 'like', '%motors.2bd%');
                })->update(['is_primary' => false, 'dns_verified' => false, 'status' => 'pending', 'ssl_status' => 'pending', 'updated_at' => now()]);
            }
            $tenant->forceFill(['name' => 'Remitova '.$c->name, 'primary_domain' => $domain, 'additional_domains_json' => $aliases])->save();
        }

        $ai = app(TenantAiBrandingService::class);
        $palettes = $ai->suggestPalettes($c);
        $logos = ['light' => '/images/logos/remitova-logo.png', 'dark' => '/images/logos/remitova-logo-dark.png', 'favicon' => '/images/logos/remitova-favicon.svg'];
        $pal = $tenant->is_primary
            ? ['primary' => '#0b1325', 'secondary' => '#15803d', 'accent' => '#dc2626']
            : ($palettes[1] ?? $palettes[0]);

        $domain = $tenant->primary_domain;
        $brandName = $tenant->name ?: $domain;
        $smsSender = 'REMITOVA';

        // Remitova tenant branding uses the technology-service identity across regions.
        TenantBranding::query()->firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'brand_name' => $brandName,
                'tagline' => 'Digital services, infrastructure and practical support.',
                'logo_path' => $logos['light'],
                'logo_dark_path' => $logos['dark'],
                'favicon_path' => $logos['favicon'],
                'og_image_path' => '/images/remitova-og.jpg',
                'primary_color' => $pal['primary'],
                'secondary_color' => $pal['secondary'],
                'accent_color' => $pal['accent'],
                'flag_gradient_css' => $c->flagGradientCss(),
                'font_family' => $c->is_rtl ? 'Cairo' : 'Plus Jakarta Sans',
                'theme_key' => $tenant->slug,
                'header_style' => 'classic',
                'footer_style' => 'four-column',
                'hero_style' => 'carousel',
                'hero_headline' => "Digital services built for organizations in {$c->name}",
                'hero_subtitle' => "Software, hosting, cloud and managed IT services for organizations across {$c->name}.",
                'brand_voice' => "Clear, reliable digital services and technology support for organizations in {$c->name}.",
                'email_sender_name' => $brandName,
                'email_sender_address' => "noreply@{$domain}",
                'sms_sender_id' => $smsSender,
                'support_email' => "support@{$domain}",
                'physical_address' => "{$c->capital}, {$c->name}",
                'legal_entity_name' => 'Remitova Technologies Limited',
                'social_links_json' => [
                    'facebook' => '',
                    'instagram' => '',
                    'twitter' => '',
                ],
                'is_active' => true,
            ]
        );
        $storedBranding = TenantBranding::query()->where('tenant_id', $tenant->id)->first();
        $storedBrandCopy = strtolower(implode(' ', array_filter([
            (string) ($storedBranding?->brand_name ?? ''), (string) ($storedBranding?->tagline ?? ''),
            (string) ($storedBranding?->hero_headline ?? ''), (string) ($storedBranding?->hero_subtitle ?? ''),
            (string) ($storedBranding?->brand_voice ?? ''),
        ])));
        if ($storedBranding && (preg_match('/automotive|vehicles?|cars?|dealership|showroom|voitures|kenya auto deals/i', $storedBrandCopy)
            || strcasecmp(trim((string) $storedBranding->brand_name), trim((string) $tenant->primary_domain)) === 0
            || in_array((string) $storedBranding->logo_path, ['/images/logos/voitures-ke-light.svg', '/images/logos/voitures-logo.svg', '/images/cars/prado-tx.jpg'], true)
            || in_array((string) $storedBranding->og_image_path, ['/images/og-homepage-header.jpg', '/images/cars/prado-tx.jpg'], true)
            || preg_match('#^/images/(?:og/og-|cars/)#i', (string) $storedBranding->og_image_path) === 1)) {
            $storedBranding->forceFill([
                'brand_name' => 'Remitova '.$c->name,
                'tagline' => 'Digital services, infrastructure and practical support.',
                'logo_path' => $logos['light'], 'logo_dark_path' => $logos['dark'], 'favicon_path' => $logos['favicon'],
                'og_image_path' => '/images/remitova-og.jpg',
                'hero_headline' => "Digital services built for organizations in {$c->name}",
                'hero_subtitle' => "Software, hosting, cloud and managed IT services for organizations across {$c->name}.",
                'brand_voice' => "Clear, reliable digital services and technology support for organizations in {$c->name}.",
                'legal_entity_name' => 'Remitova Technologies Limited',
                'email_sender_name' => 'Remitova', 'email_sender_address' => "noreply@{$domain}",
                'support_email' => "support@{$domain}", 'sms_sender_id' => 'REMITOVA',
                'social_links_json' => ['facebook' => '', 'instagram' => '', 'twitter' => ''],
            ])->save();
        }

        // Primary commercial domain + ready-to-point alias domains (www + alternate short ccTLD)
        TenantDomain::query()->firstOrCreate(
            ['domain' => $domain],
            [
                'tenant_id' => $tenant->id,
                'is_primary' => true,
                'ssl_status' => $tenant->is_primary ? 'issued' : 'pending',
                'dns_verified' => $tenant->is_primary,
                'dns_verified_at' => $tenant->is_primary ? now() : null,
                'dns_target' => (string) config('app.remitova_primary_domain', 'remitova.co.ke'),
                'status' => $tenant->status === 'active' ? 'active' : 'pending',
            ]
        );

        // Currencies (local + USD)
        TenantCurrency::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'currency_code' => $c->currency_code],
            [
                'currency_name' => $c->currency_name,
                'symbol' => $c->currency_symbol,
                'exchange_rate_to_usd' => $c->exchange_rate_to_usd,
                'decimal_places' => (float) $c->exchange_rate_to_usd >= 100 ? 0 : 2,
                'is_default' => true,
                'is_active' => true,
            ]
        );
        if ($c->currency_code !== 'USD') {
            TenantCurrency::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'currency_code' => 'USD'],
                [
                    'currency_name' => 'US Dollar',
                    'symbol' => '$',
                    'exchange_rate_to_usd' => 1.0000,
                    'decimal_places' => 0,
                    'is_default' => false,
                    'is_active' => true,
                ]
            );
        }

        // Payment Gateways
        foreach ((array) ($c->payment_gateways_json ?? []) as $idx => $gwSlug) {
            $meta = self::gatewayMeta((string) $gwSlug, $c->currency_code);
            TenantPaymentGateway::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'gateway_slug' => (string) $gwSlug],
                [
                    'display_name' => $meta['name'],
                    'provider' => $meta['provider'],
                    'is_active' => $idx === 0,
                    'is_default' => $idx === 0,
                    'is_test_mode' => ! $tenant->is_primary,
                    'priority' => ($idx + 1) * 10,
                    'fee_percent' => 1.5,
                    'supported_currencies_json' => $meta['currencies'],
                    'min_amount' => (float) $c->exchange_rate_to_usd >= 500 ? 1000 : 10,
                    'max_amount' => (float) $c->exchange_rate_to_usd * 250000,
                    'webhook_secret' => 'whsec_'.Str::lower(Str::random(24)),
                    'health_status' => $tenant->is_primary && $idx === 0 ? 'healthy' : 'unconfigured',
                ]
            );
        }

        // Languages
        $defaultLang = $c->default_language ?: 'en';
        $langs = (array) ($c->languages_json ?? [['code' => 'en', 'name' => 'English', 'native' => 'English', 'rtl' => false]]);
        foreach ($langs as $l) {
            $lCode = (string) ($l['code'] ?? 'en');
            TenantLanguage::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'language_code' => $lCode],
                [
                    'language_name' => (string) ($l['name'] ?? strtoupper($lCode)),
                    'native_name' => (string) ($l['native'] ?? $l['name'] ?? $lCode),
                    'is_rtl' => (bool) ($l['rtl'] ?? false),
                    'is_default' => $lCode === $defaultLang,
                    'is_active' => true,
                    'translation_completion_percent' => $lCode === 'en' ? 100 : ($lCode === 'sw' ? 92 : 65),
                    'translations_json' => json_encode(self::starterTranslations($lCode, $c->name, $brandName)),
                ]
            );
            $storedLanguage = TenantLanguage::query()->where('tenant_id', $tenant->id)->where('language_code', $lCode)->first();
            $storedTranslations = $storedLanguage?->translations_json;
            $translationCopy = strtolower(is_string($storedTranslations) ? $storedTranslations : json_encode($storedTranslations ?? []));
            if ($storedLanguage && preg_match('/automotive|vehicles?|dealership|\\bcars?\\b|showrooms?|auctions?|import a car|sell your car|find your next car|drive your dreams/i', $translationCopy)) {
                $storedLanguage->forceFill(['translations_json' => self::starterTranslations($lCode, $c->name, $brandName)])->save();
            }
        }

        // Default Settings (grouped)
        $tm = app(TenantManager::class);
        $defaults = [
            ['general', 'app_url', "https://{$domain}", 'string'],
            ['general', 'timezone', $c->timezone, 'string'],
            ['general', 'date_format', $c->date_format ?: 'd M Y', 'string'],
            ['general', 'number_format', $c->number_format ?: '1,000.00', 'string'],
            ['general', 'phone_code', $c->phone_code, 'string'],
            ['general', 'vat_percent', (string) $c->vat_percent, 'string'],
            ['general', 'wht_percent', (string) $c->wht_percent, 'string'],
            ['general', 'tax_authority', (string) $c->tax_authority_name, 'string'],
            ['general', 'region_label', (string) $c->region_label, 'string'],
            ['seo', 'meta_title', "{$brandName} — Software, Hosting & Digital Services in {$c->name}", 'string'],
            ['seo', 'meta_description', "Explore software, cloud, hosting, cybersecurity and managed IT services across {$c->name}. Prices are shown in {$c->currency_code} where supported.", 'string'],
            ['seo', 'meta_keywords', "IT services {$c->name}, software development {$c->capital}, cloud hosting {$c->name}", 'string'],
            ['seo', 'ga4_id', '', 'string'],
            ['seo', 'gtm_id', '', 'string'],
            ['seo', 'fb_pixel_id', '', 'string'],
            ['seo', 'gsc_verification', '', 'string'],
            ['seo', 'bing_verification', '', 'string'],
            ['seo', 'yandex_verification', '', 'string'],
            ['seo', 'indexnow_key', Str::lower(Str::random(32)), 'string'],
            ['kyc', 'required_docs', json_encode($c->kyc_docs_json ?? []), 'json'],
            ['kyc', 'require_business_verification', '1', 'bool'],
            ['legal', 'data_protection_law', (string) $c->data_protection_law, 'string'],
            ['legal', 'cookie_banner_text', "{$brandName} uses essential cookies in accordance with {$c->data_protection_law}.", 'string'],
            ['notifications', 'sms_sender_id', 'REMITOVA', 'string'],
            ['ai', 'share_primary_providers', '1', 'bool'],
            ['ai', 'assistant_context', "You are the Remitova digital-services assistant for {$c->name}. Explain only published software, hosting, cloud, cybersecurity and IT support services. Do not invent availability, pricing or delivery timelines. Refer billing, tax and local regulatory questions to the qualified Remitova team.", 'string'],
        ];

        $rows = [];
        $now = now();
        foreach ($defaults as [$grp, $k, $v, $t]) {
            $rows[] = [
                'tenant_id' => $tenant->id,
                'group' => $grp,
                'key' => $k,
                'value' => $v,
                'type' => $t,
                'inherit_from_primary' => false,
                'is_locked' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('tenant_settings')->insertOrIgnore($rows);
        $legacyCopy = '/automotive|vehicles?|dealerships?|\\bcars?\\b|showrooms?|auctions?|vehicle imports?|NTSA/i';
        foreach ($defaults as [$group, $key, $value, $type]) {
            $current = DB::table('tenant_settings')->where('tenant_id', $tenant->id)->where('group', $group)->where('key', $key)->value('value');
            if (is_string($current) && preg_match($legacyCopy, $current)) {
                DB::table('tenant_settings')->where('tenant_id', $tenant->id)->where('group', $group)->where('key', $key)->update(['value' => $value, 'updated_at' => $now]);
            }
        }
        // Remove retired automotive-only preferences instead of keeping empty settings rows.
        DB::table('tenant_settings')->where('tenant_id', $tenant->id)->whereIn('key', [
            'plate_regex', 'drive_side', 'max_vehicle_age_years', 'transport_authority',
            'main_port', 'url_prefix_cars', 'require_dealer_kyc',
        ])->delete();

        // Feature Flags
        $this->seedFeatureFlagsForTenant($tenant);

        // Legal Pages
        $this->seedLegalPagesForTenant($tenant, $c);
    }

    public function seedFeatureFlagsForTenant(Tenant $tenant): void
    {
        $flags = [
            ['services.catalog', 'Digital Services Catalog', 'services', true],
            ['services.hosting', 'Hosting and Cloud Services', 'services', true],
            ['services.domains', 'Domain Services', 'services', true],
            ['services.security', 'Cybersecurity Services', 'services', true],
            ['projects.briefs', 'Digital Project Briefs', 'projects', true],
            ['projects.delivery', 'Project Delivery Tracking', 'projects', true],
            ['portals.professionals', 'Technology Service Partners', 'partners', true],
            ['portals.sales_agents', 'Referral Partner Portal', 'partners', true],
            ['portals.careers', 'Public Careers & Recruitment', 'growth', true],
            ['ai.assistant', 'Digital Services AI Assistant', 'ai', true],
            ['security.otp_gate', 'Account Verification Gate', 'security', true],
            ['payments.usd_secondary', 'Show USD Base Price Hint', 'billing', true],
        ];
        $now = now();
        $rows = [];
        foreach ($flags as [$key, $label, $group, $enabled]) {
            $rows[] = [
                'tenant_id' => $tenant->id,
                'flag_key' => $key,
                'label' => $label,
                'group' => $group,
                'is_enabled' => $enabled,
                'is_locked' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('tenant_feature_flags')->insertOrIgnore($rows);
        DB::table('tenant_feature_flags')->where('tenant_id', $tenant->id)->where('flag_key', 'ai.assistant')->update(['label' => 'Digital Services AI Assistant', 'group' => 'ai', 'updated_at' => $now]);
        DB::table('tenant_feature_flags')->where('tenant_id', $tenant->id)->where('flag_key', 'portals.professionals')->update(['label' => 'Technology Service Partners', 'group' => 'partners', 'updated_at' => $now]);
        DB::table('tenant_feature_flags')->where('tenant_id', $tenant->id)->where('flag_key', 'payments.usd_secondary')->update(['label' => 'Show USD Base Price Hint', 'group' => 'billing', 'updated_at' => $now]);
        DB::table('tenant_feature_flags')->where('tenant_id', $tenant->id)->whereIn('flag_key', ['marketplace.listings', 'marketplace.import', 'marketplace.auctions', 'marketplace.rentals', 'marketplace.salvages', 'marketplace.parts', 'marketplace.financing', 'marketplace.insurance'])->update(['label' => 'Retired legacy marketplace feature', 'group' => 'legacy_archived', 'is_enabled' => false, 'updated_at' => $now]);
    }

    public function seedLegalPagesForTenant(Tenant $tenant, ?Country $country = null): void
    {
        $c = $country ?? Country::query()->where('code', $tenant->country_code)->first();
        $brand = $tenant->branding?->brand_name ?: $tenant->name;
        $supportEmail = trim((string) (DB::table('tenant_branding')->where('tenant_id', $tenant->id)->value('support_email')
            ?: \App\Models\Setting::getValue('brand.email_support', '')));
        $privacyContact = $supportEmail !== ''
            ? 'contacting support at <a href="mailto:'.e($supportEmail).'">'.e($supportEmail).'</a>'
            : 'using the published contact form';
        $law = $c?->data_protection_law ?: 'applicable data protection legislation';
        $cName = $c?->name ?: $tenant->country_name;
        $pages = [
            ['terms', "Terms of Service — {$brand}", "<h2>1. Scope</h2><p>These terms govern use of the {$brand} website, client workspace and digital services in {$cName}. A project brief or enquiry is a request for review and does not guarantee availability or acceptance of work.</p><h2>2. Scope, pricing and payment</h2><p>Deliverables, timelines, billing currency, applicable taxes and payment milestones are confirmed in a written proposal, order or invoice. Catalogue prices are indicative where stated. Third-party platforms and domain registries remain subject to their own terms and availability.</p>"],
            ['privacy', "Privacy Policy — {$brand}", "<h2>1. Data Protection</h2><p>{$brand} processes personal information in accordance with <strong>{$law}</strong> to operate accounts, review project briefs, deliver requested services, support billing and protect platform security.</p><h2>2. Your Rights</h2><p>You may request access, correction, export or erasure of your personal information {$privacyContact}, subject to identity checks, applicable law and record-retention obligations. Avoid sending passwords, private keys or other secrets in briefs or support messages.</p>"],
            ['cookies', "Cookie Policy — {$brand}", "<h2>Essential &amp; Preference Cookies</h2><p>We use essential cookies for secure sessions and core website functions. Where available, saved display-currency and language preferences may be used to keep the experience consistent. Optional analytics are used only when configured and subject to applicable consent requirements.</p>"],
            ['disclaimer', "Security &amp; Responsible Use — {$brand}", "<h2>Protect your account and systems</h2><p>Use strong unique passwords, enable available account protections and keep verification codes, API keys and passwords private. Share project files only when authorized, and do not include production secrets in briefs or support messages.</p><p>Report suspected unauthorized access or security issues through the published support channel. Do not access, modify, disrupt or disclose data that is not yours.</p>"],
        ];
        $now = now();
        $legacyLegal = '/automotive|vehicles?|dealership|\\bcars?\\b|showrooms?|auctions?|mileage|listing packages|vehicle imports?|NTSA/i';
        foreach ($pages as [$slug, $title, $html]) {
            $page = TenantLegalPage::query()->firstOrNew(['tenant_id' => $tenant->id, 'slug' => $slug]);
            $storedCopy = strtolower((string) ($page->title ?? '').' '.(string) ($page->content_html ?? ''));
            if (! $page->exists || preg_match($legacyLegal, $storedCopy)) {
                $page->fill([
                    'title' => $title, 'content_html' => $html, 'law_reference' => $law,
                    'version' => '1.0', 'is_published' => true, 'published_at' => $page->published_at ?: $now,
                ])->save();
            }
        }
    }

    public function seedRegionsForCountry(string $countryCode): int
    {
        $code = strtoupper($countryCode);
        $tenant = Tenant::query()->where('country_code', $code)->first();
        $country = Country::query()->where('code', $code)->first();
        if (! $tenant) {
            return 0;
        }
        $names = self::regionsForCountry($code);
        $type = strtolower((string) ($country?->region_label ?: 'region'));
        $now = now();
        $rows = [];
        foreach ($names as $i => $name) {
            $rows[] = [
                'tenant_id' => $tenant->id,
                'country_code' => $code,
                'name' => $name,
                'slug' => Str::slug($name),
                'region_type' => $type,
                'capital' => $name,
                'sort_order' => $i + 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('tenant_regions')->insertOrIgnore($rows);

        return count($rows);
    }

    public function seedTownsForCountry(string $countryCode, ?int $targetCount = null): int
    {
        $code = strtoupper($countryCode);
        $tenant = Tenant::query()->where('country_code', $code)->first();
        if (! $tenant) {
            return 0;
        }
        $regions = TenantRegion::query()->where('tenant_id', $tenant->id)->get();
        if ($regions->isEmpty()) {
            $this->seedRegionsForCountry($code);
            $regions = TenantRegion::query()->where('tenant_id', $tenant->id)->get();
        }
        if ($regions->isEmpty()) {
            return 0;
        }

        $target = $targetCount ?? (self::isFullProfile() ? 500 : 25);
        $existing = TenantTown::query()->where('tenant_id', $tenant->id)->count();
        if ($existing >= $target) {
            return 0;
        }

        $suffixes = ['Central', 'CBD', 'North', 'South', 'East', 'West', 'Trading Centre', 'Heights', 'Industrial Area', 'Estate', 'Junction', 'Market', 'Gardens', 'Hills', 'Park', 'Bypass', 'Suburb', 'Valley'];
        $now = now();
        $rows = [];
        $needed = $target - $existing;
        $regCount = $regions->count();
        for ($i = $existing; $i < $target; $i++) {
            $reg = $regions[$i % $regCount];
            $round = intdiv($i, $regCount);
            $tName = $round === 0 ? $reg->name.' Town' : $reg->name.' '.$suffixes[$round % count($suffixes)].($round >= count($suffixes) ? ' '.$round : '');
            $rows[] = [
                'tenant_id' => $tenant->id,
                'country_code' => $code,
                'region_id' => $reg->id,
                'name' => Str::limit($tName, 118, ''),
                'slug' => Str::slug($code.'-'.$tName.'-'.$i),
                'is_major' => $round === 0,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($rows) >= 200) {
                DB::table('tenant_towns')->insert($rows);
                $rows = [];
            }
        }
        if ($rows !== []) {
            DB::table('tenant_towns')->insert($rows);
        }

        return $needed;
    }

    public function seedAgentsForCountry(string $countryCode, ?int $targetCount = null): int
    {
        $code = strtoupper($countryCode);
        $tenant = Tenant::query()->where('country_code', $code)->first();
        $country = Country::query()->where('code', $code)->first();
        if (! $tenant || ! $country) {
            return 0;
        }
        $target = $targetCount ?? (self::isFullProfile() ? 20 : 3);
        $existing = User::query()->where('tenant_id', $tenant->id)->where('role', 'sales_agent')->count();
        if ($existing >= $target) {
            return 0;
        }
        $sa = app(SalesAgentService::class);
        $pw = Hash::make('AgentPass#2026');
        $created = 0;

        for ($i = $existing + 1; $i <= $target; $i++) {
            $email = strtolower("agent.{$tenant->slug}.{$i}@{$tenant->primary_domain}");
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }
            $u = User::query()->create([
                'tenant_id' => $tenant->id,
                'name' => "{$country->name} Growth Agent #{$i}",
                'email' => $email,
                'phone' => ltrim($country->phone_code, '+').'7'.str_pad((string) (50000000 + $tenant->id * 1000 + $i), 8, '0', STR_PAD_LEFT),
                'county' => $country->capital,
                'role' => 'sales_agent',
                'status' => 'active',
                'password' => $pw,
                'email_verified_at' => now(),
                'account_verified_at' => now(),
                'is_verified' => true,
            ]);
            try {
                $prof = $sa->provisionAgentProfile($u);
                if (Schema::hasColumn('sales_agent_profiles', 'tenant_id')) {
                    DB::table('sales_agent_profiles')->where('id', $prof->id)->update(['tenant_id' => $tenant->id]);
                }
            } catch (\Throwable) {
            }
            $created++;
        }

        return $created;
    }

    public function seedProfessionalsForCountry(string $countryCode, ?int $targetCount = null): int
    {
        $code = strtoupper($countryCode);
        $tenant = Tenant::query()->where('country_code', $code)->first();
        $country = Country::query()->where('code', $code)->first();
        if (! $tenant || ! $country || ! Schema::hasTable('professional_profiles')) {
            return 0;
        }
        if (! ProfessionalPortalType::query()->where('is_active', true)->exists()) {
            return 0;
        }
        $target = $targetCount ?? (self::isFullProfile() ? 30 : 4);
        $existing = DB::table('professional_profiles')->where('tenant_id', $tenant->id)->count();
        if ($existing >= $target) {
            return 0;
        }
        // Seed public IT-specialist profiles against the current technology-service taxonomy.
        $roles = [
            ['software-development', 'Software Development Studio', 'Software engineer'],
            ['cloud-infrastructure', 'Cloud & DevOps Consultant', 'IT consultant'],
            ['cybersecurity', 'Cybersecurity Risk Assessor', 'Technology assessor'],
            ['digital-growth', 'Digital Growth Consultant', 'Digital services partner'],
        ];
        $pw = Hash::make('ProPass#2026');
        $created = 0;

        for ($i = $existing + 1; $i <= $target; $i++) {
            [$typeSlug, $headline, $displayRole] = $roles[($i - 1) % count($roles)];
            $portalType = ProfessionalPortalType::query()->where('slug', $typeSlug)->where('is_active', true)->first();
            if (! $portalType) {
                continue;
            }
            $email = strtolower("pro.{$tenant->slug}.{$i}@{$tenant->primary_domain}");
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }
            $u = User::query()->create([
                'tenant_id' => $tenant->id,
                'name' => "{$country->capital} {$displayRole} #{$i}",
                'email' => $email,
                'phone' => ltrim($country->phone_code, '+').'7'.str_pad((string) (70000000 + $tenant->id * 1000 + $i), 8, '0', STR_PAD_LEFT),
                'county' => $country->capital,
                'role' => 'user',
                'status' => 'active',
                'password' => $pw,
                'email_verified_at' => now(),
                'account_verified_at' => now(),
                'is_verified' => true,
            ]);
            ProfessionalProfile::withoutGlobalScopes()->updateOrCreate(
                ['slug' => Str::slug("{$tenant->slug}-pro-{$i}")],
                [
                    'tenant_id' => $tenant->id,
                    'user_id' => $u->id,
                    'portal_type_id' => $portalType->id,
                    'full_name' => $u->name,
                    'headline' => "{$headline} — {$country->name}",
                    'organization_name' => "{$tenant->name} Technology Partner",
                    'summary' => "Remitova technology partner providing {$headline} services to organizations in {$country->name}.",
                    'services_json' => [$headline, 'Technology consultation', 'Secure project delivery'],
                    'skills_json' => ['Software and IT services', 'Client consulting', 'Secure delivery'],
                    'experience_json' => [],
                    'email' => $email,
                    'phone' => $u->phone,
                    'county' => $country->capital,
                    'verification_code' => strtoupper($code).'-PRO-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'is_published' => true,
                    'visibility' => 'public',
                    'package_status' => 'active',
                ]
            );
            $created++;
        }

        return $created;
    }

    public function seedBlogsForCountry(string $countryCode, ?int $targetCount = null): int
    {
        $code = strtoupper($countryCode);
        $tenant = Tenant::query()->where('country_code', $code)->first();
        $country = Country::query()->where('code', $code)->first();
        if (! $tenant || ! $country || ! Schema::hasTable('blog_posts')) {
            return 0;
        }

        $target = $targetCount ?? (self::isFullProfile() ? 20 : 4);
        $topics = [
            "A practical cloud migration plan for businesses in {$country->name}",
            "Cybersecurity basics for growing teams in {$country->capital}",
            "Choosing a business website and software partner in {$country->name}",
            "How managed IT support can reduce downtime in {$country->name}",
            "Using analytics to improve digital services in {$country->capital}",
            "Building a secure online customer experience in {$country->name}",
        ];
        $created = 0;
        for ($i = 1; $i <= $target; $i++) {
            $title = $topics[($i - 1) % count($topics)].($i > count($topics) ? " (Part {$i})" : '');
            $slug = Str::slug("{$tenant->slug}-{$title}-{$i}");
            $body = '<p>'.e($title).' shares practical considerations for organizations planning technology work in '.e($country->name).'.</p>'
                .'<h2>Start with requirements</h2><p>Document your users, current systems, security needs, budget and desired outcomes. Compare approaches against those requirements before choosing a solution.</p>'
                .'<h2>Plan delivery and support</h2><p>Agree scope, responsibilities, milestones, data handling, testing and handover in writing. Ask providers how they will monitor performance, manage access and respond to support requests.</p>'
                .'<p>Remitova helps teams evaluate software, hosting, cloud, cybersecurity and managed IT services. Contact the team for a scoped consultation; availability and pricing are confirmed in a written proposal.</p>';
            $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($body)));
            BlogPost::withoutGlobalScopes()->updateOrCreate(
                ['slug' => $slug],
                [
                    'tenant_id' => $tenant->id,
                    'title' => $title,
                    'excerpt' => Str::limit($plain, 195),
                    'content' => $body,
                    'featured_image' => '/images/remitova/service-default.svg',
                    'og_image' => "/og/blog/{$slug}.jpg",
                    'category' => 'Technology & IT',
                    'reading_time_minutes' => max(2, (int) ceil(str_word_count($plain) / 190)),
                    'is_published' => true,
                    'published_at' => now()->subDays($i),
                ]
            );
            $created++;
        }

        return $created;
    }

    public function seedCareersForCountry(string $countryCode, ?int $targetCount = null): int
    {
        $code = strtoupper($countryCode);
        $tenant = Tenant::query()->where('country_code', $code)->first();
        $country = Country::query()->where('code', $code)->first();
        if (! $tenant || ! $country || ! Schema::hasTable('job_postings')) {
            return 0;
        }
        $target = $targetCount ?? (self::isFullProfile() ? 10 : 3);
        $existing = DB::table('job_postings')->where('tenant_id', $tenant->id)->count();
        if ($existing >= $target) {
            return 0;
        }
        $roles = [
            ['Digital Services Referral Partner (Commission)', 'Sales & Growth', 'commission', 'remote', 'sales_agent', true],
            ['Technology Partnerships Coordinator — '.$country->capital, 'Partnerships', 'full_time', 'hybrid', null, false],
            ['Software Quality Assurance Analyst', 'Engineering & Quality', 'full_time', 'remote', 'user', false],
            ['Customer Support Representative', 'Operations', 'full_time', 'hybrid', 'support', false],
            ['Campus Ambassador & Growth Intern', 'Sales & Growth', 'internship', 'remote', 'sales_agent', true],
        ];
        $created = 0;
        for ($i = $existing + 1; $i <= $target; $i++) {
            [$title, $dept, $type, $mode, $targetRole, $isAgent] = $roles[($i - 1) % count($roles)];
            $slug = Str::slug("{$tenant->slug}-{$title}-{$i}");
            JobPosting::withoutGlobalScopes()->firstOrCreate(
                ['slug' => $slug],
                [
                    'tenant_id' => $tenant->id,
                    'title' => $title,
                    'department' => $dept,
                    'location' => $isAgent ? "Remote (All {$country->name})" : "{$country->capital}, {$country->name}",
                    'work_mode' => $mode,
                    'employment_type' => $type,
                    'target_user_type' => $targetRole,
                    'auto_create_account' => $isAgent,
                    'is_salary_visible' => false,
                    'is_active' => true,
                    'is_featured' => $i <= 2,
                    'description' => "Join {$tenant->name} in {$country->name} to deliver software, cloud, cybersecurity and managed IT services to organizations across {$country->capital} and nationwide. Compensation terms and currency are confirmed in the written offer.",
                ]
            );
            $created++;
        }

        return $created;
    }

    public function seedBannersForTenant(Tenant $tenant): int
    {
        if (! Schema::hasTable('sales_agent_banner_templates')) {
            return 0;
        }
        $brand = $tenant->branding?->brand_name ?: $tenant->name;
        $sizes = [
            ['Website & Software', 1080, 1080, 'instagram', 'software'],
            ['Cloud & Hosting', 1080, 1920, 'whatsapp', 'hosting'],
            ['Cybersecurity Services', 1200, 628, 'facebook', 'security'],
            ['Managed IT Support', 728, 90, 'web', 'support'],
        ];
        $now = now();
        foreach ($sizes as $index => [$name, $w, $h, $platform, $theme]) {
            $slug = Str::slug("{$tenant->slug}-{$name}-{$w}x{$h}");
            SalesAgentBannerTemplate::withoutGlobalScopes()->firstOrCreate(
                ['slug' => $slug],
                [
                    'tenant_id' => $tenant->id,
                    'name' => mb_substr("{$brand} — {$name}", 0, 120),
                    'theme' => $theme,
                    'platform' => $platform,
                    'size_key' => "{$w}x{$h}",
                    'width' => $w,
                    'height' => $h,
                    'headline' => ['Build your next website with Remitova', 'Reliable cloud hosting for your team', 'Protect your business with practical cybersecurity', 'Managed IT support for growing organizations'][$index],
                    'subheadline' => ['Plan, build and launch digital services with a clear scope.', 'Secure infrastructure, migration and monitoring for your business.', 'Assessment, remediation and security guidance from technology specialists.', 'Responsive help desk, maintenance and infrastructure support.'][$index],
                    'cta_text' => 'Explore services →',
                    'bg_primary' => $tenant->branding?->primary_color ?: '#0b1325',
                    'bg_secondary' => $tenant->branding?->secondary_color ?: '#15803d',
                    'accent_color' => $tenant->branding?->accent_color ?: '#dc2626',
                    'is_active' => true,
                ]
            );
        }

        // Scrub legacy automotive creative copy and identifiers, while retaining row IDs for audit history.
        SalesAgentBannerTemplate::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->where(function ($query) {
                foreach (['%car%', '%vehicle%', '%dealer%', '%motor%', '%auction%'] as $pattern) {
                    $query->orWhere('headline', 'like', $pattern)->orWhere('subheadline', 'like', $pattern)->orWhere('name', 'like', $pattern);
                }
            })->get()->each(static function (SalesAgentBannerTemplate $template): void {
                $template->update([
                    'slug' => 'retired-legacy-banner-'.$template->getKey(),
                    'name' => 'Archived Digital Services Creative',
                    'headline' => 'Digital Services for Your Team',
                    'subheadline' => 'Share your goals and request a clear project scope.',
                    'cta_text' => 'Explore Remitova services',
                    'suggested_caption' => 'Explore Remitova software, hosting, cloud and cybersecurity services. Start a project brief to discuss scope and timing.',
                    'suggested_caption_sw' => 'Jadili huduma za kidijitali za Remitova na utume maelezo ya mradi ili kujadili upeo na muda.',
                    'hashtags' => '#Remitova #DigitalServices #Technology',
                    'is_active' => false,
                    'updated_at' => now(),
                ]);
            });

        return count($sizes);
    }

    /**
     * @return array<string, string>
     */
    public static function starterTranslations(string $langCode, string $countryName, string $brandName): array
    {
        return match ($langCode) {
            'sw' => [
                'nav.home' => 'Nyumbani', 'nav.services' => 'Huduma', 'nav.projects' => 'Miradi',
                'nav.hosting' => 'Ukaribishaji', 'nav.support' => 'Msaada', 'nav.careers' => 'Kazi',
                'hero.cta' => 'Chunguza huduma', 'brand.tagline' => 'Huduma za kidijitali kwa biashara.',
                'footer.safety' => "Linda nenosiri, misimbo ya uthibitishaji na funguo za API. Wasiliana na {$brandName} kupitia njia rasmi ukiwa na wasiwasi wa usalama ({$countryName}).",
            ],
            'fr' => [
                'nav.home' => 'Accueil', 'nav.services' => 'Services', 'nav.projects' => 'Projets',
                'nav.hosting' => 'Hébergement', 'nav.support' => 'Assistance', 'nav.careers' => 'Carrières',
                'hero.cta' => 'Découvrir les services', 'brand.tagline' => 'Des services numériques pour les organisations.',
                'footer.safety' => "Protégez vos mots de passe, codes de vérification et clés API. Contactez {$brandName} par un canal officiel en cas de problème de sécurité ({$countryName}).",
            ],
            'ar' => [
                'nav.home' => 'الرئيسية', 'nav.services' => 'الخدمات', 'nav.projects' => 'المشاريع',
                'nav.hosting' => 'الاستضافة', 'nav.support' => 'الدعم', 'nav.careers' => 'الوظائف',
                'hero.cta' => 'استكشف الخدمات', 'brand.tagline' => 'خدمات رقمية للمؤسسات.',
                'footer.safety' => "احمِ كلمات المرور ورموز التحقق ومفاتيح API. تواصل مع {$brandName} عبر قناة رسمية عند الاشتباه بمشكلة أمنية ({$countryName}).",
            ],
            'pt' => [
                'nav.home' => 'Início', 'nav.services' => 'Serviços', 'nav.projects' => 'Projetos',
                'nav.hosting' => 'Alojamento', 'nav.support' => 'Suporte', 'nav.careers' => 'Carreiras',
                'hero.cta' => 'Explorar serviços', 'brand.tagline' => 'Serviços digitais para organizações.',
                'footer.safety' => "Proteja palavras-passe, códigos de verificação e chaves de API. Contacte {$brandName} por um canal oficial se suspeitar de um problema de segurança ({$countryName}).",
            ],
            'lg' => [
                'nav.home' => 'Awaka', 'nav.services' => 'Obuweereza', 'nav.projects' => 'Emirimu',
                'nav.hosting' => 'Okuteeka ku mutimbagano', 'nav.support' => 'Obuyambi', 'nav.careers' => 'Emirimu',
                'hero.cta' => 'Laba obuweereza', 'brand.tagline' => 'Obuweereza bwa digito eri ebitongole.',
                'footer.safety' => "Kuuma ebigambo byo eby'ekyama, koodi ez'okukakasa ne API keys. Tuukirira {$brandName} ku mukutu omutuufu singa olaba ekizibu ky'obukuumi ({$countryName}).",
            ],
            'rw' => [
                'nav.home' => 'Ahabanza', 'nav.services' => 'Serivisi', 'nav.projects' => 'Imishinga',
                'nav.hosting' => 'Ububiko bwo kuri interineti', 'nav.support' => 'Ubufasha', 'nav.careers' => 'Akazi',
                'hero.cta' => 'Reba serivisi', 'brand.tagline' => 'Serivisi z’ikoranabuhanga ku bigo.',
                'footer.safety' => "Rinda ijambo ry’ibanga, kode zo kwemeza na API keys. Vugana na {$brandName} ukoresheje umuyoboro wemewe igihe ubonye ikibazo cy’umutekano ({$countryName}).",
            ],
            default => [
                'nav.home' => 'Home', 'nav.services' => 'Services', 'nav.projects' => 'Projects',
                'nav.hosting' => 'Hosting', 'nav.support' => 'Support', 'nav.careers' => 'Careers',
                'hero.cta' => 'Explore services', 'brand.tagline' => 'Digital services for growing organizations.',
                'footer.safety' => "Protect passwords, verification codes and API keys. Contact {$brandName} through an official channel if you suspect a security issue ({$countryName}).",
            ],
        };
    }

}
