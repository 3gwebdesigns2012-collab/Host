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
 * Seeder 96: Pre-generated AI brand names, taglines, palettes & SVG logos for active/key tenants.
 */
class TenantAiBrandSuggestionsSeeder extends Seeder
{
    public function run(): void
    {
        $ai = app(TenantAiBrandingService::class); Tenant::query()->with(["country","branding"])->whereIn("country_code", ["KE","UG","TZ","RW","ZA","NG"])->get()->each(fn ($t) => $t->aiBrandSuggestions()->exists() ? null : $ai->generateAndStoreForTenant($t));
    }
}
