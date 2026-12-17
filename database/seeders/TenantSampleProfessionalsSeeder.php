<?php

namespace Database\Seeders;

use App\Services\CountryContentSeederService;
use Illuminate\Database\Seeder;

/** Optional sample data: technology-service provider profiles for enabled regional tenants. */
class TenantSampleProfessionalsSeeder extends Seeder
{
    public function run(): void
    {
        $seeder = app(CountryContentSeederService::class);

        foreach (['UG', 'TZ', 'RW', 'ZA', 'NG'] as $countryCode) {
            $seeder->seedProfessionalsForCountry($countryCode);
        }
    }
}
