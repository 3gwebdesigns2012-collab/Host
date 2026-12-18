<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Schedule::command('platform:reconcile')->everyMinute()->withoutOverlapping();
// Safety net for the immediate post-payment hooks: re-creates accounts for every valid session and deletes stale ones.
Schedule::command('router:sync')->everyFiveMinutes()->withoutOverlapping();
// Tax invoices for new succeeded payments + dunning reminders (idempotent; reminders are logged once per invoice and stage).
Schedule::command('invoices:run --reminders')->everyMinute()->withoutOverlapping();
// Nightly database dump (mysqldump) into storage/app/backups; the newest seven are kept.
Schedule::command('platform:backup')->dailyAt('03:15')->withoutOverlapping();
// Configuration snapshots of every enabled router (new one stored only when the export changed).
Schedule::command('router:snapshots')->dailyAt('02:30')->withoutOverlapping();
// Payment receipts, expiry reminders (T-60/T-10), suspension notices and due campaigns (idempotent through notification_log).
Schedule::command('notifications:run')->everyMinute()->withoutOverlapping();
// Remove encrypted ticket copies after their short SSO expiry while retaining hash/audit records.
Schedule::call(function (): void {
    if (Schema::hasTable('main_sso_tickets') && Schema::hasColumn('main_sso_tickets', 'ticket_ciphertext')) {
        DB::table('main_sso_tickets')->where('expires_at', '<', now())
            ->whereNotNull('ticket_ciphertext')->update(['ticket_ciphertext' => null, 'updated_at' => now()]);
    }
})->name('isp.sso-ticket-cleanup')->hourly()->withoutOverlapping();
