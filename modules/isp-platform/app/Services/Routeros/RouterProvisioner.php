<?php
namespace App\Services\Routeros;

use App\Models\ClientSession;
use App\Models\IspRouter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Keeps MikroTik Hotspot users (and, when enabled, PPPoE secrets) in sync with paid client sessions.
 *
 * Every router account is named after its session (`nb-s<id>`) with a password derived from the session's
 * token hash, so provisioning is idempotent, needs no extra stored secret, and stops working the moment the
 * platform session is revoked. Outcomes are written to `audit_events`; nothing here throws at callers.
 */
class RouterProvisioner
{
    public const COMMENT_PREFIX = 'netbill:';
    public const PROFILE_PREFIX = 'nb-pkg-';
    public const STATIC_BINDING_PREFIX = 'netbill:static:';

    private const BREAKER_SECONDS = 30;

    /** @var array<int,float> router id => timestamp of the last connection failure (per process; expires quickly) */
    private array $trippedRouters = [];

    public function __construct(private readonly RouterGatewayFactory $factory) {}

    /** Bring one session (any status) in line with the routers of its reseller. Returns the outcome for the primary router. */
    public function syncSession(int $sessionId): string
    {
        try {
            $session = ClientSession::query()->find($sessionId);
            if (! $session) { return 'missing'; }
            $router = $this->primaryRouterFor($session);
            if (! $router) { return 'no_router'; }
            // A router without a heartbeat agent is marked offline within two minutes although it answers the API
            // perfectly well, so health never blocks the push: the breaker below is what protects against dead routers.
            if (($this->trippedRouters[$router->id] ?? 0) > microtime(true) - self::BREAKER_SECONDS) { return 'router_unreachable_skipped'; }
            return $this->syncSessionOnRouter($session, $router);
        } catch (Throwable $e) {
            Log::error('router.provision.failed', ['session_id' => $sessionId, 'error' => $e->getMessage()]);
            return 'error';
        }
    }

    /** Convenience for controllers: provision several sessions, returning [id => outcome]. */
    public function syncSessions(iterable $sessionIds): array
    {
        $outcomes = [];
        foreach ($sessionIds as $id) { $outcomes[(int)$id] = $this->syncSession((int)$id); }
        return $outcomes;
    }

    public function syncSessionOnRouter(ClientSession $session, IspRouter $router): string
    {
        $allowed = in_array((int)$session->id, $this->allowedSessionIds((int)$router->reseller_id), true);
        try {
            $gateway = $this->factory->forRouter($router);
            $outcome = $allowed ? $this->ensure($session, $router, $gateway) : $this->remove($session, $router, $gateway);
        } catch (Throwable $e) {
            if ($e instanceof RouterUnreachableException || ! $e instanceof RuntimeException) { $this->trippedRouters[$router->id] = microtime(true); }
            $this->audit((int)$session->reseller_id, 'router.provision_failed', 'client_session', (string)$session->id, ['router_id' => $router->id, 'action' => $allowed ? 'ensure' : 'remove', 'error' => $e->getMessage()]);
            Log::warning('router.provision.failed', ['session_id' => $session->id, 'router_id' => $router->id, 'error' => $e->getMessage()]);
            return 'unreachable';
        }
        if ($outcome === 'provisioned' || $outcome === 'updated') {
            $this->audit((int)$session->reseller_id, 'router.session_provisioned', 'client_session', (string)$session->id, ['router_id' => $router->id, 'outcome' => $outcome]);
        } elseif ($outcome === 'removed') {
            $this->audit((int)$session->reseller_id, 'router.session_revoked', 'client_session', (string)$session->id, ['router_id' => $router->id]);
        }
        return $outcome;
    }

    /** Full pass over one router: create accounts for every valid session of the reseller, delete everything else we own. */
    public function syncRouter(IspRouter $router): array
    {
        $summary = ['router_id' => $router->id, 'router' => $router->name, 'host' => $router->host, 'enabled' => (bool)$router->enabled, 'provisioned' => 0, 'removed' => 0, 'kept' => 0, 'errors' => []];
        if (! $router->enabled) { return $summary; }
        $services = $this->factory->services($router);
        try {
            $gateway = $this->factory->forRouter($router);
            $comment = self::COMMENT_PREFIX . $router->id;
            $users = $this->indexByName($gateway->print('/ip/hotspot/user', ['comment' => $comment]));
            $secrets = in_array('pppoe', $services, true) ? $this->indexByName($gateway->print('/ppp/secret', ['comment' => $comment])) : [];
            $allowedIds = $this->allowedSessionIds((int)$router->reseller_id);
            $expectedUsers = []; $expectedSecrets = [];
            foreach (ClientSession::query()->where('reseller_id', $router->reseller_id)->whereIntegerInRaw('id', $allowedIds)->orderBy('id')->cursor() as $session) {
                $username = RouterUserCredentials::username((int)$session->id);
                $expectedUsers[$username] = true;
                if ($session->isp_router_id !== $router->id) { DB::table('client_sessions')->where('id', $session->id)->update(['isp_router_id' => $router->id]); }
                try {
                    if (! isset($users[$username])) { $this->addHotspotUser($session, $router, $gateway, $comment); $summary['provisioned']++; }
                    else { $summary['kept']++; }
                    if (in_array('pppoe', $services, true)) {
                        $expectedSecrets[$username] = true;
                        if (! isset($secrets[$username])) { $this->addPppSecret($session, $gateway, $comment); }
                    }
                    $binding = $this->syncStaticBinding($session, $gateway);
                    if (in_array($binding, ['bound', 'updated', 'released'], true)) { $summary['static_bindings'] = ($summary['static_bindings'] ?? 0) + 1; }
                } catch (Throwable $e) {
                    $summary['errors'][] = 'session ' . $session->id . ': ' . $e->getMessage();
                    $this->audit((int)$session->reseller_id, 'router.provision_failed', 'client_session', (string)$session->id, ['router_id' => $router->id, 'action' => 'ensure', 'error' => $e->getMessage()]);
                    Log::warning('router.provision.failed', ['session_id' => $session->id, 'router_id' => $router->id, 'error' => $e->getMessage()]);
                }
            }
            $pppoe = in_array('pppoe', $services, true);
            foreach ($users as $username => $row) {
                if (isset($expectedUsers[$username])) { continue; }
                $this->dropActive($gateway, $username, $pppoe);
                try { $this->must($gateway->comm('/ip/hotspot/user/remove', ['.id' => $row['.id']])); $summary['removed']++; }
                catch (Throwable $e) { $summary['errors'][] = 'remove ' . $username . ': ' . $e->getMessage(); }
            }
            foreach ($secrets as $username => $row) {
                if (isset($expectedSecrets[$username])) { continue; }
                $this->dropActive($gateway, $username, $pppoe);
                try { $this->must($gateway->comm('/ppp/secret/remove', ['.id' => $row['.id']])); }
                catch (Throwable $e) { $summary['errors'][] = 'remove ppp ' . $username . ': ' . $e->getMessage(); }
            }
            if (in_array('hotspot', $services, true)) { $this->ensurePortalRedirect($router, $gateway, $summary); }
        } catch (Throwable $e) {
            $summary['errors'][] = 'router unreachable: ' . $e->getMessage();
            Log::warning('router.sync.unreachable', ['router_id' => $router->id, 'error' => $e->getMessage()]);
        }
        return $summary;
    }

    /** The router an immediate (post-payment) hook should touch: the session's own router, else the first healthy enabled router of the reseller. */
    public function primaryRouterFor(ClientSession $session): ?IspRouter
    {
        $enabled = IspRouter::query()->where('reseller_id', $session->reseller_id)->where('enabled', true);
        $healthy = (clone $enabled)->where('health', '<>', 'offline')->orderBy('id');
        if ($session->isp_router_id) {
            $own = (clone $healthy)->where('id', $session->isp_router_id)->first();
            if ($own) { return $own; }
        }
        $first = $healthy->first();
        if ($first) { return $first; }
        return $session->isp_router_id ? (clone $enabled)->where('id', $session->isp_router_id)->first() : $enabled->orderBy('id')->first();
    }

    /** Ids of sessions that AccessGate would admit right now (active, paid, client and reseller in good standing). */
    public function allowedSessionIds(int $resellerId): array
    {
        return DB::table('client_sessions as s')
            ->join('isp_clients as c', function ($j) { $j->on('c.id', '=', 's.isp_client_id')->on('c.reseller_id', '=', 's.reseller_id'); })
            ->join('resellers as r', 'r.id', '=', 's.reseller_id')
            ->join('billing_payments as p', 'p.id', '=', 's.billing_payment_id')
            ->where('s.reseller_id', $resellerId)->where('s.status', 'active')->whereNull('s.paused_at')->where('c.status', 'active')->whereIn('r.status', ['active', 'trial'])
            ->where(function ($q) { $q->whereNull('r.subscription_ends_at')->orWhere('r.subscription_ends_at', '>', \App\Services\Platform\ResellerSubscription::cutoff()); })
            ->whereNotNull('s.paid_until')->where('s.paid_until', '>', now())->where('p.status', 'succeeded')
            ->pluck('s.id')->map(static fn($id) => (int)$id)->all();
    }

    private function ensure(ClientSession $session, IspRouter $router, RouterGateway $gateway): string
    {
        $credentials = RouterUserCredentials::forSession($session);
        $words = $this->hotspotUserWords($session, $router, $gateway);
        $existing = $gateway->print('/ip/hotspot/user', ['name' => $credentials['username']]);
        if ($existing) {
            $set = ['.id' => $existing[0]['.id'], 'disabled' => 'no'] + array_diff_key($words, ['name' => true]);
            $this->must($gateway->comm('/ip/hotspot/user/set', $set));
            // limit-uptime is compared with the uptime used since the last reset, so an allowance that is rewritten
            // (a top-up, an extension, a resumed pause) is only honoured in full when the counter starts again.
            try { $gateway->comm('/ip/hotspot/user/reset-counters', ['.id' => $existing[0]['.id']]); } catch (Throwable) {}
            $outcome = 'updated';
        } else {
            $this->must($gateway->comm('/ip/hotspot/user/add', $words));
            $outcome = 'provisioned';
        }
        if (in_array('pppoe', $this->factory->services($router), true)) {
            $secretWords = $this->pppSecretWords($session, $gateway, self::COMMENT_PREFIX . $router->id);
            $secret = $gateway->print('/ppp/secret', ['name' => $credentials['username']]);
            if ($secret) {
                $set = ['.id' => $secret[0]['.id'], 'disabled' => 'no'] + array_diff_key($secretWords, ['name' => true]);
                if (! isset($set['remote-address']) && ! empty($secret[0]['remote-address'])) { $set['remote-address'] = ''; } // a static IP was released: blank it, a `set` without the word would keep the old address
                $this->must($gateway->comm('/ppp/secret/set', $set));
            }
            else { $this->must($gateway->comm('/ppp/secret/add', $secretWords)); }
        }
        $this->syncStaticBinding($session, $gateway);
        if ($session->isp_router_id !== $router->id) { DB::table('client_sessions')->where('id', $session->id)->update(['isp_router_id' => $router->id]); }
        return $outcome;
    }

    private function staticIpFor(ClientSession $session): ?string
    {
        $ip = DB::table('isp_clients')->where('id', $session->isp_client_id)->where('reseller_id', $session->reseller_id)->value('static_ip');
        return $ip ? (string)$ip : null;
    }

    /** Static IP (5.22): keep one hotspot IP binding per client (regular type, so the customer still logs in) when both the IP and MAC are known; release it otherwise. */
    private function syncStaticBinding(ClientSession $session, RouterGateway $gateway): string
    {
        $client = DB::table('isp_clients')->where('id', $session->isp_client_id)->where('reseller_id', $session->reseller_id)->first(['id', 'static_ip', 'mac_address']);
        $comment = self::STATIC_BINDING_PREFIX . ($client->id ?? $session->isp_client_id);
        $existing = $gateway->print('/ip/hotspot/ip-binding', ['comment' => $comment]);
        if ($client && $client->static_ip && $client->mac_address) {
            $words = ['mac-address' => strtoupper((string)$client->mac_address), 'address' => (string)$client->static_ip, 'type' => 'regular'];
            if ($existing) { $this->must($gateway->comm('/ip/hotspot/ip-binding/set', ['.id' => $existing[0]['.id']] + $words)); return 'updated'; }
            $this->must($gateway->comm('/ip/hotspot/ip-binding/add', $words + ['comment' => $comment]));
            $this->audit((int)$session->reseller_id, 'router.static_ip_bound', 'isp_client', (string)$client->id, ['session_id' => $session->id, 'static_ip' => $client->static_ip, 'mac_address' => $client->mac_address]);
            return 'bound';
        }
        if ($existing) {
            $this->must($gateway->comm('/ip/hotspot/ip-binding/remove', ['.id' => $existing[0]['.id']]));
            $this->audit((int)$session->reseller_id, 'router.static_ip_released', 'isp_client', (string)($client->id ?? $session->isp_client_id), ['session_id' => $session->id]);
            return 'released';
        }
        return 'none';
    }

    private function remove(ClientSession $session, IspRouter $router, RouterGateway $gateway): string
    {
        $username = RouterUserCredentials::username((int)$session->id);
        $removed = false;
        $paths = ['/ip/hotspot/user'];
        if (in_array('pppoe', $this->factory->services($router), true)) { $paths[] = '/ppp/secret'; }
        foreach ($paths as $path) {
            foreach ($gateway->print($path, ['name' => $username]) as $row) {
                $this->must($gateway->comm($path . '/remove', ['.id' => $row['.id']]));
                $removed = true;
            }
        }
        if ($this->dropActive($gateway, $username, count($paths) > 1) > 0) { $removed = true; }
        return $removed ? 'removed' : 'absent';
    }

    /**
     * End whatever is still connected as one account. Removing a hotspot user or a PPP secret does not end a live
     * session: without this the device keeps its connection until it disconnects by itself.
     *
     * @return int the number of live sessions ended
     */
    private function dropActive(RouterGateway $gateway, string $username, bool $pppoe): int
    {
        $ended = 0;
        $paths = ['/ip/hotspot/active' => 'user'];
        if ($pppoe) { $paths['/ppp/active'] = 'name'; }
        foreach ($paths as $path => $attribute) {
            try {
                foreach ($gateway->print($path, [$attribute => $username]) as $row) {
                    if (empty($row['.id'])) { continue; }
                    $result = $gateway->comm($path . '/remove', ['.id' => $row['.id']]);
                    if (empty($result['trap'])) { $ended++; }
                }
            } catch (Throwable) { /* a router without the hotspot or the PPP package traps: nothing is connected there */ }
        }
        return $ended;
    }

    private function addHotspotUser(ClientSession $session, IspRouter $router, RouterGateway $gateway, string $comment): void
    {
        $this->must($gateway->comm('/ip/hotspot/user/add', $this->hotspotUserWords($session, $router, $gateway)));
        $this->audit((int)$session->reseller_id, 'router.session_provisioned', 'client_session', (string)$session->id, ['router_id' => $router->id, 'outcome' => 'provisioned']);
    }

    private function addPppSecret(ClientSession $session, RouterGateway $gateway, string $comment): void
    {
        $this->must($gateway->comm('/ppp/secret/add', $this->pppSecretWords($session, $gateway, $comment)));
    }

    /** @return array<string,string> */
    private function pppSecretWords(ClientSession $session, RouterGateway $gateway, string $comment): array
    {
        $credentials = RouterUserCredentials::forSession($session);
        $words = ['name' => $credentials['username'], 'password' => $credentials['password'], 'service' => 'pppoe', 'comment' => $comment];
        $package = $this->packageFor($session);
        if ($package) {
            $linked = $this->linkedShapingProfile($package, 'pppoe_profile');
            $words['profile'] = $linked
                ? $this->ensureShapingProfile($gateway, '/ppp/profile', $linked, false)
                : $this->ensureProfile($gateway, '/ppp/profile', (int)$package->id, RouterUserCredentials::rateLimit(self::effectiveSpeed($package, $session)), false, self::fairUsageExceeded($package, $session) ? self::FUP_SUFFIX : '');
        }
        if ($static = $this->staticIpFor($session)) { $words['remote-address'] = $static; }
        return $words;
    }

    /** @return array<string,string> */
    private function hotspotUserWords(ClientSession $session, IspRouter $router, RouterGateway $gateway): array
    {
        $credentials = RouterUserCredentials::forSession($session);
        $words = ['name' => $credentials['username'], 'password' => $credentials['password'], 'comment' => self::COMMENT_PREFIX . $router->id];
        $package = $this->packageFor($session);
        if ($package) {
            $linked = $this->linkedShapingProfile($package, 'hotspot_profile');
            $words['profile'] = $linked
                ? $this->ensureShapingProfile($gateway, '/ip/hotspot/user/profile', $linked, true)
                : $this->ensureProfile($gateway, '/ip/hotspot/user/profile', (int)$package->id, RouterUserCredentials::rateLimit(self::effectiveSpeed($package, $session)), true, self::fairUsageExceeded($package, $session) ? self::FUP_SUFFIX : '');
        }
        if ($session->paid_until) { $words['limit-uptime'] = RouterUserCredentials::uptime($session->paid_until); }
        return $words;
    }

    public const FUP_SUFFIX = '-fup';

    /** True when the package has a data cap and the session has used it up (fair usage policy, 5.12). */
    public static function fairUsageExceeded(object $package, object $session): bool
    {
        $cap = (int)($package->data_cap_mb ?? 0);
        return $cap > 0 && ((int)($session->bytes_in ?? 0) + (int)($session->bytes_out ?? 0)) >= $cap * 1048576;
    }

    /** Speed a session should get right now: the package speed, or the throttle speed once the cap is used up (default: a tenth of the speed, at least 1 Mbps). */
    public static function effectiveSpeed(object $package, object $session): int
    {
        if (! self::fairUsageExceeded($package, $session)) { return (int)$package->speed_mbps; }
        $throttle = (int)($package->throttle_speed_mbps ?? 0);
        return $throttle > 0 ? $throttle : max(1, intdiv((int)$package->speed_mbps, 10));
    }

    /** Accounting hook: when a live session crosses its data cap, mark it and push the throttled profile right away (the five-minute pass is the safety net). */
    public function applyFairUsage(int $sessionId): string
    {
        $session = ClientSession::query()->find($sessionId);
        if (! $session || $session->status !== 'active') { return 'not_active'; }
        $package = $this->packageFor($session);
        if (! $package || ! self::fairUsageExceeded($package, $session)) { return 'within_cap'; }
        if ($session->throttled_at) { return 'already_throttled'; }
        DB::table('client_sessions')->where('id', $session->id)->update(['throttled_at' => now(), 'updated_at' => now()]);
        $outcome = $this->syncSession($sessionId);
        $this->audit((int)$session->reseller_id, 'session.fair_usage_throttled', 'client_session', (string)$session->id, ['package_id' => $package->id, 'data_cap_mb' => (int)$package->data_cap_mb, 'speed_mbps' => self::effectiveSpeed($package, $session), 'outcome' => $outcome]);
        return 'throttled';
    }

    /** Make sure a per-package profile with the package speed exists; hotspot profiles inherit address-pool/shared-users from the router default. */
    private function ensureProfile(RouterGateway $gateway, string $path, int $packageId, string $rateLimit, bool $hotspot = false, string $suffix = ''): string
    {
        return $this->writeProfile($gateway, $path, self::PROFILE_PREFIX . $packageId.$suffix, $rateLimit, 'netbill package ' . $packageId, $hotspot);
    }

    /** The shaping profile a package points at, when it is enabled and of the kind this table uses (B6). */
    private function linkedShapingProfile(object $package, string $kind): ?object
    {
        $id = (int)($package->shaping_profile_id ?? 0);
        if ($id <= 0) { return null; }
        try { $row = DB::table('shaping_profiles')->where('id', $id)->where('enabled', true)->first(); } catch (Throwable) { return null; }
        return $row && (string)$row->kind === $kind ? $row : null;
    }

    /** The profile "Sync profiles" pushes for a shaping profile, created here when it does not exist yet. */
    private function ensureShapingProfile(RouterGateway $gateway, string $path, object $profile, bool $hotspot): string
    {
        $rate = RouterUserCredentials::shapingRate((int)$profile->download_kbps, (int)$profile->upload_kbps, $profile->burst_download_kbps ? (int)$profile->burst_download_kbps : null, $profile->burst_upload_kbps ? (int)$profile->burst_upload_kbps : null);
        return $this->writeProfile($gateway, $path, 'rva-'.$profile->name, $rate, 'netbill shaping '.$profile->id, $hotspot);
    }

    private function writeProfile(RouterGateway $gateway, string $path, string $name, string $rateLimit, string $comment, bool $hotspot): string
    {
        $existing = $gateway->print($path, ['name' => $name]);
        if ($existing) {
            if ((string)($existing[0]['rate-limit'] ?? '') !== $rateLimit) { $this->must($gateway->comm($path . '/set', ['.id' => $existing[0]['.id'], 'rate-limit' => $rateLimit])); }
            return $name;
        }
        $words = ['name' => $name, 'rate-limit' => $rateLimit, 'comment' => $comment];
        if ($hotspot) {
            $default = $gateway->print($path, ['name' => 'default'])[0] ?? [];
            foreach (['address-pool', 'shared-users'] as $attribute) {
                if (isset($default[$attribute]) && $default[$attribute] !== '' && $default[$attribute] !== 'none') { $words[$attribute] = $default[$attribute]; }
            }
        }
        $this->must($gateway->comm($path . '/add', $words));
        return $name;
    }

    /**
     * Captive-portal redirect: Wi-Fi guests land on the reseller's package page (/connect/{sales-point}) and come back
     * to it when a bundle ends. Writes the redirect pages into the RemitOva hotspot folder, points the hotspot server
     * profiles at it, allows HTTP-PAP logins from the portal and opens the portal host in the walled garden.
     * RouterOS ≥ 7.9 can write files over the API; older routers get a note in the summary, never a failed sync.
     * @param array<string,mixed> $summary
     */
    private function ensurePortalRedirect(IspRouter $router, RouterGateway $gateway, array &$summary): void
    {
        $portal = HotspotPortalRedirect::portalUrl($router);
        $summary['portal_url'] = $portal;
        $record = static function (string $status, int $changed = 0) use ($router, $portal): void {
            DB::table('isp_routers')->where('id', $router->id)->update(['portal_redirect' => json_encode(['url' => $portal, 'status' => $status, 'directory' => HotspotPortalRedirect::DIRECTORY, 'changed' => $changed, 'checked_at' => now()->toIso8601String()]), 'updated_at' => now()]);
        };
        if ($portal === null) { $summary['portal_redirect'] = 'no sales point'; $record('no sales point'); return; }
        try {
            $profileNames = [];
            foreach ($gateway->print('/ip/hotspot') as $server) { $profileNames[] = (string)($server['profile'] ?? 'hsprof1'); }
            $profileNames = array_values(array_unique($profileNames));
            if ($profileNames === []) { $summary['portal_redirect'] = 'no hotspot server'; $record('no hotspot server'); return; }
            $changed = 0; $kept = 0;
            $files = $gateway->print('/file');
            foreach (HotspotPortalRedirect::files($portal) as $name => $html) {
                $path = HotspotPortalRedirect::DIRECTORY.'/'.$name;
                $existing = null;
                foreach ($files as $row) { // names may be reported with a flash/ prefix on NAND devices
                    $reported = (string)($row['name'] ?? '');
                    if ($reported === $path || str_ends_with($reported, '/'.$path)) { $existing = $row; break; }
                }
                if ($existing && ($existing['contents'] ?? null) === $html) { $kept++; continue; }
                $this->must($existing
                    ? $gateway->comm('/file/set', ['.id' => $existing['.id'], 'contents' => $html])
                    : $gateway->comm('/file/add', ['name' => $path, 'type' => 'file', 'contents' => $html]));
                $changed++;
            }
            foreach ($profileNames as $profileName) {
                $profile = $gateway->print('/ip/hotspot/profile', ['name' => $profileName])[0] ?? null;
                if (! $profile) { continue; }
                $words = ['.id' => $profile['.id']];
                if (($profile['html-directory'] ?? '') !== HotspotPortalRedirect::DIRECTORY) { $words['html-directory'] = HotspotPortalRedirect::DIRECTORY; }
                $loginBy = array_values(array_filter(array_map('trim', explode(',', (string)($profile['login-by'] ?? '')))));
                if (! in_array('http-pap', $loginBy, true)) { $words['login-by'] = implode(',', array_merge($loginBy, ['http-pap'])); }
                if (count($words) > 1) { $this->must($gateway->comm('/ip/hotspot/profile/set', $words)); $changed++; }
            }
            $changed += $this->syncWalledGarden($gateway, $portal);
            $status = $changed > 0 ? 'installed' : 'kept';
            $summary['portal_redirect'] = $status; $summary['portal_pages'] = count(HotspotPortalRedirect::PAGES);
            $record($status, $changed);
            if ($changed > 0) {
                $this->audit((int)$router->reseller_id, 'router.portal_redirect_installed', 'isp_router', (string)$router->id, ['portal' => $portal, 'directory' => HotspotPortalRedirect::DIRECTORY, 'changed' => $changed, 'kept' => $kept]);
            }
        } catch (Throwable $e) {
            $reason = str_contains($e->getMessage(), 'no such command') ? 'unsupported: RouterOS 7.9+ is needed to write hotspot pages over the API' : 'failed: '.$e->getMessage();
            $summary['portal_redirect'] = $reason;
            $summary['errors'][] = 'portal redirect '.$reason;
            $record($reason);
            Log::warning('router.portal_redirect.failed', ['router_id' => $router->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Walled-garden entries for the portal (comment-tagged, so only RemitOva's own entries are touched).
     * HTTP by host name; HTTPS by IP address (plus port 80) and DNS, because the hotspot cannot match HTTPS by name.
     * Stale address entries are only removed when the portal host resolved, so a DNS hiccup never cuts guests off.
     */
    private function syncWalledGarden(RouterGateway $gateway, string $portal): int
    {
        $wanted = HotspotPortalRedirect::walledGarden($portal);
        $addressesKnown = HotspotPortalRedirect::portalAddresses($portal) !== [];
        $changed = 0; $tag = HotspotPortalRedirect::COMMENT;
        $ours = array_values(array_filter($gateway->print('/ip/hotspot/walled-garden'), static fn (array $r): bool => ($r['comment'] ?? '') === $tag));
        $have = array_map(static fn (array $r): string => (string)($r['dst-host'] ?? ''), $ours);
        foreach (array_values(array_diff($wanted['http'], $have)) as $host) { $this->must($gateway->comm('/ip/hotspot/walled-garden/add', ['action' => 'accept', 'dst-host' => $host, 'comment' => $tag])); $changed++; }
        foreach ($ours as $row) { if (! in_array((string)($row['dst-host'] ?? ''), $wanted['http'], true)) { $this->must($gateway->comm('/ip/hotspot/walled-garden/remove', ['.id' => $row['.id']])); $changed++; } }

        $key = static function (array $e): string { $e = array_filter(array_map('strval', array_intersect_key($e, array_flip(['dst-address', 'dst-port', 'protocol']))), static fn (string $v): bool => $v !== ''); ksort($e); return (string)json_encode($e); };
        $ours = array_values(array_filter($gateway->print('/ip/hotspot/walled-garden/ip'), static fn (array $r): bool => ($r['comment'] ?? '') === $tag));
        $have = array_map($key, $ours);
        $want = array_map($key, $wanted['ip']);
        foreach (array_values(array_diff($want, $have)) as $entry) {
            $this->must($gateway->comm('/ip/hotspot/walled-garden/ip/add', ['action' => 'accept', 'comment' => $tag] + array_filter((array)json_decode((string)$entry, true), static fn ($v): bool => $v !== '' && $v !== null)));
            $changed++;
        }
        foreach ($ours as $i => $row) {
            if (in_array($have[$i], $want, true) || (! $addressesKnown && isset($row['dst-address']))) { continue; }
            $this->must($gateway->comm('/ip/hotspot/walled-garden/ip/remove', ['.id' => $row['.id']])); $changed++;
        }
        return $changed;
    }

    private function packageFor(ClientSession $session): ?object
    {
        if (! $session->billing_payment_id) { return null; }
        return DB::table('billing_payments as p')->join('internet_packages as pkg', 'pkg.id', '=', 'p.internet_package_id')->where('p.id', $session->billing_payment_id)->select(['pkg.id', 'pkg.speed_mbps', 'pkg.validity_minutes', 'pkg.data_cap_mb', 'pkg.throttle_speed_mbps', 'pkg.shaping_profile_id'])->first();
    }

    /** @param array<int, array<string,string>> $rows @return array<string, array<string,string>> */
    private function indexByName(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) { if (isset($row['name'], $row['.id'])) { $indexed[$row['name']] = $row; } }
        return $indexed;
    }

    /** @param array{replies?:array,trap?:?string,done?:bool} $result */
    private function must(array $result): array
    {
        if (! empty($result['trap'])) { throw new RuntimeException('RouterOS: ' . $result['trap']); }
        return $result;
    }

    private function audit(int $resellerId, string $event, string $subjectType, string $subjectId, array $metadata): void
    {
        try {
            DB::table('audit_events')->insert(['reseller_id' => $resellerId, 'event' => $event, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'created_at' => now()]);
        } catch (Throwable) { /* auditing must never break provisioning */ }
    }
}
