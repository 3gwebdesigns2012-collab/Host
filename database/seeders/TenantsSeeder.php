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
 * Seeder 62: Primary Kenya tenant (active) + 21 country tenants (inactive by default).
 */
class TenantsSeeder extends Seeder
{
    public function run(): void
    {
        $s = app(CountryContentSeederService::class); $s->seedCountries(); $s->seedTenants();
    }
}
