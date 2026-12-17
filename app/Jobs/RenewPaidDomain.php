<?php

namespace App\Jobs;

use App\Services\Remitova\CustomApiRegistrar;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Renew a domain only after its opt-in renewal invoice is fully settled. */
class RenewPaidDomain implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 45;

    public function __construct(public readonly int $renewalRunId)
    {
    }

    public function handle(CustomApiRegistrar $registrar): void
    {
        $claim = DB::transaction(function (): ?array {
            $run = DB::table('remitova_domain_renewal_runs')->where('id', $this->renewalRunId)->lockForUpdate()->first();
            if (! $run || ! in_array($run->status, ['queued', 'invoice_created'], true)) return null;
            $invoice = DB::table('remitova_invoices')->where('id', $run->invoice_id)->first();
            if (! $invoice || $invoice->status !== 'paid' || (float) $invoice->amount_paid + 0.01 < (float) $invoice->total) return null;
            $domain = DB::table('remitova_domains')->where('id', $run->domain_id)->lockForUpdate()->first();
            if (! $domain || $domain->status !== 'active' || ! $domain->auto_renew
                || (string) $domain->expires_at !== (string) $run->for_expiry) {
                DB::table('remitova_domain_renewal_runs')->where('id', $run->id)->update([
                    'status' => 'stale', 'failure_message' => 'The domain renewal preference or expiry date changed after this invoice was issued.', 'updated_at' => now(),
                ]);
                return null;
            }
            $instance = $domain->service_instance_id
                ? DB::table('remitova_service_instances')->where('id', $domain->service_instance_id)->lockForUpdate()->first()
                : null;
            if (! $instance || $instance->status !== 'active') return null;
            $pricing = DB::table('remitova_domain_pricing')->where('is_active', true)->where('registrar_provider', 'custom_api')
                ->get()->filter(fn ($row) => str_ends_with(strtolower((string) $domain->domain), '.'.strtolower((string) $row->tld)))
                ->sortByDesc(fn ($row) => strlen((string) $row->tld))->first();
            if (! $pricing || strtoupper((string) $pricing->currency) !== strtoupper((string) $invoice->currency)) return null;
            $years = max(1, min(10, (int) $pricing->min_years));
            DB::table('remitova_domain_renewal_runs')->where('id', $run->id)->update([
                'status' => 'processing', 'failure_message' => null, 'attempts' => (int) $run->attempts + 1, 'updated_at' => now(),
            ]);

            return ['run' => $run, 'domain' => $domain, 'instance' => $instance, 'years' => $years];
        });
        if (! $claim) return;

        try {
            $domain = $claim['domain'];
            $run = $claim['run'];
            $result = $registrar->call('RenewDomain', [
                'domainid' => (int) $domain->id,
                'domainname' => strtolower((string) $domain->domain),
                'regperiod' => (int) $claim['years'],
                'registrar_reference' => (string) $domain->registrar_reference,
                'idempotency_key' => hash('sha256', 'remitova-domain-renewal-'.$run->id.'-'.$run->for_expiry),
            ], $domain->tenant_id ? (int) $domain->tenant_id : null);
            $data = $result['data'];
            $expiry = $this->expiryDate($data['expires_at'] ?? null, (string) $run->for_expiry, (int) $claim['years']);
            $reference = Str::limit((string) ($data['registrar_reference'] ?? $data['reference'] ?? $domain->registrar_reference ?? ''), 180, '');

            DB::transaction(function () use ($domain, $run, $claim, $expiry, $reference): void {
                $current = DB::table('remitova_domains')->where('id', $domain->id)->lockForUpdate()->first();
                if (! $current || (string) $current->expires_at !== (string) $run->for_expiry || ! $current->auto_renew) {
                    throw new \RuntimeException('Domain expiry changed during the renewal request; reconcile the registrar before retrying.');
                }
                DB::table('remitova_domains')->where('id', $domain->id)->update([
                    'expires_at' => $expiry, 'registrar_reference' => $reference ?: $current->registrar_reference, 'updated_at' => now(),
                ]);
                DB::table('remitova_service_instances')->where('id', $claim['instance']->id)->update([
                    'next_due_at' => $expiry, 'updated_at' => now(),
                ]);
                DB::table('remitova_domain_renewal_runs')->where('id', $run->id)->update([
                    'status' => 'completed', 'provider_reference' => $reference ?: null,
                    'failure_message' => null, 'renewed_at' => now(), 'updated_at' => now(),
                ]);
                if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                    DB::table('remitova_audit_logs')->insert([
                        'user_id' => null, 'tenant_id' => $domain->tenant_id, 'action' => 'domain.renewed',
                        'subject_type' => 'domain', 'subject_id' => $domain->id, 'ip_address' => null,
                        'metadata' => json_encode(['renewal_run_id' => $run->id, 'invoice_id' => $run->invoice_id, 'expires_at' => $expiry]),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            report($exception);
            DB::table('remitova_domain_renewal_runs')->where('id', $this->renewalRunId)->where('status', 'processing')->update([
                'status' => 'failed', 'failure_message' => Str::limit('Registrar renewal failed: '.$exception->getMessage(), 500, ''), 'updated_at' => now(),
            ]);
        }
    }

    private function expiryDate(mixed $providerDate, string $oldExpiry, int $years): string
    {
        if ($providerDate) {
            try {
                $date = Carbon::parse((string) $providerDate);
                if ($date->gt(now())) return $date->toDateString();
            } catch (Throwable) {
                // Use the paid renewal period when provider expiry is absent or malformed.
            }
        }

        return Carbon::parse($oldExpiry)->addYearsNoOverflow($years)->toDateString();
    }
}
