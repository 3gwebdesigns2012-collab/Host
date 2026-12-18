<?php

namespace App\Jobs;

use App\Services\Remitova\HostingProvisioner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Poll the documented Hostinger onboarding resource until the website is ready. */
class CompleteHostingerWebsiteSetup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 35;

    public function __construct(public readonly int $instanceId, public readonly int $attemptNumber = 1)
    {
    }

    public function handle(HostingProvisioner $provisioner): void
    {
        $instance = DB::table('remitova_service_instances')->where('id', $this->instanceId)
            ->where('status', 'provisioning')->first();
        if (! $instance || ! $instance->server_id) return;
        $server = DB::table('remitova_servers')->where('id', $instance->server_id)
            ->where('module', 'hostinger')->first();
        $configuration = json_decode((string) $instance->configuration, true) ?: [];
        if (! $server || empty($configuration['hostinger_order_id']) || empty($instance->domain)) {
            $this->failInstance($instance, 'Hostinger setup tracking data is incomplete; review the service and provider account.');
            return;
        }

        try {
            $setup = $provisioner->hostingerSetup($server, (string) $instance->domain, (string) $configuration['hostinger_order_id']);
            $state = (string) ($setup['status'] ?? 'unknown');
            if ($state === 'running') {
                if ($this->attemptNumber >= 240) {
                    $this->failInstance($instance, 'Hostinger website setup is still running after 60 minutes; check provider status before retrying.');
                    return;
                }
                self::dispatch($this->instanceId, $this->attemptNumber + 1)->delay(now()->addSeconds(15));
                return;
            }
            if ($state === 'failed') {
                $this->failInstance($instance, 'Hostinger website setup failed: '.Str::limit((string) ($setup['message'] ?? 'provider reported failed'), 800));
                return;
            }
            if ($state !== 'completed') {
                if ($this->attemptNumber >= 240) {
                    $this->failInstance($instance, 'Hostinger did not confirm setup completion within 60 minutes.');
                    return;
                }
                self::dispatch($this->instanceId, $this->attemptNumber + 1)->delay(now()->addSeconds(15));
                return;
            }

            $configuration['hostinger_setup_status'] = 'completed';
            $configuration['hostinger_setup_completed_at'] = now()->toIso8601String();
            $completed = DB::transaction(function () use ($instance, $setup, $configuration): bool {
                $updated = DB::table('remitova_service_instances')->where('id', $instance->id)
                    ->where('status', 'provisioning')->update([
                        'status' => 'active',
                        'username' => trim((string) ($setup['username'] ?? '')) ?: $instance->username,
                        'configuration' => json_encode($configuration, JSON_UNESCAPED_SLASHES),
                        'last_provisioned_at' => now(), 'updated_at' => now(),
                    ]);
                if (! $updated) return false;
                $pendingHosting = DB::table('remitova_service_instances')
                    ->join('service_packages', 'service_packages.id', '=', 'remitova_service_instances.package_id')
                    ->where('remitova_service_instances.order_id', $instance->order_id)
                    ->whereIn('service_packages.package_type', \App\Services\Remitova\HostingProductTypes::TYPES)
                    ->where('remitova_service_instances.status', '!=', 'active')->exists();
                if (! $pendingHosting) {
                    DB::table('remitova_orders')->where('id', $instance->order_id)
                        ->whereNotIn('status', ['cancelled', 'refunded'])->update(['status' => 'active', 'updated_at' => now()]);
                }
                if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                    DB::table('remitova_audit_logs')->insert([
                        'user_id' => null, 'tenant_id' => $instance->tenant_id,
                        'action' => 'service.hostinger_setup_completed', 'subject_type' => 'service_instance',
                        'subject_id' => $instance->id, 'ip_address' => null,
                        'metadata' => json_encode(['server_id' => $instance->server_id, 'provider' => 'hostinger']),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                return true;
            });
            if (! $completed) return;
            try {
                app(\App\Services\NotificationTriggerService::class)->fire(
                    'hosting_service_ready', \App\Models\User::query()->find($instance->user_id),
                    ['service_name' => $instance->name, 'nameservers' => '', 'url' => url('/hosting'), 'action_label' => 'Open hosting workspace']
                );
            } catch (Throwable $exception) {
                report($exception);
            }
        } catch (Throwable $exception) {
            report($exception);
            if ($this->attemptNumber >= 240) {
                $this->failInstance($instance, 'Hostinger setup could not be verified after repeated checks; inspect provider status before retrying.');
                return;
            }
            self::dispatch($this->instanceId, $this->attemptNumber + 1)->delay(now()->addSeconds(15));
        }
    }

    private function failInstance(object $instance, string $message): void
    {
        DB::table('remitova_service_instances')->where('id', $instance->id)->where('status', 'provisioning')->update([
            'status' => 'failed', 'admin_note' => Str::limit($message, 1500), 'updated_at' => now(),
        ]);
    }
}
