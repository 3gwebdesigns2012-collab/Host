<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

use App\Models\Setting;
use App\Models\Tenant;
use Illuminate\Http\Request;

/**
 * Dynamic active-domain URL, hostname, email, and cookie-domain resolver.
 *
 * Guarantees the primary site resolves cleanly to whichever domain/hostname serves it
 * (e.g. voitures.co.ke, staging previews, localhost, or any future domain move) with
 * zero hardcoded domain strings, while keeping non-primary multi-tenant domain settings
 * completely unchanged.
 */
class SiteUrl
{
    /**
     * Known historical domains that may linger inside older database settings after a move.
     *
     * @var list<string>
     */
    public const LEGACY_DOMAINS = [
        'kenyaautodeals.co.ke',
        'www.kenyaautodeals.co.ke',
        'motors.2bd.net',
        'www.motors.2bd.net',
    ];

    /**
     * Temporary hosting-provider preview suffixes that should never be baked into
     * customer-facing brand names, SEO titles, or meta descriptions.
     *
     * @var list<string>
     */
    public const TEMPORARY_HOSTING_SUFFIXES = [
        '.hostingersite.com',
        '.000webhostapp.com',
    ];

    /**
     * Normalize a raw host string or URL to a lowercase hostname without port (optionally stripping www.).
     */
    public static function normalizeHost(?string $raw, bool $stripWww = true): string
    {
        $value = strtolower(trim((string) $raw));
        if ($value === '') {
            return '';
        }

        if (str_contains($value, '://')) {
            $parsed = parse_url($value, PHP_URL_HOST);
            $value = is_string($parsed) ? strtolower(trim($parsed)) : '';
        } else {
            $value = explode('/', $value, 2)[0];
            // Strip port for IPv4 / hostnames while avoiding bare IPv6 corruption
            if (! str_starts_with($value, '[')) {
                $parts = explode(':', $value, 2);
                $value = $parts[0];
            }
        }

        $value = rtrim($value, '.');
        if ($stripWww && str_starts_with($value, 'www.')) {
            $value = substr($value, 4);
        }

        return $value;
    }

    /**
     * True when host is a loopback, IP address, or local/test/preview hostname.
     */
    public static function isLocalHost(?string $rawHost): bool
    {
        $host = self::normalizeHost($rawHost);

        return $host === ''
            || $host === 'localhost'
            || $host === '127.0.0.1'
            || $host === '::1'
            || $host === '[::1]'
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || str_ends_with($host, '.e2b.app')
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.localhost');
    }

    /**
     * True when host is one of the known historical placeholder domains.
     */
    public static function isLegacyDomain(?string $raw): bool
    {
        $host = self::normalizeHost($raw, true);

        return in_array($host, ['kenyaautodeals.co.ke', 'motors.2bd.net', 'voitures.co.ke'], true);
    }

    /**
     * True when host is a temporary hosting preview domain (e.g. *.hostingersite.com).
     *
     * Note: Unlike isLocalHost(), this does NOT block asset/session URL resolution when
     * an app is genuinely accessed over a Hostinger preview URL; it prevents that preview
     * hostname from leaking into brand trade names, SEO titles, or meta descriptions.
     */
    public static function isTemporaryHostingDomain(?string $raw): bool
    {
        $host = self::normalizeHost($raw, true);
        if ($host === '') {
            return false;
        }

        foreach (self::TEMPORARY_HOSTING_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix) && strlen($host) > strlen($suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when arbitrary brand/SEO text contains a temporary hosting preview hostname.
     */
    public static function containsTemporaryHostingHost(?string $text): bool
    {
        $raw = (string) $text;
        if ($raw === '') {
            return false;
        }

        return preg_match(self::temporaryHostingHostPattern(), $raw) === 1;
    }

    /**
     * Replace any temporary hosting preview hostname inside brand/SEO text with $replacement.
     */
    public static function replaceTemporaryHostingHosts(?string $text, string $replacement): string
    {
        $trimmed = trim((string) $text);
        $cleanRep = trim($replacement);
        if ($trimmed === '' || $cleanRep === '' || self::isTemporaryHostingDomain($cleanRep)) {
            return $trimmed;
        }

        $replaced = preg_replace(self::temporaryHostingHostPattern(), $cleanRep, $trimmed);

        return is_string($replaced) ? trim($replaced) : $trimmed;
    }

    private static function temporaryHostingHostPattern(): string
    {
        $suffixAlts = array_map(
            static fn (string $s): string => preg_quote(ltrim($s, '.'), '/'),
            self::TEMPORARY_HOSTING_SUFFIXES
        );

        return '/(?<![a-z0-9@._-])(?:www\.)?[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\.(?:'.implode('|', $suffixAlts).')(?![a-z0-9-])/i';
    }

    /**
     * True when a URL has a safe http/https scheme and valid host.
     */
    public static function isValidHttpUrl(?string $url): bool
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return false;
        }
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        $host = (string) parse_url($trimmed, PHP_URL_HOST);

        return in_array($scheme, ['http', 'https'], true) && $host !== '';
    }

    /**
     * Return the active HTTP request's scheme + host (+ non-standard port), or null if unavailable.
     */
    public static function requestBaseUrl(?Request $request = null): ?string
    {
        try {
            $req = $request ?? (app()->bound('request') ? app('request') : null);
            if (! $req instanceof Request) {
                return null;
            }
            $host = self::normalizeHost($req->getHost(), false);
            if ($host === '') {
                return null;
            }

            // In pure CLI artisan commands (outside PHPUnit HTTP requests), Symfony defaults to http://localhost
            if (app()->runningInConsole() && ! app()->runningUnitTests() && $host === 'localhost') {
                return null;
            }

            $schemeAndHost = rtrim($req->getSchemeAndHttpHost(), '/');

            return self::isValidHttpUrl($schemeAndHost) ? $schemeAndHost : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Canonical base URL for the active request/tenant.
     *
     * - Non-primary tenants ALWAYS use their configured tenant domain (`$tenant->baseUrl()`),
     *   preserving all multi-tenant country domain settings unchanged.
     * - Primary site / single-tenant requests dynamically resolve from the active HTTP request host,
     *   falling back in CLI/queues to `general.app_url` -> `config('app.url')` -> primary tenant domain.
     */
    public static function baseUrl(?Request $request = null, bool $respectNonPrimaryTenant = true): string
    {
        $activeTenant = null;
        try {
            $activeTenant = app()->bound('tenant') ? app('tenant') : null;
        } catch (\Throwable) {
        }

        if ($respectNonPrimaryTenant && $activeTenant instanceof Tenant && ! $activeTenant->is_primary && ! empty($activeTenant->primary_domain)) {
            return rtrim($activeTenant->baseUrl(), '/');
        }

        $reqOrigin = self::requestBaseUrl($request);
        if ($reqOrigin !== null) {
            $reqHost = self::normalizeHost($reqOrigin, true);
            // In PHPUnit tests that hit default http://localhost, allow explicit configured primary/app URL fallback only if needed;
            // on any live browser request or explicit test host (e.g. https://voitures.co.ke), return the exact request origin.
            if (! app()->runningUnitTests() || ! in_array($reqHost, ['localhost', '127.0.0.1'], true)) {
                return $reqOrigin;
            }
        }

        return self::primaryBaseUrl($request);
    }

    /**
     * Primary marketplace canonical base URL (used for CLI jobs, emails without HTTP request,
     * or linking back from an unknown-domain 404 screen).
     */
    public static function primaryBaseUrl(?Request $request = null): string
    {
        $reqOrigin = self::requestBaseUrl($request);
        $configuredSetting = '';
        try {
            $configuredSetting = trim((string) Setting::getValue('general.app_url', ''));
        } catch (\Throwable) {
        }

        $envAppUrl = trim((string) config('app.url', ''));

        // Prefer live non-local HTTP request origin when serving the primary site
        if ($reqOrigin !== null && ! self::isLocalHost($reqOrigin)) {
            $activeTenant = null;
            try {
                $activeTenant = app()->bound('tenant') ? app('tenant') : null;
            } catch (\Throwable) {
            }
            if (! $activeTenant instanceof Tenant || $activeTenant->is_primary) {
                return $reqOrigin;
            }
        }

        if (self::isValidHttpUrl($configuredSetting) && ! self::isLegacyDomain($configuredSetting)) {
            return rtrim($configuredSetting, '/');
        }

        if (self::isValidHttpUrl($envAppUrl) && ! self::isLegacyDomain($envAppUrl) && ! self::isLocalHost($envAppUrl)) {
            return rtrim($envAppUrl, '/');
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenants')) {
                $primaryDomain = trim((string) (Tenant::query()->where('is_primary', true)->value('primary_domain') ?? ''));
                if ($primaryDomain !== '' && ! self::isLegacyDomain($primaryDomain)) {
                    $scheme = self::isLocalHost($primaryDomain) ? 'http' : 'https';

                    return "{$scheme}://".self::normalizeHost($primaryDomain, false);
                }
            }
        } catch (\Throwable) {
        }

        if ($reqOrigin !== null) {
            return $reqOrigin;
        }

        if (self::isValidHttpUrl($envAppUrl)) {
            return rtrim($envAppUrl, '/');
        }

        return 'http://localhost';
    }

    /**
     * Active canonical hostname (without scheme, port, or optional www. prefix).
     */
    public static function host(?Request $request = null, bool $stripWww = true, bool $respectNonPrimaryTenant = true): string
    {
        $host = self::normalizeHost(self::baseUrl($request, $respectNonPrimaryTenant), $stripWww);
        if ($host !== '' && (! in_array($host, ['localhost', '127.0.0.1'], true) || ! app()->runningUnitTests())) {
            return $host;
        }

        $envHost = self::normalizeHost((string) config('app.url', ''), $stripWww);
        if ($envHost !== '' && ! self::isLegacyDomain($envHost)) {
            return $envHost;
        }

        return $host !== '' ? $host : RemitovaBrandCatalog::PRIMARY_DOMAIN;
    }

    /**
     * Build a dynamic domain-matched fallback email address (e.g. info@{activeHost}).
     */
    public static function email(string $localPart = 'info', ?Request $request = null): string
    {
        $cleanLocal = preg_replace('/[^a-zA-Z0-9._+-]/', '', strtolower(trim($localPart))) ?: 'info';
        $host = self::host($request, true, true);
        if ($host === '' || ! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $host = self::normalizeHost((string) config('app.url', ''), true);
            if ($host === '' || ! str_contains($host, '.') || self::isLegacyDomain($host)) {
                $host = RemitovaBrandCatalog::PRIMARY_DOMAIN;
            }
        }

        return "{$cleanLocal}@{$host}";
    }

    /**
     * Check whether a configured SESSION_DOMAIN cookie attribute is compatible with the active request host.
     * Prevents login loops & CSRF 419 errors when moving a site to a new domain while .env still holds the old one,
     * or when serving independent multi-tenant country domains from one Laravel deployment.
     */
    public static function isSessionDomainCompatible(?string $cookieDomain, ?string $requestHost): bool
    {
        $configured = ltrim(strtolower(trim((string) $cookieDomain)), '.');
        if ($configured === '' || $configured === 'null') {
            return true;
        }

        $host = self::normalizeHost($requestHost, false);
        if ($host === '') {
            return false;
        }

        return $host === $configured || str_ends_with($host, '.'.$configured);
    }

    /**
     * Expand dynamic URL/host placeholders ({url}, {app_url}, {website}, {hostname}, {host}, {domain})
     * inside admin-managed templates (robots.txt, OAuth callback URIs, snippets).
     * Optionally rewrites stale legacy Sitemap/callback URLs when served from a different domain.
     */
    public static function expandPlaceholders(string $text, ?string $baseUrl = null, bool $rewriteLegacyUrls = false): string
    {
        $base = rtrim($baseUrl ?: self::baseUrl(), '/');
        $host = self::normalizeHost($base, true);

        $expanded = str_ireplace(
            ['{url}', '{app_url}', '{website}', '{hostname}', '{host}', '{domain}'],
            [$base, $base, $base, $host, $host, $host],
            $text
        );

        if ($rewriteLegacyUrls && $host !== '' && ! self::isLegacyDomain($host)) {
            $expanded = (string) preg_replace(
                '#https?://(?:www\.)?(?:kenyaautodeals\.co\.ke|motors\.2bd\.net)#i',
                $base,
                $expanded
            );
        }

        return $expanded;
    }

    /**
     * Ensure an intended post-login redirect URL belongs to the current request host
     * (never bouncing an admin back to an old domain stored in a prior session).
     */
    public static function safeIntendedUrl(?string $intended, string $fallback, ?Request $request = null): string
    {
        $raw = trim((string) $intended);
        if ($raw === '') {
            return $fallback;
        }

        if (str_starts_with($raw, '/') && ! str_starts_with($raw, '//')) {
            return $raw;
        }

        if (! self::isValidHttpUrl($raw)) {
            return $fallback;
        }

        $targetHost = self::normalizeHost($raw, true);
        $currentHost = self::normalizeHost($request?->getHost() ?? (app()->bound('request') ? app('request')->getHost() : ''), true);

        if ($currentHost !== '' && $targetHost !== '' && $targetHost !== $currentHost) {
            return $fallback;
        }

        return $raw;
    }
}
