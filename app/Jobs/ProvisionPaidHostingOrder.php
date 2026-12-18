<?php

namespace App\Jobs;

use App\Services\Remitova\HostingProvisioner;
use App\Services\Remitova\HostingProductTypes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Provision only paid, eligible service instances. Provider calls intentionally happen
 * outside the payment transaction so a panel outage cannot roll back a verified payment.
 */
class ProvisionPaidHostingOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $orderId)
    {
    }

    public function handle(HostingProvisioner $provisioner): void
    {
        $order = DB::table('remitova_orders')->where('id', $this->orderId)->first();
        if (! $order || in_array($order->status, ['cancelled', 'refunded'], true)) {
            return;
        }

        $invoices = DB::table('remitova_invoices')->where('order_id', $this->orderId)
            ->where('user_id', $order->user_id)->where('tenant_id', $order->tenant_id);
        if (! $invoices->where('status', 'paid')->whereRaw('amount_paid + 0.01 >= total')->exists()
            || DB::table('remitova_invoices')->where('order_id', $this->orderId)->where('user_id', $order->user_id)
                ->where('tenant_id', $order->tenant_id)->whereNotIn('status', ['paid', 'void'])->exists()) {
            return;
        }

        $instances = DB::table('remitova_service_instances')->where('order_id', $this->orderId)
            ->where('user_id', $order->user_id)->where('tenant_id', $order->tenant_id)
            ->whereIn('status', ['pending', 'failed'])->orderBy('id')->get();

        foreach ($instances as $instance) {
            $configuration = json_decode((string) $instance->configuration, true) ?: [];
            if (($configuration['type'] ?? null) === 'domain_registration') {
                continue;
            }
            $package = $instance->package_id ? DB::table('service_packages')->where('id', $instance->package_id)->first() : null;
            if (! $package || ! HostingProductTypes::supports((string) $package->package_type)) continue;

            $server = $instance->server_id
                ? DB::table('remitova_servers')->where('id', $instance->server_id)->first()
                : null;

            // Manual and unsupported modules stay in the admin queue; never report success
            // unless a real provider API and an exact catalog plan mapping are available.
            $planKey = $server?->module === 'cpanel' ? 'cpanel_plan' : 'reseller_plan';
            $mappedPlan = trim((string) ($package->provisioning_plan ?? ''));
            if (! $server || ($server->tenant_id && (int) $server->tenant_id !== (int) $instance->tenant_id)
                || ! (bool) $server->auto_provision || $server->status !== 'active'
                || ! in_array($server->module, ['cpanel', 'custom_api', 'hostinger'], true)
                || (int) ($package->hosting_server_id ?? 0) !== (int) $server->id
                || (in_array($server->module, ['cpanel', 'hostinger'], true) && $package->package_type !== 'hosting')
                || $mappedPlan === '' || trim((string) ($configuration[$planKey] ?? '')) !== $mappedPlan
                || (string) ($configuration['product_type'] ?? '') !== (string) $package->package_type) {
                continue;
            }

            $claimed = DB::transaction(function () use ($instance, $order, $server, $package, $planKey, $mappedPlan) {
                $lockedOrder = DB::table('remitova_orders')->where('id', $order->id)
                    ->where('user_id', $order->user_id)->where('tenant_id', $order->tenant_id)->lockForUpdate()->first();
                if (! $lockedOrder || in_array($lockedOrder->status, ['cancelled', 'refunded'], true)) return false;
                $locked = DB::table('remitova_service_instances')->where('id', $instance->id)
                    ->where('order_id', $order->id)->where('user_id', $order->user_id)
                    ->where('tenant_id', $order->tenant_id)->lockForUpdate()->first();
                if (! $locked || ! in_array($locked->status, ['pending', 'failed'], true)
                    || (int) ($locked->server_id ?? 0) !== (int) $server->id
                    || (int) ($locked->package_id ?? 0) !== (int) $package->id
                    || (string) $locked->configuration !== (string) $instance->configuration) {
                    return false;
                }
                $lockedServer = DB::table('remitova_servers')->where('id', $server->id)->lockForUpdate()->first();
                $lockedPackage = DB::table('service_packages')->where('id', $package->id)->lockForUpdate()->first();
                $lockedConfiguration = json_decode((string) $locked->configuration, true) ?: [];
                if (! $lockedServer || $lockedServer->status !== 'active' || ! (bool) $lockedServer->auto_provision
                    || ! in_array($lockedServer->module, ['cpanel', 'custom_api', 'hostinger'], true)
                    || ! $lockedPackage || ! (bool) $lockedPackage->is_active
                    || (int) $lockedPackage->hosting_server_id !== (int) $lockedServer->id
                    || ! HostingProductTypes::supports((string) $lockedPackage->package_type)
                    || (in_array($lockedServer->module, ['cpanel', 'hostinger'], true) && $lockedPackage->package_type !== 'hosting')
                    || trim((string) $lockedPackage->provisioning_plan) !== $mappedPlan
                    || trim((string) ($lockedConfiguration[$planKey] ?? '')) !== $mappedPlan
                    || (string) ($lockedConfiguration['product_type'] ?? '') !== (string) $lockedPackage->package_type) {
                    return false;
                }
                DB::table('remitova_service_instances')->where('id', $locked->id)->update([
                    'status' => 'provisioning', 'updated_at' => now(),
                ]);

                return true;
            });
            if (! $claimed) {
                continue;
            }

            try {
                $user = DB::table('users')->where('id', $instance->user_id)->first();
                if (! $user || trim((string) $user->email) === '') {
                    throw new RuntimeException('A client email address is required for hosting provisioning.');
                }

                $result = $provisioner->provision($server, $instance, (string) $user->email);
                $configuration = array_merge(json_decode((string) $instance->configuration, true) ?: [], $result['response']);
                DB::transaction(function () use ($instance, $server, $result, $configuration) {
                    DB::table('remitova_service_instances')->where('id', $instance->id)->update([
                        'status' => (($result['response']['status'] ?? '') === 'provisioning') ? 'provisioning' : 'active', 'suspension_source' => null, 'suspended_at' => null,
                        'server_id' => $server->id, 'username' => $result['username'],
                        'credential_ciphertext' => $result['credential_ciphertext'], 'credentials_viewed_at' => null,
                        'configuration' => json_encode($configuration), 'last_provisioned_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $pendingHosting = DB::table('remitova_service_instances')
                        ->join('service_packages', 'service_packages.id', '=', 'remitova_service_instances.package_id')
                        ->where('remitova_service_instances.order_id', $this->orderId)
                        ->whereIn('service_packages.package_type', HostingProductTypes::TYPES)
                        ->where('remitova_service_instances.status', '!=', 'active')->exists();
                    if (! $pendingHosting) {
                        if (! \App\Services\Orders\OrderLifecycle::tryTransition($this->orderId, 'active', 'cron', null,
                            'All ordered services finished provisioning', ['job' => 'ProvisionPaidHostingOrder'])) {
                            DB::table('remitova_orders')->where('id', $this->orderId)
                                ->whereNotIn('status', ['cancelled', 'refunded'])->update([
                                'status' => 'active', 'updated_at' => now(),
                            ]);
                        }
                    }
                    if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                        DB::table('remitova_audit_logs')->insert([
                            'user_id' => null, 'tenant_id' => $instance->tenant_id,
                            'action' => 'service.auto_provisioned', 'subject_type' => 'service_instance',
                            'subject_id' => $instance->id, 'ip_address' => null,
                            'metadata' => json_encode(['server_id' => $server->id, 'module' => $server->module]),
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                });
                if (($result['response']['status'] ?? '') === 'provisioning') {
                    CompleteHostingerWebsiteSetup::dispatch((int) $instance->id)->delay(now()->addSeconds(15));
                    continue;
                }
                try {
                    app(\App\Services\NotificationTriggerService::class)->fire(
                        'hosting_service_ready', \App\Models\User::query()->find($instance->user_id),
                        ['service_name' => $instance->name, 'nameservers' => implode(', ', array_map('strval', json_decode((string) ($server->nameservers ?? '[]'), true) ?: [])), 'url' => url('/hosting'), 'action_label' => 'Open hosting workspace']
                    );
                } catch (Throwable $notificationException) {
                    report($notificationException);
                }
            } catch (Throwable $exception) {
                DB::table('remitova_service_instances')->where('id', $instance->id)->update([
                    'status' => 'failed', 'admin_note' => Str::limit($exception->getMessage(), 1500),
                    'updated_at' => now(),
                ]);
                report($exception);
            }
        }

        $this->recordFulfillmentOutcome();
    }

    /** Order-level fulfillment ledger outcome: completed, retry (all failed) or deferred to the manual queue. */
    private function recordFulfillmentOutcome(): void
    {
        $key = \App\Services\Orders\FulfillmentService::keyFor('hosting_provision', $this->orderId);
        try {
            $row = DB::table('remitova_order_fulfillments')->where('idempotency_key', $key)->first();
            if (! $row || in_array($row->status, ['completed', 'dead_letter'], true)) {
                return;
            }
            $statuses = DB::table('remitova_service_instances')->where('order_id', $this->orderId)->pluck('status');
            $delivered = $statuses->contains(fn ($status) => in_array($status, ['active', 'provisioning'], true));
            $failed = $statuses->contains(fn ($status) => $status === 'failed');
            if ($delivered) {
                \App\Services\Orders\FulfillmentService::markCompleted($key, ['outcome' => 'provisioned', 'instances' => $statuses->all()]);
            } elseif ($failed) {
                $delay = \App\Services\Orders\FulfillmentService::markFailed($key, 'One or more service instances failed provisioning.');
                if ($delay !== null) {
                    self::dispatch($this->orderId)->delay(now()->addSeconds($delay));
                }
            } else {
                \App\Services\Orders\FulfillmentService::markCompleted($key, ['outcome' => 'deferred_manual_queue', 'note' => 'No API-mapped provider plan; held for admin provisioning.']);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function failed(Throwable $exception): void
    {
        \App\Services\Orders\FulfillmentService::handleJobFailure(
            \App\Services\Orders\FulfillmentService::keyFor('hosting_provision', $this->orderId),
            $exception->getMessage(),
            fn (int $delay) => self::dispatch($this->orderId)->delay(now()->addSeconds($delay)),
        );
    }
}
