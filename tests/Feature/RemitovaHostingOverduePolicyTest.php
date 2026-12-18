<?php

namespace Tests\Feature;

use App\Jobs\ApplyHostingOverduePolicy;
use App\Services\Remitova\HostingProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class RemitovaHostingOverduePolicyTest extends TestCase
{
    use RefreshDatabase;

    private function makeOverdueService(array $server = [], array $instance = [], array $invoice = []): array
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Hosting Client', 'email' => 'overdue@example.test', 'password' => bcrypt('secret'),
            'role' => 'user', 'county' => 'Nairobi', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId(array_merge([
            'tenant_id' => 1, 'name' => 'WHM overdue node', 'module' => 'cpanel',
            'hostname' => 'whm.example.test', 'credentials' => 'encrypted-test-token',
            'settings' => json_encode(['whm_port' => 2087]), 'status' => 'active',
            'auto_provision' => true, 'auto_suspend_overdue' => true, 'suspension_grace_days' => 0,
            'auto_terminate_overdue' => false, 'termination_grace_days' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ], $server));
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Managed Hosting', 'slug' => 'managed-hosting-overdue-'.uniqid(), 'package_type' => 'hosting',
            'description' => 'Test hosting', 'price' => 10, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => json_encode([]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId(array_merge([
            'tenant_id' => 1, 'user_id' => $userId, 'server_id' => $serverId, 'package_id' => $packageId,
            'name' => 'Managed Hosting', 'domain' => 'client.example.test', 'username' => 'client123',
            'status' => 'active', 'billing_cycle' => 'monthly', 'amount' => 10, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ], $instance));
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => 'ORD-OVERDUE-'.strtoupper(substr(uniqid(), -8)), 'user_id' => $userId, 'tenant_id' => 1,
            'package_id' => $packageId, 'status' => 'active', 'subtotal' => 10, 'tax_total' => 0, 'total' => 10,
            'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_service_instances')->where('id', $instanceId)->update(['order_id' => $orderId]);
        $invoiceId = DB::table('remitova_invoices')->insertGetId(array_merge([
            'number' => 'INV-OVERDUE-'.strtoupper(substr(uniqid(), -8)), 'user_id' => $userId, 'tenant_id' => 1,
            'order_id' => $orderId, 'service_instance_id' => $instanceId, 'status' => 'overdue',
            'issued_at' => now()->subMonth()->toDateString(), 'due_at' => now()->subDays(40)->toDateString(),
            'subtotal' => 10, 'tax_total' => 0, 'total' => 10, 'amount_paid' => 0,
            'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ], $invoice));

        return [$instanceId, $serverId, $invoiceId];
    }

    public function test_automatic_suspension_only_runs_after_opt_in_grace_period_and_records_its_source(): void
    {
        [$instanceId] = $this->makeOverdueService();
        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldReceive('manage')->once()->withArgs(fn ($server, $instance, $action) => $action === 'suspend')->andReturn(['action' => 'suspend']);

        (new ApplyHostingOverduePolicy($instanceId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', [
            'id' => $instanceId, 'status' => 'suspended', 'suspension_source' => 'remitova_overdue',
        ]);
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'hosting.suspended_overdue', 'subject_id' => $instanceId]);
    }

    public function test_paid_invoice_restores_only_a_service_suspended_by_remitova(): void
    {
        [$instanceId] = $this->makeOverdueService(
            instance: ['status' => 'suspended', 'suspension_source' => 'remitova_overdue', 'suspended_at' => now()->subDays(3)],
            invoice: ['status' => 'paid', 'amount_paid' => 10]
        );
        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldReceive('manage')->once()->withArgs(fn ($server, $instance, $action) => $action === 'unsuspend')->andReturn(['action' => 'unsuspend']);

        (new ApplyHostingOverduePolicy($instanceId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', [
            'id' => $instanceId, 'status' => 'active', 'suspension_source' => null, 'suspended_at' => null,
        ]);
    }

    public function test_existing_overdue_invoice_prevents_restoration_even_if_policy_grace_changed(): void
    {
        [$instanceId] = $this->makeOverdueService(
            server: ['suspension_grace_days' => 90],
            instance: ['status' => 'suspended', 'suspension_source' => 'remitova_overdue', 'suspended_at' => now()->subDays(3)]
        );
        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldNotReceive('manage');

        (new ApplyHostingOverduePolicy($instanceId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', [
            'id' => $instanceId, 'status' => 'suspended', 'suspension_source' => 'remitova_overdue',
        ]);
    }

    public function test_automatic_termination_requires_remitova_overdue_suspension_and_configured_age(): void
    {
        [$instanceId] = $this->makeOverdueService(
            server: ['auto_terminate_overdue' => true],
            instance: ['status' => 'suspended', 'suspension_source' => 'remitova_overdue', 'suspended_at' => now()->subDays(35)]
        );
        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldReceive('manage')->once()->withArgs(fn ($server, $instance, $action) => $action === 'terminate')->andReturn(['action' => 'terminate']);

        (new ApplyHostingOverduePolicy($instanceId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', [
            'id' => $instanceId, 'status' => 'terminated', 'suspension_source' => null, 'credential_ciphertext' => null,
        ]);
    }

    public function test_overdue_suspension_is_disabled_unless_server_admin_opted_in(): void
    {
        [$instanceId] = $this->makeOverdueService(server: ['auto_suspend_overdue' => false]);
        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldNotReceive('manage');

        (new ApplyHostingOverduePolicy($instanceId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', ['id' => $instanceId, 'status' => 'active']);
    }

    public function test_provider_suspension_is_never_reversed_or_terminated_by_remitova_policy(): void
    {
        [$instanceId] = $this->makeOverdueService(
            server: ['auto_terminate_overdue' => true],
            instance: ['status' => 'suspended', 'suspension_source' => null]
        );
        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldNotReceive('manage');

        (new ApplyHostingOverduePolicy($instanceId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', ['id' => $instanceId, 'status' => 'suspended']);
    }
}
