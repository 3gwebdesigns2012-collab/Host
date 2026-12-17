<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantPerformanceBudget extends Model
{
    protected $fillable = [
        'tenant_id', 'target_ttfb_ms', 'target_fcp_ms', 'target_lcp_ms', 'target_cls',
        'target_inp_ms', 'target_tbt_ms', 'target_mobile_lighthouse', 'target_desktop_lighthouse',
        'max_total_kb', 'max_html_kb', 'max_css_kb', 'max_js_kb', 'max_hero_image_kb',
        'max_requests', 'max_db_queries', 'public_cache_ttl_seconds', 'cdn_provider',
        'enable_rum_collection', 'enable_lazy_images', 'enable_early_hints',
        'enable_speculation_rules', 'updated_by',
    ];

    protected $casts = [
        'target_cls' => 'decimal:3',
        'enable_rum_collection' => 'boolean',
        'enable_lazy_images' => 'boolean',
        'enable_early_hints' => 'boolean',
        'enable_speculation_rules' => 'boolean',
    ];

    public static function forTenant(int $tenantId): self
    {
        return self::query()->firstOrCreate(['tenant_id' => $tenantId]);
    }
}
