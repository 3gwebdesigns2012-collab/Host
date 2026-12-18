<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 112 — Part 11 (Part 72): Sub-1-Second Performance Budgets per Tenant.
 */
class PerformanceBudgetsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_performance_budgets') || ! Schema::hasTable('tenants')) {
            return;
        }
        $now = now();
        $rows = [];
        foreach (DB::table('tenants')->pluck('id') as $tid) {
            $rows[] = [
                'tenant_id' => $tid,
                'target_ttfb_ms' => 200,
                'target_fcp_ms' => 800,
                'target_lcp_ms' => 1000,
                'target_cls' => 0.050,
                'target_inp_ms' => 100,
                'target_tbt_ms' => 100,
                'target_mobile_lighthouse' => 95,
                'target_desktop_lighthouse' => 99,
                'max_total_kb' => 800,
                'max_html_kb' => 50,
                'max_css_kb' => 30,
                'max_js_kb' => 100,
                'max_hero_image_kb' => 200,
                'max_requests' => 30,
                'max_db_queries' => 25,
                'public_cache_ttl_seconds' => 120,
                'cdn_provider' => 'cloudflare',
                'enable_rum_collection' => true,
                'enable_lazy_images' => true,
                'enable_early_hints' => true,
                'enable_speculation_rules' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('tenant_performance_budgets')->insertOrIgnore($chunk);
        }
    }
}
