<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemitovaPanelSsoTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_service_owner_can_request_one_time_panel_sso_and_other_clients_cannot(): void
    {
        $owner = User::query()->create([
            'name' => 'Panel Owner', 'email' => 'panel-owner@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $other = User::query()->create([
            'name' => 'Other Client', 'email' => 'other-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $tenantId = DB::table('tenants')->where('is_primary', true)->value('id');
        $serverId = DB::table('remitova_servers')->insertGetId([
            'tenant_id' => $tenantId, 'name' => 'Reseller API', 'module' => 'custom_api',
            'hostname' => 'panel.example.test', 'credentials' => Crypt::encryptString(json_encode(['api_key' => 'server-secret'])),
            'settings' => json_encode(['api_base_url' => 'https://reseller.example.test/api']),
            'status' => 'active', 'auto_provision' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $owner->id, 'server_id' => $serverId,
            'name' => 'Managed hosting', 'domain' => 'owner.example.test', 'username' => 'owner123',
            'status' => 'active', 'billing_cycle' => 'monthly', 'amount' => 10, 'currency' => 'USD',
            'configuration' => json_encode(['site_id' => 'site-1']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(['https://reseller.example.test/api' => Http::response([
            'status' => 'success', 'data' => ['sso_url' => 'https://panel.example.test/sso/temporary-token'],
        ])]);

        $this->actingAs($other)->post("/hosting/services/{$instanceId}/panel")->assertNotFound();
        Http::assertNothingSent();

        $response = $this->actingAs($owner)->post("/hosting/services/{$instanceId}/panel");
        $response->assertRedirect('https://panel.example.test/sso/temporary-token')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $cacheDirectives = array_map('trim', explode(',', (string) $response->headers->get('Cache-Control')));
        sort($cacheDirectives);
        $this->assertSame(['must-revalidate', 'no-cache', 'no-store', 'private'], $cacheDirectives);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'user_id' => $owner->id, 'action' => 'service.panel_sso_requested', 'subject_id' => $instanceId,
        ]);
        Http::assertSent(fn ($request) => $request['action'] === 'GetSSOUrl'
            && $request['params']['service_id'] === $instanceId
            && $request['api_key'] === 'server-secret');
    }
}
