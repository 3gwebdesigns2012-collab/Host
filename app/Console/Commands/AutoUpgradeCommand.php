<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Console\Commands;

use App\Services\DeploymentUpgradeService;
use Illuminate\Console\Command;

class AutoUpgradeCommand extends Command
{
    protected $signature = 'app:auto-upgrade {--force-seed : Non-destructively backfill ALL core reference seeders (SnapCashPay, 143 AI models, packages, Part 6 & Part 7)}';

    protected $description = 'Run pending migrations and non-destructive idempotent core seeders safely on Hostinger deployments without overwriting admin edits.';

    public function handle(DeploymentUpgradeService $service): int
    {
        if (! DeploymentUpgradeService::isInstalled()) {
            $this->warn('Application is not installed yet. Visit /install in your browser to configure database, SMTP, SMS, and admin credentials.');

            return self::SUCCESS;
        }

        $this->info('Checking for pending migrations and syncing all core reference tables...');

        $force = (bool) $this->option('force-seed');

        try {
            $result = $service->syncAll($force);
        } catch (\Throwable $e) {
            // Never let the daily 02:30 cron job exit non-zero (Laravel then emails a
            // "Scheduled command failed" alert every single night). Everything attempted up
            // to this point is already committed; the next run resumes the remainder.
            \Illuminate\Support\Facades\Log::error('app:auto-upgrade aborted: '.$e->getMessage(), [
                'exception' => $e,
            ]);
            $this->warn('Auto-upgrade aborted but the site remains online: '.$e->getMessage());

            return self::SUCCESS;
        }

        $this->info('Synced seeders ('.count($result['ran']).'): '.($result['ran'] !== [] ? implode(', ', $result['ran']) : 'none needed'));

        if ($result['errors'] !== []) {
            foreach ($result['errors'] as $seeder => $message) {
                $this->warn("Warning in {$seeder}: {$message}");
            }
        }

        $this->info('Deployment auto-upgrade complete!');

        return self::SUCCESS;
    }
}
