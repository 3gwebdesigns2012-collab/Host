<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use App\Support\SeoMetaResolver;
use App\Support\SiteUrl;
use App\Support\RemitovaBrandCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PR #46 — Removes leaked temporary hosting preview hostnames (e.g. `*.hostingersite.com`)
 * from brand labels & SEO metadata, widens `tenant_seo_configs` default meta columns to
 * match `seo_settings` (191 / 320 chars), and synchronizes any already-saved custom SEO
 * title / meta description across all four settings stores.
 *
 * Non-primary country tenants keep their own isolated brand & SEO metadata.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // 1. Widen `tenant_seo_configs` meta columns to match `seo_settings` (191 / 320)
        //    Skip DDL when invoked manually inside an active RefreshDatabase transaction.
        if (DB::transactionLevel() === 0 && Schema::hasTable('tenant_seo_configs')) {
            try {
                Schema::table('tenant_seo_configs', function (Blueprint $table) {
                    if (Schema::hasColumn('tenant_seo_configs', 'default_meta_title')) {
                        $table->string('default_meta_title', 191)->nullable()->change();
                    }
                    if (Schema::hasColumn('tenant_seo_configs', 'default_meta_description')) {
                        $table->string('default_meta_description', 320)->nullable()->change();
                    }
                });
            } catch (\Throwable) {
                // Non-fatal on drivers/environments that do not support column resizing
            }
        }

        // Resolve clean primary tenant + brand trade name (never a temporary preview host)
        $primaryTenantId = null;
        $brandName = SeoMetaResolver::safeBrandName();
        if (Schema::hasTable('tenants')) {
            $primary = DB::table('tenants')->where('is_primary', true)->first();
            if ($primary) {
                $primaryTenantId = (int) $primary->id;
            }
        }

        // 2. Clean leaked temporary hosting domains from global `settings` brand/SEO keys
        if (Schema::hasTable('settings')) {
            $keys = [
                'general.site_name',
                'brand.trade_name',
                'smtp.from_name',
                'mail.from_name',
                'seo.default_title',
                'seo.default_description',
                'seo.site_title_suffix',
            ];
            foreach (DB::table('settings')->whereIn('key', $keys)->get() as $row) {
                $orig = is_string($row->value) ? $row->value : '';
                if ($orig === '') {
                    continue;
                }
                $next = $orig;
                if (SiteUrl::containsTemporaryHostingHost($next)) {
                    $next = SiteUrl::replaceTemporaryHostingHosts($next, $brandName);
                }
                if ($row->key === 'seo.default_title' && trim($next) === 'Kenya Auto Deals — Find Your Perfect Car in Kenya') {
                    $next = "{$brandName} — Find Your Perfect Car in Kenya";
                }
                if ($next !== $orig) {
                    DB::table('settings')->where('id', $row->id)->update([
                        'value' => $next,
                    ]);
                }
            }
        }

        // 3. Clean `seo_settings` (global / primary tenant rows only)
        if (Schema::hasTable('seo_settings')) {
            $hasTenantId = Schema::hasColumn('seo_settings', 'tenant_id');
            $cols = array_values(array_filter(
                ['label', 'meta_title', 'meta_description', 'meta_keywords', 'og_title', 'og_description'],
                static fn (string $c): bool => Schema::hasColumn('seo_settings', $c)
            ));

            $query = DB::table('seo_settings');
            if ($hasTenantId) {
                $query->where(function ($q) use ($primaryTenantId) {
                    $q->whereNull('tenant_id');
                    if ($primaryTenantId !== null) {
                        $q->orWhere('tenant_id', $primaryTenantId);
                    }
                });
            }

            foreach ($query->get() as $row) {
                $updates = [];
                foreach ($cols as $col) {
                    $orig = $row->{$col} ?? null;
                    if (is_string($orig) && SiteUrl::containsTemporaryHostingHost($orig)) {
                        $next = SiteUrl::replaceTemporaryHostingHosts($orig, $brandName);
                        if ($next !== $orig) {
                            $updates[$col] = $next;
                        }
                    }
                }
                if ($updates !== []) {
                    DB::table('seo_settings')->where('id', $row->id)->update($updates);
                }
            }
        }

        // 4. Resolve per-tenant clean brand name map and strip leaked preview hosts from tenant rows
        $tenantBrands = [];
        if (Schema::hasTable('tenants')) {
            $brandings = Schema::hasTable('tenant_brandings')
                ? DB::table('tenant_brandings')->get()->keyBy('tenant_id')
                : collect();

            foreach (DB::table('tenants')->select('id', 'name', 'primary_domain', 'is_primary')->get() as $t) {
                $tid = (int) $t->id;
                $tb = $brandings->get($tid);
                if ($t->is_primary) {
                    $tBrand = $brandName;
                } else {
                    $cand = trim((string) ($tb->brand_name ?? $t->name ?? ''));
                    if ($cand === '' || SiteUrl::isTemporaryHostingDomain($cand)) {
                        $dom = SiteUrl::normalizeHost((string) ($t->primary_domain ?? ''), true);
                        $cand = ($dom !== '' && ! SiteUrl::isTemporaryHostingDomain($dom))
                            ? $dom
                            : RemitovaBrandCatalog::PRIMARY_BRAND_NAME;
                    }
                    $tBrand = $cand;
                }
                $tenantBrands[$tid] = $tBrand;

                if ($tb && is_string($tb->brand_name ?? null) && SiteUrl::containsTemporaryHostingHost($tb->brand_name)) {
                    DB::table('tenant_brandings')->where('id', $tb->id)->update([
                        'brand_name' => SiteUrl::replaceTemporaryHostingHosts($tb->brand_name, $tBrand),
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        if (Schema::hasTable('tenant_seo_configs')) {
            foreach (DB::table('tenant_seo_configs')->get() as $cfg) {
                $tBrand = $tenantBrands[(int) $cfg->tenant_id] ?? $brandName;
                $updates = [];
                foreach (['default_meta_title', 'default_meta_description'] as $col) {
                    $orig = $cfg->{$col} ?? null;
                    if (is_string($orig) && SiteUrl::containsTemporaryHostingHost($orig)) {
                        $next = SiteUrl::replaceTemporaryHostingHosts($orig, $tBrand);
                        if ($next !== $orig) {
                            $updates[$col] = $next;
                        }
                    }
                }
                if ($updates !== []) {
                    DB::table('tenant_seo_configs')->where('id', $cfg->id)->update($updates);
                }
            }
        }

        if (Schema::hasTable('tenant_settings')) {
            $seoRows = DB::table('tenant_settings')
                ->where('group', 'seo')
                ->whereIn('key', ['meta_title', 'meta_description', 'meta_keywords'])
                ->get();
            foreach ($seoRows as $sRow) {
                $orig = $sRow->value ?? null;
                if (is_string($orig) && SiteUrl::containsTemporaryHostingHost($orig)) {
                    $tBrand = $tenantBrands[(int) $sRow->tenant_id] ?? $brandName;
                    $next = SiteUrl::replaceTemporaryHostingHosts($orig, $tBrand);
                    if ($next !== $orig) {
                        DB::table('tenant_settings')->where('id', $sRow->id)->update([
                            'value' => $next,
                        ]);
                    }
                }
            }
        }

        // 5. If the admin already saved a custom primary meta title or description in ANY store,
        //    propagate that winning saved value across all four primary SEO stores so every screen aligns.
        SeoMetaResolver::forgetCaches($primaryTenantId);
        try {
            $primaryTenant = $primaryTenantId !== null
                ? \App\Models\Tenant::query()->find($primaryTenantId)
                : null;
            $resolved = SeoMetaResolver::resolveHomeMeta(null, $primaryTenant);
            SeoMetaResolver::syncSavedMeta(
                $resolved['title_is_custom'] ? $resolved['title'] : null,
                $resolved['description_is_custom'] ? $resolved['description'] : null,
                $primaryTenantId,
                true,
                null
            );
        } catch (\Throwable) {
            SeoMetaResolver::forgetCaches($primaryTenantId);
        }
    }

    public function down(): void
    {
        // Non-destructive SEO cleanup & synchronization migration
    }
};
