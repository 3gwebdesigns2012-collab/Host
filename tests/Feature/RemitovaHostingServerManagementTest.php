<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaHostingServerManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_edit_whm_username_without_revealing_or_replacing_saved_token(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1,
            'name' => 'Hosting Admin',
            'email' => 'hosting-server-admin@example.test',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1,
            'name' => 'Production WHM',
            'module' => 'cpanel',
            'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'oldwhm', 'api_token' => 'server-token-secret'])),
            'settings' => json_encode(['whm_port' => 2087]),
            'nameservers' => json_encode(['ns1.example.test', 'ns2.example.test']),
            'status' => 'active',
            'auto_provision' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('service_packages')->insert([
            'name' => 'Production shared plan', 'slug' => 'production-whm-plan-test',
            'package_type' => 'hosting', 'hosting_server_id' => $serverId, 'provisioning_plan' => 'starter',
            'description' => 'Mapped plan', 'price' => 10, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => json_encode([]), 'limits' => json_encode([]), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.remitova.operations'))
            ->assertOk()
            ->assertSee('Edit server configuration')
            ->assertSee('oldwhm')
            ->assertDontSee('server-token-secret');

        $this->actingAs($admin)->patch(route('admin.remitova.operations.servers.update', $serverId), [
            'name' => 'Production WHM',
            'module' => 'cpanel',
            'hostname' => 'whm.example.test',
            'username' => 'newwhm',
            'ip_address' => '203.0.113.12',
            'whm_port' => 2087,
            'nameservers' => 'ns1.example.test, ns2.example.test',
            'auto_provision' => 1,
            'auto_suspend_overdue' => 0,
            'suspension_grace_days' => 7,
            'auto_terminate_overdue' => 0,
            'termination_grace_days' => 30,
        ])->assertRedirect()->assertSessionHas('success');

        $server = DB::table('remitova_servers')->where('id', $serverId)->first();
        $credentials = json_decode(Crypt::decryptString($server->credentials), true);
        $this->assertSame('newwhm', $credentials['username']);
        $this->assertSame('server-token-secret', $credentials['api_token']);
        $this->assertSame('unverified', $server->status);
        $this->assertTrue((bool) $server->auto_provision);
    }

    public function test_auto_provision_cannot_be_enabled_until_a_compatible_catalog_plan_is_mapped(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Provision Admin', 'email' => 'provision-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => 1, 'name' => 'WHM', 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'credentials' => Crypt::encryptString(json_encode(['username' => 'root', 'api_token' => 'token'])),
            'settings' => json_encode(['whm_port' => 2087]), 'status' => 'active', 'auto_provision' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->patch(route('admin.remitova.operations.servers.auto-provision', $serverId), [
            'auto_provision' => true,
        ])->assertStatus(422);
        $this->assertFalse((bool) DB::table('remitova_servers')->where('id', $serverId)->value('auto_provision'));
        $this->actingAs($admin)->patch(route('admin.remitova.operations.servers.update', $serverId), [
            'name' => 'WHM', 'module' => 'cpanel', 'hostname' => 'whm.example.test',
            'username' => 'root', 'whm_port' => 2087, 'auto_provision' => true,
            'auto_suspend_overdue' => false, 'auto_terminate_overdue' => false,
            'suspension_grace_days' => 7, 'termination_grace_days' => 30,
        ])->assertStatus(422);
        $this->assertFalse((bool) DB::table('remitova_servers')->where('id', $serverId)->value('auto_provision'));

        DB::table('service_packages')->insert([
            'name' => 'Mapped shared hosting', 'slug' => 'mapped-shared-hosting-enable-test',
            'package_type' => 'hosting', 'hosting_server_id' => $serverId, 'provisioning_plan' => 'starter',
            'description' => 'Mapped', 'price' => 10, 'currency' => 'USD', 'billing_cycle' => 'monthly',
            'features' => json_encode([]), 'limits' => json_encode([]), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->patch(route('admin.remitova.operations.servers.auto-provision', $serverId), [
            'auto_provision' => true,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertTrue((bool) DB::table('remitova_servers')->where('id', $serverId)->value('auto_provision'));
    }

}
