<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Seeder 113 — Part 11 (Part 71): Isolated Per-Tenant SEO Configs (Zero Cross-Tenant Cannibalization).
 */
class SeoSettingsPerTenantSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_seo_configs') || ! Schema::hasTable('tenants')) {
            return;
        }
        $now = now();
        $geoCoords = [
            'KE' => ['Nairobi', '-1.2921;36.8219'],
            'UG' => ['Kampala', '0.3476;32.5825'],
            'TZ' => ['Dar es Salaam', '-6.7924;39.2083'],
            'RW' => ['Kigali', '-1.9403;29.8739'],
            'ET' => ['Addis Ababa', '9.0320;38.7469'],
            'NG' => ['Lagos', '6.5244;3.3792'],
            'GH' => ['Accra', '5.6037;-0.1870'],
            'ZA' => ['Johannesburg', '-26.2041;28.0473'],
            'ZM' => ['Lusaka', '-15.3875;28.3228'],
            'ZW' => ['Harare', '-17.8252;31.0335'],
            'BW' => ['Gaborone', '-24.6282;25.9231'],
            'NA' => ['Windhoek', '-22.5609;17.0658'],
            'MW' => ['Lilongwe', '-13.9626;33.7741'],
            'MZ' => ['Maputo', '-25.9692;32.5732'],
            'EG' => ['Cairo', '30.0444;31.2357'],
            'MA' => ['Casablanca', '33.5731;-7.5898'],
            'SN' => ['Dakar', '14.7167;-17.4677'],
            'CI' => ['Abidjan', '5.3600;-4.0083'],
            'CM' => ['Douala', '4.0511;9.7679'],
            'CD' => ['Kinshasa', '-4.4419;15.2663'],
            'AO' => ['Luanda', '-8.8390;13.2894'],
            'MU' => ['Port Louis', '-20.1609;57.5012'],
        ];

        $rows = [];
        foreach (DB::table('tenants')->select('id', 'name', 'country_code', 'country_name')->get() as $t) {
            $cc = strtoupper((string) ($t->country_code ?: 'KE'));
            $cn = $t->country_name ?: 'Kenya';
            [$city, $icbm] = $geoCoords[$cc] ?? [$cn, '0.0000;36.0000'];
            $rows[] = [
                'tenant_id' => $t->id,
                'indexnow_key' => strtolower(Str::random(32)),
                'geo_region' => $cc,
                'geo_placename' => $city,
                'geo_icbm' => $icbm,
                'default_meta_title' => "{$t->name} — Digital Services, Software & IT in {$cn}",
                'default_meta_description' => "Explore software, cloud, hosting, cybersecurity and managed IT services in {$cn} with {$t->name}.",
                'block_ai_scrapers' => false,
                'crawl_delay' => 1,
                'noindex_filtered_pages' => true,
                'noindex_search_results' => true,
                'noindex_sort_pages' => true,
                'enable_hreflang' => true,
                'enable_schema_jsonld' => true,
                'sitemap_auto_ping' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('tenant_seo_configs')->insertOrIgnore($chunk);
        }

        // Keep administrator-authored IT metadata, but replace old automotive defaults on existing tenants.
        DB::table('tenant_seo_configs')->where(function ($query): void {
            foreach (['%automotive%', '%cars for sale%', '%vehicle import%', '%dealership%', '%showroom%', '%NTSA%', '%auction%', '%Kenya Auto Deals%'] as $legacyCopy) {
                $query->orWhere('default_meta_title', 'like', $legacyCopy)
                    ->orWhere('default_meta_description', 'like', $legacyCopy);
            }
        })->update([
            'default_meta_title' => 'Digital Services, Software & IT | Remitova',
            'default_meta_description' => 'Explore software, cloud, hosting, cybersecurity and managed IT services with Remitova.',
            'updated_at' => $now,
        ]);
    }
}
