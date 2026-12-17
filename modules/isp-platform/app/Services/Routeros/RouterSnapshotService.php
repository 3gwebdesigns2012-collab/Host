<?php

namespace App\Services\Routeros;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Router configuration snapshots (8.07): pull the running configuration (`/export`, secrets masked), keep the
 * last few per router with a content hash so the nightly sweep only stores a new one when something changed,
 * and give resellers a line-level diff between any two snapshots. Nothing is ever written back to the router;
 * restoring is a deliberate, manual act of pasting the script into Winbox/terminal after review.
 */
final class RouterSnapshotService
{
    public const KEEP_PER_ROUTER = 20;

    public function __construct(private readonly RouterGatewayFactory $factory) {}

    /** @return array<string,mixed> */
    public function capture(object $router, string $trigger = 'manual', ?int $userId = null, bool $force = false): array
    {
        $gateway = $this->factory->forRouter($router);
        $script = $gateway->export(true);
        if (trim($script) === '') { throw new RuntimeException('The router returned an empty configuration export.'); }
        $hash = hash('sha256', $script);
        $previous = DB::table('router_config_snapshots')->where('isp_router_id', $router->id)->orderByDesc('id')->first();
        $changed = $previous === null || ! hash_equals((string)$previous->content_hash, $hash);
        if (! $changed && ! $force) {
            return ['snapshot' => $this->present($previous), 'changed' => false, 'created' => false];
        }
        $summary = RouterExportText::summarize($script);
        $id = DB::table('router_config_snapshots')->insertGetId([
            'reseller_id' => $router->reseller_id, 'isp_router_id' => $router->id, 'trigger' => $trigger, 'content_hash' => $hash,
            'size_bytes' => strlen($script), 'lines' => (int)$summary['lines'], 'summary' => json_encode($summary, JSON_THROW_ON_ERROR),
            'changed' => $changed, 'content' => $script, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Keep only the newest KEEP_PER_ROUTER snapshots per router
        $keep = DB::table('router_config_snapshots')->where('isp_router_id', $router->id)->orderByDesc('id')->limit(self::KEEP_PER_ROUTER)->pluck('id')->all();
        DB::table('router_config_snapshots')->where('isp_router_id', $router->id)->whereNotIn('id', $keep)->delete();
        return ['snapshot' => $this->present(DB::table('router_config_snapshots')->where('id', $id)->first()), 'changed' => $changed, 'created' => true];
    }

    /** @return array<string,mixed> */
    public function present(?object $row): array
    {
        if (! $row) { return []; }
        return ['id' => (int)$row->id, 'router_id' => (int)$row->isp_router_id, 'trigger' => (string)$row->trigger, 'content_hash' => substr((string)$row->content_hash, 0, 12),
            'size_bytes' => (int)$row->size_bytes, 'lines' => (int)$row->lines, 'summary' => json_decode((string)($row->summary ?? 'null'), true), 'changed' => (bool)$row->changed, 'created_at' => $row->created_at, 'created_by' => isset($row->created_by) ? (int)$row->created_by : null];
    }

    /** Nightly sweep: one snapshot per enabled router whose configuration changed since the last one. @return array{captured:int,unchanged:int,failed:int,errors:array<int,string>} */
    public function sweep(bool $force = false, int $limit = 200): array
    {
        $out = ['captured' => 0, 'unchanged' => 0, 'failed' => 0, 'errors' => []];
        foreach (DB::table('isp_routers')->where('enabled', true)->whereNotNull('credentials_encrypted')->orderBy('id')->limit($limit)->get() as $router) {
            try {
                $result = $this->capture($router, 'schedule', null, $force);
                $out[$result['changed'] ? 'captured' : 'unchanged']++;
            } catch (\Throwable $e) {
                $out['failed']++;
                if (count($out['errors']) < 20) { $out['errors'][] = $router->name.': '.$e->getMessage(); }
            }
        }
        return $out;
    }

    /** @return array{from:array<string,mixed>,to:array<string,mixed>,diff:array{added:string[],removed:string[],unchanged:int}} */
    public function diff(object $from, object $to): array
    {
        $diff = RouterExportText::diff((string)$from->content, (string)$to->content);
        return ['from' => $this->present($from), 'to' => $this->present($to), 'diff' => ['added' => array_slice($diff['added'], 0, 200), 'removed' => array_slice($diff['removed'], 0, 200), 'unchanged' => $diff['unchanged'], 'truncated' => count($diff['added']) > 200 || count($diff['removed']) > 200]];
    }

    /** Audit hook for pre-change snapshots taken before provisioning writes. */
    public function auditPreChange(int $resellerId, object $router, int $actorId): void
    {
        DB::table('audit_events')->insert(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'router.snapshot_captured', 'subject_type' => 'isp_router', 'subject_id' => (string)$router->id, 'metadata' => json_encode(['trigger' => 'pre_change', 'router' => $router->name]), 'created_at' => now()]);
    }
}
