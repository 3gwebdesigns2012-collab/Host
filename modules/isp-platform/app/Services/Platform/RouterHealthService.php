<?php

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;

/**
 * Router health picture shared by the reseller overview and the admin router-health page:
 * one enriched row per router (status, heartbeat age, telemetry, live sessions, traffic, snapshots)
 * plus the counters for the status tiles.
 */
final class RouterHealthService
{
    /** Heartbeats older than this are treated as "stale" even if the last one said online. */
    public const STALE_AFTER_SECONDS = 900;

    /** @return array<int, array<string,mixed>> */
    public function rows(?int $resellerId = null, int $trafficHours = 24): array
    {
        $query = DB::table('isp_routers as r')->leftJoin('resellers as res', 'res.id', '=', 'r.reseller_id')->leftJoin('sales_points as sp', 'sp.id', '=', 'r.sales_point_id');
        if ($resellerId !== null) { $query->where('r.reseller_id', $resellerId); }
        $routers = $query->orderBy('r.name')->orderBy('r.id')->get(['r.id', 'r.reseller_id', 'r.sales_point_id', 'r.name', 'r.vendor', 'r.host', 'r.api_port', 'r.enabled', 'r.health', 'r.telemetry', 'r.heartbeat_at', 'r.created_at', 'res.name as reseller_name', 'sp.name as sales_point_name']);
        if ($routers->isEmpty()) { return []; }
        $ids = $routers->pluck('id')->map(static fn ($r) => (int) $r)->all();
        $now = now();

        $sessions = DB::table('client_sessions')->whereIn('isp_router_id', $ids)->where('status', 'active')->where('paid_until', '>', $now)
            ->select('isp_router_id', DB::raw('COUNT(*) as active'))->groupBy('isp_router_id')->pluck('active', 'isp_router_id');
        $traffic = DB::table('client_sessions')->whereIn('isp_router_id', $ids)->where('updated_at', '>=', $now->copy()->subHours($trafficHours))
            ->select('isp_router_id', DB::raw('SUM(bytes_in + bytes_out) as bytes'))->groupBy('isp_router_id')->pluck('bytes', 'isp_router_id');
        $snapshots = DB::table('router_config_snapshots')->whereIn('isp_router_id', $ids)
            ->select('isp_router_id', DB::raw('COUNT(*) as total, MAX(created_at) as last_at'))->groupBy('isp_router_id')->get()->keyBy('isp_router_id');

        $out = [];
        foreach ($routers as $r) {
            $telemetry = json_decode((string) ($r->telemetry ?? 'null'), true) ?: [];
            $age = $r->heartbeat_at ? max(0, $now->getTimestamp() - (int) strtotime((string) $r->heartbeat_at)) : null;
            $out[] = [
                'id' => (int) $r->id,
                'name' => (string) $r->name,
                'vendor' => (string) ($r->vendor ?: 'mikrotik'),
                'host' => (string) $r->host,
                'reseller_id' => (int) $r->reseller_id,
                'reseller_name' => (string) ($r->reseller_name ?? ''),
                'sales_point' => (string) ($r->sales_point_name ?? ''),
                'enabled' => (bool) $r->enabled,
                'reported_health' => (string) ($r->health ?: 'unknown'),
                'health' => $this->effectiveHealth($r, $age),
                'stale' => $age !== null && $age > self::STALE_AFTER_SECONDS,
                'heartbeat_at' => $r->heartbeat_at,
                'heartbeat_age_seconds' => $age,
                'telemetry' => [
                    'cpu_percent' => isset($telemetry['cpu_percent']) ? (float) $telemetry['cpu_percent'] : null,
                    'memory_percent' => isset($telemetry['memory_percent']) ? (float) $telemetry['memory_percent'] : null,
                    'uptime_seconds' => isset($telemetry['uptime_seconds']) ? (int) $telemetry['uptime_seconds'] : null,
                ],
                'active_sessions' => (int) ($sessions[$r->id] ?? 0),
                'traffic_bytes_24h' => (int) ($traffic[$r->id] ?? 0),
                'snapshots' => ['count' => (int) ($snapshots->get($r->id)->total ?? 0), 'last_at' => $snapshots->get($r->id)->last_at ?? null],
                'created_at' => $r->created_at,
            ];
        }
        return $out;
    }

    /** Counters for the status tiles. @param array<int, array<string,mixed>> $rows @return array<string,int> */
    public function summary(array $rows): array
    {
        $s = ['total' => count($rows), 'enabled' => 0, 'online' => 0, 'degraded' => 0, 'offline' => 0, 'stale' => 0, 'unknown' => 0, 'disabled' => 0, 'active_sessions' => 0, 'reporting' => 0];
        foreach ($rows as $row) {
            if ($row['enabled']) { $s['enabled']++; }
            $key = in_array($row['health'], ['online', 'degraded', 'offline', 'stale', 'unknown', 'disabled'], true) ? $row['health'] : 'unknown';
            $s[$key]++;
            if ($row['telemetry']['cpu_percent'] !== null) { $s['reporting']++; }
            $s['active_sessions'] += $row['active_sessions'];
        }
        return $s;
    }

    private function effectiveHealth(object $r, ?int $age): string
    {
        if (! $r->enabled) { return 'disabled'; }
        if ($age === null) { return in_array($r->health, ['online', 'degraded', 'offline'], true) ? (string) $r->health : 'unknown'; }
        if ($age > self::STALE_AFTER_SECONDS && $r->health === 'online') { return 'stale'; }
        return in_array($r->health, ['online', 'degraded', 'offline'], true) ? (string) $r->health : 'unknown';
    }
}
