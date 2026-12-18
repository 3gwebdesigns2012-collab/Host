<?php
namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Add-on domains: a reseller's own domain, served by the platform.
 *
 * A request whose Host is a verified, unsuspended domain of an active reseller resolves to that reseller and to
 * one of their portals (ServeCustomDomain then answers the portal from the root and gates every other path).
 * Everything here is keyed by the domain's own row, so one reseller's domain can never reach another's data.
 */
final class CustomDomain
{
    /** Lower-case host without port or trailing dot. */
    public static function normalizeHost(?string $host): string
    {
        $host = strtolower(trim((string) $host));
        $host = (string) preg_replace('/:\d+$/', '', $host);
        return rtrim($host, '.');
    }

    /** @return array<int,string> hosts that belong to the platform itself and are never a reseller's domain */
    public static function platformHosts(): array
    {
        $hosts = [];
        foreach ([config('app.url'), config('custom_domains.cname_target')] as $url) {
            if (! is_string($url) || $url === '') { continue; }
            $host = self::normalizeHost(parse_url($url, PHP_URL_HOST) ?: $url);
            if ($host !== '') { $hosts[] = $host; $hosts[] = 'www.'.$host; }
        }
        return array_values(array_unique($hosts));
    }

    public static function isPlatformHost(string $host): bool
    {
        return in_array(self::normalizeHost($host), self::platformHosts(), true);
    }

    public static function cnameTarget(): string
    {
        return self::normalizeHost((string) config('custom_domains.cname_target'));
    }

    /**
     * The tenant a host serves: domain row, reseller, the portal it shows, the resolved brand and whether the
     * platform badge may be hidden. Null when the host is not a verified, unsuspended domain of an active reseller
     * with an active portal.
     *
     * @return array<string,mixed>|null
     */
    public static function resolve(string $host): ?array
    {
        $host = self::normalizeHost($host);
        if ($host === '' || self::isPlatformHost($host)) { return null; }
        $ttl = (int) config('custom_domains.cache_seconds', 60);
        if ($ttl <= 0) { return self::lookup($host); }
        $data = Cache::remember('custom-domain:'.$host, $ttl, static fn () => self::lookup($host));
        return is_array($data) ? $data : null;
    }

    /** @return array<string,mixed>|null */
    private static function lookup(string $host): ?array
    {
        try {
            $row = DB::table('custom_domains as d')->join('resellers as r', 'r.id', '=', 'd.reseller_id')
                ->where('d.domain', $host)->whereNotNull('d.verified_at')->whereNull('d.suspended_at')
                ->whereIn('r.status', ['active', 'trial'])
                ->first(['d.id', 'd.domain', 'd.reseller_id', 'd.sales_point_id', 'd.primary', 'd.verified_at', 'd.ssl_status', 'd.dns_status', 'd.live_at',
                    'r.name as reseller_name', 'r.slug as reseller_slug']);
            if ($row === null) { return null; }
            $point = self::portalFor((int) $row->reseller_id, $row->sales_point_id !== null ? (int) $row->sales_point_id : null);
            if ($point === null) { return null; }
        } catch (Throwable) {
            return null;   // the table is not there yet (fresh install before the migration)
        }
        $branding = json_decode((string) ($point->branding ?: 'null'), true);
        $branding = is_array($branding) ? $branding : [];
        $branding['business_name'] = $branding['business_name'] ?? $point->name;
        return [
            'domain' => [
                'id' => (int) $row->id, 'domain' => (string) $row->domain, 'reseller_id' => (int) $row->reseller_id,
                'sales_point_id' => $row->sales_point_id !== null ? (int) $row->sales_point_id : null,
                'primary' => (bool) $row->primary, 'verified_at' => $row->verified_at,
                'ssl_status' => (string) $row->ssl_status, 'dns_status' => (string) $row->dns_status, 'live_at' => $row->live_at,
            ],
            'reseller' => ['id' => (int) $row->reseller_id, 'name' => (string) $row->reseller_name, 'slug' => (string) $row->reseller_slug],
            'sales_point' => ['id' => (int) $point->id, 'name' => (string) $point->name, 'slug' => (string) $point->slug, 'branding' => $branding],
            'brand' => HotspotTemplates::resolveBrand($branding),
            'white_label' => self::whiteLabel((int) $row->reseller_id),
        ];
    }

    /** The portal a domain shows: the one it is bound to, else the reseller's first active portal with a slug. */
    private static function portalFor(int $resellerId, ?int $salesPointId): ?object
    {
        $q = DB::table('sales_points')->where('reseller_id', $resellerId)->where('status', 'active')
            ->whereNotNull('slug')->where('slug', '!=', '');
        if ($salesPointId !== null) { return $q->where('id', $salesPointId)->first(); }
        return $q->orderBy('id')->first();
    }

    /** @return array<string,mixed>|null why a registered domain is not serving yet */
    public static function pending(string $host): ?array
    {
        $host = self::normalizeHost($host);
        try {
            $row = DB::table('custom_domains as d')->join('resellers as r', 'r.id', '=', 'd.reseller_id')->where('d.domain', $host)
                ->first(['d.domain', 'd.verified_at', 'd.suspended_at', 'r.status as reseller_status']);
        } catch (Throwable) {
            return null;
        }
        if ($row === null) { return null; }
        if ($row->suspended_at !== null) { return ['domain' => $host, 'state' => 'suspended']; }
        if ($row->verified_at === null) { return ['domain' => $host, 'state' => 'unverified']; }
        if (! in_array((string) $row->reseller_status, ['active', 'trial'], true)) { return ['domain' => $host, 'state' => 'inactive']; }
        return ['domain' => $host, 'state' => 'no_portal'];
    }

    /** Drop the cached lookups of a domain (and of its www alias). */
    public static function forget(?string $domain): void
    {
        $domain = self::normalizeHost($domain);
        if ($domain === '') { return; }
        foreach ([$domain, 'www.'.$domain] as $host) { try { Cache::forget('custom-domain:'.$host); } catch (Throwable) {} }
    }

    /** The tenant of the current request, when it came in on a reseller's own domain. @return array<string,mixed>|null */
    public static function current(): ?array
    {
        try {
            $request = request();
        } catch (Throwable) {
            return null;
        }
        if (! $request instanceof Request) { return null; }
        $tenant = $request->attributes->get('custom_domain');
        return is_array($tenant) ? $tenant : null;
    }

    /** Brand for the shared pages (sign-in, console header, legal): the reseller's on their domain, else the platform's. @return array<string,mixed> */
    public static function brandForView(): array
    {
        $tenant = self::current();
        if ($tenant === null) {
            return ['custom' => false, 'name' => 'RemitOva', 'logo_url' => '', 'primary' => '#0754e8', 'tagline' => 'Fast · Reliable · Affordable'];
        }
        $name = trim((string) ($tenant['brand']['business_name'] ?? ''));
        return [
            'custom' => true,
            'name' => $name !== '' ? $name : (string) $tenant['reseller']['name'],
            'logo_url' => (string) ($tenant['brand']['logo_url'] ?? ''),
            'primary' => (string) ($tenant['brand']['primary'] ?? '#0754e8'),
            'tagline' => (string) ($tenant['brand']['tagline'] ?? ''),
        ];
    }

    /**
     * The address a customer should be sent to for one of the reseller's portals.
     *
     * With a domain that is already serving (verified, unsuspended, of an active reseller, and it has answered
     * over HTTPS), the customer stays on the reseller's own domain: its front page when the domain is bound to
     * this portal, otherwise /connect/{slug} on that domain. Without one, the platform's /connect/{slug}.
     *
     * @param int|null $salesPointId the portal; null with $resellerId for "the reseller's main portal" (their primary domain's front page)
     */
    public static function portalUrl(?int $salesPointId, ?string $slug = null, string $query = '', ?int $resellerId = null): string
    {
        $suffix = $query === '' || str_starts_with($query, '?') ? $query : '?'.$query;
        $slug = (string) $slug;
        try {
            if ($salesPointId !== null && $resellerId === null) {
                $resellerId = (int) DB::table('sales_points')->where('id', $salesPointId)->value('reseller_id');
            }
            if ($salesPointId !== null) {
                $bound = self::servingDomains()->where('d.sales_point_id', $salesPointId)->orderByDesc('d.primary')->orderBy('d.id')->first(['d.domain']);
                if ($bound !== null) { return 'https://'.$bound->domain.'/'.$suffix; }
            }
            if ($resellerId !== null && $resellerId > 0) {
                $primary = self::servingDomains()->where('d.reseller_id', $resellerId)->orderByDesc('d.primary')->orderBy('d.id')->first(['d.domain']);
                // A reseller-wide link (no portal named) goes to the front page of their domain; any other portal of theirs keeps its own address.
                if ($primary !== null) { return 'https://'.$primary->domain.($salesPointId === null || $slug === '' ? '/' : '/connect/'.rawurlencode($slug)).$suffix; }
            }
        } catch (Throwable) {}
        return rtrim((string) env('SITE_URL', config('app.url')), '/').'/connect/'.rawurlencode($slug).$suffix;
    }

    /** @return \Illuminate\Database\Query\Builder domains that are verified, unsuspended, of an active reseller, and already serving */
    private static function servingDomains(): \Illuminate\Database\Query\Builder
    {
        return DB::table('custom_domains as d')->join('resellers as r', 'r.id', '=', 'd.reseller_id')
            ->whereNotNull('d.verified_at')->whereNull('d.suspended_at')->whereNotNull('d.live_at')
            ->whereIn('r.status', ['active', 'trial']);
    }

    /** Whether a portal slug belongs to this reseller (sales points only: that is what /connect/{slug} serves). */
    public static function ownsPortal(int $resellerId, string $slug): bool
    {
        if (preg_match('/^[a-z0-9-]{1,80}$/', $slug) !== 1) { return false; }
        return DB::table('sales_points')->where('reseller_id', $resellerId)->where('slug', $slug)->exists();
    }

    /** An active white-label licence that allows the platform badge to be hidden. */
    public static function whiteLabel(int $resellerId): bool
    {
        try {
            return DB::table('whitelabel_licenses')->where('reseller_id', $resellerId)->where('status', 'active')
                ->where('badge_removed', true)->whereNull('deleted_at')
                ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether the reseller's plan includes add-on domains.
     *
     * @return array{allowed:bool,plan:?array{code:string,name:string},reason:string}
     */
    public static function access(int $resellerId): array
    {
        try {
            $plan = DB::table('platform_subscriptions as s')->join('platform_plans as p', 'p.id', '=', 's.platform_plan_id')
                ->where('s.reseller_id', $resellerId)->whereIn('s.status', ['trial', 'active', 'pending'])
                ->orderByDesc('s.id')->first(['p.code', 'p.name', 'p.limits']);
        } catch (Throwable) {
            $plan = null;
        }
        $limits = $plan !== null ? json_decode((string) ($plan->limits ?? 'null'), true) : null;
        $limits = is_array($limits) ? $limits : [];
        if (array_key_exists('custom_domain', $limits)) {
            $allowed = (bool) $limits['custom_domain'];
        } else {
            $allowed = $plan !== null && in_array((string) $plan->code, (array) config('custom_domains.plans', []), true);
        }
        return [
            'allowed' => $allowed,
            'plan' => $plan !== null ? ['code' => (string) $plan->code, 'name' => (string) $plan->name] : null,
            'reason' => $allowed ? '' : 'Add-on domains are part of the Growth and Enterprise plans. Upgrade the plan to attach your own domain.',
        ];
    }

    /**
     * TXT ownership check: the token must appear in a TXT record of _remitova.<domain> or of the domain itself.
     *
     * @return array{verified:bool,seen:array<int,string>}
     */
    public static function txtMatches(string $domain, string $token): array
    {
        $verified = false; $seen = [];
        if ($token === '' || ! function_exists('dns_get_record')) { return ['verified' => false, 'seen' => []]; }
        foreach (['_remitova.'.$domain, $domain] as $host) {
            foreach (self::dns($host, DNS_TXT) as $rec) {
                $value = (string) ($rec['txt'] ?? ($rec['entries'][0] ?? ''));
                if ($value === '') { continue; }
                $seen[] = $value;
                if (str_contains($value, $token)) { $verified = true; break 2; }
            }
        }
        return ['verified' => $verified, 'seen' => array_values(array_unique($seen))];
    }

    /**
     * Is the domain pointing at the platform, and does it answer over HTTPS with a valid certificate?
     *
     * The HTTPS check only ever talks to a public address the domain itself resolves to, and only accepts a
     * response that carries this platform's marker for that exact host, so a domain aimed at an internal
     * service can neither reach it nor be mistaken for a live portal.
     *
     * @return array{domain:string,target:string,dns_status:string,cname:?string,addresses:array<int,string>,ssl_status:string,live:bool,detail:string}
     */
    public static function probe(string $domain): array
    {
        $domain = self::normalizeHost($domain);
        $target = self::cnameTarget();
        $cname = null; $addresses = [];
        foreach (self::dns($domain, DNS_CNAME) as $rec) {
            $cname = self::normalizeHost((string) ($rec['target'] ?? ''));
            if ($cname !== '') { break; }
        }
        foreach (self::dns($domain, DNS_A) as $rec) { if (! empty($rec['ip'])) { $addresses[] = (string) $rec['ip']; } }
        foreach (self::dns($domain, DNS_AAAA) as $rec) { if (! empty($rec['ipv6'])) { $addresses[] = (string) $rec['ipv6']; } }
        if ($addresses === [] && $cname !== null) {
            // The address records of a CNAME'd name are not returned for every resolver: ask for the target's.
            foreach (self::dns($cname, DNS_A) as $rec) { if (! empty($rec['ip'])) { $addresses[] = (string) $rec['ip']; } }
            foreach (self::dns($cname, DNS_AAAA) as $rec) { if (! empty($rec['ipv6'])) { $addresses[] = (string) $rec['ipv6']; } }
        }
        $points = $cname !== null && $target !== '' && ($cname === $target || str_ends_with($cname, '.'.$target));
        if (! $points && $addresses !== [] && $target !== '') {
            $platform = [];
            foreach (self::dns($target, DNS_A) as $rec) { if (! empty($rec['ip'])) { $platform[] = (string) $rec['ip']; } }
            if (function_exists('gethostbynamel')) { foreach ((array) (gethostbynamel($target) ?: []) as $ip) { $platform[] = (string) $ip; } }
            foreach ($addresses as $ip) { if (in_array($ip, $platform, true)) { $points = true; break; } }
        }
        $dnsStatus = $points ? 'ok' : (($cname === null && $addresses === []) ? 'pending' : 'mismatch');
        $result = [
            'domain' => $domain, 'target' => $target, 'dns_status' => $dnsStatus, 'cname' => $cname,
            'addresses' => array_values(array_unique($addresses)), 'ssl_status' => 'pending', 'live' => false,
            'detail' => $dnsStatus === 'ok'
                ? 'DNS points at the platform.'
                : ($dnsStatus === 'pending'
                    ? 'No DNS record for '.$domain.' yet. Create a CNAME to '.$target.' (or an A record for the platform address).'
                    : ($cname !== null
                        ? 'The CNAME points at '.$cname.', not at '.$target.'.'
                        : 'The domain has address records, but none of them belongs to the platform. A CNAME to '.$target.' is the reliable way.')),
        ];
        if ($dnsStatus === 'ok') {
            $https = self::httpsProbe($domain, $result['addresses']);
            $result['ssl_status'] = $https['status'];
            $result['live'] = $https['ok'];
            $result['detail'] = $https['detail'];
        }
        return $result;
    }

    /** @param array<int,string> $addresses @return array{ok:bool,status:string,detail:string} */
    private static function httpsProbe(string $domain, array $addresses): array
    {
        if ($addresses === []) { return ['ok' => false, 'status' => 'pending', 'detail' => 'The domain has no address record yet, so HTTPS cannot be checked.']; }
        foreach ($addresses as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return ['ok' => false, 'status' => 'pending', 'detail' => 'The domain resolves to a private or reserved address, so it cannot serve the public portal.'];
            }
        }
        $url = 'https://'.$domain.'/.well-known/netbill-probe';
        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! filter_var((string) ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            return ['ok' => false, 'status' => 'pending', 'detail' => 'DNS points at the platform, but this server cannot make the HTTPS check.'];
        }
        $context = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => 6, 'ignore_errors' => true, 'follow_location' => 0, 'header' => "Accept: application/json\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $domain, 'SNI_enabled' => true],
        ]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m) === 1) { $status = (int) $m[1]; }
        }
        if ($body === false || $status !== 200) {
            return ['ok' => false, 'status' => 'pending', 'detail' => 'DNS points at the platform, but HTTPS does not answer for '.$domain.' yet. The web server must issue a certificate for this domain (see “Going live” below).'];
        }
        $json = json_decode($body, true);
        if (! is_array($json) || ($json['platform'] ?? '') !== 'remitova' || self::normalizeHost((string) ($json['host'] ?? '')) !== $domain) {
            return ['ok' => false, 'status' => 'failed', 'detail' => 'The domain answers over HTTPS, but not from this platform.'];
        }
        return ['ok' => true, 'status' => 'issued', 'detail' => 'The domain is live: DNS points at the platform and HTTPS answers with a valid certificate.'];
    }

    /** @return array<int,array<string,mixed>> */
    private static function dns(string $host, int $type): array
    {
        if ($host === '' || ! function_exists('dns_get_record')) { return []; }
        try { return @dns_get_record($host, $type) ?: []; } catch (Throwable) { return []; }
    }

    /** Store the outcome of a probe on the domain row. */
    public static function applyProbe(int $id, array $probe): void
    {
        $row = DB::table('custom_domains')->where('id', $id)->first(['domain', 'live_at']);
        if ($row === null) { return; }
        $values = ['dns_status' => (string) $probe['dns_status'], 'dns_checked_at' => now(), 'ssl_status' => (string) $probe['ssl_status'], 'updated_at' => now()];
        if (! empty($probe['live']) && $row->live_at === null) { $values['live_at'] = now(); }
        DB::table('custom_domains')->where('id', $id)->update($values);
        self::forget((string) $row->domain);
    }

    /** Remember the first time a domain served its portal. */
    public static function touchLive(int $id): void
    {
        try {
            $row = DB::table('custom_domains')->where('id', $id)->whereNull('live_at')->first(['id', 'domain']);
            if ($row !== null) { DB::table('custom_domains')->where('id', $id)->update(['live_at' => now()]); self::forget((string) $row->domain); }
        } catch (Throwable) {}
    }

    /** Active portals a reseller may bind a domain to. @return array<int,array{id:int,name:string,slug:string}> */
    public static function portalOptions(int $resellerId): array
    {
        return DB::table('sales_points')->where('reseller_id', $resellerId)->where('status', 'active')
            ->whereNotNull('slug')->where('slug', '!=', '')->orderBy('id')->get(['id', 'name', 'slug'])
            ->map(static fn ($p) => ['id' => (int) $p->id, 'name' => (string) $p->name, 'slug' => (string) $p->slug])->all();
    }

    /** One row as the consoles show it. @return array<string,mixed> */
    public static function present(object $r): array
    {
        return [
            'id' => (int) $r->id, 'domain' => (string) $r->domain, 'verification_token' => (string) $r->verification_token,
            'verified_at' => $r->verified_at, 'ssl_status' => (string) $r->ssl_status, 'dns_status' => (string) $r->dns_status,
            'dns_checked_at' => $r->dns_checked_at ?? null, 'live_at' => $r->live_at ?? null, 'suspended_at' => $r->suspended_at ?? null,
            'primary' => (bool) $r->primary, 'sales_point_id' => isset($r->sales_point_id) && $r->sales_point_id !== null ? (int) $r->sales_point_id : null,
            'created_at' => $r->created_at,
        ];
    }
}
