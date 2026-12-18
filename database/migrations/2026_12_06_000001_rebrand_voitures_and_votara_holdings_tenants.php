<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use App\Models\Setting;
use App\Support\RemitovaBrandCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent rebrand migration:
 *  - Sets primary site brand to `voitures.co.ke` & trading/legal entity to `Votara Holdings Limited`
 *  - Ensures `brand.company_legal_name` and `brand.registration_number` exist in `settings`
 *  - Updates all 22 African country records, tenants, tenant_domains, and tenant_branding to
 *    authoritative commercial `voitures.<tld>` domains + pre-branded light/dark SVG logos & favicons
 *  - Strictly preserves custom admin-saved registration numbers, phones, API keys, custom domains
 *    (including `motors.2bd.net`), and custom uploaded `/uploads/...` logos.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $markets = RemitovaBrandCatalog::markets();

        // 1. Global Settings table (non-destructive: only inserts missing keys or replaces legacy Kenya Auto Deals defaults)
        if (Schema::hasTable('settings')) {
            $keLogos = RemitovaBrandCatalog::logoPaths('KE');

            $upsertIfLegacy = static function (
                string $key,
                string $group,
                string $value,
                string $label,
                string $description,
                callable $shouldReplace,
                bool $isPublic = true
            ) use ($now): void {
                $existing = DB::table('settings')->where('key', $key)->first();
                if (! $existing) {
                    DB::table('settings')->insert([
                        'group' => $group,
                        'key' => $key,
                        'value' => $value,
                        'type' => 'string',
                        'is_encrypted' => false,
                        'is_public' => $isPublic,
                        'label' => $label,
                        'description' => $description,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    return;
                }
                $cur = trim((string) ($existing->value ?? ''));
                if ($shouldReplace($cur)) {
                    DB::table('settings')->where('id', $existing->id)->update([
                        'value' => $value,
                        'updated_at' => $now,
                    ]);
                }
            };

            $isLegacyBrand = static fn (string $v): bool => $v === ''
                || stripos($v, 'kenya auto deals') !== false
                || stripos($v, 'kenyaautodeals') !== false;

            $isLegacyLogo = static fn (string $v): bool => $v === ''
                || $v === '/images/logo.png'
                || $v === 'images/logo.png';

            $upsertIfLegacy('general.site_name', 'general', RemitovaBrandCatalog::PRIMARY_BRAND_NAME, 'Site Name', 'Public brand name displayed in navbar, footer & emails', $isLegacyBrand);
            $upsertIfLegacy('brand.trade_name', 'brand', RemitovaBrandCatalog::PRIMARY_BRAND_NAME, 'Trade / Brand Name', 'Website display brand name (e.g. voitures.co.ke)', $isLegacyBrand);
            $upsertIfLegacy('brand.company_legal_name', 'brand', RemitovaBrandCatalog::LEGAL_COMPANY_NAME, 'Trading / Legal Company Name', 'Displayed automatically in website footer, emails & PDF receipts', $isLegacyBrand);
            $upsertIfLegacy('brand.registration_number', 'brand', '', 'Company Registration Number', 'Official BRS / CR12 registration number displayed in website footer', static fn (string $v): bool => false);
            $upsertIfLegacy('brand.logo_path', 'brand', $keLogos['light'], 'Light Background Logo Path', 'Default header/document logo', $isLegacyLogo);
            $upsertIfLegacy('brand.logo_dark_path', 'brand', $keLogos['dark'], 'Dark Background Logo Path', 'Default footer/sidebar logo', $isLegacyLogo);
            $upsertIfLegacy('brand.favicon_path', 'brand', RemitovaBrandCatalog::PRIMARY_FAVICON_PATH, 'Favicon Path', 'Browser tab & PWA icon', static fn (string $v): bool => $v === '');

            // Update legacy kenyaautodeals URLs/emails/copy only when still on old placeholder values
            $upsertIfLegacy('general.app_url', 'general', 'https://'.RemitovaBrandCatalog::PRIMARY_DOMAIN, 'Website URL / Domain', 'Primary canonical domain URL', static fn (string $v): bool => stripos($v, 'kenyaautodeals') !== false);
            $upsertIfLegacy('general.email', 'general', 'info@'.RemitovaBrandCatalog::PRIMARY_DOMAIN, 'Support Email', 'Public contact email address', static fn (string $v): bool => strtolower($v) === 'info@kenyaautodeals.co.ke');
            $upsertIfLegacy('smtp.from_name', 'smtp', RemitovaBrandCatalog::PRIMARY_BRAND_NAME, 'From Name', 'Sender display name', static fn (string $v): bool => strcasecmp($v, 'Kenya Auto Deals') === 0, false);
            $upsertIfLegacy('email_branding.company_name', 'email_branding', RemitovaBrandCatalog::LEGAL_COMPANY_NAME, 'Email Company Name', 'Company legal name in transactional email headers/footers', $isLegacyBrand);
            $upsertIfLegacy('pdf_branding.company_name', 'pdf_branding', RemitovaBrandCatalog::LEGAL_COMPANY_NAME, 'PDF Company Name', 'Company legal name in official PDF receipts', $isLegacyBrand);

            foreach (['footer.copyright', 'email_branding.copyright_text', 'email_branding.footer_sentences'] as $copyKey) {
                $row = DB::table('settings')->where('key', $copyKey)->first();
                if ($row && stripos((string) ($row->value ?? ''), 'kenya auto deals') !== false) {
                    $newVal = $copyKey === 'footer.copyright'
                        ? ''
                        : str_ireplace(
                            ['Kenya Auto Deals Ltd', 'Kenya Auto Deals Limited', 'Kenya Auto Deals'],
                            [RemitovaBrandCatalog::LEGAL_COMPANY_NAME, RemitovaBrandCatalog::LEGAL_COMPANY_NAME, RemitovaBrandCatalog::PRIMARY_BRAND_NAME],
                            (string) $row->value
                        );
                    DB::table('settings')->where('id', $row->id)->update(['value' => $newVal, 'updated_at' => $now]);
                }
            }

            $careersEmail = DB::table('settings')->where('key', 'careers.contact_email')->first();
            if ($careersEmail && stripos((string) ($careersEmail->value ?? ''), 'kenyaautodeals') !== false) {
                DB::table('settings')->where('id', $careersEmail->id)->update([
                    'value' => 'careers@'.RemitovaBrandCatalog::PRIMARY_DOMAIN,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Countries table: authoritative commercial ccTLD per country
        if (Schema::hasTable('countries')) {
            foreach ($markets as $code => $m) {
                DB::table('countries')
                    ->where('code', $code)
                    ->update([
                        'suggested_domain' => $m['domain'],
                        'updated_at' => $now,
                    ]);
            }
        }

        // 3. Tenants, Tenant Domains, Tenant Branding & Tenant Settings (all 22 country tenants)
        if (Schema::hasTable('tenants')) {
            foreach ($markets as $code => $m) {
                $tenant = DB::table('tenants')
                    ->where('slug', $m['slug'])
                    ->orWhere(static function ($q) use ($code): void {
                        $q->where('country_code', $code)
                            ->where(static function ($q2): void {
                                $q2->where('is_primary', true)
                                    ->orWhere('primary_domain', 'like', '%kenyaautodeals%');
                            });
                    })
                    ->first();

                if (! $tenant) {
                    continue;
                }

                $targetDomain = $m['domain'];
                $isLegacyTenantName = trim((string) ($tenant->name ?? '')) === ''
                    || strcasecmp((string) $tenant->name, 'Kenya Auto Deals') === 0
                    || str_ends_with(strtolower(trim((string) $tenant->name)), ' auto deals');
                $isLegacyDomain = trim((string) ($tenant->primary_domain ?? '')) === ''
                    || stripos((string) $tenant->primary_domain, 'kenyaautodeals') !== false;

                $existingAliases = json_decode((string) ($tenant->additional_domains_json ?? '[]'), true);
                if (! is_array($existingAliases)) {
                    $existingAliases = [];
                }
                $filteredAliases = array_values(array_filter(
                    $existingAliases,
                    static fn ($d): bool => is_string($d) && trim($d) !== '' && stripos($d, 'kenyaautodeals') === false && strtolower(trim($d)) !== $targetDomain
                ));
                $mergedAliases = array_values(array_unique(array_merge($filteredAliases, $m['aliases'])));

                $tenantUpdates = [
                    'additional_domains_json' => json_encode($mergedAliases, JSON_UNESCAPED_SLASHES),
                    'updated_at' => $now,
                ];
                if ($isLegacyTenantName) {
                    $tenantUpdates['name'] = $targetDomain;
                }
                if ($isLegacyDomain) {
                    // Ensure no other tenant already holds this domain before updating unique column
                    $conflict = DB::table('tenants')
                        ->where('primary_domain', $targetDomain)
                        ->where('id', '!=', $tenant->id)
                        ->exists();
                    if (! $conflict) {
                        $tenantUpdates['primary_domain'] = $targetDomain;
                    }
                }

                DB::table('tenants')->where('id', $tenant->id)->update($tenantUpdates);

                // 3a. tenant_domains (primary + ready-to-point alias domains)
                if (Schema::hasTable('tenant_domains')) {
                    $isPrimaryTenant = (bool) $tenant->is_primary;
                    $activeStatus = ($tenant->status === 'active') ? 'active' : 'pending';

                    // Demote legacy kenyaautodeals.* primary row for this tenant
                    DB::table('tenant_domains')
                        ->where('tenant_id', $tenant->id)
                        ->where('domain', 'like', '%kenyaautodeals%')
                        ->update([
                            'is_primary' => false,
                            'dns_target' => RemitovaBrandCatalog::PRIMARY_DOMAIN,
                            'updated_at' => $now,
                        ]);

                    $domRow = DB::table('tenant_domains')->where('domain', $targetDomain)->first();
                    if (! $domRow) {
                        DB::table('tenant_domains')->insert([
                            'tenant_id' => $tenant->id,
                            'domain' => $targetDomain,
                            'is_primary' => true,
                            'ssl_status' => $isPrimaryTenant ? 'issued' : 'pending',
                            'dns_verified' => $isPrimaryTenant,
                            'dns_verified_at' => $isPrimaryTenant ? $now : null,
                            'dns_target' => RemitovaBrandCatalog::PRIMARY_DOMAIN,
                            'status' => $activeStatus,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } elseif ((int) $domRow->tenant_id === (int) $tenant->id) {
                        DB::table('tenant_domains')->where('id', $domRow->id)->update([
                            'is_primary' => true,
                            'dns_target' => RemitovaBrandCatalog::PRIMARY_DOMAIN,
                            'updated_at' => $now,
                        ]);
                    }

                    $normPrimary = strtolower((string) preg_replace('/^www\./i', '', trim($targetDomain)));
                    foreach ($m['aliases'] as $alias) {
                        $normAlias = strtolower((string) preg_replace('/^www\./i', '', trim((string) $alias)));
                        if ($normAlias === '' || $normAlias === $normPrimary || in_array($normAlias, ['localhost', '127.0.0.1'], true)) {
                            continue;
                        }
                        if (! DB::table('tenant_domains')->where('domain', $normAlias)->exists()) {
                            DB::table('tenant_domains')->insert([
                                'tenant_id' => $tenant->id,
                                'domain' => $normAlias,
                                'is_primary' => false,
                                'ssl_status' => $isPrimaryTenant ? 'issued' : 'pending',
                                'dns_verified' => $isPrimaryTenant,
                                'dns_verified_at' => $isPrimaryTenant ? $now : null,
                                'dns_target' => RemitovaBrandCatalog::PRIMARY_DOMAIN,
                                'status' => $activeStatus,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }
                    }

                    // Keep dns_target pointing to voitures.co.ke for any pending rows still targeting kenyaautodeals.co.ke
                    DB::table('tenant_domains')
                        ->where('tenant_id', $tenant->id)
                        ->where('dns_target', 'kenyaautodeals.co.ke')
                        ->update(['dns_target' => RemitovaBrandCatalog::PRIMARY_DOMAIN, 'updated_at' => $now]);
                }

                // 3b. tenant_branding (logos, palette, brand name, Votara Holdings Limited legal entity)
                if (Schema::hasTable('tenant_branding')) {
                    $logos = RemitovaBrandCatalog::logoPaths($code);
                    $ccLower = strtolower($code);
                    $tb = DB::table('tenant_branding')->where('tenant_id', $tenant->id)->first();
                    if ($tb) {
                        $tbUpdates = [];
                        $curBrand = trim((string) ($tb->brand_name ?? ''));
                        if ($curBrand === '' || strcasecmp($curBrand, 'Kenya Auto Deals') === 0 || str_ends_with(strtolower($curBrand), ' auto deals')) {
                            $tbUpdates['brand_name'] = $targetDomain;
                        }
                        $curLegal = trim((string) ($tb->legal_entity_name ?? ''));
                        if ($curLegal === '' || stripos($curLegal, 'auto deals') !== false) {
                            $tbUpdates['legal_entity_name'] = RemitovaBrandCatalog::LEGAL_COMPANY_NAME;
                        }
                        $curLogo = trim((string) ($tb->logo_path ?? ''));
                        if ($curLogo === '' || $curLogo === '/images/logo.png') {
                            $tbUpdates['logo_path'] = $logos['light'];
                        }
                        $curDark = trim((string) ($tb->logo_dark_path ?? ''));
                        if ($curDark === '' || $curDark === '/images/logo.png') {
                            $tbUpdates['logo_dark_path'] = $logos['dark'];
                        }
                        if (trim((string) ($tb->favicon_path ?? '')) === '') {
                            $tbUpdates['favicon_path'] = $logos['favicon'];
                        }
                        $curSender = trim((string) ($tb->email_sender_name ?? ''));
                        if ($curSender === '' || stripos($curSender, 'auto deals') !== false) {
                            $tbUpdates['email_sender_name'] = $targetDomain;
                        }
                        if (stripos((string) ($tb->email_sender_address ?? ''), 'kenyaautodeals') !== false) {
                            $tbUpdates['email_sender_address'] = "noreply@{$targetDomain}";
                        }
                        if (stripos((string) ($tb->support_email ?? ''), 'kenyaautodeals') !== false) {
                            $tbUpdates['support_email'] = "support@{$targetDomain}";
                        }
                        if (str_ends_with(strtoupper(trim((string) ($tb->sms_sender_id ?? ''))), 'AUTO')) {
                            $tbUpdates['sms_sender_id'] = $m['sms_sender'];
                        }
                        if (stripos((string) ($tb->social_links_json ?? ''), 'autodeals') !== false) {
                            $tbUpdates['social_links_json'] = json_encode([
                                'facebook' => "https://facebook.com/voitures{$ccLower}",
                                'instagram' => "https://instagram.com/voitures{$ccLower}",
                                'twitter' => "https://x.com/voitures{$ccLower}",
                            ], JSON_UNESCAPED_SLASHES);
                        }
                        if ($tbUpdates !== []) {
                            $tbUpdates['primary_color'] = $tb->primary_color ?: $m['primary'];
                            $tbUpdates['secondary_color'] = $m['secondary'];
                            $tbUpdates['accent_color'] = $m['accent'];
                            $tbUpdates['updated_at'] = $now;
                            DB::table('tenant_branding')->where('id', $tb->id)->update($tbUpdates);
                        }
                    }
                }

                // 3c. tenant_settings legacy app_url
                if (Schema::hasTable('tenant_settings')) {
                    DB::table('tenant_settings')
                        ->where('tenant_id', $tenant->id)
                        ->where('group', 'general')
                        ->where('key', 'app_url')
                        ->where('value', 'like', '%kenyaautodeals%')
                        ->update([
                            'value' => "https://{$targetDomain}",
                            'updated_at' => $now,
                        ]);
                }
            }
        }

        // 4. Immediately invalidate in-memory & file/driver settings cache so live sites pick up changes right away
        try {
            if (class_exists(Setting::class) && method_exists(Setting::class, 'clearCache')) {
                Setting::clearCache();
            }
            Cache::forget('kad_db_settings_map');
        } catch (\Throwable) {
            // Safe no-op during early CLI migration runs
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: branding changes are managed via Admin → Settings → Brand & Tenants.
    }
};
