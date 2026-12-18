<?php
namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The customer network (a reseller's Wi-Fi / hotspot sales point) a device is connected to.
 *
 * The client dashboard is not a public web app: it opens only for a device that is on a reseller's
 * internet or hotspot, and from there it takes the customer to that network's captive portal to pay
 * and view the connection. Being on the network is proven one of three ways:
 *  1. the router's captive redirect just landed on the portal (/connect/{slug}?login=…&mac=…&ip=…);
 *  2. the device joined that network earlier — the netbill_hotspot cookie set on that arrival (12 h);
 *  3. a live hotspot session exists for the caller's IP or MAC (RADIUS accounting, on-site portals).
 */
final class HotspotNetwork
{
    public const COOKIE = 'netbill_hotspot';
    public const TTL_MINUTES = 720;

    /**
     * Router hotspot-servlet hand-off: only a device that is on the hotspot is sent the MAC and IP
     * of its hotspot lease, so their presence proves the caller is connected to the network.
     */
    public static function captiveArrival(Request $request): bool
    {
        $mac = $request->query('mac');
        $ip = $request->query('ip');
        return is_string($mac) && preg_match('/^[0-9a-fA-F:]{10,17}$/', trim($mac)) === 1
            && is_string($ip) && filter_var(trim($ip), FILTER_VALIDATE_IP) !== false;
    }

    /** @return array{slug:string,name:string,reseller:string,reseller_slug:string}|null */
    public static function resolve(Request $request): ?array
    {
        foreach (self::candidateSlugs($request) as $slug) {
            $network = self::find($slug);
            if ($network !== null) { return $network; }
        }
        return null;
    }

    /** An active sales point of an active/trial reseller, by portal slug. */
    public static function find(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '' || preg_match('/^[a-z0-9-]{1,80}$/', $slug) !== 1) { return null; }
        $point = DB::table('sales_points as sp')->join('resellers as r', 'r.id', '=', 'sp.reseller_id')
            ->where('sp.slug', $slug)->where('sp.status', 'active')->whereIn('r.status', ['active', 'trial'])
            ->first(['sp.slug', 'sp.name', 'r.name as reseller_name', 'r.slug as reseller_slug']);
        if ($point === null) { return null; }
        return [
            'slug' => (string) $point->slug,
            'name' => (string) $point->name,
            'reseller' => (string) $point->reseller_name,
            'reseller_slug' => (string) $point->reseller_slug,
        ];
    }

    /**
     * Cookie remembering that this device is on the given network (see TTL_MINUTES). The value is the plain
     * portal slug: the web group's EncryptCookies middleware encrypts and signs it on the way out, so a
     * hand-made cookie never decrypts and cannot put a device "on" a network it never joined.
     */
    public static function markCookie(string $slug): Cookie
    {
        return cookie(self::COOKIE, $slug, self::TTL_MINUTES, '/', null, null, true, false, 'lax');
    }

    /** @return iterable<int,string> */
    private static function candidateSlugs(Request $request): iterable
    {
        $cookie = $request->cookie(self::COOKIE);
        if (is_string($cookie) && $cookie !== '') {
            yield trim($cookie); // web routes: EncryptCookies has already decrypted and validated it
            try {                // api routes carry it still encrypted: decrypt exactly as EncryptCookies would
                $plain = \Illuminate\Cookie\CookieValuePrefix::validate(self::COOKIE, Crypt::decryptString($cookie), Crypt::getAllKeys());
                if (is_string($plain) && $plain !== '') { yield trim($plain); }
            } catch (\Throwable) { /* not an encrypted cookie value: nothing more to try */ }
        }
        if (self::captiveArrival($request)) {
            $slug = $request->query('network', $request->query('slug'));
            if (is_string($slug)) { yield trim($slug); }
        }
        $live = self::liveSessionSlug($request);
        if ($live !== null) { yield $live; }
    }

    /** Network of a live hotspot session for this caller's IP / MAC (RADIUS accounting, on-site portals). */
    private static function liveSessionSlug(Request $request): ?string
    {
        $ip = (string) $request->ip();
        $mac = $request->query('mac');
        $mac = is_string($mac) ? strtoupper(trim($mac)) : '';
        if ($ip === '' && $mac === '') { return null; }
        $slug = DB::table('client_sessions as s')->join('isp_routers as rt', 'rt.id', '=', 's.isp_router_id')
            ->join('sales_points as sp', 'sp.id', '=', 'rt.sales_point_id')
            ->where('s.status', 'active')->where('s.paid_until', '>', now())
            ->where(static function ($w) use ($ip, $mac): void {
                if ($ip !== '') { $w->orWhere('s.ip_address', $ip); }
                if ($mac !== '') { $w->orWhere('s.mac_address', $mac); }
            })
            ->whereNotNull('sp.slug')->where('sp.slug', '!=', '')->orderByDesc('s.id')->value('sp.slug');
        return is_string($slug) && $slug !== '' ? $slug : null;
    }
}
