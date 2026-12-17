<?php

namespace App\Services\Access;

use App\Services\Routeros\RouterUserCredentials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * FreeRADIUS-facing bridge (feature 8.06): the platform speaks HTTPS only, so the RADIUS daemon on the
 * router (or a FreeRADIUS box next to it) terminates UDP and forwards Access-Request / Accounting-Request
 * attributes to these endpoints through `rlm_rest` (see docs/RADIUS.md). Every call is authenticated with the
 * shared `RADIUS_BRIDGE_TOKEN` bearer token; the subscriber password is the derived router account password
 * (RouterUserCredentials) so no plaintext credential is ever stored, and authorisation reuses the same
 * AccessGate rule the captive portal uses (paid session, active client, active or trialing reseller).
 */
final class RadiusBridge
{
    public function __construct(private readonly AccessGate $gate) {}

    /** @return array<string,mixed> */
    public function authorize(array $d): array
    {
        $username = (string)($d['User-Name'] ?? $d['username'] ?? '');
        $password = (string)($d['User-Password'] ?? $d['password'] ?? '');
        if (preg_match('/^'.preg_quote(RouterUserCredentials::PREFIX, '/').'(\d+)$/', $username, $m) !== 1) {
            return self::reject('Unknown user', 'unknown_user');
        }
        $session = DB::table('client_sessions')->where('id', (int)$m[1])->first();
        if (! $session) { return self::reject('Unknown user', 'unknown_user'); }
        $expected = RouterUserCredentials::password((int)$session->id, (string)$session->session_token_hash);
        if ($expected === '' || ! hash_equals($expected, $password)) {
            Log::warning('radius.password_mismatch', ['session_id' => (int)$session->id]);
            return self::reject('Wrong password', 'bad_password');
        }
        if (! $this->gate->allowedSession($session)) {
            return self::reject('No active bundle. Buy a package to continue.', 'not_authorized');
        }
        $package = DB::table('billing_payments')->where('id', $session->billing_payment_id)->value('internet_package_id');
        $pkg = $package ? DB::table('internet_packages')->where('id', $package)->first() : null;
        // MAC allow-list (RADIUS feature): when the reseller maintains an allow-list for this site, only listed devices pass.
        $calling = strtolower(str_replace('-', ':', (string)($d['Calling-Station-Id'] ?? $d['calling_station_id'] ?? '')));
        if ($calling !== '' && DB::table('mac_allowlist')->where('reseller_id', $session->reseller_id)->where('enabled', true)->exists()
            && ! DB::table('mac_allowlist')->where('reseller_id', $session->reseller_id)->where('enabled', true)->where('mac_address', $calling)->exists()) {
            return self::reject('This device is not on the network allow-list.', 'mac_not_allowlisted');
        }
        // Anti-sharing: the bundle's device limit (or the customer's) caps concurrent sessions with different MACs.
        $limit = (int)($pkg->device_limit ?? (DB::table('isp_clients')->where('id', $session->isp_client_id)->value('max_devices') ?? 1));
        if ($calling !== '' && $session->mac_address !== null && $calling !== strtolower((string)$session->mac_address)) {
            $others = DB::table('client_sessions')->where('reseller_id', $session->reseller_id)->where('isp_client_id', $session->isp_client_id)->where('status', 'active')->where('paid_until', '>', now())->whereNotNull('mac_address')->where('id', '<>', $session->id)->distinct()->count('mac_address');
            if ($others >= max(1, $limit)) { return self::reject('Device limit reached for this bundle ('.$limit.').', 'device_limit'); }
        }
        $secondsLeft = max(60, (int)ceil(\Illuminate\Support\Carbon::parse($session->paid_until)->getTimestamp() - now()->getTimestamp()));
        $speed = $session->throttled_at ? (int)($pkg->throttle_speed_mbps ?? $pkg->speed_mbps ?? 1) : (int)($pkg->speed_mbps ?? 1);
        $client = DB::table('isp_clients')->where('id', $session->isp_client_id)->first();
        if (($d['Calling-Station-Id'] ?? $d['calling_station_id'] ?? '') !== '' && $session->mac_address !== null) {
            $calling = strtolower(str_replace('-', ':', (string)($d['Calling-Station-Id'] ?? $d['calling_station_id'])));
            if ($calling !== strtolower((string)$session->mac_address)) { return self::reject('This bundle is locked to the device that bought it.', 'mac_mismatch'); }
        }
        $reply = [
            'Reply-Message' => 'Welcome'.($client?->name ? ', '.$client->name : ''),
            'Session-Timeout' => $secondsLeft,
            'Idle-Timeout' => 1800,
            'Mikrotik-Rate-Limit' => RouterUserCredentials::rateLimit($speed > 0 ? $speed : null),
            'WISPR-Bandwidth-Max-Down' => ($speed > 0 ? $speed : 1) * 1000000,
            'WISPR-Bandwidth-Max-Up' => ((int)($pkg->speed_up_mbps ?? 0) > 0 ? (int)$pkg->speed_up_mbps : ($speed > 0 ? $speed : 1)) * 1000000,
            // RADIUS feature set: interim accounting cadence, WISPr termination/redirect, concurrent-session cap (enforced by FreeRADIUS's Simultaneous-Use check).
            'Acct-Interim-Interval' => (int)($session->interim_interval ?? 300),
            'WISPr-Session-Terminate-Time' => strtotime((string)$session->paid_until) ?: (time() + $secondsLeft),
            'WISPr-Redirection-URL' => \App\Support\CustomDomain::portalUrl(null, (string)(DB::table('resellers')->where('id', $session->reseller_id)->value('slug') ?? ''), '', (int)$session->reseller_id),
            'Simultaneous-Use' => (int)($pkg->simultaneous_use ?? 1),
        ];
        if (! empty($pkg?->data_cap_mb)) { $reply['Mikrotik-Total-Limit'] = (int)$pkg->data_cap_mb * 1048576; }
        if (! empty($pkg?->cir_mbps)) { $reply['WISPr-Bandwidth-Min-Down'] = (int)$pkg->cir_mbps * 1000000; }
        if (! empty($pkg?->mir_mbps)) { $reply['WISPr-Bandwidth-Max-Down'] = (int)$pkg->mir_mbps * 1000000; }
        $attrs = [];
        foreach ($reply as $name => $value) { $attrs[] = ['name' => $name, 'value' => $value, 'op' => '=']; }
        return ['control' => [['name' => 'Auth-Type', 'op' => ':=', 'value' => 'Accept'], ['name' => 'Cleartext-Password', 'op' => ':=', 'value' => $password]], 'reply' => $attrs, 'session_id' => (int)$session->id, 'authorized' => true];
    }

    /** @return array<string,mixed> */
    public function postAuth(array $d): array
    {
        $username = (string)($d['User-Name'] ?? $d['username'] ?? '');
        if (preg_match('/^'.preg_quote(RouterUserCredentials::PREFIX, '/').'(\d+)$/', $username, $m) === 1) {
            $session = DB::table('client_sessions')->where('id', (int)$m[1])->first();
            $called = (string)($d['Called-Station-Id'] ?? $d['NAS-IP-Address'] ?? '');
            if ($session && $called !== '') {
                $routerId = DB::table('isp_routers')->where('reseller_id', $session->reseller_id)->whereRaw('lower(host) = lower(?)', [$called])->value('id') ?? DB::table('isp_routers')->where('reseller_id', $session->reseller_id)->whereRaw('lower(host) = lower(?)', [(string)($d['NAS-IP-Address'] ?? '')])->value('id');
                $changes = ['updated_at' => now()];
                if ($routerId) { $changes['isp_router_id'] = (int)$routerId; }
                if (! empty($d['Framed-IP-Address'])) { $changes['ip_address'] = (string)$d['Framed-IP-Address']; }
                DB::table('client_sessions')->where('id', $session->id)->update($changes);
            }
        }
        return ['post-auth' => true];
    }

    /**
     * Standard Accounting-Request attributes → the same session bookkeeping as RadiusController::accounting.
     * @return array<string,mixed>
     */
    public function accounting(array $d): array
    {
        $username = (string)($d['User-Name'] ?? $d['username'] ?? '');
        if (preg_match('/^'.preg_quote(RouterUserCredentials::PREFIX, '/').'(\d+)$/', $username, $m) !== 1) { return ['accepted' => true, 'ignored' => 'unknown_user']; }
        $status = strtolower((string)($d['Acct-Status-Type'] ?? $d['status'] ?? ''));
        $status = match ($status) { 'start' => 'start', 'interim-update', 'interim' => 'interim', 'stop' => 'stop', default => 'interim' };
        $session = DB::table('client_sessions')->where('id', (int)$m[1])->lockForUpdate()->first();
        if (! $session) { return ['accepted' => true, 'ignored' => 'unknown_session']; }
        $authorized = $this->gate->allowedSession($session);
        if ($status === 'start' && ! $authorized) { return ['accept' => false, 'authorized' => false, 'disconnect_required' => true, 'reason' => 'payment_or_license_invalid']; }
        $totalIn = (int)($d['Acct-Input-Octets'] ?? $d['input_octets'] ?? $session->bytes_in);
        $totalOut = (int)($d['Acct-Output-Octets'] ?? $d['output_octets'] ?? $session->bytes_out);
        $changes = ['bytes_in' => max((int)$session->bytes_in, $totalIn), 'bytes_out' => max((int)$session->bytes_out, $totalOut), 'last_accounting_at' => now(), 'updated_at' => now()];
        if ($status === 'stop') { $changes['status'] = 'expired'; $changes['paid_until'] = now(); $changes['ended_reason'] = 'radius_accounting_stop'; }
        elseif (! $authorized) { $changes['status'] = 'revoked'; $changes['paid_until'] = now(); $changes['ended_reason'] = 'payment_or_license_invalid'; }
        if (! empty($d['Framed-IP-Address']) && $d['Framed-IP-Address'] !== $session->ip_address) { $changes['ip_address'] = (string)$d['Framed-IP-Address']; }
        DB::table('client_sessions')->where('id', $session->id)->where('reseller_id', $session->reseller_id)->update($changes);
        return ['accept' => true, 'authorized' => $authorized && $status !== 'stop', 'disconnect_required' => $status === 'stop' || ! $authorized, 'session_id' => (int)$session->id];
    }

    /** @return array{control:array<int,array{name:string,op:string,value:string}>,reply:array<int,array{name:string,op:string,value:string}>,authorized:bool,reason:string} */
    private static function reject(string $message, string $reason): array
    {
        return ['control' => [['name' => 'Auth-Type', 'op' => ':=', 'value' => 'Reject']], 'reply' => [['name' => 'Reply-Message', 'op' => '=', 'value' => $message]], 'authorized' => false, 'reason' => $reason];
    }
}
