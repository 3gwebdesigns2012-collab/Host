<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantSeoConfig extends Model
{
    protected $fillable = [
        'tenant_id', 'ga4_id', 'gtm_id', 'meta_pixel_id',
        'google_verification', 'bing_verification', 'yandex_verification', 'indexnow_key',
        'geo_region', 'geo_placename', 'geo_icbm',
        'default_meta_title', 'default_meta_description',
        'block_ai_scrapers', 'crawl_delay', 'noindex_filtered_pages',
        'noindex_search_results', 'noindex_sort_pages', 'enable_hreflang',
        'enable_schema_jsonld', 'sitemap_auto_ping',
        'custom_head_code', 'custom_body_start_code', 'custom_body_end_code',
        'last_sitemap_generated_at', 'last_indexnow_ping_at', 'updated_by',
    ];

    protected $casts = [
        'block_ai_scrapers' => 'boolean',
        'noindex_filtered_pages' => 'boolean',
        'noindex_search_results' => 'boolean',
        'noindex_sort_pages' => 'boolean',
        'enable_hreflang' => 'boolean',
        'enable_schema_jsonld' => 'boolean',
        'sitemap_auto_ping' => 'boolean',
        'last_sitemap_generated_at' => 'datetime',
        'last_indexnow_ping_at' => 'datetime',
    ];

    public static function forTenant(int $tenantId): self
    {
        return self::query()->firstOrCreate(['tenant_id' => $tenantId]);
    }
}
