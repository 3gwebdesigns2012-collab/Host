<?php

namespace Tests\Feature;

use App\Jobs\ProvisionPaidHostingOrder;
use App\Services\Remitova\HostingProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class RemitovaAutomaticProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_order_is_automatically_provisioned_only_on_an_opted_in_healthy_server(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Hosting Client', 'email' => 'client@example.test', 'password' => bcrypt('secret'),
            'role' => 'user', 'county' => 'Nairobi', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'name' => 'WHM test node', 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => 'encrypted-test-credentials', 'settings' => json_encode(['whm_port' => 2087]),
            'status' => 'active', 'auto_provision' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Starter hosting', 'slug' => 'auto-provision-starter', 'package_type' => 'hosting',
            'hosting_server_id' => $serverId, 'provisioning_plan' => 'starter', 'description' => 'Starter',
            'price' => 10, 'currency' => 'USD', 'billing_cycle' => 'annually', 'features' => json_encode([]),
            'limits' => json_encode([]), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => 'ORD-AUTO-001', 'user_id' => $userId, 'status' => 'processing',
            'subtotal' => 10, 'tax_total' => 0, 'total' => 10, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_invoices')->insert([
            'number' => 'INV-AUTO-001', 'user_id' => $userId, 'order_id' => $orderId,
            'status' => 'paid', 'subtotal' => 10, 'tax_total' => 0, 'total' => 10,
            'amount_paid' => 10, 'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'user_id' => $userId, 'order_id' => $orderId, 'package_id' => $packageId, 'server_id' => $serverId,
            'name' => 'Starter hosting', 'domain' => 'client.example.test', 'status' => 'pending',
            'billing_cycle' => 'annually', 'amount' => 10, 'currency' => 'USD',
            'configuration' => json_encode(['product_type' => 'hosting', 'cpanel_plan' => 'starter']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldReceive('provision')->once()->andReturn([
            'username' => 'client123', 'credential_ciphertext' => 'encrypted-one-time-credentials',
            'response' => ['status' => 'success'],
        ]);

        (new ProvisionPaidHostingOrder($orderId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', [
            'id' => $instanceId, 'status' => 'active', 'username' => 'client123',
            'credential_ciphertext' => 'encrypted-one-time-credentials',
        ]);
        $this->assertDatabaseHas('remitova_orders', ['id' => $orderId, 'status' => 'active']);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'action' => 'service.auto_provisioned', 'subject_id' => $instanceId,
        ]);
    }

    public function test_order_without_a_paid_invoice_is_never_sent_to_the_hosting_provider(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Hosting Client', 'email' => 'client@example.test', 'password' => bcrypt('secret'),
            'role' => 'user', 'county' => 'Nairobi', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'name' => 'WHM test node', 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => 'encrypted-test-credentials', 'status' => 'active', 'auto_provision' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => 'ORD-AUTO-NOINVOICE', 'user_id' => $userId, 'status' => 'processing',
            'subtotal' => 10, 'tax_total' => 0, 'total' => 10, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'user_id' => $userId, 'order_id' => $orderId, 'server_id' => $serverId,
            'name' => 'Starter hosting', 'domain' => 'client.example.test', 'status' => 'pending',
            'billing_cycle' => 'annually', 'amount' => 10, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldNotReceive('provision');
        (new ProvisionPaidHostingOrder($orderId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', ['id' => $instanceId, 'status' => 'pending']);
    }

    public function test_unpaid_order_is_never_sent_to_the_hosting_provider(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Hosting Client', 'email' => 'client@example.test', 'password' => bcrypt('secret'),
            'role' => 'user', 'county' => 'Nairobi', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'name' => 'WHM test node', 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => 'encrypted-test-credentials', 'status' => 'active', 'auto_provision' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => 'ORD-AUTO-002', 'user_id' => $userId, 'status' => 'processing',
            'subtotal' => 10, 'tax_total' => 0, 'total' => 10, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_invoices')->insert([
            'number' => 'INV-AUTO-002', 'user_id' => $userId, 'order_id' => $orderId,
            'status' => 'due', 'subtotal' => 10, 'tax_total' => 0, 'total' => 10,
            'amount_paid' => 0, 'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'user_id' => $userId, 'order_id' => $orderId, 'server_id' => $serverId,
            'name' => 'Starter hosting', 'domain' => 'client.example.test', 'status' => 'pending',
            'billing_cycle' => 'annually', 'amount' => 10, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $provisioner = Mockery::mock(HostingProvisioner::class);
        $provisioner->shouldNotReceive('provision');
        (new ProvisionPaidHostingOrder($orderId))->handle($provisioner);

        $this->assertDatabaseHas('remitova_service_instances', ['id' => $instanceId, 'status' => 'pending']);
    }
}
