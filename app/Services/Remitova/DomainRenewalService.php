<?php

namespace App\Services\Remitova;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Create explicit, opt-in renewal invoices ahead of expiry; never debit a payment method automatically. */
class DomainRenewalService
{
    public function createDueInvoices(int $leadDays = 30, int $limit = 200): int
    {
        if (! DB::getSchemaBuilder()->hasTable('remitova_domain_renewal_runs')
            || ! DB::getSchemaBuilder()->hasColumn('remitova_domains', 'service_instance_id')) return 0;

        $cutoff = now()->addDays(max(1, min(60, $leadDays)))->toDateString();
        $domainIds = DB::table('remitova_domains as renewal_domains')
            ->join('remitova_service_instances as renewal_instances', 'renewal_instances.id', '=', 'renewal_domains.service_instance_id')
            ->where('renewal_domains.status', 'active')->where('renewal_domains.auto_renew', true)
            ->where('renewal_instances.status', 'active')->whereNotNull('renewal_domains.expires_at')
            ->whereDate('renewal_domains.expires_at', '<=', $cutoff)
            ->whereDate('renewal_domains.expires_at', '>=', now()->toDateString())
            ->orderBy('renewal_domains.expires_at')->limit(max(1, min(1000, $limit)))->pluck('renewal_domains.id');
        $created = 0;

        foreach ($domainIds as $domainId) {
            try {
                $created += DB::transaction(function () use ($domainId): int {
                    $domain = DB::table('remitova_domains')->where('id', $domainId)->lockForUpdate()->first();
                    if (! $domain || $domain->status !== 'active' || ! $domain->auto_renew || ! $domain->expires_at
                        || $domain->expires_at < now()->toDateString()
                        || $domain->expires_at > now()->addDays(60)->toDateString()) return 0;

                    $instance = $domain->service_instance_id
                        ? DB::table('remitova_service_instances')->where('id', $domain->service_instance_id)->lockForUpdate()->first()
                        : null;
                    if (! $instance || $instance->status !== 'active') return 0;
                    $already = DB::table('remitova_domain_renewal_runs')->where('domain_id', $domain->id)
                        ->whereDate('for_expiry', $domain->expires_at)->exists();
                    if ($already) return 0;

                    $pricing = DB::table('remitova_domain_pricing')->where('is_active', true)
                        ->where('registrar_provider', 'custom_api')->get()
                        ->filter(fn ($row) => str_ends_with(strtolower((string) $domain->domain), '.'.strtolower((string) $row->tld)))
                        ->sortByDesc(fn ($row) => strlen((string) $row->tld))->first();
                    if (! $pricing || (float) $pricing->renewal_price <= 0
                        || strtoupper((string) $pricing->currency) !== strtoupper((string) $instance->currency)) return 0;
                    $provider = DB::table('remitova_integrations')->where('provider', 'custom_registrar')->where('is_enabled', true)
                        ->where(function ($query) use ($domain) {
                            $domain->tenant_id ? $query->where('tenant_id', $domain->tenant_id)->orWhereNull('tenant_id') : $query->whereNull('tenant_id');
                        })->exists();
                    if (! $provider) return 0;

                    $years = max(1, min(10, (int) ($pricing->min_years ?? 1)));
                    $subtotal = round((float) $pricing->renewal_price * $years, 2);
                    $tenant = $domain->tenant_id ? DB::table('tenants')->where('id', $domain->tenant_id)->first() : null;
                    $tax = app(BillingService::class)->quoteTax($subtotal, (string) ($tenant->country_code ?? 'KE'));
                    $start = \Illuminate\Support\Carbon::parse($domain->expires_at);
                    $end = $start->copy()->addYearsNoOverflow($years);
                    $number = 'INV-DOM-REN-'.strtoupper(Str::random(10));
                    $lines = [[
                        'description' => $domain->domain.' renewal ('.$years.' year'.($years === 1 ? '' : 's').')',
                        'quantity' => 1, 'unit_price' => $tax['subtotal'], 'amount' => $tax['subtotal'],
                        'currency' => strtoupper((string) $pricing->currency),
                    ]];
                    if ($tax['tax_total'] > 0) $lines[] = [
                        'description' => 'Tax ('.number_format($tax['rate_percent'], 2).'%)', 'quantity' => 1,
                        'unit_price' => $tax['tax_total'], 'amount' => $tax['tax_total'],
                        'currency' => strtoupper((string) $pricing->currency),
                    ];
                    $invoiceId = DB::table('remitova_invoices')->insertGetId([
                        'number' => $number, 'user_id' => $domain->user_id, 'tenant_id' => $domain->tenant_id,
                        'order_id' => $domain->order_id, 'service_instance_id' => $domain->service_instance_id,
                        'status' => 'due', 'issued_at' => now()->toDateString(),
                        'due_at' => min(now()->addDays(14)->toDateString(), $domain->expires_at),
                        'subtotal' => $tax['subtotal'], 'tax_total' => $tax['tax_total'], 'total' => $tax['total'],
                        'amount_paid' => 0, 'currency' => strtoupper((string) $pricing->currency),
                        'lines' => json_encode($lines, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        'immutable_hash' => hash('sha256', json_encode($lines)),
                        'billing_period_start' => $start->toDateString(), 'billing_period_end' => $end->toDateString(),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('remitova_domain_renewal_runs')->insert([
                        'domain_id' => $domain->id, 'invoice_id' => $invoiceId, 'for_expiry' => $domain->expires_at,
                        'status' => 'invoice_created', 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                        DB::table('remitova_audit_logs')->insert([
                            'user_id' => null, 'tenant_id' => $domain->tenant_id, 'action' => 'domain.renewal_invoice_created',
                            'subject_type' => 'domain', 'subject_id' => $domain->id, 'ip_address' => null,
                            'metadata' => json_encode(['invoice_id' => $invoiceId, 'for_expiry' => $domain->expires_at, 'currency' => $pricing->currency]),
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }

                    return 1;
                });
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $created;
    }

    public function dispatchPaidRenewals(): int
    {
        if (! DB::getSchemaBuilder()->hasTable('remitova_domain_renewal_runs')) return 0;
        $runs = DB::table('remitova_domain_renewal_runs as renewal_runs')
            ->join('remitova_invoices as renewal_invoices', 'renewal_invoices.id', '=', 'renewal_runs.invoice_id')
            ->where('renewal_invoices.status', 'paid')->whereRaw('renewal_invoices.amount_paid + 0.01 >= renewal_invoices.total')
            ->where('renewal_runs.status', 'invoice_created')
            ->orderBy('renewal_runs.id')->limit(100)->pluck('renewal_runs.id');
        foreach ($runs as $id) {
            $claimed = DB::table('remitova_domain_renewal_runs')->where('id', $id)->whereIn('status', ['invoice_created', 'failed'])
                ->update(['status' => 'queued', 'failure_message' => null, 'updated_at' => now()]);
            if ($claimed) \App\Jobs\RenewPaidDomain::dispatch((int) $id)->afterCommit();
        }

        return $runs->count();
    }
}
