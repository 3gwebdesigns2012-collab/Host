<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use App\Models\CronJobLog;
use App\Jobs\ApplyHostingOverduePolicy;
use App\Jobs\CheckHostingServerHealth;
use App\Jobs\SyncHostingUsage;
use App\Jobs\RefreshSeoCampaignIndexing;
use App\Services\Remitova\HostingProductTypes;
use App\Services\Remitova\ProjectMilestoneReminderService;
use App\Models\FormDraft;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

// 1. Auto-upgrade migrations & idempotent seeders
Schedule::command('app:auto-upgrade')->dailyAt('02:30')->withoutOverlapping();

// Legacy automotive auction synchronization, expiry and dealer-scorecard jobs are intentionally retired.

// 4. Prune expired no-loss form auto-save drafts older than 24h
Artisan::command('kad:drafts-prune', function () {
    $t0 = microtime(true);
    $deleted = 0;
    if (Schema::hasTable('form_drafts')) {
        $deleted = FormDraft::query()->where('expires_at', '<', now())->delete();
    }
    $msg = "Pruned {$deleted} expired form draft(s).";
    $this->info($msg);
    if (Schema::hasTable('cron_job_logs')) {
        CronJobLog::recordRun('drafts_prune', 'php artisan kad:drafts-prune', true, (int) ((microtime(true) - $t0) * 1000), $msg);
    }
})->purpose('Delete expired form auto-save drafts');
Schedule::command('kad:drafts-prune')->hourly()->withoutOverlapping();

// Legacy marketplace subscription expiry and listing-purge jobs are intentionally retired.

// 5e. Expire pending admin-created user invitations that elapsed without first sign-in (default 30 days)
Artisan::command('kad:admin-users-expire-pending', function (\App\Services\AdminUserCreationService $service) {
    $t0 = microtime(true);
    $count = $service->expirePendingAccounts();
    $msg = "Marked {$count} unactivated admin-created user account(s) as expired.";
    $this->info($msg);
    if (Schema::hasTable('cron_job_logs')) {
        CronJobLog::recordRun('admin_users_expire', 'php artisan kad:admin-users-expire-pending', true, (int) ((microtime(true) - $t0) * 1000), $msg);
    }
})->purpose('Expire pending admin-created user invites past their activation deadline');
Schedule::command('kad:admin-users-expire-pending')->dailyAt('03:00')->withoutOverlapping();

// 5f. Auto-approve mature pending service-referral commissions (default 7-day hold window)
Artisan::command('kad:sales-agents-auto-approve', function (\App\Services\SalesAgentService $service) {
    $t0 = microtime(true);
    $count = $service->autoApproveMatureEarnings();
    $msg = "Auto-approved {$count} mature pending referral partner commission earning(s) into payable balance.";
    $this->info($msg);
    if (Schema::hasTable('cron_job_logs')) {
        CronJobLog::recordRun('sales_agents_approve', 'php artisan kad:sales-agents-auto-approve', true, (int) ((microtime(true) - $t0) * 1000), $msg);
    }
})->purpose('Auto-approve mature pending referral commissions for scheduled partner payouts');
Schedule::command('kad:sales-agents-auto-approve')->dailyAt('05:00')->withoutOverlapping();

// 5g. Dispatch queued blog social autoposts across connected platforms (respects daily, per-run & cooldown caps)
Schedule::command('kad:social-autopost-run')->everyFifteenMinutes()->withoutOverlapping();

// 6. Queue worker sweep for shared hosting without Supervisor
Schedule::command('queue:work --stop-when-empty --tries=3 --timeout=60')->everyMinute()->withoutOverlapping();

// Refresh indexer task progress and provider-reported URL outcomes without resubmitting any links.
Artisan::command('remitova:seo-indexing-refresh', function () {
    if (! Schema::hasTable('remitova_seo_orders') || ! Schema::hasColumn('remitova_seo_orders', 'indexer_checked_at')) {
        $this->warn('SEO indexer tracking migration is not installed.');
        return 0;
    }
    DB::table('remitova_seo_orders')->where('report_type', 'manual_link_campaign')->where('status', 'completed')
        ->where('indexer_status', 'submitting')->where('updated_at', '<', now()->subMinutes(30))
        ->update([
            'indexer_status' => 'failed',
            'indexer_result' => json_encode(['message' => 'The indexing request may have timed out before its outcome was recorded. Check the provider account before considering any resubmission.']),
            'updated_at' => now(),
        ]);
    DB::table('remitova_seo_orders')->where('report_type', 'manual_link_campaign')->where('status', 'completed')
        ->where('indexer_status', 'checking')->where('indexer_checked_at', '<', now()->subMinutes(30))
        ->update(['indexer_status' => 'submitted', 'updated_at' => now()]);
    $orderIds = DB::table('remitova_seo_orders')->where('report_type', 'manual_link_campaign')
        ->where('status', 'completed')->where('indexer_status', 'submitted')
        ->whereNotNull('indexer_provider')->where('indexer_submitted_at', '<=', now()->subMinutes(10))
        ->where(function ($query) {
            $query->whereNull('indexer_checked_at')->orWhere('indexer_checked_at', '<=', now()->subMinutes(30));
        })->orderBy('indexer_submitted_at')->limit(50)->pluck('id');
    foreach ($orderIds as $orderId) {
        $claimed = DB::table('remitova_seo_orders')->where('id', $orderId)->where('indexer_status', 'submitted')
            ->update(['indexer_status' => 'checking', 'indexer_checked_at' => now(), 'updated_at' => now()]);
        if ($claimed) RefreshSeoCampaignIndexing::dispatch((int) $orderId)->afterCommit();
    }
    $this->info('Queued '.$orderIds->count().' indexer status refresh job(s). No URLs were resubmitted.');
    return 0;
})->purpose('Refresh provider-reported SEO indexing task status and results');
Schedule::command('remitova:seo-indexing-refresh')->everyThirtyMinutes()->withoutOverlapping();

// 7. Prune expired cache & Sanctum tokens weekly
Schedule::command('cache:prune-stale-tags')->dailyAt('04:00');

// Remitova WHMCS-style recurring billing: generate renewal invoices and age unpaid balances.
Artisan::command('remitova:billing-cycle', function (\App\Services\Remitova\BillingService $billing) {
    if (! Schema::hasTable('remitova_service_instances') || ! Schema::hasTable('remitova_invoices')) {
        $this->warn('Remitova lifecycle tables are not installed.');
        return 0;
    }
    $created = $billing->generateRecurringInvoices();
    $this->info("Generated {$created} recurring service invoice(s) and refreshed overdue states.");
    return 0;
})->purpose('Generate recurring invoices for active Remitova services and mark unpaid balances overdue');
Schedule::command('remitova:billing-cycle')->dailyAt('01:20')->withoutOverlapping();

Artisan::command('remitova:project-milestone-reminders', function (ProjectMilestoneReminderService $reminders) {
    if (! Schema::hasTable('remitova_project_milestones')
        || ! Schema::hasTable('remitova_project_milestone_reminders')) {
        $this->warn('Project milestone reminder migrations are not installed.');
        return 0;
    }
    $sent = $reminders->sendDueReminders();
    $this->info("Sent {$sent} due/overdue project milestone reminder(s).");
    return 0;
})->purpose('Notify project owners and assigned staff about upcoming or overdue milestones');
Schedule::command('remitova:project-milestone-reminders')->dailyAt('09:15')->withoutOverlapping();

Artisan::command('remitova:invoice-reminders', function (\App\Services\Remitova\InvoiceReminderService $reminders) {
    if (! Schema::hasTable('remitova_invoices') || ! Schema::hasTable('remitova_invoice_reminders')) {
        $this->warn('RemitOva invoice reminder migrations are not installed.');
        return 0;
    }
    $count = $reminders->dispatchDueReminders();
    $this->info("Processed {$count} new invoice reminder stage(s); existing stages were not duplicated.");
    return 0;
})->purpose('Notify customers about upcoming and aged unpaid invoices with idempotent reminder stages');
Schedule::command('remitova:invoice-reminders')->dailyAt('09:00')->withoutOverlapping();

Artisan::command('remitova:domain-expiry-notices', function (\App\Services\Remitova\DomainExpiryNoticeService $notices) {
    if (! Schema::hasTable('remitova_domains') || ! Schema::hasTable('remitova_domain_expiry_notices')) {
        $this->warn('RemitOva domain expiry notice migrations are not installed.');
        return 0;
    }
    $count = $notices->sendDueNotices();
    $this->info("Processed {$count} new domain expiry notice stage(s); existing stages were not duplicated.");
    return 0;
})->purpose('Send idempotent in-app domain expiry reminders without auto-renewing or charging customers');
Schedule::command('remitova:domain-expiry-notices')->dailyAt('09:20')->withoutOverlapping();

Artisan::command('remitova:domain-renewals', function (\App\Services\Remitova\DomainRenewalService $renewals) {
    if (! Schema::hasTable('remitova_domain_renewal_runs')) {
        $this->warn('Domain renewal migration is not installed.');
        return 0;
    }
    $created = $renewals->createDueInvoices(30, 200);
    $queued = $renewals->dispatchPaidRenewals();
    $this->info("Created {$created} opt-in domain renewal invoice(s); queued {$queued} fully paid registrar renewal(s).");
    return 0;
})->purpose('Create opt-in domain renewal invoices and dispatch only fully paid renewals');
Schedule::command('remitova:domain-renewals')->dailyAt('01:35')->withoutOverlapping();

// Check provider connectivity in isolated jobs; failed servers become unverified and stop new provisioning.
Artisan::command('remitova:hosting-health-dispatch', function () {
    if (! Schema::hasTable('remitova_servers') || ! Schema::hasColumn('remitova_servers', 'last_health_status')) {
        $this->warn('Hosting server health migration is not installed.');
        return 0;
    }

    $queued = 0;
    DB::table('remitova_servers')->whereIn('module', ['cpanel', 'custom_api', 'hostinger'])
        ->whereIn('status', ['active', 'unverified'])->orderBy('id')->select('id')
        ->chunk(100, function ($servers) use (&$queued) {
            foreach ($servers as $server) {
                CheckHostingServerHealth::dispatch((int) $server->id);
                $queued++;
            }
        });

    $this->info("Queued {$queued} hosting server health check(s).");
    return 0;
})->purpose('Queue daily health checks for cPanel, Hostinger and configured hosting APIs');
Schedule::command('remitova:hosting-health-dispatch')->dailyAt('01:50')->withoutOverlapping();

// Pull usage snapshots through each active cPanel/custom reseller integration without blocking the scheduler.
Artisan::command('remitova:hosting-usage-dispatch', function () {
    if (! Schema::hasTable('remitova_service_instances') || ! Schema::hasTable('remitova_servers') || ! Schema::hasTable('remitova_service_usage')) {
        $this->warn('Hosting usage tables are not installed.');
        return 0;
    }

    $queued = 0;
    DB::table('remitova_service_instances')
        ->join('remitova_servers', 'remitova_servers.id', '=', 'remitova_service_instances.server_id')
        ->join('service_packages', 'service_packages.id', '=', 'remitova_service_instances.package_id')
        ->whereIn('service_packages.package_type', HostingProductTypes::TYPES)
        ->whereIn('remitova_service_instances.status', ['active', 'suspended'])
        ->whereIn('remitova_servers.module', ['cpanel', 'custom_api'])
        ->where('remitova_servers.status', 'active')
        ->where(function ($query) {
            $query->where('remitova_servers.module', 'custom_api')
                ->orWhereNotNull('remitova_service_instances.username');
        })
        ->orderBy('remitova_service_instances.id')
        ->select('remitova_service_instances.id')
        ->chunk(100, function ($instances) use (&$queued) {
            foreach ($instances as $instance) {
                SyncHostingUsage::dispatch((int) $instance->id);
                $queued++;
            }
        });

    $this->info("Queued {$queued} hosting usage snapshot job(s).");
    return 0;
})->purpose('Queue usage snapshots from active cPanel and custom hosting APIs');
Schedule::command('remitova:hosting-usage-dispatch')->dailyAt('02:15')->withoutOverlapping();

// Optional overdue suspension/termination. Both actions are disabled by default per server.
Artisan::command('remitova:hosting-overdue-dispatch', function () {
    if (! Schema::hasTable('remitova_servers') || ! Schema::hasTable('remitova_service_instances')
        || ! Schema::hasColumn('remitova_servers', 'auto_suspend_overdue')
        || ! Schema::hasColumn('remitova_service_instances', 'suspension_source')) {
        $this->warn('Hosting overdue policy migrations are not installed.');
        return 0;
    }

    $queued = 0;
    DB::table('remitova_service_instances')
        ->join('remitova_servers', 'remitova_servers.id', '=', 'remitova_service_instances.server_id')
        ->join('service_packages', 'service_packages.id', '=', 'remitova_service_instances.package_id')
        ->whereIn('remitova_service_instances.status', ['active', 'suspended'])
        ->whereIn('service_packages.package_type', HostingProductTypes::TYPES)
        ->whereIn('remitova_servers.module', ['cpanel', 'custom_api'])
        ->where('remitova_servers.status', 'active')
        ->where(function ($query) {
            $query->where('remitova_servers.auto_suspend_overdue', true)
                ->orWhere('remitova_servers.auto_terminate_overdue', true);
        })
        ->orderBy('remitova_service_instances.id')
        ->select('remitova_service_instances.id')
        ->chunk(100, function ($instances) use (&$queued) {
            foreach ($instances as $instance) {
                ApplyHostingOverduePolicy::dispatch((int) $instance->id);
                $queued++;
            }
        });

    $this->info("Queued {$queued} hosting overdue-policy job(s).");
    return 0;
})->purpose('Apply explicitly enabled overdue hosting suspension and termination policies');
Schedule::command('remitova:hosting-overdue-dispatch')->dailyAt('02:45')->withoutOverlapping();

Artisan::command('remitova:fulfillments-retry', function (): int {
    if (! Schema::hasTable('remitova_order_fulfillments')) {
        $this->warn('Order fulfillment ledger migration is not installed.');
        return 0;
    }

    $dispatched = 0;
    $rows = \App\Services\Orders\FulfillmentService::dueForRetry(25);
    foreach ($rows as $row) {
        DB::table('remitova_order_fulfillments')->where('id', $row->id)->update([
            'status' => \App\Services\Orders\FulfillmentService::STATUS_PROCESSING,
            'updated_at' => now(),
        ]);
        match ((string) $row->type) {
            'hosting_provision' => \App\Jobs\ProvisionPaidHostingOrder::dispatch((int) $row->order_id),
            'domain_register' => \App\Jobs\ProvisionPaidDomainOrder::dispatch((int) $row->order_id),
            default => null,
        };
        $dispatched++;
    }

    if ($dispatched > 0) {
        $this->info("Dispatched {$dispatched} order fulfillment retry job(s).");
    }
    return 0;
})->purpose('Re-dispatch failed order fulfillments on the 1m/5m/30m/2h/12h backoff schedule');
Schedule::command('remitova:fulfillments-retry')->everyMinute()->withoutOverlapping();
