<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

use App\Models\Setting;

/**
 * Resolves admin-editable DB branding for ALL transactional emails and PDF documents
 * (3-column header: contacts, logo, office location in admin-defined order; footer links,
 * sentences, unsubscribe link, digital signature & official stamp data URIs for DomPDF).
 */
class BrandingConfig
{
    public const DEFAULT_HEADER_ORDER = ['contacts', 'logo', 'location'];

    public const DEFAULT_FOOTER_ORDER = ['about', 'links', 'unsubscribe', 'copyright'];

    /**
     * Master site-wide brand identity strictly from database settings (zero hardcoded phones/emails).
     *
     * @return array<string, mixed>
     */
    public static function site(): array
    {
        $rawSiteName = trim((string) Setting::getValue('general.site_name', ''));
        $rawTradeName = trim((string) Setting::getValue('brand.trade_name', ''));
        $siteName = ($rawSiteName !== '' && ! SiteUrl::isTemporaryHostingDomain($rawSiteName))
            ? $rawSiteName
            : '';
        $tradeName = ($rawTradeName !== '' && ! SiteUrl::isTemporaryHostingDomain($rawTradeName))
            ? $rawTradeName
            : $siteName;
        $legalName = trim((string) Setting::getValue('brand.company_legal_name', ''));

        $phonePrimary = trim((string) (
            Setting::getValue('brand.phone_primary', '')
            ?: Setting::getValue('general.phone', '')
            ?: Setting::getValue('email_branding.phone', '')
        ));
        $whatsapp = trim((string) (
            Setting::getValue('brand.whatsapp_number', '')
            ?: Setting::getValue('email_branding.whatsapp', '')
            ?: $phonePrimary
        ));
        $waDigits = preg_replace('/\D+/', '', $whatsapp) ?? '';
        if (str_starts_with($waDigits, '0') && strlen($waDigits) === 10) {
            $waDigits = '254'.substr($waDigits, 1);
        }

        $emailPrimary = trim((string) (
            Setting::getValue('brand.email_primary', '')
            ?: Setting::getValue('general.email', '')
            ?: Setting::getValue('email_branding.email', '')
        ));
        $emailNoReply = trim((string) (
            Setting::getValue('brand.email_noreply', '')
            ?: $emailPrimary
        ));
        $emailSupport = trim((string) (
            Setting::getValue('brand.email_support', '')
            ?: Setting::getValue('general.email', '')
            ?: $emailPrimary
        ));
        $emailSales = trim((string) Setting::getValue('brand.email_sales', '') ?: $emailPrimary);
        $emailDpo = trim((string) Setting::getValue('brand.email_dpo', '') ?: $emailSupport);

        $appUrl = rtrim((string) config('app.url', ''), '/');
        $logo = trim((string) Setting::getValue('brand.logo_path', '/images/logos/remitova-logo.png'));
        $logoDark = trim((string) Setting::getValue('brand.logo_dark_path', '/images/logos/remitova-logo-dark.png'));
        $favicon = trim((string) Setting::getValue('brand.favicon_path', '/images/logos/remitova-favicon.svg'));
        $ogImage = trim((string) Setting::getValue('seo.default_og_image', '/images/remitova-og.jpg'));

        $socials = [
            'facebook' => trim((string) Setting::getValue('social.facebook', '')),
            'twitter' => trim((string) Setting::getValue('social.twitter', '')),
            'instagram' => trim((string) Setting::getValue('social.instagram', '')),
            'tiktok' => trim((string) Setting::getValue('social.tiktok', '')),
            'youtube' => trim((string) Setting::getValue('social.youtube', '')),
            'linkedin' => trim((string) Setting::getValue('social.linkedin', '')),
            'whatsapp' => trim((string) Setting::getValue('social.whatsapp_channel', '')),
            'telegram' => trim((string) Setting::getValue('social.telegram', '')),
        ];

        $base = [
            'site_name' => $siteName,
            'trade_name' => $tradeName,
            'company_legal_name' => $legalName,
            'registration_number' => trim((string) Setting::getValue('brand.registration_number', '')),
            'kra_pin' => trim((string) Setting::getValue('brand.kra_pin', '')),
            'vat_number' => trim((string) Setting::getValue('brand.vat_number', '')),
            'dpo_registration_no' => trim((string) Setting::getValue('brand.dpo_registration_no', '')),
            'founded_year' => trim((string) Setting::getValue('brand.founded_year', '')),
            'tagline' => trim((string) Setting::getValue('brand.tagline', '')),
            'primary_color' => trim((string) Setting::getValue('brand.primary_color', '#0b1325')),
            'secondary_color' => trim((string) Setting::getValue('brand.secondary_color', '#1e293b')),
            'accent_color' => trim((string) Setting::getValue('brand.accent_color', '#2563eb')),
            'logo_path' => $logo,
            'logo_dark_path' => $logoDark,
            'favicon_path' => $favicon,
            'og_image_path' => $ogImage,
            'phone_primary' => $phonePrimary,
            'phone_tel' => preg_replace('/[^\d\+]/', '', $phonePrimary) ?: '',
            'phone_secondary' => trim((string) Setting::getValue('brand.phone_secondary', '')),
            'phone_support' => trim((string) Setting::getValue('brand.phone_support', '') ?: $phonePrimary),
            'whatsapp_number' => $waDigits,
            'whatsapp_digits' => $waDigits,
            'currency_code' => function_exists('tenant_currency') ? tenant_currency() : 'USD',
            'country_name' => '',
            'email_primary' => $emailPrimary,
            'email_noreply' => $emailNoReply,
            'email_support' => $emailSupport,
            'email_sales' => $emailSales,
            'email_dpo' => $emailDpo,
            'admin_alert_email' => trim((string) Setting::getValue('brand.admin_alert_email', '')) ?: $emailPrimary,
            'physical_address' => $physAddr = trim((string) (
                Setting::getValue('brand.physical_address', '')
                ?: Setting::getValue('general.address', '')
                ?: Setting::getValue('email_branding.office_address', '')
            )),
            'address_physical' => $physAddr,
            'postal_address' => trim((string) Setting::getValue('brand.postal_address', '')),
            'maps_url' => trim((string) Setting::getValue('brand.maps_url', '')),
            'county' => $countyVal = trim((string) Setting::getValue('brand.county', '')),
            'city' => $countyVal,
            'working_hours' => $workHrs = trim((string) Setting::getValue('brand.working_hours', '')),
            'business_hours' => $workHrs,
            'mpesa_paybill' => trim((string) Setting::getValue('brand.mpesa_paybill', '')),
            'mpesa_account' => trim((string) Setting::getValue('brand.mpesa_account', '')),
            'bank_details' => trim((string) Setting::getValue('brand.bank_details', '')),
            'about_short' => trim((string) Setting::getValue('brand.about_short', '')),
            'footer_col1_note' => trim((string) Setting::getValue('footer.col1_note', '')),
            'footer_col2_title' => trim((string) Setting::getValue('footer.col2_title', '')),
            'footer_col2_links' => trim((string) Setting::getValue('footer.col2_links', '')),
            'footer_col3_title' => trim((string) Setting::getValue('footer.col3_title', '')),
            'footer_col3_links' => trim((string) Setting::getValue('footer.col3_links', '')),
            'footer_col4_title' => trim((string) Setting::getValue('footer.col4_title', '')),
            'footer_col4_links' => trim((string) Setting::getValue('footer.col4_links', '')),
            'footer_row2_text' => trim((string) Setting::getValue('footer.row2_text', '')),
            'footer_copyright' => strtr(trim((string) Setting::getValue('footer.copyright', '')), ['{year}' => date('Y'), '{company}' => $legalName]),
            'socials' => $socials,
            'service_safety_enabled' => filter_var(Setting::getValue('service_safety.show_notice', '1'), FILTER_VALIDATE_BOOLEAN),
            'service_safety_notice' => trim((string) Setting::getValue('service_safety.notice_text', '')),
        ];

        // Multi-tenant white-label branding overlay when operating on an active tenant
        try {
            $activeTenant = app()->bound('tenant') ? app('tenant') : null;
            if ($activeTenant instanceof \App\Models\Tenant) {
                $base['tenant_slug'] = $activeTenant->slug;
                $base['tenant_domain'] = $activeTenant->primary_domain;
                $base['country_name'] = $activeTenant->country_name;
                $base['currency_code'] = function_exists('tenant_currency') ? tenant_currency() : ($activeTenant->default_currency ?: 'USD');
                // Always re-read so an admin save within the current request cycle cannot leave
                // a loaded tenant relation with stale legal/brand fields.
                $tb = \App\Models\TenantBranding::query()->where('tenant_id', $activeTenant->id)->first();
                if ($tb) {
                    $tenantBrandName = trim((string) $tb->brand_name);
                    if ($tenantBrandName === '' || strcasecmp($tenantBrandName, trim((string) $activeTenant->primary_domain)) === 0
                        || (preg_match('/^[a-z0-9.-]+\\.[a-z]{2,}$/i', $tenantBrandName) === 1 && ! str_contains($tenantBrandName, ' '))) {
                        $tenantBrandName = trim((string) ($activeTenant->name ?: $base['trade_name']));
                    }
                    $base['trade_name'] = $tenantBrandName;
                    $base['tagline'] = trim((string) $tb->tagline) ?: $base['tagline'];
                    $base['company_legal_name'] = trim((string) ($tb->legal_entity_name ?? '')) ?: trim((string) $activeTenant->name);
                    $base['registration_number'] = trim((string) ($tb->registration_number ?? ''));
                    $base['kra_pin'] = trim((string) ($tb->tax_pin ?? ''));
                    if (trim((string) ($tb->physical_address ?? '')) !== '') {
                        $base['physical_address'] = trim((string) $tb->physical_address);
                        $base['address_physical'] = $base['physical_address'];
                    }
                    if (trim((string) ($tb->postal_address ?? '')) !== '') {
                        $base['postal_address'] = trim((string) $tb->postal_address);
                    }
                    $base['logo_path'] = trim((string) $tb->logo_path) ?: $base['logo_path'];
                    $base['logo_dark_path'] = trim((string) $tb->logo_dark_path) ?: $base['logo_dark_path'];
                    $base['favicon_path'] = trim((string) $tb->favicon_path) ?: $base['favicon_path'];
                    $base['og_image_path'] = trim((string) $tb->og_image_path) ?: $base['og_image_path'];
                    $base['primary_color'] = trim((string) $tb->primary_color);
                    $base['secondary_color'] = trim((string) $tb->secondary_color);
                    $base['accent_color'] = trim((string) $tb->accent_color);
                    $base['brand_voice'] = trim((string) $tb->brand_voice);
                    $base['email_sender_name'] = trim((string) $tb->email_sender_name);
                    $base['email_sender_address'] = trim((string) $tb->email_sender_address);
                    $base['sms_sender_id'] = trim((string) $tb->sms_sender_id);
                    $base['support_email'] = trim((string) $tb->support_email) ?: $base['email_support'];
                }
            }
        } catch (\Throwable) {
        }

        $base['logo_url'] = self::assetUrl($base['logo_path']);
        $base['logo_dark_url'] = self::assetUrl($base['logo_dark_path']);
        $base['favicon_url'] = self::assetUrl($base['favicon_path']);
        $base['og_image_url'] = self::assetUrl($base['og_image_path']);
        $base['app_url'] = $appUrl;

        return $base;
    }

    public static function defaultFooterLinks(): array
    {
        $appUrl = rtrim((string) config('app.url', ''), '/');
        $raw = Setting::getValue('footer.col2_links', '');
        if (is_string($raw) && trim($raw) !== '') {
            $parsed = [];
            foreach (preg_split('/\r?\n/', trim($raw)) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                [$lbl, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
                if ($lbl !== '' && $url !== '') {
                    $parsed[] = ['label' => $lbl, 'url' => str_starts_with($url, 'http') ? $url : $appUrl.'/'.ltrim($url, '/')];
                }
            }
            if ($parsed !== []) {
                return $parsed;
            }
        }

        if (is_array($raw) && $raw !== []) {
            $out = [];
            foreach ($raw as $item) {
                if (! empty($item['label']) && ! empty($item['url'])) {
                    $out[] = ['label' => (string) $item['label'], 'url' => (string) $item['url']];
                }
            }
            if ($out !== []) {
                return $out;
            }
        }

        return [
            ['label' => 'IT Services', 'url' => $appUrl.'/services'],
            ['label' => 'Digital Specialists', 'url' => $appUrl.'/services'],
            ['label' => 'Trust & Security', 'url' => $appUrl.'/trust-center'],
            ['label' => 'Contact Support', 'url' => $appUrl.'/contact'],
            ['label' => 'Contact Us', 'url' => $appUrl.'/contact'],
            ['label' => 'Privacy Policy', 'url' => $appUrl.'/privacy-policy'],
        ];
    }

    public static function linksToLines(array $links): string
    {
        return implode("\n", array_map(
            static fn (array $l): string => ($l['label'] ?? '').' | '.($l['url'] ?? ''),
            $links
        ));
    }

    /**
     * Build a clean, descriptive, SEO-friendly `alt` attribute branded with the active company trade name
     * (never duplicates the brand name or leaks temporary preview hostnames).
     */
    public static function imageAlt(?string $subject, ?string $context = null, ?string $brandOverride = null): string
    {
        $brand = trim((string) ($brandOverride ?? ''));
        if ($brand === '') {
            try { $brand = SeoMetaResolver::safeBrandName(self::site()); }
            catch (\Throwable) { $brand = ''; }
        }
        $cleanSubject = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $subject)));
        $cleanContext = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $context)));
        $parts = array_values(array_filter([$cleanSubject, $cleanContext]));
        $description = implode(' — ', array_unique($parts));
        if ($brand !== '' && stripos($description, $brand) === false) {
            $description .= ($description !== '' ? ' | ' : '').$brand;
        }
        return mb_substr($description, 0, 250);
    }

    private static function assetUrl(?string $path): string
    {
        return self::publicAssetUrl($path);
    }

    public static function publicAssetUrl(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') return '';
        if (preg_match('#^https?://#i', $path)) return $path;
        return rtrim(SiteUrl::baseUrl(), '/').'/'.ltrim($path, '/');
    }

    public static function email(): array
    {
        $site = self::site();
        $get = static fn (string $key, mixed $default = '') => Setting::getValue('email_branding.'.$key, $default);
        $links = $get('footer_links', []);
        if (is_string($links)) {
            $decoded = json_decode($links, true);
            $links = is_array($decoded) ? $decoded : self::parseLinks($links, SiteUrl::baseUrl());
        }
        return array_merge($site, [
            'company_name' => (string) $get('company_name', $site['trade_name']),
            'tagline' => (string) $get('tagline', $site['tagline']),
            'primary_color' => (string) $get('primary_color', '#0b1325'),
            'accent_color' => (string) $get('accent_color', '#dc2626'),
            'contacts_title' => (string) $get('contacts_title', 'Contacts'),
            'phone' => (string) $get('phone', $site['phone_primary']),
            'whatsapp' => (string) $get('whatsapp', $site['whatsapp_number']),
            'email' => (string) $get('email', $site['email_primary']),
            'website' => (string) $get('website', SiteUrl::baseUrl()),
            'location_title' => (string) $get('location_title', 'Head Office'),
            'office_address' => (string) $get('office_address', $site['physical_address']),
            'office_city' => (string) $get('office_city', $site['city']),
            'office_hours' => (string) $get('office_hours', $site['working_hours']),
            'header_order' => self::parseOrder($get('header_order', ''), self::DEFAULT_HEADER_ORDER),
            'footer_order' => self::parseOrder($get('footer_order', ''), self::DEFAULT_FOOTER_ORDER),
            'footer_sentences' => (string) $get('footer_sentences', $site['footer_col1_note']),
            'footer_links' => is_array($links) && $links !== [] ? $links : self::defaultFooterLinks(),
            'show_unsubscribe' => filter_var($get('show_unsubscribe', true), FILTER_VALIDATE_BOOLEAN),
            'show_kenya_bar' => filter_var($get('show_kenya_bar', false), FILTER_VALIDATE_BOOLEAN),
            'unsubscribe_text' => (string) $get('unsubscribe_text', 'Unsubscribe from marketing emails'),
            'copyright_text' => (string) $get('copyright_text', $site['footer_copyright']),
        ]);
    }

    public static function pdf(): array
    {
        $brand = self::email();
        $get = static fn (string $key, mixed $default = '') => Setting::getValue('pdf_branding.'.$key, $default);
        $brand['company_name'] = (string) $get('company_name', $brand['trade_name']);
        $brand['reg_no'] = (string) $get('reg_no', $brand['registration_number'] ?? '');
        $brand['kra_pin'] = (string) $get('kra_pin', $brand['kra_pin'] ?? '');
        $brand['tagline'] = (string) $get('tagline', $brand['tagline']);
        $brand['primary_color'] = (string) $get('primary_color', $brand['primary_color']);
        $brand['accent_color'] = (string) $get('accent_color', $brand['accent_color']);
        $brand['phone'] = (string) $get('phone', $brand['phone']);
        $brand['whatsapp'] = (string) $get('whatsapp', $brand['whatsapp']);
        $brand['email'] = (string) $get('email', $brand['email']);
        $brand['website'] = (string) $get('website', $brand['website']);
        $brand['office_address'] = (string) $get('office_address', $brand['office_address']);
        $brand['office_city'] = (string) $get('office_city', $brand['office_city']);
        $brand['signatory_name'] = (string) $get('signatory_name', 'Authorized Signatory');
        $brand['signatory_title'] = (string) $get('signatory_title', '');
        $brand['footer_sentences'] = (string) $get('footer_sentences', $brand['footer_sentences']);
        $brand['footer_links'] = self::parseLinks($get('footer_links', $brand['footer_links']), SiteUrl::baseUrl());
        $brand['copyright_text'] = (string) $get('copyright_text', $brand['copyright_text']);
        $brand['logo_path'] = (string) $get('logo_path', $brand['logo_path']);
        $brand['logo_data_uri'] = self::localImageDataUri($brand['logo_path']);
        $brand['signature_image_path'] = (string) $get('signature_image_path', '');
        $brand['stamp_image_path'] = (string) $get('stamp_image_path', '');
        $brand['signature_data_uri'] = self::localImageDataUri($brand['signature_image_path']);
        $brand['stamp_data_uri'] = self::localImageDataUri($brand['stamp_image_path']);
        $brand['show_qr_code'] = filter_var($get('show_qr_code', true), FILTER_VALIDATE_BOOLEAN);
        $brand['show_barcode'] = filter_var($get('show_barcode', true), FILTER_VALIDATE_BOOLEAN);
        $brand['header_order'] = self::parseOrder($get('header_order', $brand['header_order']), self::DEFAULT_HEADER_ORDER);
        $brand['footer_order'] = self::parseOrder($get('footer_order', 'about,links,verification,copyright'), ['about', 'links', 'verification', 'copyright']);
        return $brand;
    }

    private static function localImageDataUri(string $path): string
    {
        $path = trim($path);
        if ($path === '' || preg_match('#^https?://#i', $path)) return '';
        $absolute = public_path(ltrim($path, '/'));
        if (!is_file($absolute) || !is_readable($absolute)) return '';
        $mime = function_exists('mime_content_type') ? mime_content_type($absolute) : false;
        if (!is_string($mime) || !str_starts_with($mime, 'image/')) return '';
        $contents = file_get_contents($absolute);
        return $contents === false ? '' : 'data:'.$mime.';base64,'.base64_encode($contents);
    }

    public static function offices(): array
    {
        // Secondary country tenants may override office locations without exposing those
        // records on the primary site. An inherited or absent row falls back to primary.
        try {
            $activeTenant = function_exists('tenant') ? tenant() : null;
            if ($activeTenant instanceof \App\Models\Tenant && ! $activeTenant->is_primary) {
                $officeSetting = \App\Models\TenantSetting::query()
                    ->where('tenant_id', $activeTenant->id)
                    ->where('group', 'contact')
                    ->where('key', 'offices_json')
                    ->first();
                if ($officeSetting && ! $officeSetting->inherit_from_primary) {
                    $raw = $officeSetting->value;
                    if (is_string($raw)) $raw = json_decode($raw, true) ?: [];
                    return self::sanitizeOffices(is_array($raw) ? $raw : []);
                }
            }
        } catch (\Throwable) {
            // Fall back to primary office settings if tenant settings are unavailable.
        }

        $raw = Setting::getValue('contact.offices_json', '[]');
        if (is_string($raw)) $raw = json_decode($raw, true) ?: [];
        return self::sanitizeOffices(is_array($raw) ? $raw : []);
    }

    public static function sanitizeOffices(array $offices): array
    {
        $clean = [];
        foreach ($offices as $office) {
            if (!is_array($office)) continue;
            $entry = [];
            foreach (['label', 'name', 'title', 'address', 'city', 'phone', 'whatsapp', 'email', 'hours'] as $key) {
                $entry[$key] = mb_substr(trim(strip_tags((string) ($office[$key] ?? ''))), 0, 190);
            }
            foreach (['is_hq'] as $key) {
                $entry[$key] = filter_var($office[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
            foreach (['lat', 'lng'] as $key) {
                $coordinate = filter_var($office[$key] ?? null, FILTER_VALIDATE_FLOAT);
                $entry[$key] = $coordinate === false ? '' : (string) $coordinate;
            }
            $entry['maps_url'] = self::safeMapsUrl((string) ($office['maps_url'] ?? ''));
            if (implode('', array_map(static fn ($value): string => is_scalar($value) ? (string) $value : '', $entry)) !== '') $clean[] = $entry;
        }
        return $clean;
    }

    public static function safeMapsUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) return '';
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return in_array($host, ['maps.google.com', 'www.google.com', 'maps.app.goo.gl', 'goo.gl', 'www.openstreetmap.org', 'openstreetmap.org'], true) ? $url : '';
    }

    public static function parseOrder(mixed $order, array $allowed): array
    {
        if (is_string($order)) $order = explode(',', $order);
        if (!is_array($order)) $order = [];
        $result = [];
        foreach ($order as $item) {
            $item = trim((string) $item);
            if (in_array($item, $allowed, true) && !in_array($item, $result, true)) $result[] = $item;
        }
        foreach ($allowed as $item) if (!in_array($item, $result, true)) $result[] = $item;
        return $result;
    }

    public static function parseLinks(mixed $raw, string $baseUrl = ''): array
    {
        if (is_array($raw)) return array_values(array_filter($raw, static fn ($item) => is_array($item) && !empty($item['label']) && !empty($item['url'])));
        $links = [];
        foreach (preg_split('/\r?\n/', trim((string) $raw)) ?: [] as $line) {
            [$label, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            if ($label === '' || $url === '') continue;
            if (!preg_match('#^https?://#i', $url)) $url = rtrim($baseUrl, '/').'/'.ltrim($url, '/');
            if (!preg_match('#^https?://#i', $url)) continue;
            $links[] = ['label' => mb_substr(strip_tags($label), 0, 80), 'url' => $url];
        }
        return $links;
    }
}
