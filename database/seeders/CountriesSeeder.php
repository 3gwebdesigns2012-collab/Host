<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\Country;
use App\Models\Tenant;
use App\Services\CountryContentSeederService;
use App\Services\TenantAiBrandingService;
use Illuminate\Database\Seeder;

/**
 * Seeder 61: 22 target African countries (EAC, SADC & Key Africa).
 */
class CountriesSeeder extends Seeder
{
    public function run(): void
    {
        app(CountryContentSeederService::class)->seedCountries();

        // Country records keep a few legacy schema columns for backward compatibility,
        // but those values no longer apply to the Remitova digital-services platform.
        $legacyColumns = [
            'plate_regex' => null,
            'drive_side' => '',
            'max_vehicle_age_years' => 0,
            'emission_standard' => '',
            'transport_authority_name' => null,
            'main_port' => null,
            'insurers_json' => json_encode([]),
            'import_duty_formula_json' => json_encode([]),
        ];
        $updates = array_filter($legacyColumns, static fn ($value, $column): bool => \Illuminate\Support\Facades\Schema::hasColumn('countries', $column), ARRAY_FILTER_USE_BOTH);
        if ($updates !== []) {
            \Illuminate\Support\Facades\DB::table('countries')->update($updates);
        }
    }
}
