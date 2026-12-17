<?php
namespace App\Services\Routeros;

use Illuminate\Support\Facades\DB;

/**
 * Captive-portal redirect: makes a MikroTik hotspot send every Wi-Fi guest to the reseller's own
 * package page (/connect/{sales-point}) instead of the router's built-in login form.
 *
 * RouterOS serves its hotspot pages from the folder named in the hotspot server profile
 * (html-directory). We create a RemitOva folder whose login.html (and the post-login / logout /
 * status / error pages) immediately redirect to the portal, passing the router login link, the
 * MAC and the originally requested URL so the portal can log the device in after payment. When a
 * bundle's limit-uptime runs out the hotspot logs the device out and its next request is intercepted
 * again, so the guest lands on the same package page to buy the next bundle.
 *
 * Files are written through the RouterOS API (/file/add|set with contents — RouterOS ≥ 7.9) and the
 * portal host is opened in the hotspot walled garden (HTTP by host name, HTTPS by IP, plus DNS).
 */
final class HotspotPortalRedirect
{
    public const DIRECTORY = 'netbill-portal';
    public const COMMENT = 'netbill captive portal';
    /** Servlet pages we replace; each redirects to the portal with the hotspot variables attached. */
    public const PAGES = ['login', 'alogin', 'logout', 'status', 'redirect', 'error', 'flogin', 'rlogin'];

    /** The portal page a router's guests should see: its own sales point, else the reseller's first active one. */
    public static function portalUrl(object $router): ?string
    {
        $point = $router->sales_point_id
            ? DB::table('sales_points')->where('id', $router->sales_point_id)->where('status', 'active')->first()
            : null;
        $point ??= DB::table('sales_points')->where('reseller_id', $router->reseller_id)->where('status', 'active')->orderBy('id')->first();
        // A reseller with a live add-on domain sends its guests to that domain; re-sync the router after it goes live.
        return $point ? \App\Support\CustomDomain::portalUrl((int) $point->id, (string) $point->slug) : null;
    }

    /** @return array<string,string> file name (login.html …) => HTML the hotspot servlet serves */
    public static function files(string $portalUrl): array
    {
        $files = [];
        foreach (self::PAGES as $page) {
            $query = 'login=$(link-login-only-esc)&dst=$(link-orig-esc)&mac=$(mac-esc)&ip=$(ip)';
            if ($page === 'alogin') { $query .= '&connected=1'; }        // shown right after a successful login
            if ($page === 'logout') { $query .= '&ended=1'; }            // shown when the hotspot logged the device out (bundle finished)
            $files[$page.'.html'] = self::page($portalUrl.'?'.$query, $page);
        }
        return $files;
    }

    /** Tiny redirect page: meta refresh for captive mini-browsers, JavaScript for full browsers, a link as the fallback. */
    public static function page(string $target, string $page = 'login'): string
    {
        $html = htmlspecialchars($target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $js = json_encode((string)$target, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
        $title = match ($page) {
            'logout' => 'Session ended — choose a new package',
            'alogin' => 'Connected',
            default => 'Wi-Fi packages',
        };
        $title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.$title.'</title><meta http-equiv="refresh" content="0; url='.$html.'">'
            .'<script>location.replace('.$js.');</script></head>'
            .'<body style="margin:0;padding:32px 16px;font:16px/1.5 system-ui,sans-serif;text-align:center;color:#14213d;background:#f5f7ff">'
            .'<p>Opening the package page&hellip;</p><p><a href="'.$html.'" style="color:#0754e8;font-weight:700">Continue</a></p></body></html>';
    }

    /**
     * IPv4 addresses the portal host resolves to (for walled-garden IP entries — HTTPS cannot be matched by host name).
     * @return string[]
     */
    public static function portalAddresses(string $portalUrl): array
    {
        $host = (string)parse_url($portalUrl, PHP_URL_HOST);
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) { return $host === '' ? [] : [$host]; }
        $addresses = gethostbynamel($host);
        return is_array($addresses) ? array_values(array_unique($addresses)) : [];
    }

    /**
     * Walled-garden entries (HTTP by host) + (IP: dst-address/dst-port or protocol/port) the portal needs.
     * @return array{http: string[], ip: array<int, array<string,string>>}
     */
    public static function walledGarden(string $portalUrl): array
    {
        $host = (string)parse_url($portalUrl, PHP_URL_HOST);
        $ip = [
            ['protocol' => 'udp', 'dst-port' => '53'], // guests must be able to resolve the portal name
            ['protocol' => 'tcp', 'dst-port' => '53'],
        ];
        foreach (self::portalAddresses($portalUrl) as $address) {
            $ip[] = ['dst-address' => $address, 'dst-port' => '443'];
            $ip[] = ['dst-address' => $address, 'dst-port' => '80'];
        }
        return ['http' => $host === '' ? [] : [$host], 'ip' => $ip];
    }
}
