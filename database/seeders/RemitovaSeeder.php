<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\NavigationMenuItem;
use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class RemitovaSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRegions();
        $this->seedSettings();
        $this->seedRolesAndPermissions();
        $this->seedCmsHomePages();
        $this->retireLegacyPublicContent();
        $this->ensureLegalPages();
        $this->seedCatalog();
        $this->seedPackagesAndProviders();
        $this->seedNavigation();
    }

    private function regions(): array
    {
        $primaryDomain=strtolower(trim((string)config('app.remitova_primary_domain', 'remitova.co.ke')));
        $primaryDomain=preg_replace('#^https?://#','',$primaryDomain) ?: 'remitova.co.ke';
        $primaryDomain=rtrim(explode('/',$primaryDomain)[0],'.');
        return [
            ['name'=>'Remitova Kenya','slug'=>'kenya','country_code'=>'KE','country_name'=>'Kenya','domain'=>$primaryDomain,'currency'=>'KES','currency_name'=>'Kenyan Shilling','currency_symbol'=>'KSh','exchange_rate_to_usd'=>129.0,'timezone'=>'Africa/Nairobi','locale'=>'en','phone'=>'+254','languages'=>['en','sw']],
            ['name'=>'Remitova United Kingdom','slug'=>'uk','country_code'=>'GB','country_name'=>'United Kingdom','domain'=>'remitova.co.uk','currency'=>'GBP','currency_name'=>'Pound Sterling','currency_symbol'=>'£','exchange_rate_to_usd'=>0.79,'timezone'=>'Europe/London','locale'=>'en','phone'=>'+44','languages'=>['en']],
            ['name'=>'Remitova Global','slug'=>'global','country_code'=>'US','country_name'=>'United States','domain'=>'remitova.com','currency'=>'USD','currency_name'=>'US Dollar','currency_symbol'=>'$','exchange_rate_to_usd'=>1.0,'timezone'=>'UTC','locale'=>'en','phone'=>'+1','languages'=>['en']],
            ['name'=>'Remitova Australia','slug'=>'australia','country_code'=>'AU','country_name'=>'Australia','domain'=>'remitova.com.au','currency'=>'AUD','currency_name'=>'Australian Dollar','currency_symbol'=>'A$','exchange_rate_to_usd'=>1.53,'timezone'=>'Australia/Sydney','locale'=>'en','phone'=>'+61','languages'=>['en']],
            ['name'=>'Remitova UAE','slug'=>'uae','country_code'=>'AE','country_name'=>'United Arab Emirates','domain'=>'remitova.ae','currency'=>'AED','currency_name'=>'UAE Dirham','currency_symbol'=>'د.إ','exchange_rate_to_usd'=>3.67,'timezone'=>'Asia/Dubai','locale'=>'en','phone'=>'+971','languages'=>['en','ar']],
            ['name'=>'Remitova South Africa','slug'=>'south-africa','country_code'=>'ZA','country_name'=>'South Africa','domain'=>'remitova.co.za','currency'=>'ZAR','currency_name'=>'South African Rand','currency_symbol'=>'R','exchange_rate_to_usd'=>18.2,'timezone'=>'Africa/Johannesburg','locale'=>'en','phone'=>'+27','languages'=>['en']],
        ];
    }

    private function seedRegions(): void
    {
        $now=now();
        $this->seedGeoCountryRegistry($now);
        $regions=$this->regions();
        $primary=DB::table('tenants')->where('is_primary',true)->first();
        $primaryIsLegacy=$primary && (str_contains(strtolower((string)$primary->name),'voitures') || str_contains(strtolower((string)$primary->name),'auto deals') || in_array(strtolower((string)$primary->primary_domain),['voitures.co.ke','kenyaautodeals.co.ke'],true));
        $promoteKenya=!$primary||$primaryIsLegacy;
        if($primaryIsLegacy) DB::table('tenants')->where('id',$primary->id)->update(['is_primary'=>false,'updated_at'=>$now]);

        foreach($regions as $i=>$region){
            $countryExists=DB::table('countries')->where('code',$region['country_code'])->exists();
            if(!$countryExists){
                DB::table('countries')->insert(['code'=>$region['country_code'],'name'=>$region['country_name'],'slug'=>$region['slug'],'region_bloc'=>'GLOBAL','flag_emoji'=>$this->flag($region['country_code']),'capital'=>match($region['country_code']){'KE'=>'Nairobi','GB'=>'London','US'=>'Washington, D.C.','AU'=>'Canberra','AE'=>'Abu Dhabi','ZA'=>'Pretoria',default=>null},'suggested_domain'=>$region['domain'],'currency_code'=>$region['currency'],'currency_name'=>$region['currency_name'],'currency_symbol'=>$region['currency_symbol'],'exchange_rate_to_usd'=>$region['exchange_rate_to_usd'],'default_language'=>$region['locale'],'languages_json'=>json_encode($region['languages']),'phone_code'=>$region['phone'],'timezone'=>$region['timezone'],'vat_percent'=>0,'is_active'=>true,'sort_order'=>$i+1,'created_at'=>$now,'updated_at'=>$now]);
            }

            $existing=DB::table('tenants')->where('slug',$region['slug'])->first();
            if(!$existing){
                $tenantId=DB::table('tenants')->insertGetId(['uuid'=>(string)Str::uuid(),'name'=>$region['name'],'slug'=>$region['slug'],'country_code'=>$region['country_code'],'country_name'=>$region['country_name'],'primary_domain'=>$region['domain'],'additional_domains_json'=>json_encode(['www.'.$region['domain']]),'is_primary'=>$i===0&&$promoteKenya,'status'=>'active','subscription_plan'=>'enterprise','timezone'=>$region['timezone'],'default_locale'=>$region['locale'],'default_currency'=>$region['currency'],'metadata_json'=>json_encode(['languages'=>$region['languages'],'phone_prefix'=>$region['phone'],'remitova_profile'=>true]),'created_at'=>$now,'updated_at'=>$now]);
            }else{
                $legacy=str_contains(strtolower((string)$existing->name),'voitures')||str_contains(strtolower((string)$existing->name),'auto deals')||in_array(strtolower((string)$existing->primary_domain),['voitures.co.ke','kenyaautodeals.co.ke'],true);
                $tenantId=$existing->id;
                if($legacy) DB::table('tenants')->where('id',$tenantId)->update(['name'=>$region['name'],'country_code'=>$region['country_code'],'country_name'=>$region['country_name'],'primary_domain'=>$region['domain'],'additional_domains_json'=>json_encode(['www.'.$region['domain']]),'is_primary'=>$i===0&&$promoteKenya,'status'=>'active','timezone'=>$region['timezone'],'default_locale'=>$region['locale'],'default_currency'=>$region['currency'],'metadata_json'=>json_encode(['languages'=>$region['languages'],'phone_prefix'=>$region['phone'],'remitova_profile'=>true]),'deleted_at'=>null,'updated_at'=>$now]);
            }

            if (Schema::hasTable('tenant_currencies')) {
                $currencyRows = DB::table('countries')->select('currency_code', 'currency_name', 'currency_symbol', 'exchange_rate_to_usd')->get()
                    ->unique('currency_code')->map(static fn ($country) => [
                        $country->currency_code, $country->currency_name, $country->currency_symbol,
                        (float) $country->exchange_rate_to_usd,
                    ])->values()->all();
                if (! collect($currencyRows)->contains(fn ($row) => $row[0] === 'USD')) {
                    $currencyRows[] = ['USD', 'US Dollar', '$', 1.0];
                }
                foreach ($currencyRows as [$code, $currencyName, $symbol, $rate]) {
                    $isDefault = $code === $region['currency'];
                    if (! preg_match('/^[A-Z]{3}$/', strtoupper((string) $code)) || (float) $rate <= 0) {
                        continue;
                    }
                    $tenantCurrency = DB::table('tenant_currencies')
                        ->where('tenant_id', $tenantId)->where('currency_code', strtoupper((string) $code))->first();
                    $currencyPayload = [
                        'currency_name' => $currencyName,
                        'symbol' => $symbol,
                        'exchange_rate_to_usd' => $rate,
                        'decimal_places' => in_array(strtoupper((string) $code), ['KES', 'UGX', 'TZS', 'RWF', 'BIF', 'JPY', 'KRW', 'IDR', 'VND'], true) ? 0 : 2,
                        'updated_at' => $now,
                    ];
                    if ($tenantCurrency) {
                        if ((string) $tenantCurrency->exchange_rate_source === 'seed_default' && ! (bool) $tenantCurrency->is_rate_overridden) {
                            // Refresh only seeded rates; preserve admin overrides and tenant default choices.
                            DB::table('tenant_currencies')->where('id', $tenantCurrency->id)->update($currencyPayload);
                        }
                        continue;
                    }
                    DB::table('tenant_currencies')->insert($currencyPayload + [
                        'tenant_id' => $tenantId, 'currency_code' => strtoupper((string) $code),
                        'exchange_rate_source' => 'seed_default', 'is_rate_overridden' => false,
                        'symbol_position' => 'prefix', 'is_default' => $isDefault, 'is_active' => true,
                        'created_at' => $now,
                    ]);
                }
                Cache::forget("tenant:{$tenantId}:currencies");
            }

            $branding=DB::table('tenant_branding')->where('tenant_id',$tenantId)->first();
            $brandPayload=['brand_name'=>'Remitova','tagline'=>'Innovate. Develop. Dominate.','logo_path'=>'/images/logos/remitova-logo.png','logo_dark_path'=>'/images/logos/remitova-logo-dark.png','favicon_path'=>'/images/logos/remitova-favicon.svg','og_image_path'=>'/images/remitova-og.jpg','primary_color'=>'#0b1325','secondary_color'=>'#15803d','accent_color'=>'#dc2626','font_family'=>'Plus Jakarta Sans','theme_key'=>'default','header_style'=>'classic','footer_style'=>'four-column','hero_style'=>'carousel','hero_headline'=>'Build what’s next.','hero_subtitle'=>'Digital services, infrastructure and practical business operations—connected.','brand_voice'=>'Clear, confident and expert-led.','sms_sender_id'=>'REMITOVA','support_email'=>'support@remitova.com','legal_entity_name'=>'Remitova','is_active'=>true,'updated_at'=>$now];
            if(!$branding) DB::table('tenant_branding')->insert($brandPayload+['tenant_id'=>$tenantId,'created_at'=>$now]);
            elseif (preg_match('/\\b(automotive|autos?|vehicles?|cars?|dealers?|dealerships?|showrooms?|motors?|drive your dreams)\\b/i', strtolower((string) $branding->brand_name.' '.(string) $branding->tagline))
                || in_array((string) ($branding->logo_path ?? ''), ['/images/logos/voitures-ke-light.svg', '/images/logos/voitures-logo.svg'], true)
                || (in_array((string) ($branding->og_image_path ?? ''), ['/images/og-homepage-header.jpg', '/images/cars/prado-tx.jpg'], true) || preg_match('#^/images/(?:og/og-|cars/)#i', (string) ($branding->og_image_path ?? '')) === 1)
                || in_array((string) ($branding->favicon_path ?? ''), ['/images/logos/voitures-favicon.svg'], true)) {
                DB::table('tenant_branding')->where('tenant_id', $tenantId)->update($brandPayload);
            } elseif (in_array((string) ($branding->logo_path ?? ''), ['/images/logos/remitova-logo.svg'], true)
                || in_array((string) ($branding->logo_dark_path ?? ''), ['/images/logos/remitova-logo.svg'], true)) {
                // Migrate the previously generated default artwork without touching tenant-authored branding.
                DB::table('tenant_branding')->where('tenant_id', $tenantId)->update([
                    'logo_path' => '/images/logos/remitova-logo.png',
                    'logo_dark_path' => '/images/logos/remitova-logo-dark.png',
                    'updated_at' => $now,
                ]);
            }

            foreach(array_unique($region['languages']) as $language){
                if(DB::table('tenant_languages')->where('tenant_id',$tenantId)->where('language_code',$language)->exists()) continue;
                $languageName=match($language){'en'=>'English','sw'=>'Kiswahili','ar'=>'Arabic',default=>strtoupper($language)};
                DB::table('tenant_languages')->insert(['tenant_id'=>$tenantId,'language_code'=>$language,'language_name'=>$languageName,'native_name'=>$language==='sw'?'Kiswahili':($language==='ar'?'العربية':$languageName),'is_rtl'=>$language==='ar','is_default'=>$language===$region['locale'],'is_active'=>true,'translation_completion_percent'=>$language==='en'?100:0,'created_at'=>$now,'updated_at'=>$now]);
            }
            if(Schema::hasTable('tenant_domains')&&!DB::table('tenant_domains')->where('domain',$region['domain'])->exists()) DB::table('tenant_domains')->insert(['tenant_id'=>$tenantId,'domain'=>$region['domain'],'is_primary'=>true,'ssl_status'=>'pending','dns_verified'=>false,'dns_target'=>$regions[0]['domain'],'status'=>'pending','created_at'=>$now,'updated_at'=>$now]);
        }
        if(class_exists(\App\Services\TenantManager::class)&&method_exists(\App\Services\TenantManager::class,'clearDomainCache')) app(\App\Services\TenantManager::class)->clearDomainCache();
    }

    /** Seed only country/currency metadata for geo-pricing; do not invoke legacy vehicle content seeding. */
    private function seedGeoCountryRegistry($now): void
    {
        if (! Schema::hasTable('countries') || ! class_exists(\App\Services\CountryContentSeederService::class)) {
            return;
        }

        $countryCatalog = \App\Services\CountryContentSeederService::countriesCatalog();
        foreach (self::additionalGeoCurrencyCountries() as $code => $market) {
            [$name, $capital, $currency, $currencyName, $symbol, $unitsPerUsd, $language, $timezone] = $market;
            $languageMeta = self::geoLanguageMetadata($language);
            $countryCatalog[] = [
                'code' => $code, 'name' => $name, 'slug' => strtolower($code), 'region_bloc' => 'GLOBAL',
                'flag_emoji' => $this->flag($code), 'capital' => $capital, 'currency_code' => $currency,
                'currency_name' => $currencyName, 'currency_symbol' => $symbol, 'exchange_rate_to_usd' => $unitsPerUsd,
                'default_language' => $language, 'languages_json' => [['code' => $language] + $languageMeta], 'is_rtl' => $languageMeta['rtl'],
                'phone_code' => '', 'timezone' => $timezone, 'vat_percent' => 0, 'wht_percent' => 0,
                'region_label' => 'Region', 'kyc_docs_json' => [], 'payment_gateways_json' => [], 'banks_json' => [],
            ];
        }

        foreach ($countryCatalog as $country) {
            $code = strtoupper((string) ($country['code'] ?? ''));
            $currency = strtoupper((string) ($country['currency_code'] ?? ''));
            if (! preg_match('/^[A-Z]{2}$/', $code) || ! preg_match('/^[A-Z]{3}$/', $currency)) {
                continue;
            }
            if (DB::table('countries')->where('code', $code)->exists()) {
                continue;
            }
            DB::table('countries')->insert([
                'code' => $code,
                'name' => (string) ($country['name'] ?? $code),
                'slug' => (string) ($country['slug'] ?? strtolower($code)),
                'region_bloc' => (string) ($country['region_bloc'] ?? 'GLOBAL'),
                'flag_emoji' => (string) ($country['flag_emoji'] ?? '🌍'),
                'capital' => $country['capital'] ?? null,
                'suggested_domain' => null,
                'currency_code' => $currency,
                'currency_name' => (string) ($country['currency_name'] ?? $currency),
                'currency_symbol' => (string) ($country['currency_symbol'] ?? $currency),
                'exchange_rate_to_usd' => max(0.0001, (float) ($country['exchange_rate_to_usd'] ?? 1)),
                'default_language' => (string) ($country['default_language'] ?? 'en'),
                'languages_json' => json_encode($country['languages_json'] ?? []),
                'is_rtl' => (bool) ($country['is_rtl'] ?? false),
                'phone_code' => (string) ($country['phone_code'] ?? ''),
                'phone_regex' => $country['phone_regex'] ?? null,
                'timezone' => (string) ($country['timezone'] ?? 'UTC'),
                'vat_percent' => (float) ($country['vat_percent'] ?? 0),
                'wht_percent' => (float) ($country['wht_percent'] ?? 0),
                'tax_authority_name' => $country['tax_authority_name'] ?? null,
                'data_protection_law' => $country['data_protection_law'] ?? null,
                'region_label' => (string) ($country['region_label'] ?? 'Region'),
                'kyc_docs_json' => json_encode($country['kyc_docs_json'] ?? []),
                'payment_gateways_json' => json_encode($country['payment_gateways_json'] ?? []),
                'banks_json' => json_encode($country['banks_json'] ?? []),
                'is_active' => true,
                'sort_order' => 100,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Indicative fallback FX data for commonly geolocated non-African markets.
     * Rates are seed defaults, not live market quotes; administrators should refresh or override them.
     * Values are local-currency units per USD and are used for storefront display conversion only.
     *
     * @return array<string, array{string,string,string,string,string,float,string,string}>
     */
    private static function additionalGeoCurrencyCountries(): array
    {
        return [
            'CA' => ['Canada', 'Ottawa', 'CAD', 'Canadian Dollar', 'C$', 1.39, 'en', 'America/Toronto'],
            'DE' => ['Germany', 'Berlin', 'EUR', 'Euro', '€', 0.92, 'de', 'Europe/Berlin'],
            'FR' => ['France', 'Paris', 'EUR', 'Euro', '€', 0.92, 'fr', 'Europe/Paris'],
            'IT' => ['Italy', 'Rome', 'EUR', 'Euro', '€', 0.92, 'it', 'Europe/Rome'],
            'ES' => ['Spain', 'Madrid', 'EUR', 'Euro', '€', 0.92, 'es', 'Europe/Madrid'],
            'NL' => ['Netherlands', 'Amsterdam', 'EUR', 'Euro', '€', 0.92, 'nl', 'Europe/Amsterdam'],
            'IE' => ['Ireland', 'Dublin', 'EUR', 'Euro', '€', 0.92, 'en', 'Europe/Dublin'],
            'AT' => ['Austria', 'Vienna', 'EUR', 'Euro', '€', 0.92, 'de', 'Europe/Vienna'],
            'BE' => ['Belgium', 'Brussels', 'EUR', 'Euro', '€', 0.92, 'nl', 'Europe/Brussels'],
            'FI' => ['Finland', 'Helsinki', 'EUR', 'Euro', '€', 0.92, 'fi', 'Europe/Helsinki'],
            'GR' => ['Greece', 'Athens', 'EUR', 'Euro', '€', 0.92, 'el', 'Europe/Athens'],
            'PT' => ['Portugal', 'Lisbon', 'EUR', 'Euro', '€', 0.92, 'pt', 'Europe/Lisbon'],
            'LU' => ['Luxembourg', 'Luxembourg', 'EUR', 'Euro', '€', 0.92, 'fr', 'Europe/Luxembourg'],
            'MT' => ['Malta', 'Valletta', 'EUR', 'Euro', '€', 0.92, 'en', 'Europe/Malta'],
            'CY' => ['Cyprus', 'Nicosia', 'EUR', 'Euro', '€', 0.92, 'el', 'Asia/Nicosia'],
            'SK' => ['Slovakia', 'Bratislava', 'EUR', 'Euro', '€', 0.92, 'sk', 'Europe/Bratislava'],
            'SI' => ['Slovenia', 'Ljubljana', 'EUR', 'Euro', '€', 0.92, 'sl', 'Europe/Ljubljana'],
            'EE' => ['Estonia', 'Tallinn', 'EUR', 'Euro', '€', 0.92, 'et', 'Europe/Tallinn'],
            'LV' => ['Latvia', 'Riga', 'EUR', 'Euro', '€', 0.92, 'lv', 'Europe/Riga'],
            'LT' => ['Lithuania', 'Vilnius', 'EUR', 'Euro', '€', 0.92, 'lt', 'Europe/Vilnius'],
            'HR' => ['Croatia', 'Zagreb', 'EUR', 'Euro', '€', 0.92, 'hr', 'Europe/Zagreb'],
            'JP' => ['Japan', 'Tokyo', 'JPY', 'Japanese Yen', '¥', 150.0, 'ja', 'Asia/Tokyo'],
            'IN' => ['India', 'New Delhi', 'INR', 'Indian Rupee', '₹', 84.0, 'en', 'Asia/Kolkata'],
            'SG' => ['Singapore', 'Singapore', 'SGD', 'Singapore Dollar', 'S$', 1.35, 'en', 'Asia/Singapore'],
            'CH' => ['Switzerland', 'Bern', 'CHF', 'Swiss Franc', 'CHF', 0.88, 'de', 'Europe/Zurich'],
            'NZ' => ['New Zealand', 'Wellington', 'NZD', 'New Zealand Dollar', 'NZ$', 1.68, 'en', 'Pacific/Auckland'],
            'BR' => ['Brazil', 'Brasília', 'BRL', 'Brazilian Real', 'R$', 5.7, 'pt', 'America/Sao_Paulo'],
            'MX' => ['Mexico', 'Mexico City', 'MXN', 'Mexican Peso', 'MX$', 20.0, 'es', 'America/Mexico_City'],
            'KR' => ['South Korea', 'Seoul', 'KRW', 'South Korean Won', '₩', 1450.0, 'ko', 'Asia/Seoul'],
            'CN' => ['China', 'Beijing', 'CNY', 'Chinese Yuan', '¥', 7.2, 'zh', 'Asia/Shanghai'],
            'HK' => ['Hong Kong', 'Hong Kong', 'HKD', 'Hong Kong Dollar', 'HK$', 7.8, 'en', 'Asia/Hong_Kong'],
            'SE' => ['Sweden', 'Stockholm', 'SEK', 'Swedish Krona', 'kr', 10.6, 'sv', 'Europe/Stockholm'],
            'NO' => ['Norway', 'Oslo', 'NOK', 'Norwegian Krone', 'kr', 10.8, 'no', 'Europe/Oslo'],
            'DK' => ['Denmark', 'Copenhagen', 'DKK', 'Danish Krone', 'kr', 6.9, 'da', 'Europe/Copenhagen'],
            'PL' => ['Poland', 'Warsaw', 'PLN', 'Polish Złoty', 'zł', 4.0, 'pl', 'Europe/Warsaw'],
            'TR' => ['Türkiye', 'Ankara', 'TRY', 'Turkish Lira', '₺', 34.0, 'tr', 'Europe/Istanbul'],
            'SA' => ['Saudi Arabia', 'Riyadh', 'SAR', 'Saudi Riyal', 'ر.س', 3.75, 'ar', 'Asia/Riyadh'],
            'IL' => ['Israel', 'Jerusalem', 'ILS', 'Israeli New Shekel', '₪', 3.7, 'he', 'Asia/Jerusalem'],
            'ID' => ['Indonesia', 'Jakarta', 'IDR', 'Indonesian Rupiah', 'Rp', 16000.0, 'id', 'Asia/Jakarta'],
            'MY' => ['Malaysia', 'Kuala Lumpur', 'MYR', 'Malaysian Ringgit', 'RM', 4.45, 'ms', 'Asia/Kuala_Lumpur'],
            'PH' => ['Philippines', 'Manila', 'PHP', 'Philippine Peso', '₱', 58.0, 'en', 'Asia/Manila'],
            'TH' => ['Thailand', 'Bangkok', 'THB', 'Thai Baht', '฿', 34.0, 'th', 'Asia/Bangkok'],
            'VN' => ['Vietnam', 'Hanoi', 'VND', 'Vietnamese Đồng', '₫', 25000.0, 'vi', 'Asia/Ho_Chi_Minh'],
            'PK' => ['Pakistan', 'Islamabad', 'PKR', 'Pakistani Rupee', 'Rs', 280.0, 'en', 'Asia/Karachi'],
            'BD' => ['Bangladesh', 'Dhaka', 'BDT', 'Bangladeshi Taka', '৳', 122.0, 'bn', 'Asia/Dhaka'],
        ];
    }

    /** @return array{name:string,native:string,rtl:bool} */
    private static function geoLanguageMetadata(string $code): array
    {
        return match ($code) {
            'de' => ['name' => 'German', 'native' => 'Deutsch', 'rtl' => false],
            'fr' => ['name' => 'French', 'native' => 'Français', 'rtl' => false],
            'it' => ['name' => 'Italian', 'native' => 'Italiano', 'rtl' => false],
            'es' => ['name' => 'Spanish', 'native' => 'Español', 'rtl' => false],
            'nl' => ['name' => 'Dutch', 'native' => 'Nederlands', 'rtl' => false],
            'fi' => ['name' => 'Finnish', 'native' => 'Suomi', 'rtl' => false],
            'el' => ['name' => 'Greek', 'native' => 'Ελληνικά', 'rtl' => false],
            'sk' => ['name' => 'Slovak', 'native' => 'Slovenčina', 'rtl' => false],
            'sl' => ['name' => 'Slovenian', 'native' => 'Slovenščina', 'rtl' => false],
            'et' => ['name' => 'Estonian', 'native' => 'Eesti', 'rtl' => false],
            'lv' => ['name' => 'Latvian', 'native' => 'Latviešu', 'rtl' => false],
            'lt' => ['name' => 'Lithuanian', 'native' => 'Lietuvių', 'rtl' => false],
            'hr' => ['name' => 'Croatian', 'native' => 'Hrvatski', 'rtl' => false],
            'ja' => ['name' => 'Japanese', 'native' => '日本語', 'rtl' => false],
            'pt' => ['name' => 'Portuguese', 'native' => 'Português', 'rtl' => false],
            'ko' => ['name' => 'Korean', 'native' => '한국어', 'rtl' => false],
            'zh' => ['name' => 'Chinese', 'native' => '中文', 'rtl' => false],
            'sv' => ['name' => 'Swedish', 'native' => 'Svenska', 'rtl' => false],
            'no' => ['name' => 'Norwegian', 'native' => 'Norsk', 'rtl' => false],
            'da' => ['name' => 'Danish', 'native' => 'Dansk', 'rtl' => false],
            'pl' => ['name' => 'Polish', 'native' => 'Polski', 'rtl' => false],
            'tr' => ['name' => 'Turkish', 'native' => 'Türkçe', 'rtl' => false],
            'ar' => ['name' => 'Arabic', 'native' => 'العربية', 'rtl' => true],
            'he' => ['name' => 'Hebrew', 'native' => 'עברית', 'rtl' => true],
            'id' => ['name' => 'Indonesian', 'native' => 'Bahasa Indonesia', 'rtl' => false],
            'ms' => ['name' => 'Malay', 'native' => 'Bahasa Melayu', 'rtl' => false],
            'th' => ['name' => 'Thai', 'native' => 'ไทย', 'rtl' => false],
            'vi' => ['name' => 'Vietnamese', 'native' => 'Tiếng Việt', 'rtl' => false],
            'bn' => ['name' => 'Bengali', 'native' => 'বাংলা', 'rtl' => false],
            default => ['name' => 'English', 'native' => 'English', 'rtl' => false],
        };
    }

    private function seedSettings(): void
    {
        $settings=[
            ['general.site_name','general','Remitova'],['general.app_url','general',rtrim((string)config('app.url','https://remitova.co.ke'),'/')],['general.timezone','general','Africa/Nairobi'],
            ['brand.trade_name','brand','Remitova'],['brand.company_legal_name','brand','Remitova'],['brand.tagline','brand','Innovate. Develop. Dominate.'],
            ['email_branding.company_name','email_branding','Remitova'],['email_branding.tagline','email_branding','Innovate. Develop. Dominate.'],['email_branding.footer_sentences','email_branding','Secure digital services, clear scope, and expert support.'],['email_branding.website','email_branding',rtrim((string) config('app.url','https://remitova.co.ke'),'/')],
            ['pdf_branding.company_name','pdf_branding','Remitova'],['pdf_branding.tagline','pdf_branding','Innovate. Develop. Dominate.'],['pdf_branding.reg_no','pdf_branding',''],['pdf_branding.kra_pin','pdf_branding',''],

            ['brand.logo_path','brand','/images/logos/remitova-logo.png'],['brand.logo_dark_path','brand','/images/logos/remitova-logo-dark.png'],['brand.favicon_path','brand','/images/logos/remitova-favicon.svg'],['seo.default_og_image','seo','/images/remitova-og.jpg'],
            ['brand.email_primary','brand','hello@remitova.com'],['brand.email_support','brand','support@remitova.com'],['brand.physical_address','brand','Nairobi, Kenya'],['brand.county','brand','Nairobi'],
            ['brand.about_short','brand','Remitova brings Digital Services, infrastructure and business operations together for organizations.'],
            ['service_safety.notice_text','service_safety','Security notice: Use strong, unique passwords, verify payment instructions through official Remitova channels, and never share account credentials or verification codes.'],
            ['service_safety.show_notice','service_safety','1'],
            ['press.empty_state','general','Announcements will appear here when published.'],['press.contact_label','general','For media enquiries, contact'],
            ['footer.col1_note','footer','Innovate. Develop. Dominate.'],['footer.col2_title','footer','Explore Remitova'],['footer.col3_title','footer','Services & platform'],['footer.col4_title','footer','Company & support'],
            ['seo.default_title','seo','Remitova | IT & Digital Services'],['seo.default_description','seo','Digital services, infrastructure and business operations in one connected platform.'],
            ['multitenancy.strict_unknown_domain','multitenancy','0'],['payments.enabled','payments','0'],
            ['careers.hero_badge','careers','WE ARE HIRING DIGITAL TALENT'],
            ['careers.hero_title','careers','Build the Future of Digital Services'],
            ['careers.hero_subtitle','careers','Join our software, cloud, security, operations and customer success teams.'],
            ['careers.sales_agent_callout_title','careers','Become a Remitova Services Referral Partner'],
            ['careers.sales_agent_callout_body','careers','Help organizations discover software, hosting, cloud and managed IT services.'],
            ['careers.culture_note','careers','Build useful technology with integrity, clear ownership and thoughtful customer support.'],
            ['ai.assistant_name','ai','Remitova Assistant']
        ];
        $legacyDefaults=[
            'general.site_name'=>['voitures.co.ke','Kenya Auto Deals'],
            'general.app_url'=>['https://voitures.co.ke','https://www.voitures.co.ke','https://kenyaautodeals.co.ke'],
            'brand.trade_name'=>['voitures.co.ke','Kenya Auto Deals'],
            'brand.company_legal_name'=>['Votara Holdings Limited','Votara Holdings Ltd'],
            'email_branding.company_name'=>['Kenya Auto Deals Ltd','Kenya Auto Deals','KenyaAutoDeals','Votara Holdings Limited','Votara Holdings Ltd','voitures.co.ke','Voitures'],
            'email_branding.tagline'=>['Drive Your Dreams'],
            'email_branding.footer_sentences'=>['Licensed vehicle importer across all 47 Kenyan counties.','Kenya Auto Deals is a vehicle marketplace.'],
            'email_branding.website'=>['https://voitures.co.ke','https://www.voitures.co.ke','https://kenyaautodeals.co.ke'],
            'pdf_branding.company_name'=>['Kenya Auto Deals Ltd','Kenya Auto Deals','KenyaAutoDeals','Votara Holdings Limited','Votara Holdings Ltd','voitures.co.ke','Voitures'],
            'pdf_branding.tagline'=>['Drive Your Dreams'],

            'brand.tagline'=>['Drive Your Dreams'],
            'brand.logo_path'=>['/images/logos/voitures-ke-light.svg','/images/logos/voitures-logo.svg','/images/logos/remitova-logo.svg'],
            'brand.logo_dark_path'=>['/images/logos/voitures-ke-dark.svg','/images/logos/remitova-logo.svg'],
            'brand.favicon_path'=>['/images/logos/voitures-favicon.svg'],
            'brand.email_primary'=>['info@voitures.co.ke','support@voitures.co.ke'],
            'brand.email_support'=>['support@voitures.co.ke'],
            'brand.about_short'=>['Kenya Auto Deals is a vehicle marketplace.'],
            'seo.default_title'=>['voitures.co.ke — Find Your Perfect Car in Kenya','Kenya Auto Deals — Find Your Perfect Car in Kenya'],
            'seo.default_description'=>['Buy, sell, compare and finance verified new, foreign-used & locally used cars across all 47 Kenyan counties with M-Pesa & KRA import duty tools.'],
            'seo.default_og_image'=>['/images/og-homepage-header.jpg'],
            'footer.col1_note'=>['NTSA Tip: Verify any Kenyan vehicle via eCitizen TIMS or USSD *334# before making any payment.','Safety Tip: Always inspect any Kenyan vehicle and verify official registration records before making any payment.'],
            'careers.hero_badge'=>['WE ARE HIRING ACROSS ALL 47 COUNTIES'],
            'careers.hero_title'=>['Build the Future of Kenya’s Automotive Marketplace'],
            'careers.hero_subtitle'=>['Join our engineering, trust & safety, inspections, or nationwide M-Pesa Sales Agent team.'],
            'careers.sales_agent_callout_title'=>['Become an Official Sales Agent — Earn Weekly via M-Pesa'],
            'careers.sales_agent_callout_body'=>['Public signup for Sales Agents is available exclusively via our Careers portal.'],
            'careers.culture_note'=>['Radical integrity, transparent M-Pesa payouts, and nationwide inclusion across all 47 counties.'],
        ];
        foreach($settings as [$key,$group,$value]){
            $existing=Setting::query()->where('key',$key)->first();
            if(!$existing){Setting::setValue($key,$value,$group);continue;}
            $current=trim((string)($existing->decrypted_value??$existing->value));
            $legacyCopyKey=in_array($key,['general.site_name','brand.trade_name','brand.tagline','brand.about_short','email_branding.company_name','email_branding.tagline','email_branding.footer_sentences','email_branding.website','pdf_branding.company_name','pdf_branding.tagline','footer.col1_note','footer.col2_title','footer.col3_title','footer.col4_title','seo.default_title','seo.default_description','careers.hero_badge','careers.hero_title','careers.hero_subtitle','careers.sales_agent_callout_title','careers.sales_agent_callout_body','careers.culture_note'],true);
            $containsLegacyCopy=$legacyCopyKey && preg_match('/\\b(automotive|vehicles?|cars?|dealers?|dealerships?|showrooms?|motors?|NTSA|KRA import|drive your dreams|salvage|auctions?|voitures|votara|kenya auto deals)\\b/i',$current);
            if(in_array($current,$legacyDefaults[$key]??[],true)||$containsLegacyCopy||($key==='seo.default_og_image'&&preg_match('#^/images/(?:og/og-|cars/|hero-)#i',$current)===1)) Setting::setValue($key,$value,$group);
        }

        $this->normalizeRobotsRules();
    }


    /** Remove retired marketplace crawl paths while preserving all other admin-authored rules. */
    public function normalizeRobotsRules(): void
    {
        $now = now();
        if (! Schema::hasTable('settings') || ! Schema::hasColumn('settings', 'key') || ! Schema::hasColumn('settings', 'value')) {
            return;
        }

        foreach (DB::table('settings')->where('key', 'seo.robots_txt')->get() as $setting) {
            if ((bool) ($setting->is_encrypted ?? false)) {
                continue;
            }
            $content = (string) $setting->value;
            $lines = preg_split('/\\r?\\n/', $content) ?: [];
            $cleanLines = array_values(array_filter($lines, static fn (string $line): bool => ! preg_match('/^\\s*Disallow:\\s*\\/(?:dealer|buyer)\\/?\\s*$/i', $line)));
            if ($cleanLines === $lines) {
                continue;
            }
            $hasPortalRule = collect($cleanLines)->contains(static fn (string $line): bool => preg_match('/^\\s*Disallow:\\s*\\/portal\\/?\\s*$/i', $line) === 1);
            if (! $hasPortalRule) {
                array_splice($cleanLines, min(2, count($cleanLines)), 0, ['Disallow: /portal/']);
            }
            $updates = ['value' => implode("\n", $cleanLines)];
            if (Schema::hasColumn('settings', 'updated_at')) {
                $updates['updated_at'] = $now;
            }
            DB::table('settings')->where('id', $setting->id)->update($updates);
        }
        Setting::clearCache();
    }
    private function seedRolesAndPermissions(): void
    {
        if(!Schema::hasTable('roles')||!Schema::hasTable('permissions')) return;
        $now=now();
        $roles=[
            ['admin','Administrator','Manage platform settings, customers, CMS and catalog.'],
            ['support','Support Agent','Respond to customer requests and service tickets.'],
            ['analyst','Analyst','Review read-only operations and performance reports.'],
            ['user','Customer','Manage personal profile, requests, orders and support.'],
        ];
        foreach($roles as [$slug,$name,$description]) if(!DB::table('roles')->where('slug',$slug)->exists()) DB::table('roles')->insert(['slug'=>$slug,'name'=>$name,'description'=>$description,'is_system'=>true,'created_at'=>$now,'updated_at'=>$now]);
        $permissions=[
            ['users.manage','Users','Manage customer accounts'],['cms.manage','CMS','Edit pages and SEO settings'],
            ['catalog.manage','Catalog','Manage services, packages and domain requests'],['orders.manage','Orders','Manage service orders and invoices'],
            ['support.manage','Support','Manage customer support tickets'],['settings.manage','Settings','Manage platform and integrations settings'],
            ['reports.view','Reports','View operational reports'],
        ];
        foreach($permissions as [$slug,$group,$name]) if(!DB::table('permissions')->where('slug',$slug)->exists()) DB::table('permissions')->insert(['slug'=>$slug,'group'=>$group,'name'=>$name,'created_at'=>$now,'updated_at'=>$now]);
        if(!Schema::hasTable('role_permission')) return;
        $adminId=DB::table('roles')->where('slug','admin')->value('id');
        if($adminId) foreach(DB::table('permissions')->pluck('id') as $permissionId) DB::table('role_permission')->insertOrIgnore(['role_id'=>$adminId,'permission_id'=>$permissionId]);
    }

    private function seedCmsHomePages(): void
    {
        if (! Schema::hasTable('cms_pages')) return;

        $sections = [
            'hero_brand_label' => 'Digital Services',
            'hero_kicker' => 'One connected digital partner',
            'hero_title' => 'Build what’s next.',
            'hero_highlight' => 'We’ll help you get there.',
            'hero_description' => 'Digital services, infrastructure and practical business operations—brought together in one expert-led workspace.',
            'primary_cta_label' => 'Explore services',
            'primary_cta_url' => '/services',
            'secondary_cta_label' => 'Start a project brief',
            'secondary_cta_url' => '/projects',
            'trust_points' => ['Secure by design', 'Regional-ready settings', 'Human support'],
            'services_eyebrow' => 'What we do',
            'services_title' => 'Expertise for every stage of your digital journey.',
            'services_description' => 'Browse published IT services with indicative prices shown in your regional currency where supported. Final scope and pricing are confirmed in writing.',
            'featured_eyebrow' => 'Explore the catalogue',
            'featured_title' => 'Featured services',
            'featured_description' => 'Service prices use a USD base and display in your configured regional currency where supported.',
            'featured_all_link_label' => 'View full catalogue',
            'featured_empty_state' => 'Featured services are managed in the service catalog.',
            'stat_services_label' => 'Published services',
            'stat_categories_label' => 'Service categories',
            'stat_packages_label' => 'Active packages',
            'stat_region_label' => 'Workspace region',
            'services_empty_state' => 'Service categories will appear here when published.',
            'category_action_label' => 'Browse services',
            'service_price_prefix' => 'Indicative from',
            'service_action_label' => 'Discuss',
            'packages_empty_state' => 'Active packages will appear here when published.',
            'package_request_label' => 'Request this package',
            'package_signin_note' => 'Sign in to request this package. Invoice payment options depend on the methods enabled for your region.',
            'domains_form_label' => 'Domain name',
            'domains_extension_label' => 'Extension',
            'domains_search_label' => 'Search',
            'domains_search_placeholder' => 'yourbrand',
            'domains_request_label' => 'Request registration assistance',
            'domains_request_note' => 'Request only; no registration or payment occurs here.',
            'domains_availability_note' => 'Availability is checked using registry RDAP responses. Registrars can have different pricing, reserved names and premium domain rules.',
            'capabilities_action_label' => 'Explore capability',
            'packages_eyebrow' => 'Simple starting points',
            'packages_title' => 'Packages built around real outcomes.',
            'packages_description' => 'Package prices use a USD base and display in your configured regional currency where supported. Final scope and payment currency are confirmed in your proposal or order.',
            'domains_eyebrow' => 'Find your online home',
            'domains_title' => 'Search a domain name.',
            'domains_description' => 'Check supported extensions using registry RDAP data. Results are indicative; a registrar must confirm final availability and price.',
            'capabilities_eyebrow' => 'The Remitova workspace',
            'capabilities_title' => 'Every moving part, working together.',
            'capabilities_description' => 'From your first idea to a service that scales, find the expertise and tools to move forward—with clear scope and one team behind the work.',
            'closing_title' => 'Have a project in mind?',
            'closing_description' => 'Tell us where you want to go. We’ll help map the right next steps.',
            'closing_cta_label' => 'Start a project brief',
        ];
        $now=now();
        foreach($this->regions() as $region){
            $tenantId=DB::table('tenants')->where('slug',$region['slug'])->value('id');
            if(!$tenantId) continue;
            $pageKey=$region['slug']==='kenya'?'home':'home-'.$region['slug'];
            $existing=DB::table('cms_pages')->where('page_key',$pageKey)->first();
            $oldSections=$existing?json_decode((string)($existing->sections??''),true):null;
            $legacyText = strtolower(implode(' ', array_filter([
                (string)($existing->title ?? ''),
                (string)($existing->subtitle ?? ''),
                (string)($existing->content ?? ''),
                (string)($existing->meta_title ?? ''),
                (string)($existing->meta_description ?? ''),
                is_array($oldSections) ? json_encode($oldSections, JSON_UNESCAPED_UNICODE) : (string)($existing->sections ?? ''),
            ])));
            $legacyHero = trim((string) ($existing->hero_image ?? ''));
            $legacyImage = $existing && (in_array($legacyHero, ['/images/hero-banner.jpg', '/images/og-homepage-header.jpg', '/images/cars/prado-tx.jpg'], true) || preg_match('#^/images/(?:og/og-|cars/|hero-)#i', $legacyHero) === 1);
            $legacy = ! $existing || $legacyImage || preg_match('/\\b(automotive|vehicles?|cars?|dealers?|dealerships?|showrooms?|motors?|ntsa|kra import|drive your dreams|salvage|auctions?|voitures|votara|kenya auto deals)\\b/i', $legacyText) === 1;
            $payload=[
                'tenant_id'=>$tenantId,'page_key'=>$pageKey,'title'=>'Remitova | IT & Digital Services',
                'slug'=>$pageKey,'route_path'=>'/','subtitle'=>$sections['hero_description'],
                'hero_image'=>'/images/remitova-og.jpg','content'=>'<p>Remitova connects digital services, infrastructure and business operations in one expert-led workspace.</p>',
                'sections'=>json_encode($sections,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),
                'template'=>'remitova-home','meta_title'=>'Remitova | IT & Digital Services',
                'meta_description'=>'Remitova brings digital services, infrastructure and business operations into one expert-led workspace.',
                'meta_keywords'=>'digital services, software development, hosting, domains, SEO, Remitova',
                'og_title'=>'Remitova | IT & Digital Services','og_description'=>$sections['hero_description'],
                'og_image'=>'/images/remitova-og.jpg','robots'=>'index, follow','is_published'=>true,'is_system'=>true,
                'show_in_header'=>false,'show_in_footer'=>false,'sort_order'=>0,'updated_at'=>$now,
            ];
            if(!$existing){$payload['created_at']=$now;DB::table('cms_pages')->insert($payload);}
            else{
                $update=['tenant_id'=>$tenantId,'is_system'=>true,'updated_at'=>$now];
                if($legacy){$update+=$payload;unset($update['page_key'],$update['slug'],$update['created_at']);}
                elseif(!is_array($oldSections)||$oldSections===[]){$update['sections']=$payload['sections'];$update['template']='remitova-home';}
                else {
                    // Add newly editable home-copy keys without overwriting existing administrator edits.
                    $mergedSections = array_replace($sections, $oldSections);
                    if ($mergedSections !== $oldSections) {
                        $update['sections'] = json_encode($mergedSections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    }
                }
                DB::table('cms_pages')->where('id',$existing->id)->update($update);
            }
            \App\Models\CmsPage::forgetKey($pageKey);
        }
    }

    public function retireLegacyPublicContent(): void
    {
        $now = now();
        $legacyPattern = '/\\b(automotive|vehicles?|cars?|dealerships?|dealers?|showrooms?|motorcycles?|car loans?|motor insurance|insurance quotes?|mechanics?|garages?|valuers?|towing|spare parts|vehicle financing|NTSA|KRA import|drive your dreams|salvage|auctions?|test drives?|vehicle inspections?|vehicle imports?|voitures|votara|kenya auto deals|kenyaautodeals|KenyaCars|CarReviews|AutoImport|BuyCarsKenya|UsedCars|CarsForSale|VehicleMarket|KRAImport)\\b/i';

        // Blog autopost accounts are editable production data, not only seed defaults.
        // Replace stale captions and tags in place without touching credentials or delivery history.
        if (Schema::hasTable('social_autopost_settings')) {
            $columns = array_values(array_filter(['id', 'default_caption_template', 'default_hashtags'], static fn (string $column): bool => Schema::hasColumn('social_autopost_settings', $column)));
            if (in_array('id', $columns, true)) {
                DB::table('social_autopost_settings')->select($columns)->orderBy('id')->chunkById(250, function ($rows) use ($legacyPattern, $now, $columns): void {
                    foreach ($rows as $row) {
                        $caption = (string) ($row->default_caption_template ?? '');
                        $hashtags = (string) ($row->default_hashtags ?? '');
                        if (! preg_match($legacyPattern, $caption.' '.$hashtags) && ! preg_match('/\\b\\d+%\\s*off\\b|discount|save money/i', $caption)) continue;
                        $updates = [];
                        if (in_array('default_caption_template', $columns, true)) $updates['default_caption_template'] = "{title}\n\n{excerpt}\n\nRead full guide: {url}\n\n{hashtags}";
                        if (in_array('default_hashtags', $columns, true)) $updates['default_hashtags'] = '#ITServices #Software #Cloud #Cybersecurity #Remitova';
                        if (Schema::hasColumn('social_autopost_settings', 'updated_at')) $updates['updated_at'] = $now;
                        if ($updates !== []) DB::table('social_autopost_settings')->where('id', $row->id)->update($updates);
                    }
                }, 'id', 'id');
            }
        }

        if (Schema::hasTable('social_autopost_accounts')) {
            $columns = array_values(array_filter(['id', 'caption_template', 'extra_hashtags'], static fn (string $column): bool => Schema::hasColumn('social_autopost_accounts', $column)));
            if (in_array('id', $columns, true)) {
                DB::table('social_autopost_accounts')->select($columns)->orderBy('id')->chunkById(250, function ($rows) use ($legacyPattern, $now): void {
                    foreach ($rows as $row) {
                        $caption = (string) ($row->caption_template ?? '');
                        $hashtags = (string) ($row->extra_hashtags ?? '');
                        if (! preg_match($legacyPattern, $caption.' '.$hashtags) && ! preg_match('/\\d+%\\s*off|discount|save money/i', $caption)) continue;
                        $updates = [];
                        if (Schema::hasColumn('social_autopost_accounts', 'caption_template')) $updates['caption_template'] = "{title}\n\n{excerpt}\n\nRead full guide: {url}\n\n{hashtags}";
                        if (Schema::hasColumn('social_autopost_accounts', 'extra_hashtags')) $updates['extra_hashtags'] = '#ITServices #Software #Cloud #Cybersecurity #Remitova';
                        if (Schema::hasColumn('social_autopost_accounts', 'updated_at')) $updates['updated_at'] = $now;
                        if ($updates !== []) DB::table('social_autopost_accounts')->where('id', $row->id)->update($updates);
                    }
                }, 'id', 'id');
            }
        }

        $retireRows = function (string $table, array $contentColumns, string $activeColumn, ?string $skipColumn = null, array $skipValues = []) use ($legacyPattern, $now): void {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $activeColumn)) {
                return;
            }
            $columns = array_values(array_filter($contentColumns, static fn ($column) => Schema::hasColumn($table, $column)));
            if ($columns === []) {
                return;
            }
            $selected = array_values(array_unique(array_merge(['id', $activeColumn], $columns, $skipColumn && Schema::hasColumn($table, $skipColumn) ? [$skipColumn] : [])));
            // Scan inactive records too: old display copy must not remain in the database
            // after a prior seed run merely unpublished it.
            DB::table($table)->select($selected)->orderBy('id')->chunkById(500, function ($rows) use ($table, $activeColumn, $columns, $skipColumn, $skipValues, $legacyPattern, $now): void {
                foreach ($rows as $row) {
                    if ($skipColumn && in_array((string) ($row->{$skipColumn} ?? ''), $skipValues, true)) {
                        continue;
                    }
                    $text = implode(' ', array_map(static fn ($column) => is_scalar($row->{$column} ?? null) ? (string) $row->{$column} : '', $columns));
                    if (preg_match($legacyPattern, $text)) {
                        $archiveText = 'Archived during the Remitova digital-services transformation; this legacy marketplace content is not current service information.';
                        $update = [$activeColumn => false];
                        $copyUpdates = [
                            'name' => 'Archived legacy record #'.$row->id,
                            'title' => 'Archived legacy record #'.$row->id,
                            'question' => 'Archived legacy knowledge item #'.$row->id,
                            'answer' => $archiveText,
                            'description' => $archiveText,
                            'summary' => $archiveText,
                            'excerpt' => $archiveText,
                            'subtitle' => $archiveText,
                            'content' => '<p>'.$archiveText.'</p>',
                            'requirements' => $archiveText,
                            'responsibilities' => $archiveText,
                            'services_summary' => $archiveText,
                            'role_or_city' => 'Archived legacy record',
                            'quote' => 'This historical marketplace content is not a Remitova customer endorsement.',
                            'vehicle_purchased' => null,
                            'category' => 'archived',
                            'department' => 'archived',
                            'package_type' => 'archived',
                            'applicable_to' => 'retired',
                            'meta_title' => 'Archived legacy content | Remitova',
                            'meta_description' => 'This legacy content has been archived and is not current Remitova service information.',
                            'meta_keywords' => 'Remitova digital services',
                            'features' => json_encode([]),
                            'features_json' => json_encode([]),
                            'sections' => json_encode([]),
                            'code_snippet' => '',
                            'target_url' => '/services',
                            'website' => '/services',
                            'website_url' => '/services',
                            'cta_text' => 'Explore services',
                            'hero_image' => '/images/remitova/remitova-og.jpg',
                            'og_image' => '/images/remitova/remitova-og.jpg',
                            'image_path' => '/images/remitova/service-default.svg',
                            'logo_path' => '/images/remitova/service-default.svg',
                            'featured_image' => '/images/remitova/service-default.svg',
                            'image' => '/images/remitova/service-default.svg',
                            'images' => json_encode([]),
                        ];
                        foreach ($copyUpdates as $column => $value) {
                            if (in_array($column, $columns, true)) {
                                $update[$column] = $value;
                            }
                        }
                        if (Schema::hasColumn($table, 'updated_at')) {
                            $update['updated_at'] = $now;
                        }
                        DB::table($table)->where('id', $row->id)->update($update);
                    }
                }
            }, 'id', 'id');
        };

        // Retire stale referral creative copy and promotional claims as database content, too.
        // This table is a shared template catalogue (not per-agent campaign history), so matching
        // automotive creatives can safely be archived while preserving IDs/download counters.
        if (Schema::hasTable('sales_agent_banner_templates')) {
            $bannerColumns = array_values(array_filter(
                ['id', 'theme', 'name', 'headline', 'subheadline', 'cta_text', 'suggested_caption', 'suggested_caption_sw', 'hashtags', 'image_path'],
                static fn (string $column): bool => Schema::hasColumn('sales_agent_banner_templates', $column)
            ));
            if (in_array('id', $bannerColumns, true)) {
                DB::table('sales_agent_banner_templates')->select($bannerColumns)->orderBy('id')->chunkById(250, function ($banners) use ($legacyPattern, $now, $bannerColumns): void {
                    foreach ($banners as $banner) {
                        $copy = implode(' ', array_map(static fn (string $column): string => is_scalar($banner->{$column} ?? null) ? (string) $banner->{$column} : '', array_diff($bannerColumns, ['id'])));
                        $legacyCopy = preg_match($legacyPattern, $copy) === 1
                            || preg_match('/\\b\\d+%\\s*off\\b|discount|save money/i', $copy) === 1;
                        if (! $legacyCopy) {
                            continue;
                        }
                        $updates = [
                            'theme' => 'digital_services',
                            'name' => 'Archived Digital Services Creative',
                            'headline' => 'Digital Services for Your Team',
                            'subheadline' => 'Share your goals and request a clear project scope.',
                            'cta_text' => 'Explore Remitova services',
                            'suggested_caption' => 'Explore software, hosting, cloud and cybersecurity services with Remitova. Start a project brief to discuss scope and timing.',
                            'suggested_caption_sw' => 'Jadili programu, hosting, cloud na usalama wa mtandao na Remitova. Tuma maelezo ya mradi ili kujadili upeo na muda.',
                            'hashtags' => '#Remitova #DigitalServices #Technology',
                            'image_path' => '/images/remitova/service-default.svg',
                            'is_active' => false,
                            'updated_at' => $now,
                        ];
                        $updates = array_filter($updates, static fn ($value, $column): bool => Schema::hasColumn('sales_agent_banner_templates', $column), ARRAY_FILTER_USE_BOTH);
                        DB::table('sales_agent_banner_templates')->where('id', $banner->id)->update($updates);
                    }
                }, 'id', 'id');
            }
        }

        if (Schema::hasTable('tenant_seo_configs')
            && Schema::hasColumn('tenant_seo_configs', 'default_meta_title')
            && Schema::hasColumn('tenant_seo_configs', 'default_meta_description')) {
            $legacySeo = DB::table('tenant_seo_configs')->where(function ($query): void {
                foreach (['%automotive%', '%cars for sale%', '%vehicle import%', '%dealership%', '%showroom%', '%NTSA%', '%auction%', '%Kenya Auto Deals%', '%voitures%'] as $legacyCopy) {
                    $query->orWhere('default_meta_title', 'like', $legacyCopy)
                        ->orWhere('default_meta_description', 'like', $legacyCopy);
                }
            });
            $seoUpdates = [
                'default_meta_title' => 'Digital Services, Software & IT | Remitova',
                'default_meta_description' => 'Explore software, cloud, hosting, cybersecurity and managed IT services with Remitova.',
            ];
            if (Schema::hasColumn('tenant_seo_configs', 'updated_at')) {
                $seoUpdates['updated_at'] = $now;
            }
            $legacySeo->update($seoUpdates);
        }

        $retireRows('blog_posts', ['title', 'excerpt', 'content', 'category', 'meta_title', 'meta_description'], 'is_published');
        if (Schema::hasTable('blog_posts') && Schema::hasColumn('blog_posts', 'id') && Schema::hasColumn('blog_posts', 'is_published')) {
            $blogCopyColumns = array_values(array_filter(
                ['title', 'excerpt', 'content', 'category', 'meta_title', 'meta_description'],
                static fn (string $column): bool => Schema::hasColumn('blog_posts', $column)
            ));
            if ($blogCopyColumns !== []) {
                $blogUpdates = ['is_published' => false];
                foreach ([
                    'excerpt' => 'This legacy article has been retired during the Remitova digital-services transformation.',
                    'content' => '<p>This legacy marketplace article has been archived and is no longer published by Remitova.</p>',
                    'category' => 'Archived',
                    'meta_title' => 'Archived legacy article | Remitova',
                    'meta_description' => 'This legacy marketplace article is archived and is not current Remitova service guidance.',
                    'featured_image' => '/images/remitova/service-default.svg',
                    'og_image' => '/images/remitova-og.jpg',
                    'tags' => json_encode(['archived']),
                    'is_featured' => false,
                    'published_at' => null,
                ] as $column => $value) {
                    if (Schema::hasColumn('blog_posts', $column)) $blogUpdates[$column] = $value;
                }
                if (Schema::hasColumn('blog_posts', 'updated_at')) $blogUpdates['updated_at'] = $now;
                $blogSelect = array_values(array_unique(array_merge(['id'], $blogCopyColumns)));
                DB::table('blog_posts')->select($blogSelect)->orderBy('id')->chunkById(250, function ($posts) use ($blogCopyColumns, $legacyPattern, $blogUpdates): void {
                    foreach ($posts as $post) {
                        $copy = implode(' ', array_map(static fn (string $column): string => is_scalar($post->{$column} ?? null) ? (string) $post->{$column} : '', $blogCopyColumns));
                        if (preg_match($legacyPattern, $copy)) {
                            $updates = $blogUpdates;
                            if (Schema::hasColumn('blog_posts', 'title')) $updates['title'] = 'Archived legacy article #'.$post->id;
                            DB::table('blog_posts')->where('id', $post->id)->update($updates);
                        }
                    }
                }, 'id', 'id');
            }
        }
        $retireRows('cms_pages', ['title', 'subtitle', 'content', 'sections', 'meta_title', 'meta_description', 'meta_keywords', 'hero_image', 'og_image'], 'is_published', 'page_key', ['home', 'home-kenya', 'home-global', 'home-uk', 'home-australia', 'home-uae', 'home-south-africa', 'how-it-works', 'why-choose-us']);
        $retireRows('faqs', ['question', 'answer', 'category'], 'is_published');
        $retireRows('testimonials', ['role_or_city', 'vehicle_purchased', 'quote', 'image_path'], 'is_published');
        if (Schema::hasTable('testimonials') && Schema::hasColumn('testimonials', 'vehicle_purchased') && Schema::hasColumn('testimonials', 'is_published')) {
            $updates = ['is_published' => false];
            if (Schema::hasColumn('testimonials', 'updated_at')) $updates['updated_at'] = $now;
            DB::table('testimonials')->where('is_published', true)->whereNotNull('vehicle_purchased')->where('vehicle_purchased', '<>', '')->update($updates);
        }
        if (Schema::hasTable('reviews') && Schema::hasColumn('reviews', 'comment') && Schema::hasColumn('reviews', 'is_approved')) {
            $legacyReviewPhrases = ['%automotive%', '%vehicle%', '%vehicles%', '%car %', '%cars%', '%dealership%', '%showroom%', '%auction%', '%test drive%', '%spare part%', '%NTSA%', '%import duty%'];
            $legacyReviews = DB::table('reviews')->where(function ($query) use ($legacyReviewPhrases): void {
                foreach ($legacyReviewPhrases as $phrase) {
                    $query->orWhere('comment', 'like', $phrase);
                }
                if (Schema::hasColumn('reviews', 'dealer_id') && Schema::hasTable('users')) {
                    $dealerIds = DB::table('users')->where('role', 'dealer')->pluck('id');
                    if ($dealerIds->isNotEmpty()) {
                        $query->orWhereIn('dealer_id', $dealerIds);
                    }
                }
            });
            $reviewUpdates = [
                'is_approved' => false,
                'comment' => 'This legacy marketplace review has been archived and is not a Remitova service review.',
            ];
            if (Schema::hasColumn('reviews', 'updated_at')) {
                $reviewUpdates['updated_at'] = $now;
            }
            $legacyReviews->update($reviewUpdates);
        }
        $retireRows('job_postings', ['title', 'department', 'description', 'requirements', 'responsibilities'], 'is_active');
        $retireRows('careers', ['title', 'department', 'summary', 'description', 'requirements'], 'is_published');
        $retireRows('service_categories', ['name', 'slug', 'description'], 'is_active');
        $retireRows('services', ['name', 'slug', 'summary', 'description', 'seo_title', 'seo_description', 'features', 'image_path', 'images'], 'is_published');
        $retireRows('service_packages', ['name', 'slug', 'package_type', 'description', 'features', 'image_path'], 'is_active');
        $retireRows('advertisements', ['name', 'slug', 'headline', 'cta_text', 'target_url', 'code_snippet', 'image_path'], 'is_active');
        $retireRows('professional_partners', ['name', 'slug', 'category', 'services_summary', 'website', 'logo_path'], 'is_active');
        $retireRows('subscription_packages', ['name', 'slug', 'description', 'features_json'], 'is_active');
        $retireRows('coupons', ['code', 'description', 'applicable_to'], 'is_active');
        // This separate KES-only directory subscription system is replaced by Remitova USD-base packages.
        if (Schema::hasTable('professional_packages') && Schema::hasColumn('professional_packages', 'is_active')) {
            DB::table('professional_packages')->where('is_active', true)->update(['is_active' => false, 'updated_at' => $now]);
        }
        // Retire legacy public marketplace inventory and provider profiles without deleting user records or media.
        if (Schema::hasTable('mechanics') && Schema::hasColumn('mechanics', 'verification_status')) {
            $updates = ['verification_status' => 'suspended'];
            if (Schema::hasColumn('mechanics', 'updated_at')) $updates['updated_at'] = $now;
            DB::table('mechanics')->whereIn('verification_status', ['pending', 'verified'])->update($updates);
        }
        if (Schema::hasTable('mechanic_reviews') && Schema::hasColumn('mechanic_reviews', 'is_approved')) {
            $updates = ['is_approved' => false];
            if (Schema::hasColumn('mechanic_reviews', 'updated_at')) $updates['updated_at'] = $now;
            DB::table('mechanic_reviews')->where('is_approved', true)->update($updates);
        }
        if (Schema::hasTable('listings') && Schema::hasColumn('listings', 'status')) {
            DB::table('listings')->where('status', 'published')->update(['status' => 'archived', 'updated_at' => $now]);
        }
        foreach (['auction_sources', 'rental_listings', 'marketplace_auctions', 'parts_categories', 'parts_suppliers', 'inspection_providers', 'financing_partners', 'international_dealers'] as $legacyTable) {
            if (Schema::hasTable($legacyTable) && Schema::hasColumn($legacyTable, 'is_active')) {
                $updates = ['is_active' => false];
                if (Schema::hasColumn($legacyTable, 'updated_at')) $updates['updated_at'] = $now;
                DB::table($legacyTable)->where('is_active', true)->update($updates);
            }
        }
        if (Schema::hasTable('professional_profiles')) {
            $profileColumns = array_values(array_filter(
                ['full_name', 'headline', 'company_or_garage', 'organization_name', 'slug', 'summary', 'experience_json', 'skills_json', 'services_json', 'admin_notes'],
                static fn (string $column): bool => Schema::hasColumn('professional_profiles', $column)
            ));
            $publicFlags = array_values(array_filter(['is_public', 'is_published'], static fn (string $column): bool => Schema::hasColumn('professional_profiles', $column)));
            $activeFlags = array_values(array_filter(['is_active'], static fn (string $column): bool => Schema::hasColumn('professional_profiles', $column)));
            if ($profileColumns !== [] && ($publicFlags !== [] || $activeFlags !== [])) {
                $selected = array_merge(['id'], $profileColumns, $publicFlags, $activeFlags);
                if (Schema::hasColumn('professional_profiles', 'updated_at')) $selected[] = 'updated_at';
                DB::table('professional_profiles')->select(array_unique($selected))->orderBy('id')->chunkById(250, function ($profiles) use ($profileColumns, $publicFlags, $activeFlags, $legacyPattern, $now): void {
                    foreach ($profiles as $profile) {
                        $copy = implode(' ', array_map(static fn (string $column): string => is_scalar($profile->{$column} ?? null) ? (string) $profile->{$column} : '', $profileColumns));
                        if (! preg_match($legacyPattern, $copy)) continue;
                        $updates = [];
                        foreach ($publicFlags as $flag) $updates[$flag] = false;
                        foreach ($activeFlags as $flag) $updates[$flag] = false;
                        if (Schema::hasColumn('professional_profiles', 'updated_at')) $updates['updated_at'] = $now;
                        if ($updates !== []) DB::table('professional_profiles')->where('id', $profile->id)->update($updates);
                    }
                }, 'id', 'id');
            }
        }

        if (Schema::hasTable('faqs')) {
            foreach ([
                ['What services does Remitova provide?', 'Remitova offers digital services such as software and website development, hosting, cloud infrastructure, cybersecurity, design, SEO, automation and managed IT support. Availability depends on the published catalogue and project scope.'],
                ['How do I request a service?', 'Browse the service catalogue or submit a project brief. The Remitova team reviews your requirements and confirms scope, timing and pricing before an order is accepted.'],
                ['Are catalogue prices final?', 'Catalogue prices are indicative starting points. Final pricing, deliverables, timeline and any applicable tax are confirmed in a written proposal or order.'],
                ['Which currency will I see?', 'Prices are shown in the currency configured for your regional site or detected location where supported. A written proposal or invoice confirms the currency used for payment.'],
                ['How can I get help with an active service?', 'Sign in to your Remitova workspace and open a support request. Include your order or invoice reference so the team can review the right account details.'],
            ] as $index => [$question, $answer]) {
                if (! DB::table('faqs')->where('question', $question)->exists()) {
                    DB::table('faqs')->insert([
                        'category' => 'services', 'question' => $question, 'answer' => $answer,
                        'sort_order' => $index + 1, 'is_featured' => $index < 3, 'is_published' => true,
                        'helpful_count' => 0, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    private function ensureLegalPages(): void
    {
        if (! Schema::hasTable('cms_pages')) {
            return;
        }

        $now = now();
        $legacyLegalPattern = '/\\b(automotive|vehicles?|cars?|dealerships?|dealers?|showrooms?|motors?|NTSA|KRA import|drive your dreams|auctions?|test drives?|vehicle inspections?)\\b/i';
        $pages = [
            [
                'privacy-policy', 'Privacy Policy', '/privacy-policy',
                'How Remitova handles account, project and service information.',
                '<p>Remitova processes information needed to operate accounts, respond to enquiries, scope and deliver requested services, support billing, maintain security and meet applicable obligations. This may include contact details, project briefs and attachments, service usage, support messages and transaction records.</p><h2>Access and sharing</h2><p>Access is limited to people who need the information for their work. Information may be processed by service providers configured to support hosting, communications, payments or platform operations. Do not submit passwords, private keys or other secrets in project briefs or support messages.</p><h2>Your choices</h2><p>Contact Remitova through the published contact channel to ask about access, correction or deletion. Requests are reviewed subject to applicable law, identity checks and record-retention requirements. Confirm this policy with qualified local counsel before relying on it as a complete jurisdiction-specific notice.</p>',
                'Privacy Policy | Remitova', 'How Remitova handles account, project and service information.',
            ],
            [
                'terms-of-service', 'Terms of Service', '/terms-of-service',
                'Terms for Remitova digital services, platform access and project requests.',
                '<p>These terms describe use of the Remitova website and workspace. Submitting a project brief, service request or domain enquiry is a request for review; it is not, by itself, acceptance of work or a promise that a service or domain is available.</p><h2>Scope, pricing and payment</h2><p>Deliverables, timeline, fees, billing currency, taxes, payment milestones and support arrangements are confirmed in a written proposal, order or invoice before work is accepted. Catalogue prices are indicative where stated. A proposal or invoice identifies the applicable payment currency and terms.</p><h2>Third-party services and account security</h2><p>Third-party providers, registries and integrations have their own availability and terms. Keep account credentials and API secrets confidential, provide only authorized materials and contact support if you suspect unauthorized access. Applicable consumer, privacy and other mandatory laws continue to apply.</p>',
                'Terms of Service | Remitova', 'Terms for Remitova digital services, platform access and project requests.',
            ],
            [
                'cookie-policy', 'Cookie Policy', '/cookie-policy',
                'How Remitova uses essential cookies and saved preferences.',
                '<p>Remitova uses essential cookies for secure sessions, request protection and core website functions. Where available, a saved currency or display preference may be stored to keep the experience consistent. Optional analytics or similar technologies are used only when configured and subject to applicable consent requirements.</p><p>You can manage or delete cookies through your browser settings. Blocking essential cookies may affect sign-in and other site features.</p>',
                'Cookie Policy | Remitova', 'How Remitova uses essential cookies and saved preferences.',
            ],
            [
                'security', 'Security & Responsible Disclosure', '/security',
                'Security guidance for Remitova accounts, projects and integrations.',
                '<p>Use strong unique passwords, enable available account protections and keep API keys, passwords and one-time codes private. Share project files only when you are authorized to do so and avoid placing production secrets in briefs or support messages.</p><p>If you believe you have found a security issue, contact Remitova support with a concise description and safe reproduction steps. Do not access, modify, disrupt or disclose data that is not yours. We will review reports and coordinate any response through an appropriate channel.</p>',
                'Security | Remitova', 'Security guidance and responsible disclosure for Remitova services.',
            ],
            [
                'how-it-works', 'How Remitova Works', '/how-it-works',
                'A clear path from technology need to scoped service delivery.',
                '<p>Start with a service from our catalog or share a project brief. We review your goals, current systems, constraints and preferred timeline before recommending a practical approach.</p><h2>1. Describe the outcome</h2><p>Tell us who the work is for, what needs to improve, which systems are involved and how you will measure success. Never include passwords, private keys or payment-card details in a brief.</p><h2>2. Review scope and pricing</h2><p>We clarify deliverables, assumptions, dependencies, milestones and support arrangements in writing. Catalog pricing is indicative; the proposal or invoice confirms the final amount and payable currency. Display currency may be converted from the USD base price.</p><h2>3. Approve and deliver</h2><p>Work begins after the scope and commercial terms are accepted. Follow progress in your client workspace, review milestones and provide feedback through the project or support thread.</p><h2>4. Handover and ongoing support</h2><p>At completion, we confirm the agreed deliverables and provide the documented handover and support options included in your engagement.</p>',
                'How Remitova Works | Digital Services', 'Learn how Remitova scopes, prices and delivers software, hosting, cloud, security and managed IT services.',
            ],
            [
                'why-choose-us', 'Why Choose Remitova', '/why-choose-us',
                'Practical digital services grounded in clear scope and accountable delivery.',
                '<p>Technology work is easier to manage when the outcome, responsibilities and acceptance checks are clear. Remitova brings software, infrastructure, security and support expertise together around your operational goals.</p><h2>Work shaped around your needs</h2><p>Choose a published service or describe a custom requirement. We review your context before proposing deliverables, timeline and dependencies rather than promising a one-size-fits-all result.</p><h2>Security and continuity considered early</h2><p>Access, data handling, recovery and ongoing ownership are discussed as part of suitable projects. Sensitive credentials are handled through agreed secure processes, not copied into ordinary messages.</p><h2>Transparent commercial terms</h2><p>Published prices are indicative and use USD as the catalog base. Where supported, your regional site or detected location displays a local-currency estimate; your accepted proposal or invoice states the amount and currency payable.</p><h2>One workspace for service activity</h2><p>Use your client portal to review orders, project updates, invoices and support requests associated with your account.</p>',
                'Why Choose Remitova | IT Services', 'Explore Remitova software, cloud, hosting, cybersecurity and support with clear scope, regional pricing and accountable delivery.',
            ],
            [
                'disclaimer', 'Service & Pricing Disclaimer', '/disclaimer',
                'Understand indicative catalog prices, project proposals and availability.',
                '<p>Published service and package information is provided to help you assess a possible fit. Unless a written proposal or order says otherwise, catalog prices are indicative starting points and do not constitute an accepted quote or guarantee of availability.</p><p>Final scope, deliverables, timeline, payment currency, applicable taxes, third-party charges and support terms are confirmed in writing before work begins. Currency conversion is for display; the accepted proposal or invoice states the amount and currency payable.</p>',
                'Service & Pricing Disclaimer | Remitova', 'How Remitova presents indicative service prices, project scope and availability.',
            ],
            [
                'refund-policy', 'Cancellations & Refunds', '/refund-policy',
                'How to request a cancellation or refund for a Remitova service.',
                '<p>Cancellation, rescheduling and refund terms depend on the service, work already completed, third-party costs and the written proposal, order or invoice accepted for that engagement. Review those terms before authorizing work.</p><p>To request a cancellation or raise a payment issue, contact Remitova support with your order and invoice references. We will review the request against the agreed terms and applicable consumer-protection law. Nothing on this page limits rights that cannot legally be excluded.</p>',
                'Cancellations & Refunds | Remitova', 'How to request a cancellation or refund for Remitova services.',
            ],
        ];

        foreach ($pages as [$key, $title, $path, $subtitle, $content, $metaTitle, $metaDescription]) {
            $existing = DB::table('cms_pages')->where('page_key', $key)->first();
            $existingText = $existing ? implode(' ', array_filter([
                (string) ($existing->title ?? ''), (string) ($existing->subtitle ?? ''),
                (string) ($existing->content ?? ''), (string) ($existing->sections ?? ''),
                (string) ($existing->meta_title ?? ''), (string) ($existing->meta_description ?? ''),
            ])) : '';
            $canonicalMarketingKeys = ['how-it-works', 'why-choose-us'];
            $wasArchivedLegacyMarketingPage = $existing
                && in_array($key, $canonicalMarketingKeys, true)
                && str_starts_with((string) ($existing->title ?? ''), 'Archived legacy record #');
            if ($existing && preg_match($legacyLegalPattern, $existingText) !== 1 && ! $wasArchivedLegacyMarketingPage) {
                continue; // Preserve legal content that an administrator has already reviewed and customized.
            }
            $createdAt = $existing->created_at ?? $now;
            DB::table('cms_pages')->updateOrInsert(
                ['page_key' => $key],
                [
                    'title' => $title, 'slug' => $key, 'route_path' => $path, 'subtitle' => $subtitle,
                    'hero_image' => '/images/remitova-og.jpg', 'content' => $content, 'sections' => json_encode([]), 'template' => 'default', 'meta_title' => $metaTitle,
                    'meta_description' => $metaDescription, 'robots' => 'index, follow', 'is_published' => true,
                    'is_system' => true, 'show_in_header' => false, 'show_in_footer' => false,
                    'sort_order' => 90, 'deleted_at' => null, 'updated_at' => $now,
                    'created_at' => $createdAt,
                ]
            );
            \App\Models\CmsPage::forgetKey($key);
        }
    }

    private function seedCatalog(): void
    {
        $taxonomy=[
            'Website development'=>['corporate websites','e-commerce storefronts','booking platforms','marketplaces','SaaS applications','WordPress builds','Laravel applications','landing pages','website migrations'],
            'Mobile apps'=>['iOS applications','Android applications','Flutter apps','React Native apps','MVP development','app store optimization','mobile app redesigns'],
            'Software development'=>['CRM implementation','ERP systems','inventory management','school platforms','healthcare systems','fleet management','payroll automation'],
            'Hosting'=>['shared hosting','reseller hosting','managed VPS','dedicated servers','Laravel hosting','WordPress hosting','cloud migration','server hardening'],
            'Domains'=>['domain registration','domain transfers','DNS management','domain privacy','domain recovery','portfolio management'],
            'SEO'=>['technical SEO audits','local SEO campaigns','international SEO','keyword research','link building','content optimization','schema implementation'],
            'Digital marketing'=>['Google Ads management','Meta campaign management','email automation','conversion optimization','paid search strategy'],
            'Social media'=>['social media management','community management','content calendars','influencer outreach','brand listening'],
            'Design'=>['brand identity','product UI/UX','design systems','motion graphics','presentation design','packaging design'],
            'Security'=>['penetration testing','vulnerability assessments','malware cleanup','security monitoring','incident response','compliance readiness'],
            'AI services'=>['AI chatbot development','RAG assistants','AI workflow agents','machine learning pipelines','model fine-tuning','AI strategy'],
            'Cloud & DevOps'=>['AWS architecture','Azure migrations','Google Cloud operations','Kubernetes platforms','CI/CD automation','cloud cost optimization'],
            'Email & collaboration'=>['Google Workspace setup','Microsoft 365 migration','email security','transactional email','collaboration workflows'],
            'Networking'=>['managed VPN','SD-WAN deployment','network design','VoIP and PBX','Wi-Fi deployment','network monitoring'],
            'Hardware & software'=>['business device procurement','server deployment','POS installation','printer support','licensed software deployment'],
            'Support & maintenance'=>['managed IT support','application maintenance','patch management','remote helpdesk','SLA support','on-site support'],
            'Uptime monitoring'=>['website uptime monitoring','global latency monitoring','SSL expiry monitoring','DNS monitoring','performance alerting'],
            'Consulting & training'=>['IT strategy consulting','digital transformation','staff security training','cloud certification preparation'],
            'Compliance'=>['GDPR readiness','HIPAA readiness','ISO 27001 preparation','PCI-DSS readiness','Kenya Data Protection Act advisory','SOC 2 preparation'],
            'Data & analytics'=>['data warehouse design','BI dashboards','analytics implementation','data pipeline engineering'],
            // Digital Services Catalog groups required by docs/REMITOVA_PLATFORM_EXPANSION.md (Part 1)
            'Digital products'=>['website templates','UI kit downloads','e-book guides','stock icon packs','starter kit bundles','automation blueprints'],
            'Reseller programs'=>['reseller hosting program','white-label agency program','ISP reseller software','domain reseller credits','marketplace seller enrollment','affiliate partner program'],
        ];
        $now=now();$categoryIds=[];
        $legacyCategoryNames = ['automotive','automotive services','cars','car listings','vehicles','vehicle services','dealers','dealerships','showrooms','auctions','rentals','mechanics','spare parts','vehicle inspections'];
        $legacyCategoryIds = DB::table('service_categories')
            ->whereIn(DB::raw('LOWER(name)'), $legacyCategoryNames)
            ->pluck('id')->all();
        if ($legacyCategoryIds) {
            DB::table('service_categories')->whereIn('id', $legacyCategoryIds)->update(['is_active' => false, 'updated_at' => $now]);
            DB::table('services')->whereIn('category_id', $legacyCategoryIds)->update(['is_published' => false, 'updated_at' => $now]);
            if (Schema::hasTable('service_packages') && Schema::hasColumn('service_packages', 'category_id')) {
                DB::table('service_packages')->whereIn('category_id', $legacyCategoryIds)->update(['is_active' => false, 'updated_at' => $now]);
            }
        }
        foreach ($taxonomy as $name => $offerings) {
            $slug = Str::slug($name);
            DB::table('service_categories')->updateOrInsert(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'icon' => 'layers',
                    'description' => 'Expert '.$name.' solutions delivered with clarity and measurable outcomes.',
                    'is_active' => true,
                    'sort_order' => count($categoryIds),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
            $categoryIds[$name] = DB::table('service_categories')->where('slug', $slug)->value('id');
        }
        $categoryImages = [
            'Website development' => '/images/remitova/website-development.jpg',
            'Hosting' => '/images/remitova/cloud-hosting.jpg',
            'Cloud & DevOps' => '/images/remitova/cloud-hosting.jpg',
            'Security' => '/images/remitova/cybersecurity.jpg',
        ];
        $basePrices = [
            'Website development'=>350, 'Mobile apps'=>900, 'Software development'=>700,
            'Hosting'=>15, 'Domains'=>12, 'SEO'=>199, 'Digital marketing'=>150,
            'Social media'=>120, 'Design'=>180, 'Security'=>399, 'AI services'=>450,
            'Cloud & DevOps'=>250, 'Email & collaboration'=>60, 'Networking'=>180,
            'Hardware & software'=>100, 'Support & maintenance'=>75, 'Uptime monitoring'=>10,
            'Consulting & training'=>120, 'Compliance'=>350, 'Data & analytics'=>450,
        ];
        $rows=[];$counter=0;
        foreach($taxonomy as $category=>$offerings){
            foreach($offerings as $offering){
                $counter++;$name=ucfirst($offering);$slug=Str::slug($name);
                $imagePath = $categoryImages[$category] ?? '/images/remitova/service-default.svg';
                $usdPrice=round(($basePrices[$category] ?? 99) * (1 + (($counter % 5) * 0.18)), 2);
                $rows[]=[
                    'category_id'=>$categoryIds[$category],'name'=>$name,'slug'=>$slug,
                    'service_type'=>in_array($category,['Hosting','Uptime monitoring'],true)?'recurring':'one_time',
                    'summary'=>'Expert '.$category.' delivery tailored to your requirements, with clear scope and practical next steps.',
                    'description'=>'Remitova specialists provide '.$name.' for businesses and teams. Every engagement begins with discovery and an agreed scope, delivery milestones and handover.',
                    'starting_price'=>$usdPrice,'currency'=>'USD','regional_prices'=>json_encode([]),
                    'features'=>json_encode(['Expert-led delivery','Clear milestones','Secure handover']),
                    'region_codes'=>json_encode(['KE','GB','US','AU','AE','ZA','global']),
                    'custom_fields'=>json_encode(['project_url'=>'optional','requirements'=>'required']),
                    'seo_title'=>$name.' | Remitova','seo_description'=>'Explore '.$name.' with Remitova. Get expert advice, clear scope and transparent pricing.',
                    'image_path'=>$imagePath,'images'=>json_encode([$imagePath]),
                    'is_featured'=>($counter%20)===1,'sort_order'=>$counter,'is_published'=>true,'created_at'=>$now,'updated_at'=>$now,
                ];
                if(count($rows)>=250){$this->insertMissingServices($rows);$rows=[];}
            }
        }
        if($rows)$this->insertMissingServices($rows);
    }

    private function insertMissingServices(array $rows): void
    {
        $existingSlugs = DB::table('services')->whereIn('slug', array_column($rows, 'slug'))->pluck('slug')->all();
        $known = array_fill_keys($existingSlugs, true);
        foreach ($rows as $row) {
            if (isset($known[$row['slug']])) {
                $updates = $row;
                unset($updates['created_at']);
                DB::table('services')->where('slug', $row['slug'])->update($updates);
                continue;
            }
            DB::table('services')->insert($row);
        }
    }

    private function seedPackagesAndProviders(): void
    {
        $now=now();
        $kesPerUsd = (float) (DB::table('countries')->where('code', 'KE')->value('exchange_rate_to_usd') ?: 129.0);
        if (Schema::hasTable('currencies')) {
            foreach ([
                ['KES','Kenyan Shilling','KSh',1.0,false,0],
                ['USD','US Dollar','$',$kesPerUsd,true,2],
                ['GBP','Pound Sterling','£',163.291139,false,2],
                ['AUD','Australian Dollar','A$',84.313725,false,2],
                ['AED','UAE Dirham','د.إ',35.149864,false,2],
                ['ZAR','South African Rand','R',7.087912,false,2],
            ] as [$code,$name,$symbol,$rate,$isBase,$decimals]) {
                $existingCurrency = DB::table('currencies')->where('code', $code)->first();
                $currencyPayload = [
                    'name' => $name, 'symbol' => $symbol, 'rate_to_kes' => $rate,
                    'is_base' => $isBase, 'is_active' => true, 'show_to_buyers' => true,
                    'decimal_places' => $decimals, 'updated_at' => $now,
                ];
                if (! $existingCurrency) {
                    DB::table('currencies')->insert($currencyPayload + [
                        'code' => $code, 'rate_source' => 'seed_default', 'created_at' => $now,
                    ]);
                } elseif ((string) $existingCurrency->rate_source === 'seed_default') {
                    // Refresh our own defaults, but preserve an administrator/API-managed rate.
                    DB::table('currencies')->where('id', $existingCurrency->id)->update($currencyPayload);
                }
            }
            $countryCurrencies = DB::table('countries')->select('currency_code', 'currency_name', 'currency_symbol', 'exchange_rate_to_usd')
                ->get()->unique('currency_code');
            foreach ($countryCurrencies as $countryCurrency) {
                $code = strtoupper((string) $countryCurrency->currency_code);
                $unitsPerUsd = (float) $countryCurrency->exchange_rate_to_usd;
                if (! preg_match('/^[A-Z]{3}$/', $code) || $unitsPerUsd <= 0) {
                    continue;
                }
                $existingCurrency = DB::table('currencies')->where('code', $code)->first();
                if ($existingCurrency) {
                    // Explicit global defaults above win; keep manually/API-managed rates intact.
                    if ((string) $existingCurrency->rate_source === 'seed_default'
                        && ! in_array($code, ['KES', 'USD', 'GBP', 'AUD', 'AED', 'ZAR'], true)) {
                        DB::table('currencies')->where('id', $existingCurrency->id)->update([
                            'name' => (string) $countryCurrency->currency_name,
                            'symbol' => (string) ($countryCurrency->currency_symbol ?: $code),
                            'rate_to_kes' => $kesPerUsd / $unitsPerUsd,
                            'updated_at' => $now,
                        ]);
                    }
                    continue;
                }
                DB::table('currencies')->insert([
                    'code' => $code, 'name' => (string) $countryCurrency->currency_name,
                    'symbol' => (string) ($countryCurrency->currency_symbol ?: $code),
                    'rate_to_kes' => $kesPerUsd / $unitsPerUsd, 'rate_source' => 'seed_default',
                    'is_base' => $code === 'USD', 'is_active' => true, 'show_to_buyers' => true,
                    'decimal_places' => in_array($code, ['KES', 'UGX', 'TZS', 'RWF', 'BIF', 'JPY', 'KRW', 'IDR', 'VND'], true) ? 0 : 2,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        Currency::clearCache();
        // Catalog amounts are USD base prices. tenant_money() converts them for the active
        // regional site or geo-detected visitor when a supported exchange rate is available.
        $packageDefinitions = [
            ['Launch Website', 'launch', 'website', 499, 'one_time', ['Up to 5 pages', 'Responsive design', 'SEO foundations', 'SSL setup']],
            ['Business Website', 'scale', 'website', 1499, 'one_time', ['Up to 15 pages', 'CMS and integrations', 'Analytics setup', '90 days support']],
            ['E-commerce Starter', 'ecommerce-starter', 'ecommerce', 1999, 'one_time', ['Product catalogue setup', 'Secure checkout integration', 'Order notifications', 'Admin handover']],
            ['Web Application MVP', 'web-app-mvp', 'software', 4500, 'one_time', ['Discovery and technical plan', 'Core user workflows', 'Responsive interface', 'Testing and deployment']],
            ['Mobile App MVP', 'mobile-app-mvp', 'mobile-app', 6500, 'one_time', ['Cross-platform app foundation', 'Core screens and navigation', 'API integration allowance', 'Release preparation']],
            ['Managed VPS', 'managed-vps', 'hosting', 39, 'monthly', ['4 vCPU', '8 GB RAM', 'Daily backups', 'Managed security updates']],
            ['Business Hosting', 'business-hosting', 'hosting', 19, 'monthly', ['Business website hosting', 'SSL certificate', 'Daily backups', 'Email support']],
            ['Cloud Operations', 'cloud-operations', 'cloud', 399, 'monthly', ['Cloud health monitoring', 'Patch coordination', 'Monthly cost review', 'Business-hours support']],
            ['Growth SEO', 'growth-seo', 'seo', 299, 'monthly', ['Technical audit', 'Keyword tracking', 'On-page optimization', 'Monthly reporting']],
            ['Managed IT Support', 'managed-it-support', 'support', 499, 'monthly', ['Remote helpdesk allowance', 'Endpoint and access review', 'Monthly service summary', 'Priority escalation']],
            ['Security Essentials', 'security-essentials', 'cybersecurity', 599, 'one_time', ['External vulnerability scan', 'Risk summary and priorities', 'Remediation recommendations', 'Readout session']],
            ['Uptime Monitoring', 'uptime-monitoring', 'monitoring', 15, 'monthly', ['HTTP uptime checks', 'SSL expiry alerts', 'Email incident notifications', 'Monthly availability summary']],
        ];
        $packageCategorySlugs = [
            'website' => 'website-development', 'ecommerce' => 'website-development',
            'software' => 'software-development', 'mobile-app' => 'mobile-apps',
            'hosting' => 'hosting', 'cloud' => 'cloud-devops', 'seo' => 'seo',
            'support' => 'support-maintenance', 'cybersecurity' => 'security',
            'monitoring' => 'uptime-monitoring',
        ];
        $supportsPackageCategory = Schema::hasColumn('service_packages', 'category_id');
        foreach ($packageDefinitions as $packageIndex => [$name, $slug, $type, $price, $cycle, $features]) {
            $package = DB::table('service_packages')->where('slug', $slug)->first();
            $categoryId = $supportsPackageCategory
                ? DB::table('service_categories')->where('slug', $packageCategorySlugs[$type] ?? 'software-development')->value('id')
                : null;
            $payload = [
                'name' => $name, 'slug' => $slug,
                'package_type' => $type,
                'description' => 'An illustrative Remitova '.$type.' package. Confirm scope, availability and final pricing with the team.',
                'price' => $price, 'currency' => 'USD', 'billing_cycle' => $cycle,
                'features' => json_encode($features), 'limits' => json_encode([]), 'regional_prices' => json_encode([]),
                'image_path' => match ($type) {
                    'website', 'ecommerce' => '/images/remitova/website-development.jpg',
                    'hosting', 'cloud' => '/images/remitova/cloud-hosting.jpg',
                    'cybersecurity' => '/images/remitova/cybersecurity.jpg',
                    default => '/images/remitova/service-default.svg',
                }, 'is_featured' => true,
                'sort_order' => $packageIndex + 1,
                'is_active' => true, 'updated_at' => $now,
            ];
            if ($supportsPackageCategory) {
                $payload['category_id'] = $categoryId;
            }
            if (!$package) {
                $payload['created_at'] = $now;
                DB::table('service_packages')->insert($payload);
            } else {
                // Keep canonical service copy and USD base pricing in sync on every seed run.
                DB::table('service_packages')->where('id', $package->id)->update($payload);
            }
        }
        foreach(['mpesa'=>'M-Pesa Daraja','airtel_money'=>'Airtel Money','stripe'=>'Stripe','paypal'=>'PayPal','flutterwave'=>'Flutterwave','pesapal'=>'Pesapal','gocardless'=>'GoCardless','bank_transfer'=>'Bank transfer'] as $driver=>$label)DB::table('remitova_gateway_settings')->updateOrInsert(['tenant_id'=>null,'driver'=>$driver],['label'=>$label,'credentials'=>null,'settings'=>json_encode(['setup_required'=>true]),'currencies'=>json_encode(['KES','USD','GBP','EUR','AUD','AED','ZAR']),'sandbox'=>true,'is_enabled'=>false,'created_at'=>$now,'updated_at'=>$now]);
        foreach(['moneyrobot','smm_best','openai','anthropic','google_gemini','github','africas_talking','twilio'] as $provider)DB::table('remitova_integrations')->updateOrInsert(['tenant_id'=>null,'provider'=>$provider],['secrets'=>null,'settings'=>json_encode(['setup_required'=>true]),'is_enabled'=>false,'created_at'=>$now,'updated_at'=>$now]);
    }

    private function seedNavigation(): void
    {
        if(!Schema::hasTable('navigation_menu_items'))return;
        $now=now();
        // Migrate organization-only menu visibility away from its historical dealer storage key.
        DB::table('navigation_menu_items')->where('visibility','dealer')->update(['visibility'=>'organization','updated_at'=>$now]);
        $rows=[];
        $items=[
            ['header','Digital services','Services','🧩','/services',null,null,'emerald',10,'all'],['header','Digital services','Packages','▣','/packages',null,null,'emerald',15,'all'],['header','Digital services','ISP billing','📡','/isp/',null,'NEW','sky',17,'all'],['header','Infrastructure','Hosting','☁️','/hosting',null,null,'emerald',20,'all'],['header','Infrastructure','Domains','🌐','/domains',null,null,'emerald',30,'all'],['header','Growth','SEO','📈','/seo',null,null,'emerald',40,'all'],['header','Growth','Social','📣','/smm',null,null,'emerald',50,'all'],['header','Platform','AI','✨','/ai',null,'NEW','emerald',60,'all'],
            ['drawer','Workspace','Overview','🏠','/',null,null,'emerald',1,'all'],['drawer','Workspace','Service catalog','🧩','/services',null,null,'emerald',2,'all'],['drawer','Workspace','Packages','▣','/packages',null,null,'emerald',3,'all'],['drawer','Workspace','Project brief','📝','/projects',null,null,'emerald',3,'all'],['drawer','Manage','Hosting','☁️','/hosting',null,null,'emerald',10,'all'],['drawer','Manage','Domains','🌐','/domains',null,null,'emerald',11,'all'],['drawer','Manage','Orders','📦','/orders',null,null,'emerald',12,'auth'],['drawer','Manage','Billing','💳','/billing',null,null,'emerald',13,'auth'],['drawer','Manage','Support','🎧','/support',null,null,'emerald',14,'all'],['drawer','Manage','ISP billing system','📡','/portal/isp',null,null,'sky',15,'auth'],['drawer','Grow','SEO intelligence','📈','/seo',null,null,'emerald',20,'all'],['drawer','Grow','Social campaigns','📣','/smm',null,null,'emerald',21,'all'],['drawer','Grow','Uptime monitoring','⏱','/monitoring',null,null,'emerald',22,'all'],['drawer','Grow','AI workspace','✨','/ai',null,null,'emerald',23,'all'],['drawer','Company','About Remitova','ℹ️','/about',null,null,'emerald',30,'all'],['drawer','Company','Contact','✉️','/contact',null,null,'emerald',31,'all'],['drawer','Company','Knowledge base','📚','/knowledgebase',null,null,'emerald',32,'all'],['drawer','Admin','Operations dashboard','🛡️','/admin/remitova',null,null,'emerald',40,'admin'],['drawer','Admin','Orders, billing & support','🧾','/admin/remitova/operations',null,null,'emerald',41,'admin'],['drawer','Admin','Service catalog','🧩','/admin/remitova/catalog',null,null,'emerald',42,'admin'],
            ['footer','Explore','Services catalog','🧩','/services',null,null,'emerald',1,'all'],['footer','Explore','Packages','▣','/packages',null,null,'emerald',2,'all'],['footer','Explore','Hosting','☁️','/hosting',null,null,'emerald',3,'all'],['footer','Explore','Domains','🌐','/domains',null,null,'emerald',4,'all'],
            ['footer','Workspace','Start a project','📝','/projects',null,null,'emerald',10,'all'],['footer','Workspace','Orders','📦','/orders',null,null,'emerald',11,'auth'],['footer','Workspace','Billing','💳','/billing',null,null,'emerald',12,'auth'],['footer','Workspace','Support','🎧','/support',null,null,'emerald',13,'all'],
            ['footer','Company','About Remitova','ℹ️','/about',null,null,'emerald',20,'all'],['footer','Company','Contact','✉️','/contact',null,null,'emerald',21,'all'],['footer','Company','Privacy','', '/privacy-policy',null,null,'emerald',22,'all'],['footer','Company','Terms','', '/terms-of-service',null,null,'emerald',23,'all'],
        ];
        foreach($items as [$location,$group,$label,$icon,$url,$route,$badge,$color,$sort,$visibility])$rows[]=['location'=>$location,'group_label'=>$group,'label'=>$label,'icon'=>$icon,'url'=>$url,'route_name'=>$route,'badge'=>$badge,'badge_color'=>$color,'sort_order'=>$sort,'is_active'=>true,'open_in_new_tab'=>false,'visibility'=>$visibility,'created_at'=>$now,'updated_at'=>$now];
        foreach($rows as $row) if(!DB::table('navigation_menu_items')->where('location',$row['location'])->where('url',$row['url'])->exists()) DB::table('navigation_menu_items')->insert($row);
        DB::table('navigation_menu_items')->where(function($query){foreach(['/cars','/vehicles','/car/','/dealers','/dealer','/import','/sell','/auctions','/rentals','/parts','/mechanics','/salvages','/financing'] as $prefix)$query->orWhere('url','like',$prefix.'%');})->delete();
        NavigationMenuItem::clearCache();
    }

    private function flag(string $code): string
    {
        $base=0x1F1E6;$a=$base+ord($code[0])-65;$b=$base+ord($code[1])-65;return mb_chr($a,'UTF-8').mb_chr($b,'UTF-8');
    }
}
