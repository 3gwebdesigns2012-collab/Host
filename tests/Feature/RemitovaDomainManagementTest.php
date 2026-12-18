<?php

namespace Tests\Feature;

use App\Models\IntegrationConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemitovaDomainManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_manage_nameservers_lock_dns_and_temporarily_retrieve_epp_code_through_registrar(): void
    {
        $client = User::query()->create([
            'name' => 'Domain Owner', 'email' => 'domain-owner@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $tenantId = DB::table('tenants')->where('is_primary', true)->value('id');
        DB::table('remitova_domain_pricing')->insert([
            'tld' => 'com', 'currency' => 'KES', 'registration_price' => 1200,
            'renewal_price' => 1500, 'transfer_price' => 1000, 'min_years' => 1,
            'registrar_provider' => 'custom_api', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $domainId = DB::table('remitova_domains')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $client->id, 'domain' => 'manage-remitova.com',
            'registrar' => 'Test Registrar', 'registrar_reference' => 'REG-100', 'status' => 'active',
            'locked' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        IntegrationConfig::query()->create([
            'provider' => 'custom_registrar', 'secrets' => json_encode(['api_key' => 'test-registrar-key']),
            'settings' => ['base_url' => 'https://registrar.example.test/api'], 'is_enabled' => true,
        ]);
        Http::fake(function ($request) {
            return Http::response(match ($request['action']) {
                'GetNameservers' => ['status' => 'success', 'data' => ['nameservers' => ['ns1.example.test', 'ns2.example.test']]],
                'SaveNameservers' => ['status' => 'success', 'message' => 'Nameservers saved'],
                'GetRegistrarLock' => ['status' => 'success', 'data' => ['locked' => true]],
                'SaveRegistrarLock' => ['status' => 'success', 'message' => 'Registrar lock saved'],
                'GetEPPCode' => ['status' => 'success', 'data' => ['epp_code' => 'PRIVATE-EPP-123']],
                'GetDNS' => ['status' => 'success', 'data' => ['records' => [['type' => 'A', 'name' => '@', 'value' => '192.0.2.10', 'ttl' => 3600]]]],
                'SaveDNS' => ['status' => 'success', 'message' => 'DNS records saved'],
                default => ['status' => 'error', 'message' => 'Unexpected action'],
            });
        });
        $this->actingAs($client);
        $url = "/domains/{$domainId}/manage";

        $this->post($url, ['action' => 'save_nameservers', 'nameservers' => "ns1.example.net\nns2.example.net"])
            ->assertRedirect()->assertSessionHas('success', 'Nameservers saved');
        $this->assertDatabaseHas('remitova_domains', [
            'id' => $domainId, 'nameservers' => json_encode(['ns1.example.net', 'ns2.example.net']),
        ]);
        $this->post($url, ['action' => 'toggle_lock', 'locked' => '0'])->assertRedirect();
        $this->assertDatabaseHas('remitova_domains', ['id' => $domainId, 'locked' => false]);
        $this->post($url, ['action' => 'save_dns', 'records_json' => json_encode([
            ['type' => 'A', 'name' => '@', 'value' => '192.0.2.10', 'ttl' => 3600],
        ])])->assertRedirect();
        $this->assertDatabaseHas('remitova_dns_records', [
            'domain_id' => $domainId, 'type' => 'A', 'name' => '@', 'value' => '192.0.2.10', 'ttl' => 3600,
        ]);
        $this->post($url, ['action' => 'get_epp'])->assertRedirect()
            ->assertSessionHas('domain_management_'.$domainId, ['kind' => 'epp', 'value' => 'PRIVATE-EPP-123']);
        $this->assertDatabaseMissing('remitova_domains', ['id' => $domainId, 'registrar_reference' => 'PRIVATE-EPP-123']);
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'domain.save_dns', 'subject_id' => $domainId]);
        Http::assertSent(fn ($request) => $request['action'] === 'SaveNameservers'
            && $request['params']['domainname'] === 'manage-remitova.com'
            && $request['params']['nameservers'] === ['ns1.example.net', 'ns2.example.net']);
    }

    public function test_domain_management_rejects_unowned_domains_and_invalid_nameservers_before_provider_call(): void
    {
        $owner = User::query()->create([
            'name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other@example.test', 'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $tenantId = DB::table('tenants')->where('is_primary', true)->value('id');
        DB::table('remitova_domain_pricing')->insert([
            'tld' => 'com', 'currency' => 'USD', 'registration_price' => 10,
            'renewal_price' => 10, 'transfer_price' => 10, 'min_years' => 1,
            'registrar_provider' => 'custom_api', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $domainId = DB::table('remitova_domains')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $owner->id, 'domain' => 'owned-remitova.com',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake();

        $this->actingAs($other)->post("/domains/{$domainId}/manage", ['action' => 'get_epp'])->assertNotFound();
        $this->actingAs($owner)->post("/domains/{$domainId}/manage", [
            'action' => 'save_nameservers', 'nameservers' => 'invalid host',
        ])->assertSessionHasErrors('nameservers');
        Http::assertNothingSent();
    }
}
