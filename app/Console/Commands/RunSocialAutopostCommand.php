<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Console\Commands;

use App\Models\CronJobLog;
use App\Services\SocialAutopostService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class RunSocialAutopostCommand extends Command
{
    protected $signature = 'kad:social-autopost-run
        {--limit= : Override max posts sent in this run per tenant}
        {--platform= : Only dispatch a specific platform slug (e.g. facebook, tumblr, telegram)}
        {--tenant= : Restrict run to a specific tenant ID}
        {--ignore-cooldown : Bypass per-platform minimum cooldown interval for this run}
        {--dry-run : Simulate queue processing without making outbound HTTP calls}';

    protected $description = 'Dispatch queued blog social autoposts across connected platforms respecting daily, per-run & cooldown quotas';

    public function handle(SocialAutopostService $service): int
    {
        $t0 = microtime(true);
        $limitOpt = $this->option('limit');
        $limit = ($limitOpt !== null && $limitOpt !== '') ? max(1, (int) $limitOpt) : null;
        $platformOpt = $this->option('platform');
        $platform = ($platformOpt !== null && $platformOpt !== '') ? trim((string) $platformOpt) : null;
        $tenantOpt = $this->option('tenant');
        $tenantId = ($tenantOpt !== null && $tenantOpt !== '') ? (int) $tenantOpt : null;
        $dryRun = (bool) $this->option('dry-run');
        $ignoreCooldown = (bool) $this->option('ignore-cooldown');

        $stats = $service->runQueue(
            limitOverride: $limit,
            platformFilter: $platform,
            tenantId: $tenantId,
            dryRun: $dryRun,
            ignoreCooldown: $ignoreCooldown,
        );

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $msg = sprintf(
            '%sSent: %d | Failed: %d | Skipped: %d | Deferred (quota): %d | Deferred (cooldown): %d',
            $prefix,
            $stats['sent'],
            $stats['failed'],
            $stats['skipped'],
            $stats['deferred_quota'],
            $stats['deferred_cooldown'],
        );
        $this->info($msg);

        if (! $dryRun && Schema::hasTable('cron_job_logs')) {
            CronJobLog::recordRun(
                'social_autopost',
                'php artisan kad:social-autopost-run',
                true,
                (int) ((microtime(true) - $t0) * 1000),
                $msg,
            );
        }

        return self::SUCCESS;
    }
}
