<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemitovaApiClientReadTest extends TestCase
{
    use RefreshDatabase;

    private function credential(User $user, string $identifier): array
    {
        $secret = 'client-read-secret-'.$identifier;
        DB::table('remitova_api_credentials')->insert([
            'user_id' => $user->id, 'identifier' => $identifier, 'secret_hash' => Hash::make($secret),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode(['clients:read']), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['X-Remitova-Identifier' => $identifier, 'X-Remitova-Secret' => $secret];
    }

    private function makeUser(int $tenantId, string $name, string $role = 'user', bool $global = false): User
    {
        return User::query()->create([
            'tenant_id' => $tenantId, 'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(6)).'@example.test',
            'password' => bcrypt('StrongPass#2026'), 'role' => $role,
            'is_global_super_admin' => $global, 'status' => 'active',
        ]);
    }

    public function test_client_directory_is_owner_scoped_tenant_scoped_and_secret_free(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $otherTenant = Tenant::query()->create([
            'name' => 'Client Directory Other Tenant', 'slug' => 'client-dir-'.Str::lower(Str::random(8)),
            'country_code' => 'GB', 'country_name' => 'United Kingdom',
            'primary_domain' => 'client-dir-'.Str::lower(Str::random(8)).'.example.test', 'status' => 'active',
        ]);
        $clientOne = $this->makeUser($tenantId, 'Local Client One');
        $clientTwo = $this->makeUser($tenantId, 'Local Client Two', 'organization');
        $remoteClient = $this->makeUser((int) $otherTenant->id, 'Remote Client');
        $staff = $this->makeUser($tenantId, 'Tenant API Admin', 'admin');
        $globalAdmin = $this->makeUser($tenantId, 'Global API Admin', 'admin', true);
        $clientHeaders = $this->credential($clientOne, 'api-client-read-client-'.Str::lower(Str::random(6)));
        $staffHeaders = $this->credential($staff, 'api-client-read-staff-'.Str::lower(Str::random(6)));
        $globalHeaders = $this->credential($globalAdmin, 'api-client-read-global-'.Str::lower(Str::random(6)));

        $this->withHeaders($staffHeaders)->getJson('/api/v1/remitova/clients?search=Local')
            ->assertOk()->assertJsonFragment(['id' => $clientOne->id, 'name' => 'Local Client One'])
            ->assertJsonFragment(['id' => $clientTwo->id, 'name' => 'Local Client Two'])
            ->assertJsonMissing(['id' => $remoteClient->id, 'name' => 'Remote Client'])
            ->assertJsonMissing(['id' => $staff->id, 'name' => 'Tenant API Admin'])
            ->assertJsonMissingPath('data.data.0.password');

        $this->withHeaders($clientHeaders)->getJson('/api/v1/remitova/clients')
            ->assertOk()->assertJsonFragment(['id' => $clientOne->id, 'name' => 'Local Client One'])
            ->assertJsonMissing(['id' => $clientTwo->id, 'name' => 'Local Client Two'])
            ->assertJsonMissing(['id' => $remoteClient->id, 'name' => 'Remote Client']);

        $this->withHeaders($staffHeaders)->getJson('/api/v1/remitova/clients/'.$clientOne->id)->assertOk()
            ->assertJsonPath('id', $clientOne->id)
            ->assertJsonPath('name', 'Local Client One')
            ->assertJsonPath('email', $clientOne->email)
            ->assertJsonPath('phone', '')
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('tenant_id');
        $this->withHeaders($staffHeaders)->getJson('/api/v1/remitova/clients/'.$remoteClient->id)->assertNotFound();
        $this->withHeaders($clientHeaders)->getJson('/api/v1/remitova/clients/'.$clientTwo->id)->assertForbidden();

        $this->withHeaders($globalHeaders)->getJson('/api/v1/remitova/clients')
            ->assertOk()->assertJsonFragment(['id' => $clientOne->id, 'name' => 'Local Client One'])
            ->assertJsonFragment(['id' => $remoteClient->id, 'name' => 'Remote Client']);
        $this->withHeaders($globalHeaders)->getJson('/api/v1/remitova/clients/'.$remoteClient->id)->assertOk()
            ->assertJsonPath('id', $remoteClient->id);
    }

    public function test_client_directory_requires_clients_read_scope(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $client = $this->makeUser($tenantId, 'Limited Client');
        $secret = 'limited-client-read-secret';
        DB::table('remitova_api_credentials')->insert([
            'user_id' => $client->id, 'identifier' => 'api-client-read-limited', 'secret_hash' => Hash::make($secret),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode(['transactions:read']), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withHeaders(['X-Remitova-Identifier' => 'api-client-read-limited', 'X-Remitova-Secret' => $secret])
            ->getJson('/api/v1/remitova/clients')->assertForbidden();
    }
}
