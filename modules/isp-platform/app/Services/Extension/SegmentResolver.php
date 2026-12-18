<?php

namespace App\Services\Extension;

use Illuminate\Support\Facades\DB;

/**
 * Resolves a saved client segment to the clients it matches right now (AP.245 Segments).
 *
 * Two kinds of segment, both stored as plain JSON on the client_segments row:
 *  - rule:  {"field": "status", "op": "=", "value": "active"} or a list of such rules (all must match)
 *  - tag:   {"members": [12, 15]} or {"members": ["2547..."]} - exactly those clients
 * Fields come from isp_clients plus three computed ones (spend_30d, last_purchase_days, device_count).
 */
final class SegmentResolver
{
    public const FIELDS = ['status', 'name', 'phone', 'preferred_language', 'marketing_opt_in', 'spend_30d', 'last_purchase_days', 'device_count', 'total_purchases'];
    public const OPS = ['=', '!=', '>', '<', '>=', '<=', 'contains', 'in', 'null', 'not_null'];

    /** @return int[] isp_client ids */
    public static function members(int $resellerId, array $segment): array
    {
        $kind = (string) ($segment['kind'] ?? 'rule');
        $rule = $segment['rule'] ?? null;
        $members = $segment['members'] ?? null;
        if (is_string($rule)) { $rule = json_decode($rule, true); }
        if (is_string($members)) { $members = json_decode($members, true); }
        if ($kind === 'tag' || (empty($rule) && ! empty($members))) { return self::tagMembers($resellerId, is_array($members) ? $members : []); }
        $rules = is_array($rule) ? (array_values($rule) === $rule ? $rule : [$rule]) : [];
        if ($rules === []) { return []; }
        return self::ruleMembers($resellerId, $rules);
    }

    /** @param array<int, mixed> $members */
    private static function tagMembers(int $resellerId, array $members): array
    {
        $ids = []; $phones = [];
        foreach ($members as $m) { $m = trim((string) $m); if ($m === '') { continue; } if (ctype_digit($m)) { $ids[] = (int) $m; } else { $phones[] = $m; } }
        $q = DB::table('isp_clients')->where('reseller_id', $resellerId)->whereNull('deleted_at');
        $q->where(static function ($w) use ($ids, $phones) { if ($ids) { $w->orWhereIn('id', $ids); } if ($phones) { $w->orWhereIn('phone', $phones); } });
        return $ids || $phones ? $q->pluck('id')->map(static fn ($id) => (int) $id)->all() : [];
    }

    /** @param array<int, array{field?: string, op?: string, value?: mixed}> $rules */
    private static function ruleMembers(int $resellerId, array $rules): array
    {
        $clients = DB::table('isp_clients')->where('reseller_id', $resellerId)->whereNull('deleted_at')->get();
        if ($clients->isEmpty()) { return []; }
        $ids = $clients->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $spend = DB::table('billing_payments')->where('reseller_id', $resellerId)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->whereIn('isp_client_id', $ids)->selectRaw('isp_client_id, SUM(amount_minor) s')->groupBy('isp_client_id')->pluck('s', 'isp_client_id');
        $last = DB::table('billing_payments')->where('reseller_id', $resellerId)->where('status', 'succeeded')->whereIn('isp_client_id', $ids)->selectRaw('isp_client_id, MAX(created_at) last_at, COUNT(*) n')->groupBy('isp_client_id');
        $lastRows = $last->get()->keyBy('isp_client_id');
        $devices = DB::table('client_sessions')->where('reseller_id', $resellerId)->whereNotNull('mac_address')->whereIn('isp_client_id', $ids)->where('created_at', '>=', now()->subDays(30))->selectRaw('isp_client_id, COUNT(DISTINCT mac_address) d')->groupBy('isp_client_id')->pluck('d', 'isp_client_id');
        $out = [];
        foreach ($clients as $cl) {
            $row = (array) $cl;
            $row['spend_30d'] = (int) ($spend[$cl->id] ?? 0);
            $l = $lastRows->get($cl->id);
            $row['last_purchase_days'] = $l ? (int) \Illuminate\Support\Carbon::parse($l->last_at)->diffInDays(now()) : null;
            $row['total_purchases'] = $l ? (int) $l->n : 0;
            $row['device_count'] = (int) ($devices[$cl->id] ?? 0);
            if (self::matchesAll($row, $rules)) { $out[] = (int) $cl->id; }
        }
        return $out;
    }

    /** @param array<string, mixed> $row */
    public static function matchesAll(array $row, array $rules): bool
    {
        foreach ($rules as $r) {
            if (! self::matches($row, $r)) { return false; }
        }
        return true;
    }

    /** @param array<string, mixed> $row */
    public static function matches(array $row, array $rule): bool
    {
        $field = (string) ($rule['field'] ?? ''); $op = (string) ($rule['op'] ?? '='); $value = $rule['value'] ?? null;
        if ($field === '') { return false; }
        $actual = $row[$field] ?? null;
        switch ($op) {
            case 'null': return $actual === null || $actual === '';
            case 'not_null': return $actual !== null && $actual !== '';
            case 'contains': return is_string($actual) && str_contains(mb_strtolower($actual), mb_strtolower((string) $value));
            case 'in': $list = is_array($value) ? $value : array_map('trim', explode(',', (string) $value)); return in_array((string) $actual, array_map('strval', $list), true);
            case '=': return is_numeric($actual) && is_numeric($value) ? (float) $actual === (float) $value : (string) $actual === (string) $value;
            case '!=': return is_numeric($actual) && is_numeric($value) ? (float) $actual !== (float) $value : (string) $actual !== (string) $value;
            case '>': return is_numeric($actual) && (float) $actual > (float) $value;
            case '<': return is_numeric($actual) && (float) $actual < (float) $value;
            case '>=': return is_numeric($actual) && (float) $actual >= (float) $value;
            case '<=': return is_numeric($actual) && (float) $actual <= (float) $value;
        }
        return false;
    }

    /** Human sentence for a rule, used by the insights and the exports. */
    public static function describe(array $rule): string
    {
        $f = str_replace('_', ' ', (string) ($rule['field'] ?? '?'));
        return $f.' '.($rule['op'] ?? '=').' '.(is_array($rule['value'] ?? null) ? implode(',', $rule['value']) : (string) ($rule['value'] ?? ''));
    }
}
