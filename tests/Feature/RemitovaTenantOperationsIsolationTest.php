<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemitovaTenantOperationsIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_workspace_does_not_list_clients_from_another_tenant(): void
    {
        $tenantTwoId = DB::table('tenants')->insertGetId([
            'uuid' => (string) Str::uuid(), 'name' => 'Tenant Two', 'slug' => 'tenant-two-test',
            'country_code' => 'KE', 'country_name' => 'Kenya', 'primary_domain' => 'tenant-two.example.test',
            'is_primary' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Tenant One Admin', 'email' => 'tenant-one-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        User::query()->create([
            'tenant_id' => 1, 'name' => 'Tenant One Client', 'email' => 'client-one@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        User::query()->create([
            'tenant_id' => $tenantTwoId, 'name' => 'Tenant Two Client', 'email' => 'client-two-private@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.remitova.operations'));

        $response->assertOk()
            ->assertSee('client-one@example.test')
            ->assertDontSee('client-two-private@example.test');
    }
}
