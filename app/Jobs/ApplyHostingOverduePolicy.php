<?php

namespace App\Jobs;

use App\Services\Remitova\HostingProvisioner;
use App\Services\Remitova\HostingProductTypes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Suspend/terminate only for unpaid hosting invoices and only reverse suspensions RemitOva made. */
class ApplyHostingOverduePolicy implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public readonly int $serviceInstanceId)
    {
    }

    public function handle(HostingProvisioner $provisioner): void
    {
        if (! DB::getSchemaBuilder()->hasColumn('remitova_service_instances', 'suspension_source')) return;
        $instance = DB::table('remitova_service_instances')->where('id', $this->serviceInstanceId)->first();
        if (! $instance || ! $instance->server_id || ! in_array($instance->status, ['active', 'suspended'], true)) return;

        $package = $instance->package_id ? DB::table('service_packages')->where('id', $instance->package_id)->first() : null;
        if (! $package || ! HostingProductTypes::supports((string) $package->package_type)) return;
        $server = DB::table('remitova_servers')->where('id', $instance->server_id)->where('status', 'active')->first();
        if (! $server || ($server->tenant_id && (int) $server->tenant_id !== (int) $instance->tenant_id)
            || ! in_array($server->module, ['cpanel', 'custom_api'], true)) return;

        $unpaidInvoices = DB::table('remitova_invoices')->where('service_instance_id', $instance->id)
            ->whereNotIn('status', ['paid', 'void'])
            ->whereRaw('total > amount_paid + 0.01')
            ->whereNotNull('due_at')->whereDate('due_at', '<=', now()->toDateString())->orderBy('due_at')->get();
        $suspensionThreshold = now()->startOfDay()->subDays((int) $server->suspension_grace_days);
        $suspensionInvoice = $unpaidInvoices->first(fn ($invoice) => Carbon::parse($invoice->due_at)->startOfDay()->lessThanOrEqualTo($suspensionThreshold));

        try {
            if ($instance->status === 'active' && (bool) $server->auto_suspend_overdue && $suspensionInvoice) {
                $provisioner->manage($server, $instance, 'suspend');
                DB::table('remitova_service_instances')->where('id', $instance->id)->where('status', 'active')->update([
                    'status' => 'suspended', 'suspension_source' => 'remitova_overdue',
                    'suspended_at' => now(), 'updated_at' => now(),
                ]);
                $this->audit($instance, $server, 'hosting.suspended_overdue');
                if ($instance->order_id) {
                    \App\Services\Orders\OrderLifecycle::tryTransition((int) $instance->order_id, 'suspended', 'cron', null,
                        'Service suspended: invoice past the suspension grace period', ['service_instance_id' => $instance->id]);
                }
                $instance->status = 'suspended';
                $instance->suspension_source = 'remitova_overdue';
                $instance->suspended_at = now();
            }

            if ($instance->status === 'suspended' && $instance->suspension_source === 'remitova_overdue') {
                if ($unpaidInvoices->isEmpty()) {
                    $provisioner->manage($server, $instance, 'unsuspend');
                    DB::table('remitova_service_instances')->where('id', $instance->id)->where('suspension_source', 'remitova_overdue')->update([
                        'status' => 'active', 'suspension_source' => null, 'suspended_at' => null, 'updated_at' => now(),
                    ]);
                    $this->audit($instance, $server, 'hosting.restored_after_payment');
                    if ($instance->order_id) {
                        \App\Services\Orders\OrderLifecycle::tryTransition((int) $instance->order_id, 'active', 'cron', null,
                            'Service restored after invoice payment', ['service_instance_id' => $instance->id]);
                    }
                    return;
                }

                $terminationDays = max(1, (int) $server->termination_grace_days);
                $terminationThreshold = Carbon::parse($instance->suspended_at ?: now())->startOfDay()->addDays($terminationDays);
                if ((bool) $server->auto_terminate_overdue && $unpaidInvoices->isNotEmpty()
                    && now()->startOfDay()->greaterThanOrEqualTo($terminationThreshold)) {
                    $provisioner->manage($server, $instance, 'terminate');
                    DB::table('remitova_service_instances')->where('id', $instance->id)->where('suspension_source', 'remitova_overdue')->update([
                        'status' => 'terminated', 'suspension_source' => null, 'suspended_at' => null,
                        'credential_ciphertext' => null, 'credentials_viewed_at' => null, 'updated_at' => now(),
                    ]);
                    if ($instance->order_id) {
                        if (! \App\Services\Orders\OrderLifecycle::tryTransition((int) $instance->order_id, 'terminated', 'cron', null,
                            'Service terminated after the full overdue grace period', ['service_instance_id' => $instance->id])) {
                            DB::table('remitova_orders')->where('id', $instance->order_id)->whereNotIn('status', ['refunded'])->update(['status' => 'cancelled', 'updated_at' => now()]);
                        }
                    }
                    $this->audit($instance, $server, 'hosting.terminated_overdue');
                }
            }
        } catch (Throwable $exception) {
            report($exception);
            DB::table('remitova_service_instances')->where('id', $instance->id)->update([
                'admin_note' => 'Automated overdue hosting action failed: '.substr($exception->getMessage(), 0, 1200),
                'updated_at' => now(),
            ]);
        }
    }

    private function audit(object $instance, object $server, string $action): void
    {
        if (! DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) return;
        DB::table('remitova_audit_logs')->insert([
            'user_id' => null, 'tenant_id' => $instance->tenant_id, 'action' => $action,
            'subject_type' => 'service_instance', 'subject_id' => $instance->id, 'ip_address' => null,
            'metadata' => json_encode(['server_id' => $server->id, 'module' => $server->module]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
