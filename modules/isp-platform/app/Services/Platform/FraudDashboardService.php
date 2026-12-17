<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;

/**
 * Read-only fraud signals for the platform admin (feature 11.10): the same customer paying the same amount twice
 * within two minutes (accidental double STK push or a replayed callback under a new reference), customers paying the
 * same amount three or more times in a window, phones with a high failure rate and webhooks that failed signature
 * verification. Provider references are unique per row, so a literal duplicate cannot be stored. Nothing here blocks
 * a payment — it surfaces what a human should look at.
 */
final class FraudDashboardService
{
    private const FAILED_STATUSES = "'failed','expired','reversed'";
    private const MAX_ROWS = 50;

    public function report(int $hours): array
    {
        $hours = max(1, min(24 * 30, $hours));
        $from = now()->subHours($hours);

        $totals = DB::table('billing_payments')->where('created_at', '>=', $from)
            ->selectRaw("COUNT(*) as total, SUM(status = 'succeeded') as succeeded, SUM(status IN (".self::FAILED_STATUSES.")) as failed, SUM(status = 'reversed') as reversed")
            ->first();

        $doubles = $this->rows(DB::table('billing_payments as p')->join('resellers as r', 'r.id', '=', 'p.reseller_id')->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')
            ->where('p.created_at', '>=', $from)->where('p.status', 'succeeded')
            ->whereExists(static fn($q) => $q->selectRaw('1')->from('billing_payments as q')->whereColumn('q.isp_client_id', 'p.isp_client_id')->whereColumn('q.amount_minor', 'p.amount_minor')->where('q.status', 'succeeded')->whereRaw('q.id <> p.id')->whereRaw('ABS(TIMESTAMPDIFF(SECOND, q.created_at, p.created_at)) <= 120'))
            ->groupBy('p.reseller_id', 'r.name', 'p.isp_client_id', 'c.name', 'c.phone', 'p.amount_minor')
            ->orderByDesc('payment_count')->limit(self::MAX_ROWS)
            ->get(['p.reseller_id', 'r.name as reseller', 'p.isp_client_id as client_id', 'c.name as client', 'c.phone', 'p.amount_minor', DB::raw('COUNT(*) as payment_count'), DB::raw('MIN(p.created_at) as first_at'), DB::raw('MAX(p.created_at) as last_at')]));

        $repeats = $this->rows(DB::table('billing_payments as p')->join('resellers as r', 'r.id', '=', 'p.reseller_id')->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')
            ->where('p.created_at', '>=', $from)->where('p.status', 'succeeded')
            ->groupBy('p.reseller_id', 'r.name', 'p.isp_client_id', 'c.name', 'c.phone', 'p.amount_minor')->havingRaw('COUNT(*) >= 3')
            ->orderByDesc('payment_count')->limit(self::MAX_ROWS)
            ->get(['p.reseller_id', 'r.name as reseller', 'p.isp_client_id as client_id', 'c.name as client', 'c.phone', 'p.amount_minor', DB::raw('COUNT(*) as payment_count'), DB::raw('MIN(p.created_at) as first_at'), DB::raw('MAX(p.created_at) as last_at')]));

        $velocity = $this->rows(DB::table('billing_payments as p')->join('resellers as r', 'r.id', '=', 'p.reseller_id')->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')
            ->where('p.created_at', '>=', $from)
            ->groupBy('p.reseller_id', 'r.name', 'p.isp_client_id', 'c.name', 'c.phone')
            ->havingRaw('SUM(p.status IN ('.self::FAILED_STATUSES.')) >= 5')
            ->havingRaw('SUM(p.status IN ('.self::FAILED_STATUSES.')) / COUNT(*) >= 0.6')
            ->orderByDesc('failed')->limit(self::MAX_ROWS)
            ->get(['p.reseller_id', 'r.name as reseller', 'p.isp_client_id as client_id', 'c.name as client', 'c.phone', DB::raw('COUNT(*) as attempts'), DB::raw('SUM(p.status IN ('.self::FAILED_STATUSES.')) as failed'), DB::raw('MAX(p.created_at) as last_at')]));

        $webhooks = $this->rows(DB::table('webhook_inbox')->where('created_at', '>=', $from)->where('signature_valid', false)
            ->groupBy('provider', 'scope')->orderByDesc('event_count')->limit(self::MAX_ROWS)
            ->get(['provider', 'scope', DB::raw('COUNT(*) as event_count'), DB::raw('MAX(event_key) as last_event_key'), DB::raw('MAX(created_at) as last_at')]));

        foreach ($velocity as &$row) { $row['failure_ratio'] = $row['attempts'] > 0 ? round($row['failed'] / $row['attempts'], 2) : 0.0; }
        unset($row);

        return [
            'window_hours' => $hours,
            'from' => $from->toIso8601String(),
            'to' => now()->toIso8601String(),
            'summary' => [
                'payments' => (int)($totals->total ?? 0),
                'succeeded' => (int)($totals->succeeded ?? 0),
                'failed' => (int)($totals->failed ?? 0),
                'reversed' => (int)($totals->reversed ?? 0),
                'rapid_double_payments' => count($doubles),
                'repeat_amount_customers' => count($repeats),
                'high_failure_phones' => count($velocity),
                'invalid_webhooks' => count($webhooks),
                'reversal_ratio' => (int)($totals->total ?? 0) > 0 ? round((int)$totals->reversed / (int)$totals->total, 3) : 0.0,
            ],
            'rapid_double_payments' => $doubles,
            'repeat_amount_customers' => $repeats,
            'failure_velocity' => $velocity,
            'invalid_webhooks' => $webhooks,
            'reseller_risk' => $this->resellerRisk($from, $doubles, $repeats, $velocity, $webhooks),
            'note' => 'Signals only — review before acting. Rapid doubles are usually an accidental second STK push or a replayed callback under a new reference; repeat amounts are often genuine top-ups; invalid webhooks are requests whose signature did not verify.',
        ];
    }

    /** @return array<int, array<string,mixed>> */
    private function rows(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $row = (array)$row;
            foreach (['payment_count', 'amount_minor', 'attempts', 'failed', 'event_count', 'reseller_id', 'client_id'] as $int) { if (isset($row[$int])) { $row[$int] = (int)$row[$int]; } }
            $out[] = $row;
        }
        return $out;
    }

    /** @param array<int, array<string,mixed>> ...$signals */
    private function resellerRisk($from, array ...$signals): array
    {
        $perReseller = [];
        foreach ($signals as $list) { foreach ($list as $row) {
            $id = isset($row['reseller_id']) ? (int)$row['reseller_id'] : $this->resellerFromScope($row['scope'] ?? '');
            if ($id > 0) { $perReseller[$id] = ($perReseller[$id] ?? 0) + 1; }
        } }

        $base = DB::table('resellers as r')->leftJoin('billing_payments as p', function ($join) use ($from) { $join->on('p.reseller_id', '=', 'r.id')->where('p.created_at', '>=', $from); })
            ->groupBy('r.id', 'r.name', 'r.status')
            ->havingRaw('COUNT(p.id) > 0')
            ->orderByDesc('payments')->limit(200)
            ->get(['r.id', 'r.name', 'r.status', DB::raw('COUNT(p.id) as payments'), DB::raw("SUM(p.status = 'succeeded') as succeeded"), DB::raw('SUM(p.status IN ('.self::FAILED_STATUSES.')) as failed')]);

        $out = [];
        foreach ($base as $row) {
            $signalsCount = $perReseller[(int)$row->id] ?? 0;
            unset($perReseller[(int)$row->id]);
            $out[] = ['reseller_id' => (int)$row->id, 'reseller' => (string)$row->name, 'status' => (string)$row->status, 'payments' => (int)$row->payments, 'succeeded' => (int)$row->succeeded, 'failed' => (int)$row->failed, 'signals' => $signalsCount, 'level' => $this->level($signalsCount)];
        }
        // Resellers that only appear through a signal (no payments in the window) still get a line
        foreach ($perReseller as $id => $signalsCount) {
            $name = DB::table('resellers')->where('id', $id)->value('name');
            if ($name === null) { continue; }
            $out[] = ['reseller_id' => (int)$id, 'reseller' => (string)$name, 'status' => (string)DB::table('resellers')->where('id', $id)->value('status'), 'payments' => 0, 'succeeded' => 0, 'failed' => 0, 'signals' => $signalsCount, 'level' => $this->level($signalsCount)];
        }
        usort($out, static fn(array $a, array $b) => [$b['signals'], $b['payments']] <=> [$a['signals'], $a['payments']]);
        return array_slice($out, 0, self::MAX_ROWS);
    }

    private function resellerFromScope(string $scope): int
    {
        return preg_match('/^reseller:(\d+)$/', $scope, $m) === 1 ? (int)$m[1] : 0;
    }

    private function level(int $signals): string
    {
        return $signals >= 3 ? 'high' : ($signals >= 1 ? 'medium' : 'low');
    }
}
