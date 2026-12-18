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

/** Register a paid domain only through an explicitly enabled registrar adapter. */
class ProvisionPaidDomainOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 45;

    public function __construct(public readonly int $orderId)
    {
    }

    public function handle(CustomApiRegistrar $registrar): void
    {
        $claimed = DB::transaction(function () {
            $request = DB::table('remitova_domain_requests')->where('order_id', $this->orderId)->lockForUpdate()->first();
            if (! $request || ! in_array($request->status, ['paid', 'failed'], true) || ! $request->invoice_id) return null;
            $invoice = DB::table('remitova_invoices')->where('id', $request->invoice_id)->where('order_id', $this->orderId)->first();
            if (! $invoice || $invoice->status !== 'paid') return null;
            if (DB::table('remitova_domains')->where('domain', $request->domain)->exists()) {
                DB::table('remitova_domain_requests')->where('id', $request->id)->update([
                    'status' => 'registered', 'admin_note' => 'The domain is already present in the customer portfolio.', 'updated_at' => now(),
                ]);
                return null;
            }
            $tld = DB::table('remitova_domain_pricing')->where('is_active', true)
                ->where('registrar_provider', 'custom_api')->get()
                ->filter(fn ($pricing) => str_ends_with(strtolower((string) $request->domain), '.'.strtolower((string) $pricing->tld)))
                ->sortByDesc(fn ($pricing) => strlen((string) $pricing->tld))->first();
            if (! $tld) return null; // Manual registrar handling remains available for unassigned TLDs.
            DB::table('remitova_domain_requests')->where('id', $request->id)->update(['status' => 'registering', 'updated_at' => now()]);

            return ['request' => $request, 'invoice' => $invoice, 'pricing' => $tld];
        });
        if (! $claimed) {
            try {
                $key = \App\Services\Orders\FulfillmentService::keyFor('domain_register', $this->orderId);
                $pendingRow = DB::table('remitova_order_fulfillments')->where('idempotency_key', $key)
                    ->whereIn('status', ['queued', 'processing'])->first();
                if ($pendingRow) {
                    \App\Services\Orders\FulfillmentService::markCompleted($key, ['outcome' => 'deferred', 'note' => 'Invoice unpaid or registrar not assigned yet; nothing to register.']);
                }
            } catch (Throwable $rowException) {
                report($rowException);
            }

            return;
        }

        $request = $claimed['request'];
        try {
            $order = DB::table('remitova_orders')->where('id', $this->orderId)->first();
            $user = DB::table('users')->where('id', $request->user_id)->first();
            $instance = DB::table('remitova_service_instances')->where('order_id', $this->orderId)->where('domain', $request->domain)->first();
            if (! $order || ! $user || ! $instance) throw new \RuntimeException('The paid domain order is missing its client or service record.');
            $details = json_decode((string) $order->details, true) ?: [];
            $years = max(1, min(10, (int) ($details['years'] ?? 1)));
            $autoRenew = (bool) ($details['auto_renew'] ?? false)
                && ($claimed['pricing']->registrar_provider ?? null) === 'custom_api'
                && (float) ($claimed['pricing']->renewal_price ?? 0) > 0
                && strtoupper((string) $order->currency) === strtoupper((string) $claimed['pricing']->currency);
            $result = $registrar->registerDomain($request, $order, $user, $years);
            $data = $result['data'];
            $registeredAt = now()->toDateString();
            $expiresAt = $this->expiryDate($data['expires_at'] ?? null, $years);
            $reference = Str::limit((string) ($data['registrar_reference'] ?? $data['reference'] ?? 'ORD-'.$this->orderId), 180);
            $displayName = Str::limit((string) ($data['registrar'] ?? 'Custom API'), 60);

            DB::transaction(function () use ($request, $instance, $result, $registeredAt, $expiresAt, $reference, $displayName, $autoRenew) {
                $domain = DB::table('remitova_domains')->where('domain', $request->domain)->first();
                if ($domain && (int) $domain->user_id !== (int) $request->user_id) {
                    throw new \RuntimeException('Registrar reports a domain already owned by another RemitOva client.');
                }
                $payload = [
                    'tenant_id' => $request->tenant_id, 'order_id' => $this->orderId,
                    'service_instance_id' => $instance->id, 'user_id' => $request->user_id,
                    'domain' => $request->domain, 'registrar' => $displayName, 'registrar_reference' => $reference,
                    'status' => 'active', 'registered_at' => $registeredAt, 'expires_at' => $expiresAt,
                    'auto_renew' => $autoRenew, 'locked' => true, 'updated_at' => now(),
                ];
                if ($domain) DB::table('remitova_domains')->where('id', $domain->id)->update($payload);
                else DB::table('remitova_domains')->insert($payload + ['created_at' => now()]);

                DB::table('remitova_domain_requests')->where('id', $request->id)->update([
                    'status' => 'registered', 'admin_note' => Str::limit($result['message'], 1500), 'updated_at' => now(),
                ]);
                DB::table('remitova_service_instances')->where('id', $instance->id)->update([
                    'status' => 'active', 'next_due_at' => $expiresAt, 'last_provisioned_at' => now(), 'updated_at' => now(),
                ]);
                if (! \App\Services\Orders\OrderLifecycle::tryTransition($this->orderId, 'active', 'cron', null,
                    'Domain registered and service activated', ['job' => 'ProvisionPaidDomainOrder', 'domain' => $request->domain])) {
                    DB::table('remitova_orders')->where('id', $this->orderId)
                        ->whereNotIn('status', ['cancelled', 'refunded', 'terminated'])
                        ->update(['status' => 'active', 'updated_at' => now()]);
                }
                if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                    DB::table('remitova_audit_logs')->insert([
                        'user_id' => null, 'tenant_id' => $request->tenant_id, 'action' => 'domain.auto_registered',
                        'subject_type' => 'domain_request', 'subject_id' => $request->id, 'ip_address' => null,
                        'metadata' => json_encode(['order_id' => $this->orderId, 'registrar' => $displayName, 'reference' => $reference]),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            });
            \App\Services\Orders\FulfillmentService::markCompleted(
                \App\Services\Orders\FulfillmentService::keyFor('domain_register', $this->orderId),
                ['outcome' => 'registered', 'domain' => $request->domain, 'reference' => $reference]
            );
        } catch (Throwable $exception) {
            report($exception);
            DB::table('remitova_domain_requests')->where('id', $request->id)->update([
                'status' => 'failed', 'admin_note' => 'Automatic registrar action failed: '.Str::limit($exception->getMessage(), 1200),
                'updated_at' => now(),
            ]);
            $key = \App\Services\Orders\FulfillmentService::keyFor('domain_register', $this->orderId);
            $delay = \App\Services\Orders\FulfillmentService::markFailed($key, $exception->getMessage());
            if ($delay !== null) {
                self::dispatch($this->orderId)->delay(now()->addSeconds($delay));
            }
        }
    }

    public function failed(Throwable $exception): void
    {
        \App\Services\Orders\FulfillmentService::handleJobFailure(
            \App\Services\Orders\FulfillmentService::keyFor('domain_register', $this->orderId),
            $exception->getMessage(),
            fn (int $delay) => self::dispatch($this->orderId)->delay(now()->addSeconds($delay)),
        );
    }

    private function expiryDate(mixed $providerDate, int $years): string
    {
        try {
            $date = $providerDate ? Carbon::parse((string) $providerDate) : now()->addYearsNoOverflow($years);
        } catch (Throwable) {
            $date = now()->addYearsNoOverflow($years);
        }
        if ($date->lte(now())) $date = now()->addYearsNoOverflow($years);

        return $date->toDateString();
    }
}
