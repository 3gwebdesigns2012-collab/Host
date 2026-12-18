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
use Throwable;

/** Pull one provider usage snapshot; scheduled dispatches keep API work isolated per service. */
class SyncHostingUsage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 40;

    public function __construct(public readonly int $serviceInstanceId)
    {
    }

    public function handle(HostingProvisioner $provisioner): void
    {
        if (! DB::getSchemaBuilder()->hasTable('remitova_service_usage')) return;
        $instance = DB::table('remitova_service_instances')->where('id', $this->serviceInstanceId)
            ->whereIn('status', ['active', 'suspended'])->first();
        if (! $instance || ! $instance->server_id) return;
        $packageType = $instance->package_id ? DB::table('service_packages')->where('id', $instance->package_id)->value('package_type') : null;
        if (! HostingProductTypes::supports($packageType)) return;
        $server = DB::table('remitova_servers')->where('id', $instance->server_id)->where('status', 'active')->first();
        if (! $server || ($server->tenant_id && (int) $server->tenant_id !== (int) $instance->tenant_id)
            || ! in_array($server->module, ['cpanel', 'custom_api'], true)
            || ($server->module === 'cpanel' && ! $instance->username)) return;

        try {
            $metrics = $provisioner->usage($server, $instance);
            DB::table('remitova_service_usage')->insert([
                'service_instance_id' => $instance->id, 'server_id' => $server->id,
                'provider' => $server->module, 'metrics' => json_encode($metrics),
                'captured_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
