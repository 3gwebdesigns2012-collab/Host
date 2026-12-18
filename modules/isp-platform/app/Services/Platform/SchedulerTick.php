<?php
namespace App\Services\Platform;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * One pass of the platform's scheduled work, shared by every trigger so that two of them never run on top of each other:
 *
 *   - the hPanel cron (`php artisan schedule:run`, which runs the same commands from routes/console.php),
 *   - `php artisan platform:tick` (an operator over SSH, and the request-driven fallback in SchedulerSelfTick),
 *   - `POST /api/system/scheduler` (any caller that holds the CRON_TOKEN).
 *
 * The frequent work runs on every pass. The daily jobs run inside a window and once a day, because a trigger that
 * arrives less often than once a minute (a five-minute caller, a request now and then) would otherwise miss the
 * exact minute the schedule is due. The on-demand flags run them right now.
 */
class SchedulerTick
{
    public const LOCK = 'scheduler.tick';

    /** @return array<string,mixed> `ran` is false with `busy` when another pass holds the lock */
    public function run(bool $backup = false, bool $snapshots = false): array
    {
        $lock = $this->lock();
        if ($lock !== null && ! $lock->get()) { return ['ran' => false, 'busy' => true]; }
        try {
            return $this->work($backup, $snapshots);
        } finally {
            $lock?->release();
        }
    }

    private function lock(): ?Lock
    {
        try { return Cache::lock(self::LOCK, 600); } catch (\Throwable) { return null; }
    }

    /** @return array<string,mixed> */
    private function work(bool $backup, bool $snapshots): array
    {
        $started = microtime(true);
        $result = [
            'ran' => true,
            'reconcile_exit' => Artisan::call('platform:reconcile'),
            'router_sync_exit' => Artisan::call('router:sync'),
            'invoices_exit' => Artisan::call('invoices:run', ['--reminders' => true]),
            'notifications_exit' => Artisan::call('notifications:run'),
        ];
        $daily = [];
        $minute = (int) now()->format('Hi');
        $today = now()->toDateString();
        if ($minute >= 230 && $minute < 300 && $this->firstToday('scheduler.daily.snapshots.'.$today)) { $daily['snapshots_exit'] = Artisan::call('router:snapshots'); }
        if ($minute >= 315 && $minute < 400 && $this->firstToday('scheduler.daily.backup.'.$today)) { $daily['backup_exit'] = Artisan::call('platform:backup'); }
        // On demand, for the operator: write a dump now / capture every router's configuration now.
        if ($backup) { $daily['backup_exit'] = Artisan::call('platform:backup', ['--force' => true]); }
        if ($snapshots) { $daily['snapshots_exit'] = Artisan::call('router:snapshots', ['--force' => true]); }
        $seconds = round(microtime(true) - $started, 2);
        Log::info('scheduler.tick', $result + $daily + ['seconds' => $seconds]);
        return $result + $daily + ['seconds' => $seconds];
    }

    /** True the first time a key is seen today. A cache that cannot answer must not stop a nightly job from running. */
    private function firstToday(string $key): bool
    {
        try { return (bool) Cache::add($key, 1, 86400); } catch (\Throwable) { return true; }
    }
}
