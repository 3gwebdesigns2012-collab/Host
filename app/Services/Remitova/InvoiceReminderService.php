<?php

namespace App\Services\Remitova;

use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InvoiceReminderService
{
    /** Deliver one in-app dunning reminder per invoice and stage. Safe to rerun after cron retries. */
    public function dispatchDueReminders(): int
    {
        if (! Schema::hasTable('remitova_invoice_reminders') || ! Schema::hasTable('remitova_invoices')) {
            return 0;
        }

        $today = now()->startOfDay();
        $sent = 0;
        DB::table('remitova_invoices')->whereIn('status', ['sent', 'due', 'unpaid', 'partial', 'overdue'])
            ->whereNotNull('due_at')->whereRaw('(total - amount_paid) > 0.009')
            ->orderBy('id')->select(['id', 'tenant_id', 'user_id', 'number', 'due_at', 'currency', 'total', 'amount_paid'])
            ->chunkById(100, function ($invoices) use ($today, &$sent) {
                foreach ($invoices as $invoice) {
                    $due = \Illuminate\Support\Carbon::parse($invoice->due_at)->startOfDay();
                    $stage = match (true) {
                        $due->lt($today) && $due->lte($today->copy()->subDays(7)) => 'overdue_7_days',
                        $due->lt($today) && $due->lte($today->copy()->subDays(3)) => 'overdue_3_days',
                        $due->lt($today) => null,
                        $due->equalTo($today) => 'due_today',
                        $due->lte($today->copy()->addDays(3)) => 'due_soon',
                        default => null,
                    };
                    if ($stage === null) {
                        continue;
                    }

                    $created = DB::transaction(function () use ($invoice, $stage) {
                        $inserted = DB::table('remitova_invoice_reminders')->insertOrIgnore([
                            'tenant_id' => $invoice->tenant_id,
                            'invoice_id' => $invoice->id,
                            'user_id' => $invoice->user_id,
                            'stage' => $stage,
                            'delivery_status' => 'queued',
                            'sent_at' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        if ($inserted !== 1) {
                            return false;
                        }

                        $balance = max(0, (float) $invoice->total - (float) $invoice->amount_paid);
                        $notification = UserNotification::sendTo(
                            (int) $invoice->user_id,
                            'billing',
                            $stage === 'due_soon' ? 'Invoice due soon' : ($stage === 'due_today' ? 'Invoice due today' : 'Invoice overdue'),
                            sprintf('Invoice %s has an outstanding balance of %s %s.', $invoice->number, strtoupper($invoice->currency), number_format($balance, 2)),
                            route('remitova.portal.invoices'),
                            '🧾',
                            $stage === 'due_soon' ? 'info' : 'warning',
                        );
                        DB::table('remitova_invoice_reminders')->where('invoice_id', $invoice->id)->where('stage', $stage)->update([
                            'delivery_status' => $notification ? 'sent' : 'suppressed',
                            'sent_at' => $notification ? now() : null,
                            'updated_at' => now(),
                        ]);

                        return true;
                    });
                    $sent += $created ? 1 : 0;
                }
            }, 'id');

        return $sent;
    }
}
