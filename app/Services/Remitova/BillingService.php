<?php

namespace App\Services\Remitova;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BillingService
{
    /** Issue an invoice once; repeated calls do not reset dates or amounts. */
    public function issueInvoice(int $invoiceId, int $dueDays = 14): object
    {
        return DB::transaction(function () use ($invoiceId, $dueDays) {
            $invoice = DB::table('remitova_invoices')->where('id', $invoiceId)->lockForUpdate()->first();
            abort_unless($invoice, 404);
            if (! in_array($invoice->status, ['draft', 'due', 'unpaid', 'partial', 'overdue'], true)) {
                throw ValidationException::withMessages(['invoice' => 'Only a draft or outstanding invoice can be issued.']);
            }
            if ($invoice->status !== 'draft' && $invoice->issued_at) {
                $this->assertInvoiceIntegrityForPayment($invoice);
                return $invoice;
            }

            $issuedAt = now();
            $changes = [
                'status' => 'due', 'issued_at' => $issuedAt->toDateString(),
                'due_at' => $issuedAt->copy()->addDays(max(1, min($dueDays, 90)))->toDateString(),
                'updated_at' => now(),
            ];
            if ($invoice->status === 'draft') {
                $changes['immutable_hash'] = $this->invoiceLinesHash($invoice);
            } else {
                $this->assertInvoiceIntegrityForPayment($invoice);
            }
            DB::table('remitova_invoices')->where('id', $invoiceId)->update($changes);
            return DB::table('remitova_invoices')->where('id', $invoiceId)->first();
        });
    }

    /** Apply a verified payment exactly once and keep invoice/order balances coherent. */
    public function recordPayment(int $invoiceId, float $amount, string $gateway, string $reference, array $metadata = []): object
    {
        if ($amount <= 0 || ! is_finite($amount)) {
            throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
        }
        $reference = trim($reference);
        if ($reference === '' || strlen($reference) > 150) {
            throw ValidationException::withMessages(['reference' => 'A valid payment reference is required.']);
        }

        $recordedNewPayment = false;
        $paidInvoice = DB::transaction(function () use ($invoiceId, $amount, $gateway, $reference, $metadata, &$recordedNewPayment) {
            $invoice = DB::table('remitova_invoices')->where('id', $invoiceId)->lockForUpdate()->first();
            abort_unless($invoice, 404);
            $this->assertInvoiceIntegrityForPayment($invoice);
            $existingPayment = DB::table('remitova_transactions')->where('gateway_reference', $reference)->where('status', 'completed')->first();
            if ($existingPayment) {
                if ((int) $existingPayment->invoice_id === $invoiceId && abs((float) $existingPayment->amount - $amount) < 0.01) {
                    return $invoice;
                }
                throw ValidationException::withMessages(['reference' => 'This payment reference has already been recorded against another amount or invoice.']);
            }
            $balance = round((float) $invoice->total - (float) $invoice->amount_paid, 2);
            if ($amount > $balance + 0.01) {
                throw ValidationException::withMessages(['amount' => 'Payment cannot exceed the outstanding invoice balance.']);
            }
            if ($balance <= 0 || $invoice->status === 'void') {
                throw ValidationException::withMessages(['invoice' => 'This invoice has no payable balance.']);
            }

            DB::table('remitova_transactions')->insert([
                'user_id' => $invoice->user_id, 'invoice_id' => $invoiceId,
                'gateway' => Str::limit(trim($gateway) ?: 'manual', 60, ''), 'gateway_reference' => $reference,
                'status' => 'completed', 'amount' => $amount, 'currency' => $invoice->currency,
                'metadata' => json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $recordedNewPayment = true;

            $newPaid = round((float) $invoice->amount_paid + $amount, 2);
            $fullyPaid = $newPaid + 0.01 >= (float) $invoice->total;
            DB::table('remitova_invoices')->where('id', $invoiceId)->update([
                'amount_paid' => min($newPaid, (float) $invoice->total),
                'status' => $fullyPaid ? 'paid' : 'partial', 'updated_at' => now(),
            ]);
            $serviceAlreadyActive = $invoice->service_instance_id && DB::table('remitova_service_instances')
                ->where('id', $invoice->service_instance_id)->where('status', 'active')->exists();
            if ($invoice->order_id && $fullyPaid && ! $serviceAlreadyActive) {
                // Lifecycle: pending/awaiting_payment → paid → processing (history + audit on every hop).
                \App\Services\Orders\OrderLifecycle::tryTransition((int) $invoice->order_id, 'paid', 'gateway', null,
                    'Payment recorded for invoice '.$invoice->number,
                    ['invoice_id' => $invoiceId, 'reference' => $reference, 'amount' => $amount]);
                \App\Services\Orders\OrderLifecycle::tryTransition((int) $invoice->order_id, 'processing', 'system', null,
                    'Fulfillment queued after payment', ['invoice_id' => $invoiceId]);
                DB::table('remitova_orders')->where('id', $invoice->order_id)->whereNotIn('status', ['cancelled', 'refunded'])->update([
                    'status' => 'processing', 'updated_at' => now(),
                ]);
            }
            if ($invoice->order_id && $fullyPaid) {
                try {
                    \App\Services\Orders\EntitlementService::issueForPaidOrder((int) $invoice->order_id);
                } catch (\Throwable $entitlementException) {
                    report($entitlementException);
                }
            }
            if ($invoice->order_id && $fullyPaid && DB::getSchemaBuilder()->hasTable('remitova_domain_requests')) {
                DB::table('remitova_domain_requests')->where('order_id', $invoice->order_id)->where('status', 'pending')->update(['status' => 'paid', 'updated_at' => now()]);
            }
            if ($fullyPaid && DB::getSchemaBuilder()->hasTable('remitova_hosting_plan_changes')) {
                DB::table('remitova_hosting_plan_changes')->where('invoice_id', $invoiceId)->where('status', 'pending_payment')
                    ->update(['status' => 'queued', 'updated_at' => now()]);
            }
            if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => auth()->id(), 'tenant_id' => $invoice->tenant_id, 'action' => 'invoice.payment_recorded',
                    'subject_type' => 'invoice', 'subject_id' => $invoiceId, 'ip_address' => request()->ip(),
                    'metadata' => json_encode(['reference' => $reference, 'amount' => $amount, 'currency' => $invoice->currency]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return DB::table('remitova_invoices')->where('id', $invoiceId)->first();
        });

        if ($recordedNewPayment && $paidInvoice && $paidInvoice->status === 'paid'
            && DB::getSchemaBuilder()->hasTable('remitova_domain_renewal_runs')) {
            app(DomainRenewalService::class)->dispatchPaidRenewals();
        }
        if ($recordedNewPayment && $paidInvoice && $paidInvoice->status === 'paid'
            && DB::getSchemaBuilder()->hasTable('remitova_seo_orders')) {
            $seoOrder = DB::table('remitova_seo_orders')->where('invoice_id', $paidInvoice->id)
                ->whereIn('status', ['awaiting_payment', 'queued'])->first();
            if ($seoOrder) {
                DB::table('remitova_seo_orders')->where('id', $seoOrder->id)->update(['status' => 'queued', 'updated_at' => now()]);
                \App\Jobs\FulfillPaidSeoOrder::dispatch((int) $seoOrder->id)->afterCommit();
            }
        }
        if ($recordedNewPayment && $paidInvoice && $paidInvoice->status === 'paid' && $paidInvoice->service_instance_id) {
            \App\Jobs\ApplyHostingOverduePolicy::dispatch((int) $paidInvoice->service_instance_id)->afterCommit();
        }
        if ($paidInvoice && $paidInvoice->status === 'paid'
            && DB::getSchemaBuilder()->hasTable('remitova_hosting_plan_changes')) {
            $changeId = DB::table('remitova_hosting_plan_changes')->where('invoice_id', $paidInvoice->id)->where('status', 'queued')->value('id');
            if ($changeId) \App\Jobs\ApplyHostingPlanChange::dispatch((int) $changeId)->afterCommit();
        }

        $alreadyActiveService = $paidInvoice && $paidInvoice->service_instance_id && DB::table('remitova_service_instances')
            ->where('id', $paidInvoice->service_instance_id)->where('status', 'active')->exists();
        if ($recordedNewPayment && $paidInvoice && $paidInvoice->status === 'paid' && $paidInvoice->order_id && ! $alreadyActiveService) {
            $domainOrder = DB::getSchemaBuilder()->hasTable('remitova_domain_requests')
                && DB::table('remitova_domain_requests')->where('order_id', $paidInvoice->order_id)->where('invoice_id', $paidInvoice->id)->exists();
            if ($domainOrder) {
                \App\Services\Orders\FulfillmentService::begin((int) $paidInvoice->order_id, 'domain_register', 'CustomApiRegistrar');
                \App\Jobs\ProvisionPaidDomainOrder::dispatch((int) $paidInvoice->order_id)->afterCommit();
            } else {
                \App\Services\Orders\FulfillmentService::begin((int) $paidInvoice->order_id, 'hosting_provision', 'HostingProvisioner');
                \App\Jobs\ProvisionPaidHostingOrder::dispatch((int) $paidInvoice->order_id)->afterCommit();
            }
        }

        if ($recordedNewPayment && $paidInvoice) {
            $user = \App\Models\User::query()->find($paidInvoice->user_id);
            app(\App\Services\NotificationTriggerService::class)->fire('payment_received', $user, [
                'amount' => number_format($amount, 2).' '.strtoupper((string) $paidInvoice->currency),
                'reference' => $reference,
                'url' => url('/invoices'),
                'action_label' => 'View invoice and receipt',
            ]);
        }

        return $paidInvoice;
    }

    /** Apply an administrator-approved credit or debit with a durable audit ledger. */
    public function adjustAccountCredit(int $userId, string $currency, float $amount, string $direction, string $reason, ?int $actorId = null): object
    {
        $currency = strtoupper(trim($currency));
        $direction = strtolower(trim($direction));
        $reason = trim($reason);
        if (! preg_match('/^[A-Z]{3}$/', $currency) || ! in_array($direction, ['credit', 'debit'], true)
            || ! is_finite($amount) || $amount <= 0 || $reason === '') {
            throw ValidationException::withMessages(['credit' => 'Provide a valid currency, positive amount, direction and audit reason.']);
        }

        return DB::transaction(function () use ($userId, $currency, $amount, $direction, $reason, $actorId) {
            DB::table('remitova_credit_accounts')->insertOrIgnore([
                'user_id' => $userId, 'currency' => $currency, 'balance' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $account = DB::table('remitova_credit_accounts')->where('user_id', $userId)->where('currency', $currency)->lockForUpdate()->first();
            abort_unless($account, 500, 'Credit account could not be initialized.');
            $amount = round($amount, 2);
            if ($amount < 0.01) {
                throw ValidationException::withMessages(['amount' => 'Credit adjustments must be at least 0.01 after currency rounding.']);
            }
            if ($direction === 'debit' && (float) $account->balance + 0.001 < $amount) {
                throw ValidationException::withMessages(['amount' => 'The debit exceeds the available account credit.']);
            }
            $newBalance = round((float) $account->balance + ($direction === 'credit' ? $amount : -$amount), 2);
            DB::table('remitova_credit_accounts')->where('id', $account->id)->update(['balance' => $newBalance, 'updated_at' => now()]);
            $ledgerId = DB::table('remitova_credit_ledger')->insertGetId([
                'user_id' => $userId, 'tenant_id' => function_exists('current_tenant_id') ? current_tenant_id() : null,
                'actor_id' => $actorId, 'direction' => $direction, 'amount' => $amount, 'currency' => $currency,
                'reference' => 'CR-'.strtoupper(Str::random(20)), 'reason' => $reason,
                'metadata' => json_encode(['balance_after' => $newBalance]), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('remitova_credit_ledger')->where('id', $ledgerId)->first();
        });
    }

    /** Apply available same-currency credit to an authenticated customer's invoice atomically. */
    public function applyAccountCredit(int $userId, int $invoiceId): object
    {
        $paidInvoice = DB::transaction(function () use ($userId, $invoiceId) {
            $invoice = DB::table('remitova_invoices')->where('id', $invoiceId)->where('user_id', $userId)->lockForUpdate()->first();
            abort_unless($invoice, 404);
            $this->assertInvoiceIntegrityForPayment($invoice);
            if ($invoice->status === 'void' || $invoice->status === 'paid') {
                throw ValidationException::withMessages(['invoice' => 'This invoice cannot accept account credit.']);
            }
            $balanceDue = round((float) $invoice->total - (float) $invoice->amount_paid, 2);
            if ($balanceDue <= 0) {
                throw ValidationException::withMessages(['invoice' => 'This invoice has no outstanding balance.']);
            }
            $account = DB::table('remitova_credit_accounts')->where('user_id', $userId)
                ->where('currency', strtoupper((string) $invoice->currency))->lockForUpdate()->first();
            if (! $account || (float) $account->balance <= 0) {
                throw ValidationException::withMessages(['credit' => 'There is no available credit in this invoice currency.']);
            }
            $amount = round(min($balanceDue, (float) $account->balance), 2);
            $reference = 'CREDIT-'.strtoupper(Str::random(24));
            $newBalance = round((float) $account->balance - $amount, 2);
            $newPaid = round((float) $invoice->amount_paid + $amount, 2);
            $fullyPaid = $newPaid + 0.01 >= (float) $invoice->total;

            DB::table('remitova_credit_accounts')->where('id', $account->id)->update(['balance' => $newBalance, 'updated_at' => now()]);
            DB::table('remitova_credit_ledger')->insert([
                'user_id' => $userId, 'tenant_id' => $invoice->tenant_id, 'actor_id' => $userId,
                'invoice_id' => $invoiceId, 'direction' => 'debit', 'amount' => $amount,
                'currency' => strtoupper((string) $invoice->currency), 'reference' => $reference,
                'reason' => 'Applied to invoice '.$invoice->number,
                'metadata' => json_encode(['balance_after' => $newBalance]), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('remitova_transactions')->insert([
                'user_id' => $userId, 'invoice_id' => $invoiceId, 'gateway' => 'account_credit',
                'gateway_reference' => $reference, 'status' => 'completed', 'amount' => $amount,
                'currency' => strtoupper((string) $invoice->currency), 'metadata' => json_encode(['source' => 'account_credit']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('remitova_invoices')->where('id', $invoiceId)->update([
                'amount_paid' => min($newPaid, (float) $invoice->total),
                'status' => $fullyPaid ? 'paid' : 'partial', 'updated_at' => now(),
            ]);
            $serviceAlreadyActive = $invoice->service_instance_id && DB::table('remitova_service_instances')
                ->where('id', $invoice->service_instance_id)->where('status', 'active')->exists();
            if ($fullyPaid && $invoice->order_id && ! $serviceAlreadyActive) {
                DB::table('remitova_orders')->where('id', $invoice->order_id)->whereNotIn('status', ['cancelled', 'refunded'])->update([
                    'status' => 'processing', 'updated_at' => now(),
                ]);
            }
            if ($fullyPaid && $invoice->order_id && DB::getSchemaBuilder()->hasTable('remitova_domain_requests')) {
                DB::table('remitova_domain_requests')->where('order_id', $invoice->order_id)->where('status', 'pending')->update(['status' => 'paid', 'updated_at' => now()]);
            }
            if ($fullyPaid && DB::getSchemaBuilder()->hasTable('remitova_hosting_plan_changes')) {
                DB::table('remitova_hosting_plan_changes')->where('invoice_id', $invoiceId)->where('status', 'pending_payment')
                    ->update(['status' => 'queued', 'updated_at' => now()]);
            }

            return DB::table('remitova_invoices')->where('id', $invoiceId)->first();
        });

        if ($paidInvoice->status === 'paid' && DB::getSchemaBuilder()->hasTable('remitova_domain_renewal_runs')) {
            app(DomainRenewalService::class)->dispatchPaidRenewals();
        }
        if ($paidInvoice->status === 'paid' && DB::getSchemaBuilder()->hasTable('remitova_seo_orders')) {
            $seoOrder = DB::table('remitova_seo_orders')->where('invoice_id', $paidInvoice->id)
                ->whereIn('status', ['awaiting_payment', 'queued'])->first();
            if ($seoOrder) {
                DB::table('remitova_seo_orders')->where('id', $seoOrder->id)->update(['status' => 'queued', 'updated_at' => now()]);
                \App\Jobs\FulfillPaidSeoOrder::dispatch((int) $seoOrder->id)->afterCommit();
            }
        }
        if ($paidInvoice->status === 'paid' && $paidInvoice->service_instance_id) {
            \App\Jobs\ApplyHostingOverduePolicy::dispatch((int) $paidInvoice->service_instance_id)->afterCommit();
        }
        if ($paidInvoice->status === 'paid' && DB::getSchemaBuilder()->hasTable('remitova_hosting_plan_changes')) {
            $changeId = DB::table('remitova_hosting_plan_changes')->where('invoice_id', $paidInvoice->id)->where('status', 'queued')->value('id');
            if ($changeId) \App\Jobs\ApplyHostingPlanChange::dispatch((int) $changeId)->afterCommit();
        }

        $alreadyActiveService = $paidInvoice->service_instance_id && DB::table('remitova_service_instances')
            ->where('id', $paidInvoice->service_instance_id)->where('status', 'active')->exists();
        if ($paidInvoice->status === 'paid' && $paidInvoice->order_id && ! $alreadyActiveService) {
            $domainOrder = DB::getSchemaBuilder()->hasTable('remitova_domain_requests')
                && DB::table('remitova_domain_requests')->where('order_id', $paidInvoice->order_id)->where('invoice_id', $paidInvoice->id)->exists();
            if ($domainOrder) \App\Jobs\ProvisionPaidDomainOrder::dispatch((int) $paidInvoice->order_id)->afterCommit();
            else \App\Jobs\ProvisionPaidHostingOrder::dispatch((int) $paidInvoice->order_id)->afterCommit();
        }

        return $paidInvoice;
    }

    /** Create renewal invoices for active recurring services that have reached their next billing date. */
    public function generateRecurringInvoices(): int
    {
        $created = 0;
        $dueInstances = DB::table('remitova_service_instances')->where('status', 'active')
            ->whereIn('billing_cycle', BillingCycle::RECURRING)
            ->whereNotNull('next_due_at')->where('next_due_at', '<=', now())->orderBy('next_due_at')->limit(1000)
            ->get(['id', 'configuration'])->filter(function ($instance): bool {
                $configuration = json_decode((string) $instance->configuration, true) ?: [];
                return ($configuration['type'] ?? null) !== 'domain_registration';
            })->take(500)->pluck('id');

        foreach ($dueInstances as $instanceId) {
            $created += DB::transaction(function () use ($instanceId) {
                $instance = DB::table('remitova_service_instances')->where('id', $instanceId)->lockForUpdate()->first();
                if (! $instance || $instance->status !== 'active' || ! $instance->next_due_at || $instance->next_due_at > now()) return 0;
                $created = 0;
                $next = \Illuminate\Support\Carbon::parse($instance->next_due_at);
                $cycle = (string) $instance->billing_cycle;
                for ($n = 0; $n < 12 && $next->lte(now()); $n++) {
                    $periodStart = $next->copy();
                    $periodEnd = BillingCycle::periodEnd($periodStart, $cycle);
                    if (! $periodEnd) break;
                    $alreadyInvoiced = DB::table('remitova_invoices')->where('service_instance_id', $instance->id)
                        ->whereDate('billing_period_start', $periodStart->toDateString())->exists();
                    if (! $alreadyInvoiced) {
                        $tenant = $instance->tenant_id ? DB::table('tenants')->where('id', $instance->tenant_id)->first() : null;
                        $configuration = json_decode((string) $instance->configuration, true) ?: [];
                        $renewalAmount = (float) ($configuration['renewal_amount'] ?? $instance->amount);
                        $tax = $this->quoteTax($renewalAmount, (string) ($tenant->country_code ?? 'KE'));
                        $number = 'INV-'.strtoupper(Str::random(10));
                        $line = ['description' => $instance->name.' renewal ('.$periodStart->toDateString().' — '.$periodEnd->toDateString().')', 'quantity' => 1, 'unit_price' => $tax['subtotal'], 'amount' => $tax['subtotal'], 'currency' => $instance->currency];
                        $lines = [$line];
                        if ($tax['tax_total'] > 0) $lines[] = ['description' => 'Tax ('.number_format($tax['rate_percent'], 2).'%)', 'quantity' => 1, 'unit_price' => $tax['tax_total'], 'amount' => $tax['tax_total'], 'currency' => $instance->currency];
                        DB::table('remitova_invoices')->insert([
                            'number' => $number, 'user_id' => $instance->user_id, 'tenant_id' => $instance->tenant_id,
                            'order_id' => $instance->order_id, 'service_instance_id' => $instance->id, 'status' => 'due',
                            'issued_at' => now()->toDateString(), 'due_at' => now()->addDays(14)->toDateString(),
                            'subtotal' => $tax['subtotal'], 'tax_total' => $tax['tax_total'], 'total' => $tax['total'],
                            'amount_paid' => 0, 'currency' => $instance->currency, 'lines' => json_encode($lines),
                            'immutable_hash' => hash('sha256', json_encode($lines)),
                            'billing_period_start' => $periodStart->toDateString(), 'billing_period_end' => $periodEnd->toDateString(),
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $created++;
                    }
                    $next = $periodEnd;
                }
                DB::table('remitova_service_instances')->where('id', $instance->id)->update(['next_due_at' => $next, 'updated_at' => now()]);
                return $created;
            });
        }
        DB::table('remitova_invoices')->whereIn('status', ['due', 'unpaid', 'partial'])->whereNotNull('due_at')->whereDate('due_at', '<', now()->toDateString())->update(['status' => 'overdue', 'updated_at' => now()]);
        return $created;
    }

    /** Hash canonical invoice lines when issuing, and reject tampering before recording money against a sealed invoice. */
    private function invoiceLinesHash(object $invoice): string
    {
        try {
            $lines = is_array($invoice->lines)
                ? $invoice->lines
                : json_decode((string) $invoice->lines, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($lines)) {
                throw new \JsonException('Invoice lines must be a JSON array.');
            }
            return hash('sha256', json_encode($lines, JSON_THROW_ON_ERROR));
        } catch (\JsonException $exception) {
            throw ValidationException::withMessages(['invoice' => 'Invoice lines are invalid and cannot be issued or paid.']);
        }
    }

    public function assertInvoiceIntegrityForPayment(object $invoice): void
    {
        if (! empty($invoice->immutable_hash) && ! hash_equals((string) $invoice->immutable_hash, $this->invoiceLinesHash($invoice))) {
            throw ValidationException::withMessages(['invoice' => 'Invoice lines have changed since issue. Payment is blocked; contact billing for review.']);
        }
    }

    /** Calculate taxes from active country rules. The rate accepts either 16 or 0.16 for 16%. */
    public function quoteTax(float $subtotal, string $countryCode): array
    {
        $rule = DB::table('remitova_tax_rules')->where('country_code', strtoupper($countryCode))
            ->whereNull('region_code')->where('is_active', true)->first();
        if (! $rule) return ['subtotal' => round($subtotal, 2), 'tax_total' => 0.0, 'total' => round($subtotal, 2), 'rate_percent' => 0.0, 'inclusive' => false];

        $rate = (float) $rule->rate;
        $percent = $rate <= 1 ? $rate * 100 : $rate;
        $inclusive = (bool) $rule->inclusive;
        $tax = $inclusive
            ? round($subtotal - ($subtotal / (1 + $percent / 100)), 2)
            : round($subtotal * $percent / 100, 2);
        $netSubtotal = $inclusive ? round($subtotal - $tax, 2) : round($subtotal, 2);
        return ['subtotal' => $netSubtotal, 'tax_total' => $tax, 'total' => round($subtotal + ($inclusive ? 0 : $tax), 2), 'rate_percent' => $percent, 'inclusive' => $inclusive];
    }
}
