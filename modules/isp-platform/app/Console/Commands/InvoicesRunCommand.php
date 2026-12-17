<?php
namespace App\Console\Commands;

use App\Services\Billing\EtimsService;
use App\Services\Billing\InvoiceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Issues invoices for succeeded payments that have none and (with --reminders) runs the dunning reminder pass. */
final class InvoicesRunCommand extends Command
{
    protected $signature = 'invoices:run {--reminders : also run the dunning reminder pass and submit pending invoices to KRA eTIMS}';
    protected $description = 'Issue tax invoices for succeeded payments without one; optionally send invoice reminders and submit to eTIMS';

    public function handle(InvoiceService $invoices, EtimsService $etims): int
    {
        $issued = $invoices->issuePendingForAll();
        $reminders = $this->option('reminders') ? $invoices->sendReminders() : null;
        $submitted = $this->option('reminders') ? $etims->submitPendingForAll() : null;
        $this->line('Invoices issued: '.$issued.($reminders !== null ? '; reminders logged: '.$reminders['reminders'].' (sms '.$reminders['sms'].', failed '.$reminders['failed'].')' : ''));
        Log::info('invoices.run', ['issued' => $issued, 'reminders' => $reminders, 'etims' => $submitted]);
        return self::SUCCESS;
    }
}
