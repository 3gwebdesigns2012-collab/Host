<?php

namespace App\Jobs;

use App\Services\Remitova\HostingProvisioner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Health-check one provider server independently so a slow API never blocks the scheduler. */
class CheckHostingServerHealth implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 30;

    public function __construct(public readonly int $serverId)
    {
    }

    public function handle(HostingProvisioner $provisioner): void
    {
        if (! DB::getSchemaBuilder()->hasColumn('remitova_servers', 'last_health_status')) return;
        $server = DB::table('remitova_servers')->where('id', $this->serverId)
            ->whereIn('status', ['active', 'unverified'])->first();
        if (! $server || ! in_array($server->module, ['cpanel', 'custom_api', 'hostinger'], true)) return;

        try {
            $result = $provisioner->test($server);
            $healthy = (bool) ($result['ok'] ?? false);
            DB::table('remitova_servers')->where('id', $server->id)->update([
                'status' => $healthy ? 'active' : 'unverified',
                'last_health_check_at' => now(),
                'last_health_status' => $healthy ? 'healthy' : 'unhealthy',
                'last_health_message' => substr((string) ($result['message'] ?? 'Provider health check completed.'), 0, 1000),
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            DB::table('remitova_servers')->where('id', $server->id)->update([
                'status' => 'unverified', 'last_health_check_at' => now(),
                'last_health_status' => 'unhealthy',
                'last_health_message' => 'Provider health check failed. Check encrypted connection settings and server logs.',
                'updated_at' => now(),
            ]);
        }
    }
}
