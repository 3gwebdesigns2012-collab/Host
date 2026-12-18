<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use App\Support\SiteUrl;
use App\Support\RemitovaBrandCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cleans stale legacy domains (`kenyaautodeals.co.ke`, `motors.2bd.net`) and legacy
 * `Kenya Auto Deals` metadata across primary site settings, `seo_settings`, `addon_settings`,
 * and primary-only `tenant_settings` rows so URLs resolve dynamically from the active host.
 *
 * Non-primary multi-tenant domain settings are strictly preserved untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // Resolve primary tenant ID without altering any non-primary tenant
        $primaryTenantId = null;
        $primaryDomain = RemitovaBrandCatalog::PRIMARY_DOMAIN;
        if (Schema::hasTable('tenants')) {
            $primary = DB::table('tenants')->where('is_primary', true)->first();
            if ($primary) {
                $primaryTenantId = (int) $primary->id;
                $cand = SiteUrl::normalizeHost((string) ($primary->primary_domain ?? ''), true);
                if ($cand !== '' && ! SiteUrl::isLegacyDomain($cand) && ! SiteUrl::isLocalHost($cand) && ! SiteUrl::isTemporaryHostingDomain($cand)) {
                    $primaryDomain = $cand;
                }
            }
        }

        // If running on a live non-local HTTP host (via DeploymentUpgradeService auto-upgrade), prefer it
        // unless it is a temporary hosting preview domain (e.g. *.hostingersite.com).
        $reqOrigin = SiteUrl::requestBaseUrl();
        if ($reqOrigin !== null && ! SiteUrl::isLocalHost($reqOrigin) && ! SiteUrl::isLegacyDomain($reqOrigin) && ! SiteUrl::isTemporaryHostingDomain($reqOrigin)) {
            $primaryHost = SiteUrl::normalizeHost($reqOrigin, true);
            $primaryUrl = rtrim($reqOrigin, '/');
        } else {
            $envUrl = trim((string) config('app.url', ''));
            if (SiteUrl::isValidHttpUrl($envUrl) && ! SiteUrl::isLegacyDomain($envUrl) && ! SiteUrl::isLocalHost($envUrl) && ! SiteUrl::isTemporaryHostingDomain($envUrl)) {
                $primaryHost = SiteUrl::normalizeHost($envUrl, true);
                $primaryUrl = rtrim($envUrl, '/');
            } else {
                $primaryHost = $primaryDomain;
                $primaryUrl = 'https://'.$primaryDomain;
            }
        }

        $legacyAutoEmails = [
            'noreply@kenyaautodeals.co.ke' => "noreply@{$primaryHost}",
            'no-reply@kenyaautodeals.co.ke' => "noreply@{$primaryHost}",
            'info@kenyaautodeals.co.ke' => "info@{$primaryHost}",
            'support@kenyaautodeals.co.ke' => "support@{$primaryHost}",
            'security@kenyaautodeals.co.ke' => "security@{$primaryHost}",
            'imports@kenyaautodeals.co.ke' => "imports@{$primaryHost}",
            'press@kenyaautodeals.co.ke' => "press@{$primaryHost}",
            'sales@kenyaautodeals.co.ke' => "sales@{$primaryHost}",
            'noreply@motors.2bd.net' => "noreply@{$primaryHost}",
            'info@motors.2bd.net' => "info@{$primaryHost}",
            'support@motors.2bd.net' => "support@{$primaryHost}",
            'security@motors.2bd.net' => "security@{$primaryHost}",
        ];

        // 1. Clean primary global `settings` table
        if (Schema::hasTable('settings')) {
            $urlKeys = ['general.app_url', 'email_branding.website'];
            foreach ($urlKeys as $key) {
                $row = DB::table('settings')->where('key', $key)->first();
                if ($row && SiteUrl::isLegacyDomain((string) ($row->value ?? ''))) {
                    DB::table('settings')->where('id', $row->id)->update([
                        'value' => $primaryUrl,
                        'updated_at' => $now,
                    ]);
                }
            }

            // Convert legacy OAuth redirect URIs to dynamic {url} placeholder
            foreach (['google', 'facebook', 'apple'] as $provider) {
                $key = "social.{$provider}_redirect_uri";
                $row = DB::table('settings')->where('key', $key)->first();
                $val = trim((string) ($row->value ?? ''));
                if ($row && $val !== '' && SiteUrl::isLegacyDomain($val)) {
                    DB::table('settings')->where('id', $row->id)->update([
                        'value' => "{url}/auth/{$provider}/callback",
                        'updated_at' => $now,
                    ]);
                }
            }

            // Convert legacy Sitemap lines in seo.robots_txt to dynamic {url} placeholder
            $robotsRow = DB::table('settings')->where('key', 'seo.robots_txt')->first();
            if ($robotsRow && is_string($robotsRow->value) && preg_match('#https?://(?:www\.)?(?:kenyaautodeals\.co\.ke|motors\.2bd\.net)#i', $robotsRow->value)) {
                $updatedRobots = (string) preg_replace(
                    '#https?://(?:www\.)?(?:kenyaautodeals\.co\.ke|motors\.2bd\.net)#i',
                    '{url}',
                    $robotsRow->value
                );
                DB::table('settings')->where('id', $robotsRow->id)->update([
                    'value' => $updatedRobots,
                    'updated_at' => $now,
                ]);
            }

            // Clean legacy SEO title suffix & twitter handle
            $suffixRow = DB::table('settings')->where('key', 'seo.site_title_suffix')->first();
            if ($suffixRow && stripos((string) ($suffixRow->value ?? ''), 'kenya auto deals') !== false) {
                DB::table('settings')->where('id', $suffixRow->id)->update([
                    'value' => " | {$primaryHost}",
                    'updated_at' => $now,
                ]);
            }
            $twRow = DB::table('settings')->where('key', 'seo.twitter_handle')->first();
            if ($twRow && strtolower(trim((string) ($twRow->value ?? ''))) === '@kenyaautodeals') {
                $handle = '@'.(preg_replace('/[^a-z0-9]/i', '', explode('.', $primaryHost)[0] ?? '') ?: 'voitures');
                DB::table('settings')->where('id', $twRow->id)->update([
                    'value' => $handle,
                    'updated_at' => $now,
                ]);
            }

            // Replace default legacy system emails (leaves explicit custom addresses untouched)
            $emailKeys = [
                'brand.email_primary',
                'brand.email_support',
                'brand.email_noreply',
                'general.email',
                'email_branding.email',
                'mail.from_address',
                'smtp.from_address',
                'security.policy_email',
            ];
            foreach ($emailKeys as $key) {
                $row = DB::table('settings')->where('key', $key)->first();
                $low = strtolower(trim((string) ($row->value ?? '')));
                if ($row && isset($legacyAutoEmails[$low])) {
                    DB::table('settings')->where('id', $row->id)->update([
                        'value' => $legacyAutoEmails[$low],
                        'updated_at' => $now,
                    ]);
                }
            }

            // Replace legacy brand names in mail/smtp/site labels
            $nameKeys = ['general.site_name', 'smtp.from_name', 'mail.from_name'];
            foreach ($nameKeys as $key) {
                $row = DB::table('settings')->where('key', $key)->first();
                $low = strtolower(trim((string) ($row->value ?? '')));
                if ($row && in_array($low, ['kenya auto deals', 'kenya auto deals limited', 'kenya auto deals ltd'], true)) {
                    DB::table('settings')->where('id', $row->id)->update([
                        'value' => $primaryHost,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // 2. Clean `seo_settings` ONLY for global / primary tenant (non-primary tenants untouched)
        if (Schema::hasTable('seo_settings')) {
            $hasTenantId = Schema::hasColumn('seo_settings', 'tenant_id');
            $hasOgTitle = Schema::hasColumn('seo_settings', 'og_title');
            $hasOgDesc = Schema::hasColumn('seo_settings', 'og_description');
            $hasCanonical = Schema::hasColumn('seo_settings', 'canonical_url');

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
                $replaceBrand = static function (?string $val) use ($primaryHost): ?string {
                    if ($val === null || $val === '') {
                        return $val;
                    }
                    $next = str_ireplace('Kenya Auto Deals Limited', RemitovaBrandCatalog::LEGAL_COMPANY_NAME, $val);
                    $next = str_ireplace('Kenya Auto Deals Ltd', RemitovaBrandCatalog::LEGAL_COMPANY_NAME, $next);
                    $next = str_ireplace('Kenya Auto Deals', $primaryHost, $next);

                    return $next;
                };

                foreach (['label', 'meta_title', 'meta_description', 'meta_keywords'] as $col) {
                    $orig = $row->{$col} ?? null;
                    $next = $replaceBrand(is_string($orig) ? $orig : null);
                    if ($next !== $orig) {
                        $updates[$col] = $next;
                    }
                }
                if ($hasOgTitle) {
                    $orig = $row->og_title ?? null;
                    $next = $replaceBrand(is_string($orig) ? $orig : null);
                    if ($next !== $orig) {
                        $updates['og_title'] = $next;
                    }
                }
                if ($hasOgDesc) {
                    $orig = $row->og_description ?? null;
                    $next = $replaceBrand(is_string($orig) ? $orig : null);
                    if ($next !== $orig) {
                        $updates['og_description'] = $next;
                    }
                }
                if ($hasCanonical && is_string($row->canonical_url ?? null) && SiteUrl::isLegacyDomain($row->canonical_url)) {
                    $updates['canonical_url'] = (string) preg_replace(
                        '#https?://(?:www\.)?(?:kenyaautodeals\.co\.ke|motors\.2bd\.net)#i',
                        $primaryUrl,
                        $row->canonical_url
                    );
                }

                if ($updates !== []) {
                    $updates['updated_at'] = $now;
                    DB::table('seo_settings')->where('id', $row->id)->update($updates);
                }
            }
        }

        // 3. Clean `addon_settings.base_domain` legacy defaults
        if (Schema::hasTable('addon_settings') && Schema::hasColumn('addon_settings', 'base_domain')) {
            DB::table('addon_settings')
                ->whereIn('base_domain', ['kenyaautodeals.co.ke', 'www.kenyaautodeals.co.ke', 'motors.2bd.net', 'www.motors.2bd.net'])
                ->update(['base_domain' => $primaryHost, 'updated_at' => $now]);
        }

        // 4. Clean PRIMARY tenant `tenant_settings` ONLY (leave all non-primary tenants 100% untouched)
        if ($primaryTenantId !== null && Schema::hasTable('tenant_settings')) {
            $primaryRows = DB::table('tenant_settings')->where('tenant_id', $primaryTenantId)->get();
            foreach ($primaryRows as $tRow) {
                $val = trim((string) ($tRow->value ?? ''));
                $low = strtolower($val);
                if ($tRow->group === 'general' && $tRow->key === 'app_url' && SiteUrl::isLegacyDomain($val)) {
                    DB::table('tenant_settings')->where('id', $tRow->id)->update(['value' => $primaryUrl, 'updated_at' => $now]);
                } elseif (isset($legacyAutoEmails[$low])) {
                    DB::table('tenant_settings')->where('id', $tRow->id)->update(['value' => $legacyAutoEmails[$low], 'updated_at' => $now]);
                } elseif ($tRow->group === 'seo' && $tRow->key === 'robots_txt' && preg_match('#https?://(?:www\.)?(?:kenyaautodeals\.co\.ke|motors\.2bd\.net)#i', $val)) {
                    $cleaned = (string) preg_replace('#https?://(?:www\.)?(?:kenyaautodeals\.co\.ke|motors\.2bd\.net)#i', '{url}', $val);
                    DB::table('tenant_settings')->where('id', $tRow->id)->update(['value' => $cleaned, 'updated_at' => $now]);
                }
            }
        }

        // 5. Update SCAM_FAKE_ESCROW_LINK fraud rule so active/voitures domains aren't flagged as external phishing
        if (Schema::hasTable('fraud_rules') && Schema::hasColumn('fraud_rules', 'code') && Schema::hasColumn('fraud_rules', 'pattern')) {
            $escrowRule = DB::table('fraud_rules')->where('code', 'SCAM_FAKE_ESCROW_LINK')->first();
            if ($escrowRule && is_string($escrowRule->pattern) && ! str_contains($escrowRule->pattern, $primaryHost)) {
                $hostEsc = preg_quote($primaryHost, '/');
                DB::table('fraud_rules')->where('id', $escrowRule->id)->update([
                    'pattern' => '/https?:\/\/(?!(?:www\.)?(?:'.$hostEsc.'|voitures\.[a-z.]+|kenyaautodeals\.co\.ke|motors\.2bd\.net))[^\s]*(pay|mpesa|escrow|verify|kra-login|ntsa-pay)/i',
                    'updated_at' => $now,
                ]);
            }
        }

        // 6. Flush branding / view / tenant settings caches
        try {
            Cache::forget('kad_global_view_settings_v1');
            Cache::forget('branding_site_config');
            if ($primaryTenantId !== null) {
                Cache::forget("tenant:{$primaryTenantId}:settings");
                Cache::forget("tenant:{$primaryTenantId}:branding");
            }
        } catch (\Throwable) {
        }
    }

    public function down(): void
    {
        // Non-destructive domain & SEO cleanup migration
    }
};
