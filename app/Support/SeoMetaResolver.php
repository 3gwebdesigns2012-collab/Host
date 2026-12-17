<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

use App\Models\SeoSetting;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantSeoConfig;
use App\Models\TenantSetting;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Canonical resolver and cross-store synchronizer for admin-saved SEO titles and meta descriptions.
 *
 * Bridges all four SEO configuration stores so saving in ANY admin settings panel
 * (`/admin/settings/seo`, `/admin/settings/seo-files`, `/admin/settings?group=seo`,
 * `/admin/tenants/{tenant}?tab=seo`, or `/admin/dashboard`) immediately takes effect on the
 * live website (`<title>`, `<meta name="description">`, OpenGraph, Twitter, JSON-LD & manifest)
 * while stripping leaked temporary hosting preview hostnames (e.g. `*.hostingersite.com`).
 */
class SeoMetaResolver
{
    /**
     * Resolve a clean, customer-facing brand trade name (never a temporary hosting preview domain).
     *
     * @param  array<string, mixed>|null  $brand
     */
    public static function safeBrandName(?array $brand = null, ?Tenant $tenant = null): string
    {
        $brand ??= BrandingConfig::site();
        $tenant ??= self::activeTenant();

        $candidates = [];
        if (is_string($brand['trade_name'] ?? null)) {
            $candidates[] = $brand['trade_name'];
        }

        if ($tenant instanceof Tenant && ! $tenant->is_primary) {
            try {
                $tb = $tenant->relationLoaded('branding') ? $tenant->branding : $tenant->branding()->first();
                if ($tb && is_string($tb->brand_name ?? null)) {
                    $candidates[] = $tb->brand_name;
                }
            } catch (Throwable) {
            }
            $candidates[] = (string) ($tenant->name ?? '');
            $candidates[] = (string) ($tenant->primary_domain ?? '');
        } else {
            try {
                $candidates[] = (string) Setting::getValue('brand.trade_name', '');
                $candidates[] = (string) Setting::getValue('general.site_name', '');
                if (Schema::hasTable('tenants')) {
                    $primary = $tenant instanceof Tenant ? $tenant : Tenant::query()->where('is_primary', true)->first();
                    if ($primary) {
                        $tb = $primary->relationLoaded('branding') ? $primary->branding : $primary->branding()->first();
                        if ($tb && is_string($tb->brand_name ?? null)) {
                            $candidates[] = $tb->brand_name;
                        }
                        $domain = SiteUrl::normalizeHost((string) ($primary->primary_domain ?? ''), true);
                        if ($domain !== '' && ! SiteUrl::isLegacyDomain($domain) && ! SiteUrl::isLocalHost($domain)) {
                            $candidates[] = $domain;
                        }
                    }
                }
            } catch (Throwable) {
            }
        }

        foreach ($candidates as $cand) {
            $trimmed = trim((string) $cand);
            if ($trimmed !== '' && ! SiteUrl::isTemporaryHostingDomain($trimmed)
                && ! SiteUrl::isLocalHost($trimmed) && ! SiteUrl::isLegacyDomain($trimmed)) {
                return $trimmed;
            }
        }

        return RemitovaBrandCatalog::PRIMARY_BRAND_NAME;
    }

    /**
     * Normalize whitespace and replace any leaked temporary hosting hostname with the clean brand name.
     */
    public static function sanitizeText(?string $value, string $brandName): string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return '';
        }

        $clean = trim((string) preg_replace('/\\s+/u', ' ', SiteUrl::replaceTemporaryHostingHosts($trimmed, $brandName)));

        if (self::isFactoryDefaultTitle($clean) || self::isFactoryDefaultDescription($clean)) {
            return '';
        }

        return $clean;
    }

    /**
     * True when a (sanitized) title matches one of the unmodified factory-seeded templates.
     */
    public static function isFactoryDefaultTitle(string $cleanTitle): bool
    {
        $t = trim($cleanTitle);
        if ($t === '') {
            return true;
        }

        if ($t === 'Remitova — Innovate. Develop. Dominate. | Digital Services') {
            return true;
        }

        if ($t === 'Kenya Auto Deals — Find Your Perfect Car in Kenya') {
            return true;
        }

        return preg_match('/^.+ — Buy, Sell & Import Verified Cars in .+$/u', $t) === 1
            || preg_match('/^.+ — Verified Cars for Sale, Imports & Escrow in .+$/u', $t) === 1
            || preg_match('/^.+ — Find Your Perfect Car in Kenya$/u', $t) === 1
            || preg_match('/^Cars for Sale & Direct Import in .+ \| .+$/u', $t) === 1;
    }

    /**
     * True when a (sanitized) meta description matches one of the unmodified factory-seeded templates.
     */
    public static function isFactoryDefaultDescription(string $cleanDesc): bool
    {
        $d = trim($cleanDesc);
        if ($d === '') {
            return true;
        }

        $exactDefaults = [
            'Remitova brings digital services, infrastructure and business operations into one expert-led workspace.',
            'Browse verified cars across all 47 Kenyan counties or import direct from Japan, UK, UAE & Singapore with KRA duty calculator and e-signed PDF contracts.',
            'Buy, sell & import verified cars across all 47 Kenyan counties. Exact posted prices, Japan/UK/UAE imports, KRA CRSP duty tool & safe escrow.',
            'Buy, sell, compare and finance verified new, foreign-used & locally used cars across all 47 Kenyan counties with M-Pesa & KRA import duty tools.',
            'Kenya\'s premier full-width car marketplace. Browse verified cars across all 47 counties, estimate KRA duty, or import direct from Japan, UK & Dubai with e-signed contracts.',
            'Kenya\'s premier full-width car marketplace & vehicle importation platform. Browse 2,000+ verified cars across all 47 counties or import direct from Japan, UK, UAE & Singapore with e-signed PDF contracts.',
        ];
        if (in_array($d, $exactDefaults, true)) {
            return true;
        }

        return preg_match('/^Buy and sell verified local & imported cars in .+ on .+\. Protected by Escrow, pre-purchase inspections & trusted dealers\.$/u', $d) === 1
            || preg_match('/^Browse verified cars, trusted dealerships & direct vehicle imports across .+\. Pay in [A-Z]{3}\.$/u', $d) === 1
            || preg_match('/^.+ — Verified vehicles, trusted dealers & direct vehicle importation across .+\.$/u', $d) === 1
            || preg_match('/^.+ — Buy, Sell & Import Verified Cars in .+$/u', $d) === 1;
    }

    /**
     * Lookup the active `seo_settings` row for the current named route (cached, tenant-safe).
     * Returns null when the route has no dedicated `seo_settings` entry so layout inherits site defaults.
     */
    public static function forCurrentRoute(): ?SeoSetting
    {
        $routeName = request()->route()?->getName();
        if (! is_string($routeName) || $routeName === '') {
            return null;
        }

        $aliases = [
            'blog' => 'blog.index',
        ];
        $lookupKey = $aliases[$routeName] ?? $routeName;

        // Dynamic entity detail pages set their own per-item title, description & OG image
        if ($routeName === 'blog.show') {
            return null;
        }

        try {
            if (! Schema::hasTable('seo_settings')) {
                return null;
            }
            if (app()->runningUnitTests()) {
                return SeoSetting::query()
                    ->whereIn('key', array_unique([$routeName, $lookupKey]))
                    ->where(static fn ($q) => $q->whereNull('is_active')->orWhere('is_active', true))
                    ->first();
            }

            $map = Cache::remember('seo.settings_route_map_v2', 300, static function (): array {
                $rows = SeoSetting::query()
                    ->where(static fn ($q) => $q->whereNull('is_active')->orWhere('is_active', true))
                    ->get();
                $out = [];
                foreach ($rows as $r) {
                    $out[(string) $r->key] = $r;
                }

                return $out;
            });

            return $map[$routeName] ?? $map[$lookupKey] ?? null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function flushCache(?int $tenantId = null): void
    {
        try {
            Cache::forget('seo.settings_route_map_v2');
            Cache::forget('seo.sitemap.xml');
            if ($tenantId !== null && $tenantId > 0) {
                Cache::forget("tenant:{$tenantId}:seo_cfg_v1");
            } else {
                for ($t = 1; $t <= 25; $t++) {
                    Cache::forget("tenant:{$t}:seo_cfg_v1");
                }
            }
        } catch (Throwable) {
        }
    }

    /**
     * Resolve default site-wide `<title>` and `<meta name="description">` strictly from saved DB settings
     * (tenant-isolated, falling back to clean dynamic brand copy only when no setting is stored).
     *
     * @param  array<string, mixed>|null  $brand
     * @return array{title: string, description: string, title_is_custom: bool, description_is_custom: bool, title_updated_at: int, description_updated_at: int}
     */
    public static function resolveSiteDefaults(?Tenant $tenant = null, ?TenantSeoConfig $seoCfg = null, ?array $brand = null): array
    {
        $tenant ??= self::activeTenant();
        $brand ??= BrandingConfig::site();
        $brandName = self::safeBrandName($brand, $tenant);
        $isPrimary = ! $tenant instanceof Tenant || (bool) $tenant->is_primary;
        $tid = self::resolveTenantId($tenant);

        [$titleCandidates, $descCandidates] = self::collectDefaultCandidates($tid, $isPrimary, $seoCfg, $brandName);

        $winTitle = self::pickWinner($titleCandidates);
        $winDesc = self::pickWinner($descCandidates);

        return [
            // Public SEO copy is sourced from persisted settings; absent admin content stays empty.
            'title' => $winTitle['clean'] ?? ($isPrimary ? (self::sanitizeText((string) Setting::getValue('seo.default_title', ''), $brandName) ?: $brandName) : $brandName),
            'description' => $winDesc['clean'] ?? ($isPrimary ? self::sanitizeText((string) Setting::getValue('seo.default_description', ''), $brandName) : ''),
            'title_is_custom' => (bool) ($winTitle['is_custom'] ?? false),
            'description_is_custom' => (bool) ($winDesc['is_custom'] ?? false),
            'title_updated_at' => (int) ($winTitle['updated_at'] ?? 0),
            'description_updated_at' => (int) ($winDesc['updated_at'] ?? 0),
        ];
    }

    /**
     * Resolve homepage title, meta description, og:title, and og:description using all saved SEO settings.
     *
     * On the primary site, checks `seo_settings[home]`, `tenant_seo_configs`, `tenant_settings[group=seo]`,
     * and `settings[seo.default_*]`, always preferring explicit admin-customized values (most recently updated
     * when multiple stores hold custom text) over untouched factory-seeded defaults or leaked staging hosts.
     * On non-primary country tenants, uses that tenant's own saved settings strictly (never Kenya's `home` row).
     *
     * @param  array<string, mixed>|null  $brand
     * @return array{title: string, description: string, og_title: string, og_description: string, title_is_custom: bool, description_is_custom: bool}
     */
    public static function resolveHomeMeta(?SeoSetting $homeSeo = null, ?Tenant $tenant = null, ?TenantSeoConfig $seoCfg = null, ?array $brand = null): array
    {
        $tenant ??= self::activeTenant();
        $brand ??= BrandingConfig::site();
        $brandName = self::safeBrandName($brand, $tenant);
        $isPrimary = ! $tenant instanceof Tenant || (bool) $tenant->is_primary;

        if (! $isPrimary) {
            $defaults = self::resolveSiteDefaults($tenant, $seoCfg, $brand);

            return [
                'title' => $defaults['title'],
                'description' => $defaults['description'],
                'og_title' => $defaults['title'],
                'og_description' => $defaults['description'],
                'title_is_custom' => $defaults['title_is_custom'],
                'description_is_custom' => $defaults['description_is_custom'],
            ];
        }

        if (! $homeSeo) {
            try {
                if (Schema::hasTable('seo_settings')) {
                    $homeSeo = SeoSetting::query()->where('key', 'home')->first();
                }
            } catch (Throwable) {
                $homeSeo = null;
            }
        }

        $tid = self::resolveTenantId($tenant);
        [$titleCandidates, $descCandidates] = self::collectDefaultCandidates($tid, true, $seoCfg, $brandName, 2);

        $homeActive = $homeSeo instanceof SeoSetting && ($homeSeo->is_active === null || (bool) $homeSeo->is_active);
        $homeUpdatedAt = $homeActive ? self::timestamp($homeSeo->updated_at) : 0;

        if ($homeActive) {
            $rawTitle = (string) ($homeSeo->meta_title ?? '');
            $cleanTitle = self::sanitizeText($rawTitle, $brandName);
            if ($cleanTitle !== '') {
                $titleCandidates[] = [
                    'source' => 'seo_settings.home',
                    'raw' => $rawTitle,
                    'clean' => $cleanTitle,
                    'is_custom' => ! self::isFactoryDefaultTitle($cleanTitle),
                    'has_temp_host' => SiteUrl::containsTemporaryHostingHost($rawTitle),
                    'updated_at' => $homeUpdatedAt,
                    'priority' => 1,
                ];
            }

            $rawDesc = (string) ($homeSeo->meta_description ?? '');
            $cleanDesc = self::sanitizeText($rawDesc, $brandName);
            if ($cleanDesc !== '') {
                $descCandidates[] = [
                    'source' => 'seo_settings.home',
                    'raw' => $rawDesc,
                    'clean' => $cleanDesc,
                    'is_custom' => ! self::isFactoryDefaultDescription($cleanDesc),
                    'has_temp_host' => SiteUrl::containsTemporaryHostingHost($rawDesc),
                    'updated_at' => $homeUpdatedAt,
                    'priority' => 1,
                ];
            }
        }

        $winTitle = self::pickWinner($titleCandidates);
        $winDesc = self::pickWinner($descCandidates);

        // Homepage metadata is admin-managed in CMS/SEO settings; do not fabricate copy in templates.
        $resolvedTitle = $winTitle['clean'] ?? (self::sanitizeText((string) Setting::getValue('seo.default_title', ''), $brandName) ?: $brandName);
        $resolvedDesc = $winDesc['clean'] ?? self::sanitizeText((string) Setting::getValue('seo.default_description', ''), $brandName);

        // Only emit a separate og:title / og:description when explicitly customized on seo_settings[home]
        // and not overridden by a newer/custom save in another store.
        $resolvedOgTitle = $resolvedTitle;
        $resolvedOgDesc = $resolvedDesc;
        if ($homeActive) {
            $homeCleanTitle = self::sanitizeText((string) ($homeSeo->meta_title ?? ''), $brandName);
            $rawOgTitle = (string) ($homeSeo->og_title ?? '');
            $cleanOgTitle = self::sanitizeText($rawOgTitle, $brandName);
            if ($cleanOgTitle !== ''
                && $cleanOgTitle !== $homeCleanTitle
                && ! self::isFactoryDefaultTitle($cleanOgTitle)) {
                $resolvedOgTitle = $cleanOgTitle;
            }

            $homeCleanDesc = self::sanitizeText((string) ($homeSeo->meta_description ?? ''), $brandName);
            $rawOgDesc = (string) ($homeSeo->og_description ?? '');
            $cleanOgDesc = self::sanitizeText($rawOgDesc, $brandName);
            if ($cleanOgDesc !== ''
                && $cleanOgDesc !== $homeCleanDesc
                && ! self::isFactoryDefaultDescription($cleanOgDesc)) {
                $resolvedOgDesc = $cleanOgDesc;
            }
        }

        return [
            'title' => $resolvedTitle,
            'description' => $resolvedDesc,
            'og_title' => $resolvedOgTitle,
            'og_description' => $resolvedOgDesc,
            'title_is_custom' => (bool) ($winTitle['is_custom'] ?? false),
            'description_is_custom' => (bool) ($winDesc['is_custom'] ?? false),
        ];
    }

    /**
     * Return a sanitized page-specific meta description from a `SeoSetting` row (primary tenant only),
     * or null so the Blade layout inherits the tenant's saved site-wide default meta description.
     */
    public static function pageDescription(?SeoSetting $pageSeo, ?Tenant $tenant = null, ?array $brand = null): ?string
    {
        $tenant ??= self::activeTenant();
        if ($tenant instanceof Tenant && ! $tenant->is_primary) {
            return null;
        }
        if (! $pageSeo || ($pageSeo->is_active !== null && ! $pageSeo->is_active)) {
            return null;
        }
        $clean = self::sanitizeText((string) ($pageSeo->meta_description ?? ''), self::safeBrandName($brand, $tenant));

        return $clean !== '' ? $clean : null;
    }

    /**
     * Return a sanitized page-specific meta title from a `SeoSetting` row (primary tenant only), or null.
     */
    public static function pageTitle(?SeoSetting $pageSeo, ?Tenant $tenant = null, ?array $brand = null): ?string
    {
        $tenant ??= self::activeTenant();
        if ($tenant instanceof Tenant && ! $tenant->is_primary) {
            return null;
        }
        if (! $pageSeo || ($pageSeo->is_active !== null && ! $pageSeo->is_active)) {
            return null;
        }
        $clean = self::sanitizeText((string) ($pageSeo->meta_title ?? ''), self::safeBrandName($brand, $tenant));

        return $clean !== '' ? $clean : null;
    }

    /**
     * Synchronize saved default/homepage meta title and/or description across all connected SEO stores
     * and invalidate all relevant caches immediately.
     *
     * Passing `null` or `''` for either field skips updating that field in sibling stores so partial
     * saves (e.g. updating only GA4 ID or only meta description) never erase the other field.
     */
    public static function syncSavedMeta(
        ?string $metaTitle = null,
        ?string $metaDescription = null,
        ?int $tenantId = null,
        bool $syncHomePageSeo = true,
        ?int $updatedBy = null,
        ?string $ogTitle = null,
        ?string $ogDescription = null
    ): void {
        $title = $metaTitle !== null ? trim($metaTitle) : '';
        $desc = $metaDescription !== null ? trim($metaDescription) : '';
        $cleanOgTitle = $ogTitle !== null ? trim($ogTitle) : '';
        $cleanOgDesc = $ogDescription !== null ? trim($ogDescription) : '';

        $targetTenant = self::findTenantForSync($tenantId);
        $targetTid = $targetTenant ? (int) $targetTenant->id : ($tenantId ?: 1);
        $isPrimary = ! $targetTenant instanceof Tenant || (bool) $targetTenant->is_primary;

        if ($title === '' && $desc === '') {
            self::forgetCaches($targetTid);

            return;
        }

        // 1. Sync `tenant_seo_configs` when table exists (safe against pre-migration column widths)
        try {
            if (Schema::hasTable('tenant_seo_configs') && ($targetTenant instanceof Tenant || $tenantId !== null)) {
                $cfg = TenantSeoConfig::query()->firstOrNew(['tenant_id' => $targetTid]);
                $applyCfg = static function (int $titleMax, int $descMax) use ($cfg, $title, $desc, $updatedBy): void {
                    if ($title !== '') {
                        $cfg->default_meta_title = mb_substr($title, 0, $titleMax);
                    }
                    if ($desc !== '') {
                        $cfg->default_meta_description = mb_substr($desc, 0, $descMax);
                    }
                    if ($updatedBy !== null) {
                        $cfg->updated_by = $updatedBy;
                    }
                    $cfg->save();
                };

                try {
                    $applyCfg(190, 320);
                } catch (Throwable) {
                    // Fallback if running before column-widening migration finishes
                    $applyCfg(160, 260);
                }
            }
        } catch (Throwable) {
        }

        // 2. Sync `tenant_settings` (group = 'seo') ONLY when matching `tenants` row exists (FK-safe)
        try {
            if ($targetTenant instanceof Tenant && Schema::hasTable('tenant_settings')) {
                if ($title !== '') {
                    TenantSetting::query()->updateOrCreate(
                        ['tenant_id' => $targetTid, 'group' => 'seo', 'key' => 'meta_title'],
                        ['value' => $title, 'type' => 'string', 'inherit_from_primary' => false, 'updated_by' => $updatedBy]
                    );
                }
                if ($desc !== '') {
                    TenantSetting::query()->updateOrCreate(
                        ['tenant_id' => $targetTid, 'group' => 'seo', 'key' => 'meta_description'],
                        ['value' => $desc, 'type' => 'string', 'inherit_from_primary' => false, 'updated_by' => $updatedBy]
                    );
                }
            }
        } catch (Throwable) {
        }

        // 3. For primary site, also sync global `settings` (`seo.default_*`) and `seo_settings` (`key = 'home'`)
        if ($isPrimary) {
            try {
                if (Schema::hasTable('settings')) {
                    if ($title !== '') {
                        Setting::setValue('seo.default_title', $title, 'seo', 'string', false, 'Default Meta Title', 'Fallback SEO title (≤60 chars recommended)', true);
                    }
                    if ($desc !== '') {
                        Setting::setValue('seo.default_description', $desc, 'seo', 'text', false, 'Default Meta Description', 'Fallback meta description (≤155 chars)', true);
                    }
                }
            } catch (Throwable) {
            }

            if ($syncHomePageSeo) {
                try {
                    if (Schema::hasTable('seo_settings')) {
                        $home = SeoSetting::query()->where('key', 'home')->first();
                        $hasOgTitle = Schema::hasColumn('seo_settings', 'og_title');
                        $hasOgDesc = Schema::hasColumn('seo_settings', 'og_description');

                        if ($home) {
                            $updates = [];
                            if ($title !== '') {
                                $updates['meta_title'] = mb_substr($title, 0, 190);
                                if ($hasOgTitle) {
                                    $updates['og_title'] = mb_substr($cleanOgTitle !== '' ? $cleanOgTitle : $title, 0, 190);
                                }
                            }
                            if ($desc !== '') {
                                $updates['meta_description'] = mb_substr($desc, 0, 320);
                                if ($hasOgDesc) {
                                    $updates['og_description'] = mb_substr($cleanOgDesc !== '' ? $cleanOgDesc : $desc, 0, 320);
                                }
                            }
                            if ($updates !== []) {
                                $home->update($updates);
                            }
                        } elseif ($title !== '' || $desc !== '') {
                            $brandName = self::safeBrandName(null, $targetTenant);
                            $finalTitle = mb_substr($title !== '' ? $title : "{$brandName} — IT Services & Digital Solutions", 0, 190);
                            $finalDesc = mb_substr($desc !== '' ? $desc : "{$brandName} provides software, hosting, cloud, cybersecurity and managed IT services for growing organizations.", 0, 320);
                            $payload = [
                                'key' => 'home',
                                'label' => 'Homepage',
                                'meta_title' => $finalTitle,
                                'meta_description' => $finalDesc,
                                'robots' => 'index, follow',
                            ];
                            if ($hasOgTitle) {
                                $payload['og_title'] = mb_substr($cleanOgTitle !== '' ? $cleanOgTitle : $finalTitle, 0, 190);
                            }
                            if ($hasOgDesc) {
                                $payload['og_description'] = mb_substr($cleanOgDesc !== '' ? $cleanOgDesc : $finalDesc, 0, 320);
                            }
                            if (Schema::hasColumn('seo_settings', 'og_image')) {
                                $payload['og_image'] = '/images/remitova-og.jpg';
                            }
                            if (Schema::hasColumn('seo_settings', 'is_active')) {
                                $payload['is_active'] = true;
                            }
                            SeoSetting::query()->create($payload);
                        }
                    }
                } catch (Throwable) {
                }
            }
        }

        self::forgetCaches($targetTid);
    }

    /**
     * Flush SEO, settings, and tenant configuration caches so edits appear on the very next request.
     */
    public static function forgetCaches(?int $tenantId = null): void
    {
        $tid = $tenantId;
        if ($tid === null) {
            try {
                $tid = Schema::hasTable('tenants')
                    ? (int) (Tenant::query()->where('is_primary', true)->value('id') ?: 1)
                    : 1;
            } catch (Throwable) {
                $tid = 1;
            }
        }

        try {
            Cache::forget('seo.settings_route_map_v2');
            Cache::forget("tenant:{$tid}:seo_cfg_v1");
            Cache::forget("tenant:{$tid}:settings");
            Cache::forget("tenant:{$tid}:branding");
            Cache::forget('kad_global_view_settings_v1');
            Cache::forget('branding_site_config');
            Cache::forget('seo.sitemap.xml');
        } catch (Throwable) {
        }

        try {
            Setting::clearCache();
        } catch (Throwable) {
        }

        try {
            if (app()->bound(TenantManager::class)) {
                app(TenantManager::class)->clearDomainCache();
            }
        } catch (Throwable) {
        }
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function collectDefaultCandidates(
        int $tid,
        bool $isPrimary,
        ?TenantSeoConfig $seoCfg,
        string $brandName,
        int $basePriority = 1
    ): array {
        $titleCandidates = [];
        $descCandidates = [];

        // Store A: `tenant_seo_configs` (Admin -> Per-Tenant SEO, Head Codes & Files)
        try {
            if (! $seoCfg && Schema::hasTable('tenant_seo_configs')) {
                $seoCfg = TenantSeoConfig::query()->where('tenant_id', $tid)->first();
            }
            if ($seoCfg) {
                $ts = self::timestamp($seoCfg->updated_at);
                $rawT = (string) ($seoCfg->default_meta_title ?? '');
                $cleanT = self::sanitizeText($rawT, $brandName);
                if ($cleanT !== '') {
                    $titleCandidates[] = [
                        'source' => 'tenant_seo_configs',
                        'raw' => $rawT,
                        'clean' => $cleanT,
                        'is_custom' => ! self::isFactoryDefaultTitle($cleanT),
                        'has_temp_host' => SiteUrl::containsTemporaryHostingHost($rawT),
                        'updated_at' => $ts,
                        'priority' => $basePriority,
                    ];
                }

                $rawD = (string) ($seoCfg->default_meta_description ?? '');
                $cleanD = self::sanitizeText($rawD, $brandName);
                if ($cleanD !== '') {
                    $descCandidates[] = [
                        'source' => 'tenant_seo_configs',
                        'raw' => $rawD,
                        'clean' => $cleanD,
                        'is_custom' => ! self::isFactoryDefaultDescription($cleanD),
                        'has_temp_host' => SiteUrl::containsTemporaryHostingHost($rawD),
                        'updated_at' => $ts,
                        'priority' => $basePriority,
                    ];
                }
            }
        } catch (Throwable) {
        }

        // Store B: `tenant_settings` group = 'seo' (Admin -> Country Tenants -> [Tenant] -> SEO tab)
        try {
            if (Schema::hasTable('tenant_settings')) {
                $rows = TenantSetting::query()
                    ->where('tenant_id', $tid)
                    ->where('group', 'seo')
                    ->whereIn('key', ['meta_title', 'meta_description'])
                    ->get()
                    ->keyBy('key');

                $titleRow = $rows->get('meta_title');
                if ($titleRow && (! $titleRow->inherit_from_primary || $isPrimary)) {
                    $rawT = (string) ($titleRow->value ?? '');
                    $cleanT = self::sanitizeText($rawT, $brandName);
                    if ($cleanT !== '') {
                        $titleCandidates[] = [
                            'source' => 'tenant_settings',
                            'raw' => $rawT,
                            'clean' => $cleanT,
                            'is_custom' => ! self::isFactoryDefaultTitle($cleanT),
                            'has_temp_host' => SiteUrl::containsTemporaryHostingHost($rawT),
                            'updated_at' => self::timestamp($titleRow->updated_at),
                            'priority' => $basePriority + 1,
                        ];
                    }
                }

                $descRow = $rows->get('meta_description');
                if ($descRow && (! $descRow->inherit_from_primary || $isPrimary)) {
                    $rawD = (string) ($descRow->value ?? '');
                    $cleanD = self::sanitizeText($rawD, $brandName);
                    if ($cleanD !== '') {
                        $descCandidates[] = [
                            'source' => 'tenant_settings',
                            'raw' => $rawD,
                            'clean' => $cleanD,
                            'is_custom' => ! self::isFactoryDefaultDescription($cleanD),
                            'has_temp_host' => SiteUrl::containsTemporaryHostingHost($rawD),
                            'updated_at' => self::timestamp($descRow->updated_at),
                            'priority' => $basePriority + 1,
                        ];
                    }
                }
            }
        } catch (Throwable) {
        }

        // Store C (Primary tenant only): global `settings` (`seo.default_title`, `seo.default_description`)
        if ($isPrimary) {
            try {
                if (Schema::hasTable('settings')) {
                    $rows = Setting::query()
                        ->whereIn('key', ['seo.default_title', 'seo.default_description'])
                        ->get()
                        ->keyBy('key');

                    $titleRow = $rows->get('seo.default_title');
                    if ($titleRow) {
                        $rawT = (string) ($titleRow->value ?? '');
                        $cleanT = self::sanitizeText($rawT, $brandName);
                        if ($cleanT !== '') {
                            $titleCandidates[] = [
                                'source' => 'settings',
                                'raw' => $rawT,
                                'clean' => $cleanT,
                                'is_custom' => ! self::isFactoryDefaultTitle($cleanT),
                                'has_temp_host' => SiteUrl::containsTemporaryHostingHost($rawT),
                                'updated_at' => self::timestamp($titleRow->updated_at),
                                'priority' => $basePriority + 2,
                            ];
                        }
                    }

                    $descRow = $rows->get('seo.default_description');
                    if ($descRow) {
                        $rawD = (string) ($descRow->value ?? '');
                        $cleanD = self::sanitizeText($rawD, $brandName);
                        if ($cleanD !== '') {
                            $descCandidates[] = [
                                'source' => 'settings',
                                'raw' => $rawD,
                                'clean' => $cleanD,
                                'is_custom' => ! self::isFactoryDefaultDescription($cleanD),
                                'has_temp_host' => SiteUrl::containsTemporaryHostingHost($rawD),
                                'updated_at' => self::timestamp($descRow->updated_at),
                                'priority' => $basePriority + 2,
                            ];
                        }
                    }
                }
            } catch (Throwable) {
            }
        }

        return [$titleCandidates, $descCandidates];
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     * @return array<string, mixed>|null
     */
    private static function pickWinner(array $candidates): ?array
    {
        if ($candidates === []) {
            return null;
        }

        $custom = array_values(array_filter(
            $candidates,
            static fn (array $c): bool => (bool) ($c['is_custom'] ?? false)
        ));

        if ($custom !== []) {
            usort($custom, static function (array $a, array $b): int {
                // Prefer clean rows without a raw temporary preview hostname over ones that had it
                $tempCmp = ((int) $a['has_temp_host']) <=> ((int) $b['has_temp_host']);
                if ($tempCmp !== 0) {
                    return $tempCmp;
                }

                // Prefer the most recently saved custom setting
                $tsCmp = ((int) $b['updated_at']) <=> ((int) $a['updated_at']);
                if ($tsCmp !== 0) {
                    return $tsCmp;
                }

                // Deterministic store precedence on timestamp tie
                return ((int) $a['priority']) <=> ((int) $b['priority']);
            });

            return $custom[0];
        }

        usort($candidates, static function (array $a, array $b): int {
            $tempCmp = ((int) $a['has_temp_host']) <=> ((int) $b['has_temp_host']);
            if ($tempCmp !== 0) {
                return $tempCmp;
            }

            return ((int) $a['priority']) <=> ((int) $b['priority']);
        });

        return $candidates[0];
    }

    private static function activeTenant(): ?Tenant
    {
        try {
            if (function_exists('tenant')) {
                $t = tenant();

                return $t instanceof Tenant ? $t : null;
            }
            if (app()->bound('tenant')) {
                $t = app('tenant');

                return $t instanceof Tenant ? $t : null;
            }
        } catch (Throwable) {
        }

        return null;
    }

    private static function resolveTenantId(?Tenant $tenant): int
    {
        if ($tenant instanceof Tenant) {
            return (int) $tenant->id;
        }
        try {
            if (function_exists('current_tenant_id')) {
                $id = (int) (current_tenant_id() ?: 0);
                if ($id > 0) {
                    return $id;
                }
            }
            if (Schema::hasTable('tenants')) {
                $primaryId = (int) (Tenant::query()->where('is_primary', true)->value('id') ?: 0);
                if ($primaryId > 0) {
                    return $primaryId;
                }
            }
        } catch (Throwable) {
        }

        return 1;
    }

    private static function findTenantForSync(?int $tenantId): ?Tenant
    {
        try {
            if (! Schema::hasTable('tenants')) {
                return null;
            }
            if ($tenantId !== null && $tenantId > 0) {
                return Tenant::query()->find($tenantId);
            }

            return Tenant::query()->where('is_primary', true)->first();
        } catch (Throwable) {
            return null;
        }
    }

    private static function timestamp(mixed $value): int
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }
        if (is_string($value) && trim($value) !== '') {
            $parsed = strtotime($value);

            return $parsed !== false ? $parsed : 0;
        }

        return 0;
    }
}
