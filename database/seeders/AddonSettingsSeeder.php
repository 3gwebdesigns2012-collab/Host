<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Retires dealer storefront records; Remitova hosting, domains and web services use the USD-base catalog. */
class AddonSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        if (Schema::hasTable('addon_settings')) {
            $addonValues = [
                'name' => 'Archived legacy storefront add-on',
                'description' => 'This legacy marketplace storefront add-on is retired. Remitova domain, hosting and website services are available through the current service catalog.',
                'price_monthly_kes' => 0,
                'price_yearly_kes' => 0,
                'is_enabled' => false,
                'requires_verified_dealer' => false,
                'base_domain' => \App\Support\SiteUrl::host(),
                'server_ip' => '0.0.0.0',
                'features_json' => json_encode(['Retired; see the Remitova service catalog.']),
                'updated_at' => $now,
            ];
            $addonQuery = DB::table('addon_settings')->where('slug', 'custom-domain-storefront');
            if ($addonQuery->exists()) {
                $addonQuery->update($addonValues);
            } else {
                DB::table('addon_settings')->insert($addonValues + ['slug' => 'custom-domain-storefront', 'created_at' => $now]);
            }
        }

        if (Schema::hasTable('dealer_themes') && Schema::hasColumn('dealer_themes', 'is_active')) {
            DB::table('dealer_themes')->where('is_active', true)->update(['is_active' => false, 'updated_at' => $now]);
        }

        if (Schema::hasTable('dealer_domains') && Schema::hasColumn('dealer_domains', 'status')) {
            DB::table('dealer_domains')->where('status', 'active')->update(['status' => 'suspended', 'updated_at' => $now]);
        }
    }
}
