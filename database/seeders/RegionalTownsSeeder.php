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
 * Seeder 82: Towns for RW, ZM, ZW, NG, GH, ET, EG, MA & remaining tenants.
 */
class RegionalTownsSeeder extends Seeder
{
    public function run(): void
    {
        $s = app(CountryContentSeederService::class); foreach (["KE","RW","BI","SS","CD","ZM","ZW","MZ","MW","BW","NA","LS","SZ","AO","ET","NG","GH","EG","MA"] as $cc) { $s->seedTownsForCountry($cc); }
    }
}
