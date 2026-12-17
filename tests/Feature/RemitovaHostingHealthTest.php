<?php

namespace Tests\Feature;

use App\Jobs\CheckHostingServerHealth;
use App\Services\Remitova\HostingProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class RemitovaHostingHealthTest extends TestCase
{
    use RefreshDatabase;

    private function makeServer(string $module = 'custom_api', string $status = 'active'): int
    {
        return DB::table('remitova_servers')->insertGetId([
            'name' => 'Health test server', 'module' => $module, 'hostname' => 'health.example.test',
            'credentials' => 'encrypted-test-credentials', 'settings' => json_encode(['api_base_url' => 'https://health.example.test/api']),
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_failed_provider_health_check_marks_server_unverified_and_stores_safe_message(): void
    {
        $serverId = $this->makeServer();
        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldReceive('test')->once()->andReturn(['ok' => false, 'message' => 'API unavailable']);

        (new CheckHostingServerHealth($serverId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_servers', [
            'id' => $serverId, 'status' => 'unverified', 'last_health_status' => 'unhealthy',
            'last_health_message' => 'API unavailable',
        ]);
        $this->assertNotNull(DB::table('remitova_servers')->where('id', $serverId)->value('last_health_check_at'));
    }

    public function test_daily_check_does_not_reactivate_a_manually_disabled_server(): void
    {
        $serverId = $this->makeServer(status: 'disabled');
        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldNotReceive('test');

        (new CheckHostingServerHealth($serverId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_servers', ['id' => $serverId, 'status' => 'disabled']);
    }

    public function test_daily_health_dispatch_queues_hostinger_and_api_servers_but_skips_others(): void
    {
        Bus::fake();
        $hostingerId = $this->makeServer('hostinger');
        $unverifiedHostingerId = $this->makeServer('hostinger', 'unverified');
        $unsupportedId = $this->makeServer('plesk');
        $disabledId = $this->makeServer('hostinger', 'disabled');

        $this->artisan('remitova:hosting-health-dispatch')->assertSuccessful();

        Bus::assertDispatched(CheckHostingServerHealth::class, fn ($job) => $job->serverId === $hostingerId);
        Bus::assertDispatched(CheckHostingServerHealth::class, fn ($job) => $job->serverId === $unverifiedHostingerId);
        Bus::assertNotDispatched(CheckHostingServerHealth::class, fn ($job) => $job->serverId === $unsupportedId);
        Bus::assertNotDispatched(CheckHostingServerHealth::class, fn ($job) => $job->serverId === $disabledId);
    }
}
