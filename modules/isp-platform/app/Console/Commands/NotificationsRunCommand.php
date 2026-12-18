<?php
namespace App\Console\Commands;

use App\Services\Notifications\CampaignService;
use App\Services\Notifications\TriggerRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs every enabled notification trigger (admin-maintained: receipts, reminders, 72/48/24 h package warnings,
 * router health, summaries …) and due campaigns. Idempotent — safe to run every minute.
 */
final class NotificationsRunCommand extends Command
{
    protected $signature = 'notifications:run';
    protected $description = 'Send payment receipts, session expiry reminders, suspension notices and renewal reminders; deliver due campaigns';

    public function handle(TriggerRunner $triggers, CampaignService $campaigns): int
    {
        $report = [];
        foreach (['triggers' => fn() => $triggers->run(), 'campaigns' => fn() => $campaigns->runDue()] as $step => $call) {
            try { $report[$step] = $call(); }
            catch (Throwable $e) { $report[$step] = 'error: '.$e->getMessage(); Log::warning('notifications.run.failed', ['step' => $step, 'error' => $e->getMessage()]); }
        }
        $this->line('Notifications: '.json_encode($report));
        Log::info('notifications.run', $report);
        return self::SUCCESS;
    }
}
