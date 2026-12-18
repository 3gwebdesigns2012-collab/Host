<?php

namespace Tests\Feature;

use App\Jobs\ApplyHostingOverduePolicy;
use App\Jobs\ProvisionPaidHostingOrder;
use App\Models\User;
use App\Services\Remitova\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaHostingPackageFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_vps_package_accepts_provider_specs_without_a_domain_and_maps_to_custom_api_server(): void
    {
        Bus::fake();
        $client = User::query()->create([
            'name' => 'Cloud Buyer', 'email' => 'cloud-buyer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1, 'name' => 'Cloud API reseller', 'module' => 'custom_api',
            'hostname' => 'cloud.example.test', 'credentials' => 'encrypted-test-key',
            'settings' => json_encode(['api_base_url' => 'https://cloud.example.test/api']),
            'status' => 'active', 'auto_provision' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Managed VPS 2', 'slug' => 'managed-vps-flow-test', 'package_type' => 'vps',
            'hosting_server_id' => $serverId, 'provisioning_plan' => 'vps-2vcpu',
            'description' => 'Test VPS', 'price' => 35, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => json_encode(['Managed VPS']),
            'limits' => json_encode(['cpu_cores' => 2, 'ram_mb' => 4096, 'disk_gb' => 80, 'os_template' => 'ubuntu-24.04']),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($client)->post('/orders', ['package_id' => $packageId])->assertRedirect('/invoices');

        $instance = DB::table('remitova_service_instances')->where('user_id', $client->id)->first();
        $configuration = json_decode((string) $instance->configuration, true);
        $this->assertSame((int) $serverId, (int) $instance->server_id);
        $this->assertNull($instance->domain);
        $this->assertSame('vps', $configuration['product_type']);
        $this->assertSame('vps-2vcpu', $configuration['reseller_plan']);
        $this->assertSame(4096, $configuration['hosting_limits']['ram_mb']);
        Bus::assertNotDispatched(ProvisionPaidHostingOrder::class);
    }

    public function test_api_connected_hosting_product_without_provider_plan_cannot_be_ordered(): void
    {
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Unmapped Buyer', 'email' => 'unmapped-buyer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1, 'name' => 'WHM without mapping', 'module' => 'cpanel',
            'hostname' => 'whm.example.test', 'credentials' => 'encrypted-test-key',
            'settings' => json_encode(['whm_port' => 2087]), 'status' => 'active',
            'auto_provision' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Unmapped shared hosting', 'slug' => 'unmapped-shared-hosting-test',
            'package_type' => 'hosting', 'hosting_server_id' => $serverId, 'provisioning_plan' => null,
            'description' => 'Unmapped package', 'price' => 10, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => json_encode([]), 'limits' => json_encode([]), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($client)->post('/orders', [
            'package_id' => $packageId, 'domain' => 'unmapped.example.test',
        ])->assertStatus(422);
        $this->assertSame(0, DB::table('remitova_orders')->where('user_id', $client->id)->count());
    }

    public function test_paid_renewal_invoice_does_not_reprocess_the_original_hosting_order(): void
    {
        Bus::fake();
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Renewal Client', 'email' => 'renewal-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => 'ORD-RENEWAL-'.strtoupper(bin2hex(random_bytes(3))), 'user_id' => $client->id,
            'tenant_id' => 1, 'status' => 'active', 'subtotal' => 20, 'total' => 20, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => 1, 'user_id' => $client->id, 'order_id' => $orderId, 'name' => 'Renewing site',
            'domain' => 'renewal.example.test', 'username' => 'renewaluser', 'status' => 'active',
            'billing_cycle' => 'monthly', 'amount' => 20, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-RENEWAL-'.strtoupper(bin2hex(random_bytes(3))), 'user_id' => $client->id,
            'tenant_id' => 1, 'order_id' => $orderId, 'service_instance_id' => $instanceId,
            'status' => 'due', 'subtotal' => 20, 'total' => 20, 'amount_paid' => 0, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($client);
        app(BillingService::class)->recordPayment($invoiceId, 20, 'test', 'HOSTING-RENEWAL-PAID');

        $this->assertDatabaseHas('remitova_orders', ['id' => $orderId, 'status' => 'active']);
        Bus::assertNotDispatched(ProvisionPaidHostingOrder::class);
    }

    public function test_admin_cannot_mark_hosting_order_active_before_verified_provisioning(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Hosting Operations', 'email' => 'hosting-ops@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Pending Hosting Client', 'email' => 'pending-hosting@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Manual shared plan', 'slug' => 'manual-shared-activation-test', 'package_type' => 'hosting',
            'description' => 'Manual test plan', 'price' => 10, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => json_encode([]), 'limits' => json_encode([]), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => 'ORD-PENDING-HOSTING-'.strtoupper(bin2hex(random_bytes(3))), 'user_id' => $client->id,
            'tenant_id' => 1, 'status' => 'processing', 'subtotal' => 10, 'total' => 10, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => 1, 'user_id' => $client->id, 'order_id' => $orderId, 'package_id' => $packageId,
            'name' => 'Manual shared plan', 'status' => 'pending', 'billing_cycle' => 'monthly',
            'amount' => 10, 'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->patch(route('admin.remitova.operations.orders.update', $orderId), [
            'status' => 'active',
        ])->assertStatus(409);

        $this->assertDatabaseHas('remitova_orders', ['id' => $orderId, 'status' => 'processing']);
        $this->assertDatabaseHas('remitova_service_instances', ['id' => $instanceId, 'status' => 'pending']);
    }

    public function test_hostinger_order_rejects_www_prefixed_domains_but_accepts_root_domains(): void
    {
        Bus::fake();
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Hostinger Buyer', 'email' => 'hostinger-buyer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1, 'name' => 'Hostinger reseller', 'module' => 'hostinger',
            'hostname' => 'developers.hostinger.com', 'credentials' => 'encrypted-test-key',
            'settings' => json_encode(['datacenter_code' => 'us-east-1']),
            'status' => 'active', 'auto_provision' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Hostinger Business', 'slug' => 'hostinger-business-flow-test', 'package_type' => 'hosting',
            'hosting_server_id' => $serverId, 'provisioning_plan' => '7654321',
            'description' => 'Hostinger order-mapped plan', 'price' => 25, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => json_encode(['Managed WordPress']), 'limits' => json_encode([]),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($client)->postJson('/orders', [
            'package_id' => $packageId, 'domain' => 'www.example.test',
        ])->assertStatus(422)->assertJsonValidationErrors(['domain']);
        $this->assertSame(0, DB::table('remitova_orders')->where('user_id', $client->id)->count());

        $this->actingAs($client)->post('/orders', [
            'package_id' => $packageId, 'domain' => 'example.test',
        ])->assertRedirect('/invoices');

        $instance = DB::table('remitova_service_instances')->where('user_id', $client->id)->first();
        $this->assertNotNull($instance);
        $this->assertSame('example.test', $instance->domain);
        $this->assertSame((int) $serverId, (int) $instance->server_id);
        $configuration = json_decode((string) $instance->configuration, true);
        $this->assertSame('7654321', $configuration['reseller_plan']);
        Bus::assertNotDispatched(ProvisionPaidHostingOrder::class);
    }

    public function test_hosting_package_maps_server_and_exact_provider_plan_and_only_queues_after_payment(): void
    {
        Bus::fake();
        $client = User::query()->create([
            'name' => 'Hosting Buyer', 'email' => 'hosting-buyer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1, 'name' => 'Custom reseller', 'module' => 'custom_api',
            'hostname' => 'panel.example.test', 'credentials' => 'encrypted-test-key',
            'settings' => json_encode(['api_base_url' => 'https://reseller.example.test/api']),
            'status' => 'active', 'auto_provision' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Managed WordPress', 'slug' => 'managed-wordpress-test', 'package_type' => 'hosting',
            'hosting_server_id' => $serverId, 'provisioning_plan' => 'managed_wp_plus',
            'description' => 'Test plan', 'price' => 120, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => json_encode(['Managed WordPress']), 'limits' => json_encode(['disk_mb' => 10240, 'domains' => 3]), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($client)->post('/orders', [
            'package_id' => $packageId, 'domain' => 'buyer.example.test',
        ])->assertRedirect('/invoices');

        $instance = DB::table('remitova_service_instances')->where('user_id', $client->id)->first();
        $this->assertNotNull($instance);
        $this->assertSame((int) $serverId, (int) $instance->server_id);
        $configuration = json_decode((string) $instance->configuration, true);
        $this->assertSame('managed_wp_plus', $configuration['reseller_plan']);
        $this->assertSame(['disk_mb' => 10240, 'domains' => 3], $configuration['hosting_limits']);
        Bus::assertNotDispatched(ProvisionPaidHostingOrder::class);

        $invoice = DB::table('remitova_invoices')->where('order_id', $instance->order_id)->first();
        app(BillingService::class)->recordPayment((int) $invoice->id, (float) $invoice->total, 'test', 'HOSTING-PAID-001');

        Bus::assertDispatched(ProvisionPaidHostingOrder::class, fn ($job) => $job->orderId === (int) $instance->order_id);
        Bus::assertDispatched(ApplyHostingOverduePolicy::class, fn ($job) => $job->serviceInstanceId === (int) $instance->id);
    }
}
