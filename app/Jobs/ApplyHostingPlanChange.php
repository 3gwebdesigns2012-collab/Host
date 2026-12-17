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

/** Apply a paid, catalog-mapped hosting upgrade after invoice settlement. */
class ApplyHostingPlanChange implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 90;

    public function __construct(public readonly int $planChangeId)
    {
    }

    public function handle(HostingProvisioner $provisioner): void
    {
        $change = DB::table('remitova_hosting_plan_changes')->where('id', $this->planChangeId)->first();
        if (! $change || ! in_array($change->status, ['queued', 'failed'], true)) return;
        $invoice = $change->invoice_id ? DB::table('remitova_invoices')->where('id', $change->invoice_id)
            ->where('user_id', $change->user_id)->where('tenant_id', $change->tenant_id)->first() : null;
        if (! $invoice || $invoice->status !== 'paid' || (float) $invoice->amount_paid + 0.01 < (float) $invoice->total) return;

        $claimed = DB::transaction(function () use ($change) {
            $locked = DB::table('remitova_hosting_plan_changes')->where('id', $change->id)->lockForUpdate()->first();
            if (! $locked || ! in_array($locked->status, ['queued', 'failed'], true)) return false;
            DB::table('remitova_hosting_plan_changes')->where('id', $locked->id)->update([
                'status' => 'processing', 'failure_message' => null, 'updated_at' => now(),
            ]);
            return true;
        });
        if (! $claimed) return;

        $providerApplied = false;
        try {
            $instance = DB::table('remitova_service_instances')->where('id', $change->service_instance_id)
                ->where('user_id', $change->user_id)->where('tenant_id', $change->tenant_id)->first();
            $server = $instance && $instance->server_id ? DB::table('remitova_servers')->where('id', $instance->server_id)->first() : null;
            $targetPackage = DB::table('service_packages')->where('id', $change->to_package_id)->where('is_active', true)->first();
            $metadata = json_decode((string) $change->metadata, true) ?: [];
            $targetLimits = json_decode((string) ($targetPackage->limits ?? ''), true) ?: [];
            $currentType = $instance && $instance->package_id
                ? DB::table('service_packages')->where('id', $instance->package_id)->value('package_type') : null;

            if ((int) ($invoice->service_instance_id ?? 0) !== (int) $change->service_instance_id
                || ! $instance || $instance->status !== 'active'
                || (int) ($instance->package_id ?? 0) !== (int) ($change->from_package_id ?? 0)
                || ! $server || $server->status !== 'active'
                || ! in_array($server->module, ['cpanel', 'custom_api'], true)
                || ($server->tenant_id && (int) $server->tenant_id !== (int) $instance->tenant_id)
                || ! $targetPackage || (int) $targetPackage->hosting_server_id !== (int) $server->id
                || ! HostingProductTypes::supports((string) $targetPackage->package_type)
                || $targetPackage->package_type !== $currentType
                || $targetPackage->billing_cycle !== $instance->billing_cycle
                || $targetPackage->billing_cycle !== ($metadata['billing_cycle'] ?? null)
                || trim((string) $targetPackage->provisioning_plan) === ''
                || trim((string) $targetPackage->provisioning_plan) !== ($metadata['provider_plan'] ?? null)
                || $targetLimits !== ($metadata['target_limits'] ?? [])) {
                throw new RuntimeException('Service, provider, billing cycle or mapped catalog plan changed since the request.');
            }
            if ($server->module === 'cpanel' && $targetPackage->package_type !== 'hosting') {
                throw new RuntimeException('cPanel plan changes support shared hosting only.');
            }
            if (DB::table('remitova_invoices')->where('service_instance_id', $instance->id)
                ->where('id', '!=', $invoice->id)->whereNotIn('status', ['paid', 'void'])
                ->whereRaw('total > amount_paid + 0.01')->exists()) {
                throw new RuntimeException('Another hosting invoice is outstanding. Settle it, then ask an administrator to retry this paid upgrade.');
            }

            $configuration = json_decode((string) $instance->configuration, true) ?: [];
            $configuration['product_type'] = $targetPackage->package_type;
            $configuration[$server->module === 'cpanel' ? 'cpanel_plan' : 'reseller_plan'] = trim((string) $targetPackage->provisioning_plan);
            if ($targetLimits !== []) $configuration['hosting_limits'] = $targetLimits;
            else unset($configuration['hosting_limits']);
            $providerInstance = clone $instance;
            $providerInstance->configuration = json_encode($configuration);
            $amount = (float) ($metadata['target_cycle_amount'] ?? $targetPackage->price);
            $currency = strtoupper((string) ($metadata['target_currency'] ?? $targetPackage->currency));
            $providerPlan = trim((string) $targetPackage->provisioning_plan);

            // Keep row locks short: validate immediately before the remote call, then commit local state separately.
            $providerServer = DB::transaction(function () use ($change, $invoice, $instance, $server, $targetPackage, $metadata, $targetLimits, $currentType) {
                $lockedChange = DB::table('remitova_hosting_plan_changes')->where('id', $change->id)->lockForUpdate()->first();
                $lockedInvoice = DB::table('remitova_invoices')->where('id', $invoice->id)
                    ->where('user_id', $change->user_id)->where('tenant_id', $change->tenant_id)->lockForUpdate()->first();
                $lockedInstance = DB::table('remitova_service_instances')->where('id', $instance->id)
                    ->where('user_id', $change->user_id)->where('tenant_id', $change->tenant_id)->lockForUpdate()->first();
                $lockedTarget = DB::table('service_packages')->where('id', $targetPackage->id)->lockForUpdate()->first();
                $lockedServer = DB::table('remitova_servers')->where('id', $server->id)->lockForUpdate()->first();
                $lockedCurrent = $lockedInstance && $lockedInstance->package_id
                    ? DB::table('service_packages')->where('id', $lockedInstance->package_id)->lockForUpdate()->first() : null;
                if (! $lockedChange || $lockedChange->status !== 'processing'
                    || (int) $lockedChange->service_instance_id !== (int) $change->service_instance_id
                    || (int) $lockedChange->user_id !== (int) $change->user_id
                    || (int) ($lockedChange->tenant_id ?? 0) !== (int) ($change->tenant_id ?? 0)
                    || (int) ($lockedChange->from_package_id ?? 0) !== (int) ($change->from_package_id ?? 0)
                    || (int) $lockedChange->to_package_id !== (int) $change->to_package_id
                    || (int) ($lockedChange->invoice_id ?? 0) !== (int) ($change->invoice_id ?? 0)
                    || ! $lockedInvoice || $lockedInvoice->status !== 'paid'
                    || (int) $lockedInvoice->user_id !== (int) $change->user_id
                    || (int) ($lockedInvoice->tenant_id ?? 0) !== (int) ($change->tenant_id ?? 0)
                    || (float) $lockedInvoice->amount_paid + 0.01 < (float) $lockedInvoice->total
                    || (int) ($lockedInvoice->service_instance_id ?? 0) !== (int) $change->service_instance_id
                    || ! $lockedInstance || $lockedInstance->status !== 'active'
                    || (int) ($lockedInstance->package_id ?? 0) !== (int) ($change->from_package_id ?? 0)
                    || (int) $lockedInstance->server_id !== (int) $server->id
                    || (string) $lockedInstance->configuration !== (string) $instance->configuration
                    || ! $lockedCurrent || $lockedCurrent->package_type !== $currentType
                    || ! $lockedServer || $lockedServer->module !== $server->module || $lockedServer->status !== 'active'
                    || ($lockedServer->tenant_id && (int) $lockedServer->tenant_id !== (int) $lockedInstance->tenant_id)
                    || ! $lockedTarget || ! $lockedTarget->is_active
                    || (int) $lockedTarget->hosting_server_id !== (int) $lockedServer->id
                    || $lockedTarget->package_type !== $currentType
                    || $lockedTarget->billing_cycle !== ($metadata['billing_cycle'] ?? null)
                    || ($lockedServer->module === 'cpanel' && $lockedTarget->package_type !== 'hosting')
                    || trim((string) $lockedTarget->provisioning_plan) !== ($metadata['provider_plan'] ?? null)
                    || (json_decode((string) ($lockedTarget->limits ?? ''), true) ?: []) !== $targetLimits) {
                    throw new RuntimeException('Hosting service or provider mapping changed before the provider request.');
                }
                if (DB::table('remitova_invoices')->where('service_instance_id', $instance->id)
                    ->where('id', '!=', $invoice->id)->whereNotIn('status', ['paid', 'void'])
                    ->whereRaw('total > amount_paid + 0.01')->exists()) {
                    throw new RuntimeException('Another hosting invoice is outstanding.');
                }
                return $lockedServer;
            });

            $provisioner->manage($providerServer, $providerInstance, 'change_package', $providerPlan,
                hash('sha256', 'remitova-hosting-plan-change-'.$change->id));
            $providerApplied = true;

            DB::transaction(function () use ($change, $invoice, $instance, $providerServer, $targetPackage, $configuration, $amount, $currency, $metadata, $targetLimits, $currentType) {
                $lockedChange = DB::table('remitova_hosting_plan_changes')->where('id', $change->id)->lockForUpdate()->first();
                $lockedInvoice = DB::table('remitova_invoices')->where('id', $invoice->id)->lockForUpdate()->first();
                $lockedInstance = DB::table('remitova_service_instances')->where('id', $instance->id)->lockForUpdate()->first();
                $lockedTarget = DB::table('service_packages')->where('id', $targetPackage->id)->lockForUpdate()->first();
                $lockedServer = DB::table('remitova_servers')->where('id', $providerServer->id)->lockForUpdate()->first();
                if (! $lockedChange || $lockedChange->status !== 'processing'
                    || (int) $lockedChange->service_instance_id !== (int) $change->service_instance_id
                    || (int) $lockedChange->user_id !== (int) $change->user_id
                    || (int) ($lockedChange->tenant_id ?? 0) !== (int) ($change->tenant_id ?? 0)
                    || (int) ($lockedChange->from_package_id ?? 0) !== (int) ($change->from_package_id ?? 0)
                    || (int) $lockedChange->to_package_id !== (int) $change->to_package_id
                    || (int) ($lockedChange->invoice_id ?? 0) !== (int) ($change->invoice_id ?? 0)
                    || ! $lockedInvoice || $lockedInvoice->status !== 'paid'
                    || (int) $lockedInvoice->user_id !== (int) $change->user_id
                    || (int) ($lockedInvoice->tenant_id ?? 0) !== (int) ($change->tenant_id ?? 0)
                    || (float) $lockedInvoice->amount_paid + 0.01 < (float) $lockedInvoice->total
                    || (int) ($lockedInvoice->service_instance_id ?? 0) !== (int) $change->service_instance_id
                    || ! $lockedInstance || $lockedInstance->status !== 'active'
                    || (int) ($lockedInstance->package_id ?? 0) !== (int) ($change->from_package_id ?? 0)
                    || (int) $lockedInstance->server_id !== (int) $lockedServer?->id
                    || (string) $lockedInstance->configuration !== (string) $instance->configuration
                    || ! $lockedServer || $lockedServer->module !== $providerServer->module || $lockedServer->status !== 'active'
                    || ($lockedServer->tenant_id && (int) $lockedServer->tenant_id !== (int) $lockedInstance->tenant_id)
                    || ! $lockedTarget || ! $lockedTarget->is_active
                    || (int) $lockedTarget->hosting_server_id !== (int) $lockedServer->id
                    || $lockedTarget->package_type !== $currentType
                    || $lockedTarget->billing_cycle !== ($metadata['billing_cycle'] ?? null)
                    || ($lockedServer->module === 'cpanel' && $lockedTarget->package_type !== 'hosting')
                    || trim((string) $lockedTarget->provisioning_plan) !== ($metadata['provider_plan'] ?? null)
                    || (json_decode((string) ($lockedTarget->limits ?? ''), true) ?: []) !== $targetLimits) {
                    throw new RuntimeException('Provider confirmed the plan but local service state changed before the update was committed.');
                }
                DB::table('remitova_service_instances')->where('id', $instance->id)->update([
                    'package_id' => $lockedTarget->id, 'name' => $lockedTarget->name,
                    'amount' => $amount, 'currency' => $currency,
                    'billing_cycle' => $lockedTarget->billing_cycle,
                    'configuration' => json_encode($configuration), 'updated_at' => now(),
                ]);
                DB::table('remitova_hosting_plan_changes')->where('id', $change->id)->update([
                    'status' => 'applied', 'applied_at' => now(), 'failure_message' => null, 'updated_at' => now(),
                ]);
                $this->audit($instance, $lockedServer, $change, 'hosting.plan_change_applied');
            });

            try {
                app(\App\Services\NotificationTriggerService::class)->fire(
                    'hosting_plan_changed', \App\Models\User::query()->find($change->user_id),
                    ['service_name' => $targetPackage->name, 'old_plan' => $instance->name,
                        'new_plan' => $targetPackage->name, 'url' => url('/portal/hosting?tab=services'),
                        'action_label' => 'View hosting services']
                );
            } catch (Throwable $notificationException) {
                report($notificationException);
            }
        } catch (Throwable $exception) {
            report($exception);
            if ($providerApplied) {
                DB::table('remitova_hosting_plan_changes')->where('id', $change->id)->where('status', 'processing')->update([
                    'status' => 'reconciliation_required',
                    'failure_message' => 'The provider confirmed the upgrade, but RemitOva could not confirm the local update. Staff must reconcile the provider plan and service record; automatic retry is disabled.',
                    'updated_at' => now(),
                ]);
            } else {
                $this->failChange($change, 'Provider did not confirm this plan change. Your current plan and recurring price remain unchanged; contact support or ask an administrator to retry.');
            }
        }
    }

    private function failChange(object $change, string $message): void
    {
        DB::table('remitova_hosting_plan_changes')->where('id', $change->id)->update([
            'status' => 'failed', 'failure_message' => Str::limit($message, 1200, ''), 'updated_at' => now(),
        ]);
    }

    private function audit(object $instance, object $server, object $change, string $action): void
    {
        if (! DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) return;
        DB::table('remitova_audit_logs')->insert([
            'user_id' => null, 'tenant_id' => $instance->tenant_id, 'action' => $action,
            'subject_type' => 'hosting_plan_change', 'subject_id' => $change->id, 'ip_address' => null,
            'metadata' => json_encode([
                'service_instance_id' => $instance->id, 'server_id' => $server->id,
                'from_package_id' => $change->from_package_id, 'to_package_id' => $change->to_package_id,
                'invoice_id' => $change->invoice_id,
            ]), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
