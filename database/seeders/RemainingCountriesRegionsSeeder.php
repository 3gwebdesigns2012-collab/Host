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
 * Seeder 78: Administrative regions for BI, SS, CD, MZ, MW, BW, NA, LS, SZ, AO, ET, EG, MA.
 */
class RemainingCountriesRegionsSeeder extends Seeder
{
    public function run(): void
    {
        $s = app(CountryContentSeederService::class); foreach (["BI","SS","CD","MZ","MW","BW","NA","LS","SZ","AO","ET","EG","MA"] as $cc) { $s->seedRegionsForCountry($cc); }
    }
}
