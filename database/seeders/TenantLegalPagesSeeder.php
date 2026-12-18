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
 * Seeder 99: Country-law Terms, Privacy & Cookie policies for all 22 tenants.
 */
class TenantLegalPagesSeeder extends Seeder
{
    public function run(): void
    {
        $s = app(CountryContentSeederService::class); Tenant::query()->with("country")->get()->each(fn ($t) => $s->seedLegalPagesForTenant($t, $t->country));
    }
}
