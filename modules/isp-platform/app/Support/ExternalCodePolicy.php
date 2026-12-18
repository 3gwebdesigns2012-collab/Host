<?php
namespace App\Support;

use App\Services\Platform\PlatformSettings;

/** Allow-listed origins and safe rendering helpers for the admin-managed public-site integrations. */
final class ExternalCodePolicy
{
    /** @return string[] */
    public static function scriptUrls(): array
    {
        $urls = (array) PlatformSettings::value('external_code', 'external_scripts', []);
        return array_values(array_unique(array_filter(array_map('strval', $urls), static fn (string $url): bool => self::httpsUrl($url))));
    }

    /** @return string[] */
    public static function scriptOrigins(): array
    {
        $origins = [];
        foreach (self::scriptUrls() as $url) {
            $parts = parse_url($url);
            if (is_array($parts) && ! empty($parts['host'])) {
                $origins[] = 'https://'.strtolower((string) $parts['host']).(isset($parts['port']) && (int) $parts['port'] !== 443 ? ':'.(int) $parts['port'] : '');
            }
        }
        if (self::analyticsId() !== '') { $origins[] = 'https://www.googletagmanager.com'; }
        return array_values(array_unique($origins));
    }

    public static function analyticsId(): string
    {
        $id = trim((string) PlatformSettings::value('external_code', 'google_analytics_id', ''));
        return preg_match('/^G-[A-Z0-9]{4,20}$/i', $id) ? strtoupper($id) : '';
    }

    public static function inlineCode(string $key): string
    {
        if (! in_array($key, ['head_js', 'body_js'], true)) { return ''; }
        $code = (string) PlatformSettings::value('external_code', $key, '');
        return preg_match('#</\s*script#i', $code) ? '' : $code;
    }

    /** @return string[] */
    public static function connectOrigins(): array
    {
        $configured = self::settingOrigins('connect_origins');
        if (self::analyticsId() !== '') {
            $configured[] = 'https://www.google-analytics.com';
            $configured[] = 'https://analytics.google.com';
        }
        return array_values(array_unique($configured));
    }

    /** @return string[] */
    public static function frameOrigins(): array
    {
        return self::settingOrigins('frame_origins');
    }

    /** @return string[] */
    public static function imageOrigins(): array
    {
        return self::analyticsId() !== '' ? ['https://www.google-analytics.com'] : [];
    }

    /** An origin is scheme + host (+ port), with no credentials, path, query or fragment. */
    public static function normalizeOrigin(string $value): ?string
    {
        $value = trim($value);
        $parts = parse_url($value);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) { return null; }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) { return null; }
        if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') { return null; }
        $host = strtolower((string) $parts['host']);
        if (! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))+$/', $host)) { return null; }
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($port !== null && ($port < 1 || $port > 65535)) { return null; }
        return 'https://'.$host.($port !== null && $port !== 443 ? ':'.$port : '');
    }

    public static function httpsUrl(string $value): bool
    {
        $parts = parse_url(trim($value));
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) { return false; }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) && $parts['query'] === '') { return false; }
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    private static function settingOrigins(string $key): array
    {
        $origins = [];
        foreach ((array) PlatformSettings::value('external_code', $key, []) as $value) {
            $origin = self::normalizeOrigin((string) $value);
            if ($origin !== null) { $origins[] = $origin; }
        }
        return array_values(array_unique($origins));
    }
}
