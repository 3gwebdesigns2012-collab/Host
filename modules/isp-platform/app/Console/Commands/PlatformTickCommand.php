<?php
namespace App\Console\Commands;

use App\Services\Platform\SchedulerTick;
use Illuminate\Console\Command;

/**
 * One pass of the scheduled work from the command line: `php artisan platform:tick` (add --backup / --snapshots to
 * run the daily jobs right now). The hPanel cron entry runs `schedule:run` instead; this command is the same work
 * for an operator over SSH and for the request-driven fallback on a host whose cron has not been set up yet.
 */
class PlatformTickCommand extends Command
{
    protected $signature = 'platform:tick
        {--backup : write a database dump now}
        {--snapshots : capture every router configuration now}';

    protected $description = 'Run reconciliation, router sync, invoices, notifications and the daily jobs inside their window';

    public function handle(SchedulerTick $tick): int
    {
        $result = $tick->run((bool) $this->option('backup'), (bool) $this->option('snapshots'));
        if (! empty($result['busy'])) {
            $this->info('Another pass is already running.');
            return self::SUCCESS;
        }
        $this->line((string) json_encode($result, JSON_UNESCAPED_SLASHES));
        foreach ($result as $key => $value) {
            if (str_ends_with((string) $key, '_exit') && $value !== 0) {
                $this->warn($key.' is '.$value);
                return self::FAILURE;
            }
        }
        return self::SUCCESS;
    }
}
