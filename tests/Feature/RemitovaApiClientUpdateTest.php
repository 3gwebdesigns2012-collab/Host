<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemitovaApiClientUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function credential(User $user, array $scopes, string $identifier): array
    {
        $secret = 'client-update-secret-'.$identifier;
        DB::table('remitova_api_credentials')->insert([
            'user_id' => $user->id, 'identifier' => $identifier, 'secret_hash' => Hash::make($secret),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode($scopes), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['X-Remitova-Identifier' => $identifier, 'X-Remitova-Secret' => $secret];
    }

    private function makeUser(int $tenantId, string $name, string $role = 'user'): User
    {
        return User::query()->create([
            'tenant_id' => $tenantId, 'name' => $name,
            'email' => Str::slug($name).'-'.Str::lower(Str::random(6)).'@example.test',
            'password' => bcrypt('StrongPass#2026'), 'role' => $role,
            'is_global_super_admin' => false, 'status' => 'active',
        ]);
    }

    public function test_owner_and_tenant_admin_can_update_only_contact_fields_with_audited_noop_retry(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $owner = $this->makeUser($tenantId, 'API Contact Owner');
        $otherClient = $this->makeUser($tenantId, 'API Contact Other Client');
        $admin = $this->makeUser($tenantId, 'API Contact Tenant Admin', 'admin');
        $ownerHeaders = $this->credential($owner, ['clients:write'], 'api-contact-owner-'.Str::lower(Str::random(5)));
        $adminHeaders = $this->credential($admin, ['clients:write'], 'api-contact-admin-'.Str::lower(Str::random(5)));

        $payload = ['name' => 'Updated Contact Owner', 'phone' => '+254 712 345 678'];
        $this->withHeaders($ownerHeaders)->patchJson('/api/v1/remitova/clients/'.$owner->id, $payload)
            ->assertOk()->assertJsonPath('data.name', 'Updated Contact Owner')
            ->assertJsonPath('data.phone', '+254 712 345 678')
            ->assertJsonFragment(['updated' => ['name', 'phone']]);
        $this->withHeaders($ownerHeaders)->patchJson('/api/v1/remitova/clients/'.$owner->id, $payload)
            ->assertOk()->assertExactJson([
                'data' => [
                    'id' => $owner->id, 'name' => 'Updated Contact Owner', 'email' => $owner->email,
                    'phone' => '+254 712 345 678', 'whatsapp_number' => null, 'status' => 'active',
                ],
                'updated' => [],
            ]);
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'api.client.contact_updated')->where('subject_id', $owner->id)->count());

        $this->withHeaders($ownerHeaders)->patchJson('/api/v1/remitova/clients/'.$otherClient->id, ['name' => 'Attempted takeover'])
            ->assertForbidden();
        $this->withHeaders($adminHeaders)->patchJson('/api/v1/remitova/clients/'.$otherClient->id, ['phone' => '+254700000111'])
            ->assertOk()->assertJsonPath('data.phone', '+254700000111');
        $this->assertDatabaseHas('users', ['id' => $otherClient->id, 'name' => 'API Contact Other Client', 'phone' => '+254700000111']);
    }

    public function test_profile_update_rejects_security_fields_and_cross_tenant_targets(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $remoteTenant = Tenant::query()->create([
            'name' => 'Client Update Remote Tenant', 'slug' => 'client-update-'.Str::lower(Str::random(8)),
            'country_code' => 'GB', 'country_name' => 'United Kingdom',
            'primary_domain' => 'client-update-'.Str::lower(Str::random(8)).'.example.test', 'status' => 'active',
        ]);
        $admin = $this->makeUser($tenantId, 'Client Update Admin', 'admin');
        $remoteClient = $this->makeUser((int) $remoteTenant->id, 'Remote Update Client');
        $headers = $this->credential($admin, ['clients:write'], 'api-update-scope-'.Str::lower(Str::random(6)));

        $this->withHeaders($headers)->patchJson('/api/v1/remitova/clients/'.$remoteClient->id, ['name' => 'Unauthorized edit'])
            ->assertNotFound();
        $this->withHeaders($headers)->patchJson('/api/v1/remitova/clients/'.$remoteClient->id, ['email' => 'attacker@example.test'])
            ->assertNotFound();
        $localClient = $this->makeUser($tenantId, 'Protected Profile Client');
        $this->withHeaders($headers)->patchJson('/api/v1/remitova/clients/'.$localClient->id, [
            'name' => 'Should not apply', 'email' => 'attacker@example.test', 'status' => 'suspended', 'role' => 'admin',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('users', [
            'id' => $localClient->id, 'name' => 'Protected Profile Client',
            'email' => $localClient->email, 'role' => 'user', 'status' => 'active',
        ]);
        $this->assertDatabaseMissing('remitova_audit_logs', ['action' => 'api.client.contact_updated', 'subject_id' => $localClient->id]);
    }

    public function test_profile_update_requires_clients_write_scope(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $owner = $this->makeUser($tenantId, 'Read Only Client');
        $headers = $this->credential($owner, ['clients:read'], 'api-client-read-only-'.Str::lower(Str::random(6)));

        $this->withHeaders($headers)->patchJson('/api/v1/remitova/clients/'.$owner->id, ['phone' => '+254700000222'])
            ->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $owner->id, 'phone' => null]);
    }
}
