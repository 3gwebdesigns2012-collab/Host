<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

/**
 * Outbound URL SSRF Guard.
 * Ensures server-side HTTP fetches only target public HTTPS endpoints and never
 * reach loopback, RFC1918 private networks, link-local / cloud metadata IPs,
 * or non-HTTP(S) schemes.
 */
final class SsrfGuard
{
    /**
     * Blocked hostnames & suffixes that point to internal/metadata infrastructure.
     */
    private const BLOCKED_HOSTS = [
        'localhost',
        '127.0.0.1',
        '0.0.0.0',
        '::1',
        'metadata.google.internal',
        'metadata.goog',
        '169.254.169.254',
        '100.100.100.200',
    ];

    /**
     * Validate an outbound URL before calling Laravel's Http client.
     */
    public static function isSafeExternalUrl(string $url, bool $allowHttp = false, bool $resolveDns = false): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || strlen($trimmed) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return false;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $allowedSchemes = $allowHttp ? ['https', 'http'] : ['https'];
        if (! in_array($scheme, $allowedSchemes, true)) {
            return false;
        }

        // Disallow embedded credentials in URL (user:pass@host)
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[] .'));
        if ($host === '' || in_array($host, self::BLOCKED_HOSTS, true)) {
            return false;
        }

        foreach (['.localhost', '.local', '.internal', '.lan', '.home.arpa'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return false;
            }
        }

        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443, 8443], true)) {
            return false;
        }

        // Reject literal private / reserved IPv4 & IPv6 addresses
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        // Optionally resolve DNS in production and verify every returned IP is public
        if ($resolveDns && function_exists('gethostbynamel')) {
            $ips = @gethostbynamel($host);
            if (is_array($ips) && $ips !== []) {
                foreach ($ips as $ip) {
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                        return false;
                    }
                }
            }
        }

        return true;
    }
}
