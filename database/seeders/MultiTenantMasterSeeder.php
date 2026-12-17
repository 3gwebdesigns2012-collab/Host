<?php

namespace Database\Seeders;

use App\Services\CountryContentSeederService;
use Illuminate\Database\Seeder;

/** Seeds geography and tenant infrastructure without loading automotive marketplace samples. */
class MultiTenantMasterSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CountriesSeeder::class,
            TenantsSeeder::class,
            KenyaCountiesTenantSeeder::class,
            UgandaDistrictsSeeder::class,
            TanzaniaRegionsSeeder::class,
            RwandaDistrictsSeeder::class,
            SouthAfricaProvincesSeeder::class,
            ZambiaProvincesSeeder::class,
            ZimbabweProvincesSeeder::class,
            NigeriaStatesSeeder::class,
            GhanaRegionsSeeder::class,
            RemainingCountriesRegionsSeeder::class,
            TenantFeatureFlagsSeeder::class,
            TenantLegalPagesSeeder::class,
            TenantAiBrandSuggestionsSeeder::class,
        ]);

        // Regional towns remain useful for service coverage; old sample marketplace records do not.
        if (CountryContentSeederService::isFullProfile()) {
            $this->call([
                UgandaTownsSeeder::class,
                TanzaniaTownsSeeder::class,
                SouthAfricaTownsSeeder::class,
                RegionalTownsSeeder::class,
            ]);
        }

        $this->call(LegacyAutomotiveRetirementSeeder::class);
    }
}
