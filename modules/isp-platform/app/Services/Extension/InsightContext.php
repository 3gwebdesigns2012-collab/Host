<?php

namespace App\Services\Extension;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared toolbox for the console insights (extended feature specification, sections AK-AM and AN-AQ).
 *
 * An insight is always the same document: a one-paragraph summary, tiles, an optional table, notes, the actions
 * the page offers and AI suggestions (which never block anything). The context knows which portal is asking
 * (platform admin or a reseller workspace) and scopes every query to the reseller's rows when it is the latter.
 */
final class InsightContext
{
    /** Tables that carry a reseller_id column (scoped for the reseller portal, optional ?tenant= filter for the admin). */
    public const TENANT_TABLES = [
        'isp_clients', 'internet_packages', 'billing_payments', 'client_sessions', 'isp_routers', 'sales_points', 'sms_logs', 'support_tickets', 'billing_invoices',
        'refunds', 'payment_retries', 'coupon_codes', 'coupon_redemptions', 'ab_tests', 'alert_rules', 'report_runs', 'speed_tests', 'guest_passes', 'mac_allowlist',
        'referral_links', 'referral_rewards', 'portal_page_views', 'platform_invoices', 'platform_subscriptions', 'platform_commissions', 'platform_ledger_entries',
        'sms_credit_ledger', 'bulk_operations', 'onboarding_steps', 'reseller_members', 'internet_vouchers', 'api_keys', 'sandbox_transactions', 'notification_log',
        'sms_campaigns', 'custom_domains', 'audit_events', 'router_sync_runs', 'radius_sync_runs', 'privacy_requests', 'kb_articles',
    ];

    public function __construct(public readonly string $portal, public readonly int $tenantId, public readonly array $params = [])
    {
    }

    public function isReseller(): bool { return $this->portal === 'reseller'; }

    /** Tenant-scoped query for a table that carries reseller_id; platform tables are returned unscoped. */
    public function t(string $table): Builder
    {
        $q = DB::table($table);
        return $this->scope($q, $table);
    }

    /** Column probe cache: extended tables (147 more) also carry reseller_id; probing once per request keeps the scoping total. */
    private static array $tenantColumns = [];

    public function carriesTenant(string $table, string $column = 'reseller_id'): bool
    {
        if (in_array($table, self::TENANT_TABLES, true)) { return true; }
        $key = $table.'.'.$column;
        if (! array_key_exists($key, self::$tenantColumns)) {
            try { self::$tenantColumns[$key] = Schema::hasColumn($table, $column); } catch (\Throwable) { self::$tenantColumns[$key] = false; }
        }
        return self::$tenantColumns[$key];
    }

    public function scope(Builder $q, string $table, string $column = 'reseller_id'): Builder
    {
        if (! $this->carriesTenant($table, $column)) { return $q; }
        if ($this->isReseller()) { return $q->where($column, $this->tenantId); }
        $tenant = (int) ($this->params['tenant'] ?? 0);
        return $tenant > 0 ? $q->where($column, $tenant) : $q;
    }

    public function has(string $table): bool
    {
        try { return Schema::hasTable($table); } catch (\Throwable) { return false; }
    }

    public function param(string $key, $default = null)
    {
        return $this->params[$key] ?? $default;
    }

    public function days(int $default = 30, int $max = 366): int
    {
        $d = (int) ($this->params['days'] ?? $default);
        return max(1, min($max, $d > 0 ? $d : $default));
    }

    public function since(?int $days = null): \Illuminate\Support\Carbon
    {
        return now()->subDays($days ?? $this->days());
    }

    public function currency(): string
    {
        static $cache = null;
        if ($cache !== null) { return $cache; }
        $cache = 'KES';
        if ($this->isReseller()) {
            $settings = (array) (DB::table('resellers')->where('id', $this->tenantId)->value('settings') ?? []);
            $cache = strtoupper((string) ($settings['currency'] ?? 'KES')) ?: 'KES';
        }
        return $cache;
    }

    public function money(int|null $minor, bool $withCode = true): string
    {
        $v = number_format(($minor ?? 0) / 100, 2);
        return $withCode ? $this->currency().' '.$v : $v;
    }

    public function num($v): string { return number_format((float) $v); }

    public function pct($v, int $decimals = 1): string { return number_format((float) $v, $decimals).'%'; }

    public function date($v, string $format = 'd M Y'): string
    {
        if (! $v) { return '—'; }
        try { return \Illuminate\Support\Carbon::parse($v)->format($format); } catch (\Throwable) { return (string) $v; }
    }

    public function mb(int|null $mb): string
    {
        $mb = (float) ($mb ?? 0);
        return $mb >= 1024 ? number_format($mb / 1024, 1).' GB' : number_format($mb).' MB';
    }

    /** Per-day counts for a query (missing days are zero) keyed Y-m-d. */
    public function dailySeries(Builder $base, string $dateColumn, ?int $days = null): array
    {
        $days = $days ?? $this->days();
        $rows = (clone $base)->where($dateColumn, '>=', now()->subDays($days - 1)->startOfDay())
            ->selectRaw("DATE({$dateColumn}) as d, COUNT(*) as c")->groupByRaw("DATE({$dateColumn})")->pluck('c', 'd')->all();
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) { $k = now()->subDays($i)->format('Y-m-d'); $out[$k] = (int) ($rows[$k] ?? 0); }
        return $out;
    }

    /** Per-day sums (minor units) for a query keyed Y-m-d. */
    public function dailySums(Builder $base, string $dateColumn, string $sumColumn, ?int $days = null): array
    {
        $days = $days ?? $this->days();
        $rows = (clone $base)->where($dateColumn, '>=', now()->subDays($days - 1)->startOfDay())
            ->selectRaw("DATE({$dateColumn}) as d, SUM({$sumColumn}) as s")->groupByRaw("DATE({$dateColumn})")->pluck('s', 'd')->all();
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) { $k = now()->subDays($i)->format('Y-m-d'); $out[$k] = (int) ($rows[$k] ?? 0); }
        return $out;
    }

    /** Linear regression on a daily series -> ['slope' => per day, 'intercept' => 0, 'forecast' => [d => v], 'r2' => 0..1]. */
    public static function trend(array $series, int $horizon = 30): array
    {
        $xs = []; $ys = []; $i = 0;
        foreach ($series as $v) { $xs[] = $i++; $ys[] = (float) $v; }
        $n = count($xs);
        if ($n < 3) { return ['slope' => 0.0, 'intercept' => $ys[0] ?? 0.0, 'forecast' => [], 'r2' => 0.0, 'n' => $n]; }
        $mx = array_sum($xs) / $n; $my = array_sum($ys) / $n;
        $num = 0.0; $den = 0.0;
        foreach ($xs as $k => $x) { $num += ($x - $mx) * ($ys[$k] - $my); $den += ($x - $mx) ** 2; }
        $slope = $den > 0 ? $num / $den : 0.0;
        $intercept = $my - $slope * $mx;
        $ssRes = 0.0; $ssTot = 0.0;
        foreach ($xs as $k => $x) { $pred = $intercept + $slope * $x; $ssRes += ($ys[$k] - $pred) ** 2; $ssTot += ($ys[$k] - $my) ** 2; }
        $forecast = [];
        for ($h = 1; $h <= $horizon; $h++) { $forecast[now()->addDays($h)->format('Y-m-d')] = max(0.0, $intercept + $slope * ($n - 1 + $h)); }
        return ['slope' => $slope, 'intercept' => $intercept, 'forecast' => $forecast, 'r2' => $ssTot > 0 ? 1 - $ssRes / $ssTot : 0.0, 'n' => $n];
    }

    /** Days whose value sits more than $sigma standard deviations from the trailing mean (anomalies). */
    public static function anomalies(array $series, float $sigma = 2.5, int $minHistory = 7): array
    {
        $out = []; $keys = array_keys($series); $n = count($keys);
        foreach ($keys as $i => $day) {
            $window = array_slice($series, max(0, $i - 28), max(0, $i - max(0, $i - 28)), true);
            if (count($window) < $minHistory) { continue; }
            $mean = array_sum($window) / count($window);
            $var = 0.0; foreach ($window as $v) { $var += ($v - $mean) ** 2; }
            $sd = sqrt($var / count($window));
            $v = (float) $series[$day];
            if ($sd > 0 && abs($v - $mean) > $sigma * $sd && abs($v - $mean) >= 1) {
                $out[] = ['day' => $day, 'value' => $v, 'typical' => round($mean, 1), 'range' => round($mean - $sd, 1).'–'.round($mean + $sd, 1), 'direction' => $v > $mean ? 'up' : 'down', 'z' => round(($v - $mean) / $sd, 1)];
            }
        }
        return array_slice(array_reverse($out), 0, 10);
    }

    public function tile(string $label, $value, string $hint = ''): array { return ['label' => $label, 'value' => $value, 'hint' => $hint]; }

    public function table(array $columns, array $rows): array { return ['columns' => array_values($columns), 'rows' => array_values($rows)]; }

    public function suggest(string $text, string $why, string $impact = 'medium', string $effort = 'low', string $action = ''): array
    {
        return ['text' => $text, 'why' => $why, 'impact' => $impact, 'effort' => $effort, 'action' => $action, 'blocking' => false];
    }

    public function ok(string $key, string $summary, array $tiles = [], array $tables = [], array $notes = [], array $actions = [], array $suggestions = []): array
    {
        return ['key' => $key, 'status' => 'ok', 'summary' => $summary, 'tiles' => $tiles, 'tables' => array_values($tables), 'notes' => $notes, 'actions' => $actions,
                'suggestions' => $suggestions, 'generated_at' => now()->toIso8601String()];
    }

    /** "thin" = the page explains what it will show once there is data; tiles/notes carry the guidance. */
    public function thin(string $key, string $summary, array $tiles = [], array $notes = [], array $actions = []): array
    {
        return ['key' => $key, 'status' => 'thin', 'summary' => $tiles ? $summary : $summary, 'tiles' => $tiles, 'tables' => [], 'notes' => $notes, 'actions' => $actions,
                'suggestions' => [], 'generated_at' => now()->toIso8601String()];
    }

    /**
     * Generic summary of a record set behind a page: how many rows, by status, enabled/disabled, newest first, added per day.
     * Used by the insights that explain a plain-field list; bespoke analytics override it with live queries.
     */
    public function recordSummary(string $key, string $table, string $label, string $nameField, ?string $statusField = null, ?string $toggleField = null, array $tiles = [], array $notes = [], array $actions = [], ?\Closure $rowMap = null, int $limit = 12): array
    {
        if (! $this->has($table)) { return $this->thin($key, 'The '.$label.' list is not installed yet.'); }
        $q = $this->t($table)->whereNull('deleted_at');
        $total = (clone $q)->count();
        if ($total === 0) { return $this->thin($key, 'No '.strtolower($label).' records yet. Add the first one below; this panel fills with counts and the latest rows once there is something to show.', [], $notes, $actions); }
        $t = [$this->tile(ucfirst($label).' records', $this->num($total))];
        if ($toggleField) { $on = (clone $q)->where($toggleField, true)->count(); $t[] = $this->tile('Enabled', $this->num($on), $this->pct($on / $total * 100).' of records'); }
        $t[] = $this->tile('Added in '.$this->days(7, 90).' days', $this->num((clone $q)->where('created_at', '>=', $this->since(7))->count()));
        $t[] = $this->tile('Last added', $this->date((clone $q)->max('created_at'), 'd M Y H:i'));
        $rows = [];
        if ($statusField) {
            foreach ((clone $q)->selectRaw("{$statusField} as s, COUNT(*) as c")->groupBy($statusField)->orderByDesc('c')->limit(6)->get() as $r) { $rows[] = [(string) $r->s, (int) $r->c]; }
        }
        $tables = $rows ? [$this->table(['Status', 'Records'], $rows)] : [];
        $latest = (clone $q)->orderByDesc('id')->limit($limit)->get()->map(fn ($row) => $rowMap ? $rowMap($row) : [(string) ($row->{$nameField} ?? $row->id), $this->date($row->created_at ?? null)])->all();
        $t = array_merge($t, $tiles);
        $tables[] = $this->table(['Latest', 'Added'], $latest);
        return $this->ok($key, $this->num($total).' '.strtolower($label).' records'.($toggleField ? ', '.$this->num((clone $q)->where($toggleField, true)->count()).' enabled' : '').'. Latest: '.implode(', ', array_map(fn ($r) => (string) $r[0], array_slice($latest, 0, 3))).'.',
            $t, $tables, $notes, $actions);
    }
}
