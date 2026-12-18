<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * The host cron entry runs from the private app root (parent of public/): `* * * * * cd /path/to/app && <php 8.3> artisan platform:cron`.
 *
 * It runs the Laravel schedule for the current minute and records that the host cron itself is alive.
 * detect.php?health=1 reports that file as `cron_last_run`; the request-driven fallback never writes it, so
 * a fresh `cron_last_run` proves the control-panel cron entry works and the scheduler does not depend on visitors.
 */
class PlatformCronCommand extends Command
{
    protected $signature = 'platform:cron';

    protected $description = 'Run the schedule from the host cron and record that the cron entry is working';

    public function handle(): int
    {
        $exit = Artisan::call('schedule:run');
        try { @file_put_contents(storage_path('app/scheduler-cron-last-run.txt'), now()->toIso8601String()); } catch (\Throwable) {}
        return $exit;
    }
}
