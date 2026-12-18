<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlatformPaymentGateways;
use App\Services\Platform\PlatformSettings;
use App\Services\Platform\RetentionService;
use App\Services\Platform\RouterHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin console → Monitoring drawer pages (13.02): system health, router health across every
 * reseller, platform-wide activity log, queue/worker status and storage/backup status.
 * Read-only: nothing here mutates customer or router data.
 */
class AdminMonitoringController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless($request->user()?->role === 'main_admin' && PlatformSettings::admin2faSatisfied($request->user()->two_factor_enabled), 403, 'Main-admin access requires enrolled two-factor authentication');
    }

    /** System monitoring: application, database, queue, cache, storage, log tail, integrations, activity. */
    public function system(Request $request, RetentionService $retention, PlatformPaymentGateways $gateways): JsonResponse
    {
        $this->guard($request);
        $free = @disk_free_space(base_path()) ?: null;
        $total = @disk_total_space(base_path()) ?: null;
        $log = $this->logTail();
        return response()->json([
            'checked_at' => now()->toIso8601String(),
            'application' => [
                'name' => (string) config('app.name'), 'environment' => app()->environment(), 'debug' => (bool) config('app.debug'),
                'laravel' => app()->version(), 'php' => PHP_VERSION, 'timezone' => (string) config('app.timezone'), 'url' => (string) config('app.url'),
                'maintenance' => app()->isDownForMaintenance(),
            ],
            'database' => $this->databaseStats(),
            'queue' => $this->queueStats(),
            'cache' => ['driver' => (string) config('cache.default')],
            'session' => ['driver' => (string) config('session.driver')],
            'mail' => ['driver' => (string) config('mail.default'), 'from' => (string) config('mail.from.name')],
            'storage' => [
                'free_bytes' => $free, 'total_bytes' => $total,
                'used_percent' => $free !== null && $total ? (int) round(100 * ($total - $free) / $total) : null,
                'directories' => $this->directorySizes(),
                'log' => $log,
            ],
            'integrations' => $this->integrations($gateways),
            'counts' => [
                'resellers' => (int) DB::table('resellers')->count(),
                'clients' => (int) DB::table('isp_clients')->count(),
                'active_sessions' => (int) DB::table('client_sessions')->where('status', 'active')->where('paid_until', '>', now())->count(),
                'pending_platform_invoices' => (int) DB::table('platform_invoices')->where('status', 'pending')->count(),
                'open_tickets' => (int) DB::table('support_tickets')->where('status', '!=', 'closed')->count(),
            ],
            'retention' => ['policy_days' => $retention->policy(), 'purgeable_now' => $retention->purgeable()],
            'activity' => $this->activity(),
        ]);
    }

    /** Router health across every reseller. */
    public function routers(Request $request, RouterHealthService $health): JsonResponse
    {
        $this->guard($request);
        $rows = $health->rows(null);
        return response()->json(['checked_at' => now()->toIso8601String(), 'summary' => $health->summary($rows), 'routers' => $rows]);
    }

    /** Platform-wide activity (audit) log with search + CSV export. */
    public function audit(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['search' => 'nullable|string|max:120', 'event' => 'nullable|string|max:120', 'from' => 'nullable|date', 'to' => 'nullable|date', 'per_page' => 'sometimes|integer|min:1|max:100']);
        abort_if(! empty($d['from']) && ! empty($d['to']) && strtotime($d['to']) < strtotime($d['from']), 422, 'The end date must be on or after the start date.');
        $q = DB::table('audit_events as a')->leftJoin('resellers as r', 'r.id', '=', 'a.reseller_id')->leftJoin('users as u', 'u.id', '=', 'a.actor_id');
        if (! empty($d['search'])) {
            $s = '%'.$d['search'].'%';
            $q->where(static function ($w) use ($s) { $w->where('a.event', 'like', $s)->orWhere('a.subject_id', 'like', $s)->orWhere('a.ip_address', 'like', $s)->orWhere('r.name', 'like', $s)->orWhere('u.email', 'like', $s); });
        }
        if (! empty($d['event'])) { $q->where('a.event', $d['event']); }
        if (! empty($d['from'])) { $q->whereDate('a.created_at', '>=', $d['from']); }
        if (! empty($d['to'])) { $q->whereDate('a.created_at', '<=', $d['to']); }
        $page = $q->select(['a.id', 'a.reseller_id', 'r.name as reseller_name', 'a.actor_id', 'u.email as actor_email', 'a.event', 'a.subject_type', 'a.subject_id', 'a.metadata', 'a.ip_address', 'a.created_at'])
            ->orderByDesc('a.id')->paginate((int) ($d['per_page'] ?? 20))->withQueryString();
        return response()->json($page)->header('X-Total-Count', (string) $page->total());
    }

    public function auditCsv(Request $request): StreamedResponse
    {
        $this->guard($request);
        $d = $request->validate(['search' => 'nullable|string|max:120', 'event' => 'nullable|string|max:120', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        $q = DB::table('audit_events as a')->leftJoin('resellers as r', 'r.id', '=', 'a.reseller_id')->leftJoin('users as u', 'u.id', '=', 'a.actor_id');
        if (! empty($d['event'])) { $q->where('a.event', $d['event']); }
        if (! empty($d['from'])) { $q->whereDate('a.created_at', '>=', $d['from']); }
        if (! empty($d['to'])) { $q->whereDate('a.created_at', '<=', $d['to']); }
        $query = $q->select(['a.id', 'r.name as reseller_name', 'u.email as actor_email', 'a.event', 'a.subject_type', 'a.subject_id', 'a.ip_address', 'a.created_at'])->orderByDesc('a.id')->limit(20000);
        return response()->streamDownload(static function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'created_at', 'reseller', 'actor', 'event', 'subject_type', 'subject_id', 'ip_address']);
            foreach ($query->cursor() as $row) { fputcsv($out, [$row->id, $row->created_at, $row->reseller_name, $row->actor_email, $row->event, $row->subject_type, $row->subject_id, $row->ip_address]); }
        }, 'remitova-activity-log.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** Queue, failed jobs and the last time each background pipeline did anything. */
    public function jobs(Request $request): JsonResponse
    {
        $this->guard($request);
        return response()->json(['checked_at' => now()->toIso8601String()] + $this->queueStats() + ['activity' => $this->activity()]);
    }

    /** Storage and backup status: disk, directories, database, snapshots, retention. */
    public function storage(Request $request, RetentionService $retention): JsonResponse
    {
        $this->guard($request);
        $free = @disk_free_space(base_path()) ?: null;
        $total = @disk_total_space(base_path()) ?: null;
        return response()->json([
            'checked_at' => now()->toIso8601String(),
            'disk' => ['free_bytes' => $free, 'total_bytes' => $total, 'used_percent' => $free !== null && $total ? (int) round(100 * ($total - $free) / $total) : null],
            'directories' => $this->directorySizes(),
            'database' => $this->databaseStats(),
            'router_snapshots' => [
                'count' => (int) DB::table('router_config_snapshots')->count(),
                'bytes' => (int) DB::table('router_config_snapshots')->sum('size_bytes'),
                'last_at' => DB::table('router_config_snapshots')->max('created_at'),
                'routers_with_snapshot' => (int) DB::table('router_config_snapshots')->distinct()->count('isp_router_id'),
            ],
            'retention' => ['policy_days' => $retention->policy(), 'purgeable_now' => $retention->purgeable()],
            'notes' => [
                'Deployments are incremental (files in place, migrations over HTTP); nothing is wiped or replaced.',
                'Download a database backup from the hosting control panel before major changes; router configuration snapshots are kept per router in Routers.',
            ],
        ]);
    }

    /** @return array<string,mixed> */
    private function queueStats(): array
    {
        try {
            $now = time();
            $queues = DB::table('jobs')->select('queue')->selectRaw('COUNT(*) as pending, MIN(created_at) as oldest')->groupBy('queue')->orderBy('queue')->get()
                ->map(static fn ($q) => ['queue' => (string) $q->queue, 'pending' => (int) $q->pending, 'oldest_age_seconds' => $q->oldest ? max(0, $now - (int) $q->oldest) : null])->values()->all();
            $failedRecent = DB::table('failed_jobs')->orderByDesc('id')->limit(15)->get()->map(static function ($j) {
                $payload = json_decode((string) $j->payload, true);
                $name = is_array($payload) ? (string) ($payload['displayName'] ?? '') : '';
                $lines = preg_split('/\r\n|\r|\n/', (string) $j->exception) ?: [];
                return ['id' => (int) $j->id, 'queue' => (string) $j->queue, 'name' => $name !== '' ? class_basename($name) : 'job', 'failed_at' => $j->failed_at, 'exception' => mb_substr(trim($lines[0] ?? ''), 0, 180)];
            })->values()->all();
            $failedTotal = (int) DB::table('failed_jobs')->count();
            $failedDay = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
            return ['driver' => (string) config('queue.default'), 'pending' => array_sum(array_column($queues, 'pending')), 'failed' => $failedTotal, 'failed_last_24h' => $failedDay, 'queues' => $queues, 'failed_recent' => $failedRecent];
        } catch (\Throwable) {
            return ['driver' => (string) config('queue.default'), 'pending' => 0, 'failed' => 0, 'failed_last_24h' => 0, 'queues' => [], 'failed_recent' => [], 'note' => 'Queue tables are not available; the queue driver runs jobs inline.'];
        }
    }

    /** @return array<string,mixed> */
    private function activity(): array
    {
        $stamp = static function (string $table, string $column, ?string $where = null): ?string {
            try { $v = $where ? DB::table($table)->whereRaw($where)->max($column) : DB::table($table)->max($column); return $v ? (string) $v : null; } catch (\Throwable) { return null; }
        };
        return [
            'last_payment' => $stamp('billing_payments', 'created_at'),
            'last_session_update' => $stamp('client_sessions', 'updated_at'),
            'last_webhook' => $stamp('webhook_inbox', 'processed_at'),
            'last_notification' => $stamp('notification_log', 'created_at'),
            'last_sms' => $stamp('sms_logs', 'created_at'),
            'last_audit_event' => $stamp('audit_events', 'created_at'),
            'last_invoice' => $stamp('billing_invoices', 'updated_at'),
        ];
    }

    /** @return array<string,mixed> */
    private function databaseStats(): array
    {
        $out = ['driver' => (string) config('database.default'), 'version' => null, 'size_bytes' => null, 'tables' => []];
        try {
            $out['version'] = (string) DB::selectOne('select version() as v')->v;
        } catch (\Throwable) { $out['version'] = null; }
        try {
            $rows = DB::select('select table_name as name, table_rows as rows_count, (data_length + index_length) as bytes from information_schema.tables where table_schema = database() order by (data_length + index_length) desc limit 12');
            $out['tables'] = array_map(static fn ($r) => ['name' => (string) $r->name, 'rows' => (int) $r->rows_count, 'bytes' => (int) $r->bytes], $rows);
            $out['size_bytes'] = (int) DB::selectOne('select coalesce(sum(data_length + index_length), 0) as bytes from information_schema.tables where table_schema = database()')->bytes;
        } catch (\Throwable) { /* sqlite (tests) or no information_schema permission */ }
        return $out;
    }

    /** @return array<int, array{path:string,bytes:int,files:int}> */
    private function directorySizes(): array
    {
        $dirs = ['storage/app/public' => storage_path('app/public'), 'storage/app/private' => storage_path('app/private'), 'storage/logs' => storage_path('logs'), 'storage/framework' => storage_path('framework'), 'bootstrap/cache' => base_path('bootstrap/cache')];
        $out = [];
        foreach ($dirs as $label => $path) {
            [$bytes, $files] = $this->dirSize($path);
            $out[] = ['path' => $label, 'bytes' => $bytes, 'files' => $files];
        }
        return $out;
    }

    /** @return array{0:int,1:int} */
    private function dirSize(string $path): array
    {
        if (! is_dir($path)) { return [0, 0]; }
        $bytes = 0; $files = 0;
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) { if ($f->isFile()) { $bytes += $f->getSize(); $files++; } }
        } catch (\Throwable) { /* unreadable subtree */ }
        return [$bytes, $files];
    }

    /** @return array<string,mixed> */
    private function logTail(): array
    {
        $path = storage_path('logs/laravel.log');
        $out = ['path' => 'storage/logs/laravel.log', 'size_bytes' => 0, 'modified_at' => null, 'errors_last_24h' => 0, 'recent' => []];
        if (! is_file($path)) { return $out; }
        $size = (int) filesize($path);
        $out['size_bytes'] = $size;
        $out['modified_at'] = date('c', (int) filemtime($path));
        $fh = fopen($path, 'rb');
        if (! $fh) { return $out; }
        $start = max(0, $size - 524288);
        fseek($fh, $start);
        $chunk = (string) stream_get_contents($fh);
        fclose($fh);
        if ($start > 0) { $chunk = substr($chunk, (int) strpos($chunk, "\n") + 1); }
        preg_match_all('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \S+\.(\w+): (.*)$/m', $chunk, $m, PREG_SET_ORDER);
        $cutoff = time() - 86400;
        $entries = [];
        foreach ($m as $e) {
            $ts = strtotime($e[1]);
            $level = strtolower($e[2]);
            if (in_array($level, ['error', 'critical', 'alert', 'emergency'], true) && $ts >= $cutoff) { $out['errors_last_24h']++; }
            $entries[] = ['at' => date('c', $ts), 'level' => $level, 'message' => mb_substr($e[3], 0, 220)];
        }
        $out['recent'] = array_slice(array_reverse($entries), 0, 25);
        return $out;
    }

    /** @return array<string,mixed> */
    private function integrations(PlatformPaymentGateways $gateways): array
    {
        $sms = [];
        try { $sms = DB::table('sms_provider_settings')->where('enabled', true)->get(['provider', 'scope_key', 'updated_at'])->map(static fn ($r) => ['provider' => (string) $r->provider, 'scope' => (string) $r->scope_key, 'updated_at' => $r->updated_at])->values()->all(); } catch (\Throwable) { $sms = []; }
        return [
            'sms' => $sms,
            'gateways' => array_map(static fn ($g) => ['code' => $g['code'], 'label' => $g['label'], 'enabled' => (bool) ($g['enabled'] ?? false), 'configured' => (bool) ($g['configured'] ?? false), 'environment' => $g['environment'] ?? null], $gateways->summary()),
        ];
    }
}
