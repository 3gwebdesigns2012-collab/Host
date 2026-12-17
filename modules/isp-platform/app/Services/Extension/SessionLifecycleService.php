<?php

namespace App\Services\Extension;

use App\Services\Routeros\SocketRouterGateway;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ends client sessions (AP.224 bulk disconnect, AO.213 device cleanup, emergency stop) with a stored reason.
 * The platform row is always updated first (that is what the captive portal and RADIUS sync read); the router-side
 * kick is best-effort through the existing RouterOS gateway and never blocks the caller.
 */
final class SessionLifecycleService
{
    /**
     * @param iterable<int, object>|array<int, int> $sessions rows or ids from client_sessions
     * @return array{ended:int, router_kicks:int, errors:string[]}
     */
    public static function end(iterable $sessions, string $reason, int $actorId = 0, int $resellerId = 0): array
    {
        $out = ['ended' => 0, 'router_kicks' => 0, 'errors' => []];
        $byRouter = [];
        foreach ($sessions as $s) {
            $row = is_object($s) ? $s : DB::table('client_sessions')->where('id', (int) $s)->first();
            if (! $row || ($row->status ?? '') !== 'active') { continue; }
            if ($resellerId > 0 && (int) $row->reseller_id !== $resellerId) { continue; }
            $updated = DB::table('client_sessions')->where('id', $row->id)->where('status', 'active')->update(['status' => 'revoked', 'ended_reason' => mb_substr($reason, 0, 60), 'updated_at' => now()]);
            if (! $updated) { continue; }
            $out['ended']++;
            if (! empty($row->isp_router_id)) { $byRouter[(int) $row->isp_router_id][] = ['mac' => (string) ($row->mac_address ?? ''), 'session' => (int) $row->id]; }
            try { WorkflowEngine::activity((int) $row->reseller_id, 'session.end', 'client_session', (int) $row->id, ['actor' => (string) $actorId, 'reason' => $reason]); } catch (Throwable) {}
        }
        foreach ($byRouter as $routerId => $entries) {
            try { $out['router_kicks'] += self::kick((int) $routerId, array_column($entries, 'mac'), array_column($entries, 'session')); }
            catch (Throwable $e) { $out['errors'][] = 'router #'.$routerId.': '.class_basename($e); Log::info('session end router kick skipped: '.$e->getMessage()); }
        }
        return $out;
    }

    /**
     * Best-effort: remove the hotspot/PPP entries of these MACs on one router so the device drops now (the platform row
     * already says the session is over, so a reconnect is refused by AccessGate). Returns the number of entries removed.
     *
     * @param string[] $macs
     * @param int[] $sessionIds the ended sessions, so PPPoE (which has no MAC) can be matched by account name
     */
    public static function kick(int $routerId, array $macs, array $sessionIds = []): int
    {
        $removed = 0;
        $router = DB::table('isp_routers')->where('id', $routerId)->first();
        if (! $router || empty($router->credentials_encrypted)) { return 0; }
        $credentials = json_decode(Crypt::decryptString((string) $router->credentials_encrypted), true) ?: [];
        if (empty($credentials['username']) || empty($credentials['password'])) { return 0; }
        $gateway = new SocketRouterGateway((string) $router->host, (int) ($router->api_port ?? 8728), $credentials + ['timeout' => 3]);
        foreach (array_filter(array_unique($macs)) as $mac) {
            $active = $gateway->print('/ip/hotspot/active', ['mac-address' => strtoupper((string) $mac)]);
            foreach ($active as $entry) { if (! empty($entry['.id'])) { $gateway->comm('/ip/hotspot/active/remove', ['numbers' => $entry['.id']]); $removed++; } }
        }
        // By account as well: a device whose MAC was never recorded, and every PPPoE session (matched by name).
        foreach (array_unique(array_map('intval', $sessionIds)) as $id) {
            if ($id <= 0) { continue; }
            $name = \App\Services\Routeros\RouterUserCredentials::username($id);
            foreach (['/ip/hotspot/active' => 'user', '/ppp/active' => 'name'] as $path => $attribute) {
                try {
                    foreach ($gateway->print($path, [$attribute => $name]) as $entry) {
                        if (! empty($entry['.id'])) { $gateway->comm($path . '/remove', ['numbers' => $entry['.id']]); $removed++; }
                    }
                } catch (Throwable) { /* no hotspot or no PPP package on this router */ }
            }
        }
        return $removed;
    }

    /** Sessions paused right now (AO.204). */
    public static function pause(int $resellerId, int $sessionId, int $maxPerDay, int $maxPausedHours): array
    {
        $s = DB::table('client_sessions')->where('id', $sessionId)->where('reseller_id', $resellerId)->where('status', 'active')->first();
        if (! $s) { return ['ok' => false, 'reason' => 'session_not_found']; }
        if (! empty($s->paused_at)) { return ['ok' => true, 'already' => true, 'remaining_minutes' => (int) $s->pause_remaining_minutes]; }
        $today = DB::table('client_sessions')->where('reseller_id', $resellerId)->where('isp_client_id', $s->isp_client_id)->whereNotNull('paused_at')->whereDate('paused_at', now()->toDateString())->count();
        if ($today >= max(0, $maxPerDay)) { return ['ok' => false, 'reason' => 'daily_pause_limit', 'limit' => $maxPerDay]; }
        $remaining = max(0, (int) (now()->diffInMinutes($s->paid_until, false)));
        if ($remaining <= 0) { return ['ok' => false, 'reason' => 'nothing_left_to_pause']; }
        $pausedMinutes = min($remaining, $maxPausedHours * 60);
        DB::table('client_sessions')->where('id', $s->id)->update(['paused_at' => now(), 'pause_remaining_minutes' => $pausedMinutes, 'updated_at' => now()]);
        self::pushToRouter((int) $s->id);
        return ['ok' => true, 'remaining_minutes' => $pausedMinutes, 'max_paused_hours' => $maxPausedHours];
    }

    public static function resume(int $resellerId, int $sessionId): array
    {
        $s = DB::table('client_sessions')->where('id', $sessionId)->where('reseller_id', $resellerId)->where('status', 'active')->first();
        if (! $s) { return ['ok' => false, 'reason' => 'session_not_found']; }
        if (empty($s->paused_at)) { return ['ok' => true, 'already' => true]; }
        $remaining = max(0, (int) $s->pause_remaining_minutes);
        $paidUntil = $remaining > 0 ? now()->addMinutes($remaining) : ($s->paid_until ?? now());
        DB::table('client_sessions')->where('id', $s->id)->update(['paused_at' => null, 'pause_remaining_minutes' => 0, 'paid_until' => $paidUntil, 'updated_at' => now()]);
        self::pushToRouter((int) $s->id);
        return ['ok' => true, 'paid_until' => $paidUntil];
    }

    public static function extend(int $resellerId, int $sessionId, int $minutes, string $reason): array
    {
        $minutes = max(1, min(24 * 60, $minutes));
        $s = DB::table('client_sessions')->where('id', $sessionId)->where('reseller_id', $resellerId)->where('status', 'active')->first();
        if (! $s) { return ['ok' => false, 'reason' => 'session_not_found']; }
        $base = ! empty($s->paused_at) ? now() : \Illuminate\Support\Carbon::parse($s->paid_until ?? now());
        $until = $base->isPast() ? now()->addMinutes($minutes) : $base->addMinutes($minutes);
        DB::table('client_sessions')->where('id', $s->id)->update(['paid_until' => $until, 'updated_at' => now()]);
        self::pushToRouter((int) $s->id);
        return ['ok' => true, 'paid_until' => $until, 'added_minutes' => $minutes, 'reason' => $reason];
    }

    /** The database is the source of truth, but the router only knows what it was told: rewrite the account now. */
    private static function pushToRouter(int $sessionId): void
    {
        try { app(\App\Services\Routeros\RouterProvisioner::class)->syncSession($sessionId); }
        catch (Throwable $e) { Log::info('session change router sync skipped: '.$e->getMessage()); }
    }
}
