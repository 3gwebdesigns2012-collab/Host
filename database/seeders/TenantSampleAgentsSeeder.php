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
 * Seeder 91: Private sales agents for flagship expansion markets.
 */
class TenantSampleAgentsSeeder extends Seeder
{
    public function run(): void
    {
        $s = app(CountryContentSeederService::class); foreach (["UG","TZ","RW","ZA","NG"] as $cc) { $s->seedAgentsForCountry($cc); }
    }
}
