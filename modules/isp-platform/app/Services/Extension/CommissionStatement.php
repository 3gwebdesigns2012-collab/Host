<?php

namespace App\Services\Extension;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

/**
 * Agent commission statement for one period (AQ.252 Commissions).
 *
 * Rules are plain rows on commission_rules: basis = revenue (rate_bps of the agent's sales revenue) or sale
 * (rate_bps read as minor units per sale); target names an agent (blank = every agent); period = month; cap_minor
 * caps an agent's commission for the period. The statement is computed from agent_sales and never writes.
 */
final class CommissionStatement
{
    /** @return array{period: string, agents: array<int, array{agent: string, sales: int, revenue_minor: int, rate_bps: int, cap_minor: int, commission_minor: int}>, total_minor: int, rule: ?string} */
    public static function forPeriod(int $resellerId, string $period, ?string $agent = null): array
    {
        $from = Carbon::createFromFormat('!Y-m', preg_match('/^\d{4}-\d{2}$/', $period) ? $period : now()->format('Y-m'))->startOfMonth();
        $to = (clone $from)->addMonth();
        $rules = DB::table('commission_rules')->where('reseller_id', $resellerId)->whereNull('deleted_at')->where('enabled', true)->get();
        $sales = DB::table('agent_sales')->where('reseller_id', $resellerId)->whereNull('deleted_at')
            ->whereBetween('sold_at', [$from, $to])->when($agent, static fn ($w) => $w->where('agent', $agent))
            ->whereNotIn('status', ['void', 'refunded', 'cancelled'])
            ->selectRaw('agent, COUNT(*) n, SUM(amount_minor) s')->groupBy('agent')->get();
        $agents = []; $total = 0; $ruleName = null;
        foreach ($sales as $s) {
            $rule = $rules->first(static fn ($r) => $r->target === null || $r->target === '' || $r->target === $s->agent);
            $basis = (string) ($rule->basis ?? 'revenue');
            $rate = (int) ($rule->rate_bps ?? 0);
            $earned = $basis === 'sale' ? (int) $s->n * $rate : (int) round((int) $s->s * $rate / 10000);
            $cap = (int) ($rule->cap_minor ?? 0);
            if ($cap > 0) { $earned = min($earned, $cap); }
            $ruleName = $rule ? (string) $rule->name : 'no rule';
            $total += $earned;
            $agents[] = ['agent' => (string) $s->agent, 'sales' => (int) $s->n, 'revenue_minor' => (int) $s->s, 'rate_bps' => $rate, 'cap_minor' => $cap, 'commission_minor' => $earned];
        }
        usort($agents, static fn ($a, $b) => $b['commission_minor'] <=> $a['commission_minor']);
        return ['period' => $from->format('Y-m'), 'agents' => $agents, 'total_minor' => $total, 'rule' => $ruleName];
    }
}
