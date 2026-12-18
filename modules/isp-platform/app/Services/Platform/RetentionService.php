<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;

/**
 * Data retention (11.11): the reconcile pass prunes ledgers and ended sessions past their retention windows.
 * Windows come from config/platform.php (env-overridable); 0 disables a rule. Live sessions, invoices,
 * payments and clients are never pruned — they are the reseller's books.
 */
final class RetentionService
{
    /** @return array<string,int> days per table */
    public function policy(): array
    {
        $p = (array)config('platform.retention', []);
        return [
            'sms_logs' => max(0, (int)($p['sms_logs_days'] ?? 180)),
            'client_sessions' => max(0, (int)($p['ended_sessions_days'] ?? 365)),
            'webhook_inbox' => max(0, (int)($p['webhook_inbox_days'] ?? 30)),
            'notification_log' => max(0, (int)($p['notification_log_days'] ?? 365)),
            'audit_events' => max(0, (int)($p['audit_events_days'] ?? 400)),
        ];
    }

    /** Rows each rule would delete right now. @return array<string,int> */
    public function purgeable(): array
    {
        $out = [];
        foreach (['sms_logs', 'client_sessions', 'webhook_inbox', 'notification_log', 'audit_events'] as $table) { $out[$table] = $this->query($table)->count(); }
        return $out;
    }

    /** Deletes in bounded batches; returns deleted counts per table. @return array<string,int> */
    public function purge(): array
    {
        $out = [];
        foreach (['sms_logs', 'client_sessions', 'webhook_inbox', 'notification_log', 'audit_events'] as $table) { $out[$table] = $this->query($table)->limit(5000)->delete(); }
        return $out;
    }

    private function query(string $table)
    {
        $days = $this->policy()[$table] ?? 0;
        if ($days <= 0) { return DB::table($table)->whereRaw('1 = 0'); }
        $cutoff = now()->subDays($days);
        return match ($table) {
            'client_sessions' => DB::table('client_sessions')->whereIn('status', ['expired', 'revoked'])->whereNotNull('paid_until')->where('paid_until', '<=', $cutoff),
            'webhook_inbox' => DB::table('webhook_inbox')->whereNotNull('processed_at')->where('processed_at', '<=', $cutoff),
            default => DB::table($table)->where('created_at', '<=', $cutoff),
        };
    }
}
