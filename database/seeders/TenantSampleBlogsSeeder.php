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

/** Seeds localized technology and digital-services guides for enabled regional tenants. */
class TenantSampleBlogsSeeder extends Seeder
{
    public function run(): void
    {
        $s = app(CountryContentSeederService::class); foreach (["UG","TZ","RW","ZA","NG","GH","ZM","ZW","ET","EG","MA"] as $cc) { $s->seedBlogsForCountry($cc); }
    }
}
