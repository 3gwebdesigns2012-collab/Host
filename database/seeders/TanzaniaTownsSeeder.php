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
 * Seeder 80: Tanzania towns (SEED_PROFILE=quick|full).
 */
class TanzaniaTownsSeeder extends Seeder
{
    public function run(): void
    {
        app(CountryContentSeederService::class)->seedTownsForCountry("TZ");
    }
}
