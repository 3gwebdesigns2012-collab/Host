<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RemitovaApiCredentialRotationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_admin_can_rotate_an_api_secret_and_old_secret_stops_working(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $admin = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Credential Admin', 'email' => 'credential-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $identifier = 'credential-rotation-test';
        $oldSecret = 'old-test-api-secret-that-is-never-returned';
        $credentialId = DB::table('remitova_api_credentials')->insertGetId([
            'user_id' => $admin->id, 'identifier' => $identifier, 'secret_hash' => Hash::make($oldSecret),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode(['clients:read']), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.api-credentials.rotate', $credentialId))
            ->assertRedirect()->assertSessionHas('new_api_identifier', $identifier)->assertSessionHas('new_api_secret');
        $newSecret = (string) session('new_api_secret');
        $this->assertNotSame('', $newSecret);
        $this->assertNotSame($oldSecret, $newSecret);
        $this->assertTrue(Hash::check($newSecret, (string) DB::table('remitova_api_credentials')->where('id', $credentialId)->value('secret_hash')));
        $this->assertDatabaseHas('remitova_audit_logs', [
            'tenant_id' => $tenantId, 'action' => 'api_credential.rotated', 'subject_id' => $credentialId,
        ]);

        $this->withHeaders(['X-Remitova-Identifier' => $identifier, 'X-Remitova-Secret' => $oldSecret])
            ->getJson('/api/v1/remitova/clients')->assertUnauthorized();
        $this->withHeaders(['X-Remitova-Identifier' => $identifier, 'X-Remitova-Secret' => $newSecret])
            ->getJson('/api/v1/remitova/clients')->assertOk();
    }

    public function test_api_credential_rotation_is_tenant_scoped_and_revoked_keys_cannot_be_rotated(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $admin = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Credential Boundary Admin', 'email' => 'credential-boundary@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $otherTenant = Tenant::query()->create([
            'name' => 'Credential Other Tenant', 'slug' => 'credential-other-tenant', 'country_code' => 'GB',
            'country_name' => 'United Kingdom', 'primary_domain' => 'credential-other.example.test', 'status' => 'active',
        ]);
        $otherOwner = User::query()->create([
            'tenant_id' => $otherTenant->id, 'name' => 'Other API Owner', 'email' => 'other-api@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $otherCredential = DB::table('remitova_api_credentials')->insertGetId([
            'user_id' => $otherOwner->id, 'identifier' => 'other-tenant-key', 'secret_hash' => Hash::make('other-secret'),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode(['clients:read']), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->post(route('admin.remitova.operations.api-credentials.rotate', $otherCredential))->assertNotFound();
        $this->assertTrue(Hash::check('other-secret', (string) DB::table('remitova_api_credentials')->where('id', $otherCredential)->value('secret_hash')));

        DB::table('remitova_api_credentials')->where('id', $otherCredential)->update(['is_active' => false]);
        $ownCredential = DB::table('remitova_api_credentials')->insertGetId([
            'user_id' => $admin->id, 'identifier' => 'revoked-own-key', 'secret_hash' => Hash::make('revoked-secret'),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode(['clients:read']), 'is_active' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->post(route('admin.remitova.operations.api-credentials.rotate', $ownCredential))->assertStatus(409);
        $this->assertTrue(Hash::check('revoked-secret', (string) DB::table('remitova_api_credentials')->where('id', $ownCredential)->value('secret_hash')));
    }
}
