<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaHostingAccountSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_link_existing_provider_inventory_without_creating_a_new_invoice_or_upstream_account(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Hosting Admin', 'email' => 'hosting-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin', 'county' => 'Nairobi',
        ]);
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Existing Hosting Client', 'email' => 'existing-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'name' => 'Existing WHM server', 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => 'encrypted-test-value', 'settings' => json_encode(['whm_port' => 2087]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Imported Shared Plan', 'slug' => 'imported-shared-plan-test', 'package_type' => 'hosting',
            'hosting_server_id' => $serverId, 'provisioning_plan' => 'shared_plus',
            'description' => 'Existing account mapping', 'price' => 12, 'currency' => 'USD',
            'billing_cycle' => 'monthly', 'features' => json_encode([]), 'limits' => json_encode([]),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $inventoryId = DB::table('remitova_hosting_account_inventory')->insertGetId([
            'server_id' => $serverId, 'provider_account_id' => 'existing-user',
            'domain' => 'existing.example.test', 'username' => 'existinguser', 'package_name' => 'shared_plus',
            'provider_status' => 'active', 'metadata' => json_encode(['diskused' => '12M']),
            'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.hosting-accounts.import', $inventoryId), [
            'user_id' => $client->id, 'package_id' => $packageId,
        ])->assertRedirect()->assertSessionHas('success');

        $instance = DB::table('remitova_service_instances')->where('server_id', $serverId)->where('username', 'existinguser')->first();
        $this->assertNotNull($instance);
        $this->assertSame((int) $client->id, (int) $instance->user_id);
        $this->assertSame((int) $packageId, (int) $instance->package_id);
        $this->assertSame('active', $instance->status);
        $configuration = json_decode((string) $instance->configuration, true);
        $this->assertTrue($configuration['provider_import']);
        $this->assertSame('existing-user', $configuration['provider_account_id']);
        $this->assertDatabaseHas('remitova_hosting_account_inventory', [
            'id' => $inventoryId, 'linked_service_instance_id' => $instance->id,
        ]);
        $this->assertSame(0, DB::table('remitova_invoices')->count());
        $this->assertSame(0, DB::table('remitova_orders')->count());
    }
}
