<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use App\Models\Country;
use App\Models\Currency;
use App\Models\Tenant;
use App\Services\TenantManager;

if (! function_exists('tenant')) {
    /**
     * Get the active Tenant model (or a specific attribute via dot/property name).
     */
    function tenant(?string $attribute = null): mixed
    {
        try {
            $current = app()->bound('tenant') ? app('tenant') : app(TenantManager::class)->current();
        } catch (\Throwable) {
            $current = null;
        }

        if (! $current instanceof Tenant) {
            return null;
        }

        return $attribute === null ? $current : data_get($current, $attribute);
    }
}

if (! function_exists('current_tenant_id')) {
    function current_tenant_id(): int
    {
        try {
            return app(TenantManager::class)->id();
        } catch (\Throwable) {
            return 1;
        }
    }
}

if (! function_exists('site_url')) {
    /**
     * Build a dynamic URL from the active request host / tenant canonical domain (zero hardcoded domains).
     */
    function site_url(string $path = '/'): string
    {
        $base = rtrim(\App\Support\SiteUrl::baseUrl(), '/');
        $cleanPath = '/'.ltrim($path, '/');

        return $cleanPath === '/' ? $base : $base.$cleanPath;
    }
}

if (! function_exists('site_host')) {
    /**
     * Return the active request / tenant hostname (e.g. remitova.co.ke).
     */
    function site_host(bool $stripWww = true): string
    {
        return \App\Support\SiteUrl::host(null, $stripWww);
    }
}

if (! function_exists('site_email')) {
    /**
     * Build a dynamic fallback email address tied to the active hostname (e.g. info@remitova.co.ke).
     */
    function site_email(string $localPart = 'info'): string
    {
        return \App\Support\SiteUrl::email($localPart);
    }
}

if (! function_exists('tenant_url')) {
    /**
     * Build a canonical URL using the active tenant's primary domain (for non-primary tenants)
     * or the active dynamic request host (for the primary marketplace). Never uses hardcoded domains.
     */
    function tenant_url(string $path = '/'): string
    {
        $t = tenant();
        if ($t instanceof Tenant && ! $t->is_primary && ! empty($t->primary_domain)) {
            $base = rtrim($t->baseUrl(), '/');
            $cleanPath = '/'.ltrim($path, '/');

            return $cleanPath === '/' ? $base : $base.$cleanPath;
        }

        $base = rtrim(\App\Support\SiteUrl::baseUrl(), '/');
        if ($base !== '') {
            $cleanPath = '/'.ltrim($path, '/');

            return $cleanPath === '/' ? $base : $base.$cleanPath;
        }

        return url($path);
    }
}

if (! function_exists('tenant_setting')) {
    function tenant_setting(string $group, string $key, mixed $default = null): mixed
    {
        try {
            return app(TenantManager::class)->getSetting($group, $key, $default);
        } catch (\Throwable) {
            return $default;
        }
    }
}

if (! function_exists('tenant_geo_country_code')) {
    /** Return a valid country code supplied by the trusted edge geo-IP header, if available. */
    function tenant_geo_country_code(): ?string
    {
        try {
            if (function_exists('request')) {
                $code = strtoupper(trim((string) request()->header('CF-IPCountry', '')));
                if (preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, ['XX', 'T1'], true)) {
                    return $code;
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }
}

if (! function_exists('tenant_currency')) {
    /**
     * Active display currency: .co.ke is fixed to KES; otherwise trusted visitor geolocation
     * takes precedence, then an explicit supported user selection, and USD as the fallback.
     */
    function tenant_currency(): string
    {
        $t = tenant();
        // The Kenya storefront domain is explicitly denominated in KES, regardless of
        // stale browser selection or a travelling visitor's IP geolocation.
        try {
            if (function_exists('request') && str_ends_with(strtolower((string) request()->getHost()), '.co.ke')) {
                return 'KES';
            }
        } catch (\Throwable) {
        }

        $countryCode = tenant_geo_country_code();
        if ($countryCode) {
            try {
                $geoCurrency = Country::query()->where('code', $countryCode)->value('currency_code');
                if (is_string($geoCurrency) && preg_match('/^[A-Za-z]{3}$/', trim($geoCurrency))) {
                    $geoCurrency = strtoupper(trim($geoCurrency));
                    $tenantSupports = $t instanceof Tenant && $t->cachedCurrencies()->firstWhere('currency_code', $geoCurrency);
                    $globalSupports = $geoCurrency === 'USD' || Currency::query()->where('code', $geoCurrency)->where('is_active', true)->exists();
                    if ($tenantSupports || $globalSupports) {
                        return $geoCurrency;
                    }
                }
            } catch (\Throwable) {
            }
        }

        try {
            $chosen = null;
            if (function_exists('session') && session()->isStarted()) {
                $chosen = session('remitova_currency') ?: session('currency') ?: session('kad_currency');
            }
            if ((! is_string($chosen) || trim($chosen) === '') && function_exists('request')) {
                $chosen = request()->cookie('remitova_currency') ?: request()->cookie('kad_currency');
            }
            if ((! is_string($chosen) || trim($chosen) === '') && function_exists('request')) {
                $chosen = request()->user()?->preferred_currency;
            }
            if (is_string($chosen) && preg_match('/^[A-Za-z]{3}$/', trim($chosen))) {
                $chosen = strtoupper(trim($chosen));
                $tenantSupports = $t instanceof Tenant && $t->cachedCurrencies()->firstWhere('currency_code', $chosen);
                $globalSupports = $chosen === 'USD' || Currency::query()->where('code', $chosen)->where('is_active', true)->exists();
                if ($tenantSupports || $globalSupports) {
                    return $chosen;
                }
            }
        } catch (\Throwable) {
        }

        // Product catalogue amounts are stored in USD. Tenant accounting defaults must not
        // silently change public prices when visitor geolocation is unavailable.
        return 'USD';
    }
}

if (! function_exists('tenant_money')) {
    /**
     * Format a price amount in the active tenant's currency (with optional USD/local conversion).
     */
    function tenant_money(float|int $amount, ?string $sourceCurrency = null, bool $showUsdSecondary = false): string
    {
        $targetCode = tenant_currency();
        $sourceCode = strtoupper(trim($sourceCurrency ?: 'USD'));
        $conversion = Currency::convert((float) $amount, $sourceCode, $targetCode);
        $targetCode = strtoupper((string) ($conversion['currency'] ?? $sourceCode));
        $value = (float) ($conversion['amount'] ?? $amount);
        // Preserve minor units for currencies such as USD, GBP, EUR and CAD even when
        // there is no resolved tenant row; only currencies conventionally displayed
        // without fractional units default to zero decimals.
        $decimals = in_array($targetCode, ['BIF', 'CLP', 'DJF', 'GNF', 'IDR', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'TZS', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true) ? 0 : 2;
        $symbol = match ($targetCode) {
            'USD' => '$', 'KES' => 'KSh', 'GBP' => '£', 'EUR' => '€', 'AUD' => 'A$', 'AED' => 'د.إ', 'ZAR' => 'R',
            default => $targetCode,
        };

        try {
            $t = tenant();
            if ($t instanceof Tenant) {
                $regional = $t->cachedCurrencies()->firstWhere('currency_code', $targetCode);
                if ($regional) {
                    $symbol = $regional->symbol ?: $targetCode;
                    $decimals = (int) $regional->decimal_places;
                }
            }
            if ($symbol === $targetCode) {
                $global = Currency::query()->where('code', $targetCode)->first(['symbol', 'decimal_places']);
                if ($global) {
                    $symbol = $global->symbol ?: $targetCode;
                    $decimals = (int) ($global->decimal_places ?? $decimals);
                }
            }
        } catch (\Throwable) {
        }

        $formatted = $symbol.' '.number_format($value, $decimals);
        if ($showUsdSecondary && $targetCode !== 'USD') {
            $usd = Currency::convert($value, $targetCode, 'USD');
            $formatted .= ' (~$'.number_format((float) $usd['amount'], 2).')';
        }

        return $formatted;
    }
}

if (! function_exists('tenant_trans')) {
    /**
     * Fetch a tenant-level custom translation string, falling back to $default or key.
     */
    function tenant_trans(string $key, ?string $default = null, ?string $locale = null): string
    {
        $t = tenant();
        $loc = $locale ?: app()->getLocale();
        if ($t instanceof Tenant) {
            $map = $t->cachedTranslations($loc);
            if (isset($map[$key]) && $map[$key] !== '') {
                return (string) $map[$key];
            }
        }

        return $default ?? $key;
    }
}
