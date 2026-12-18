<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemitovaApiOrderIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function apiHeaders(User $user, string $identifier): array
    {
        $secret = 'order-api-secret-'.$identifier;
        DB::table('remitova_api_credentials')->insert([
            'user_id' => $user->id, 'identifier' => $identifier, 'secret_hash' => Hash::make($secret),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode(['orders:write']), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['X-Remitova-Identifier' => $identifier, 'X-Remitova-Secret' => $secret];
    }

    public function test_api_order_retry_returns_original_order_without_duplicate_invoice_or_instance(): void
    {
        Mail::fake();
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        DB::table('tenants')->where('id', $tenantId)->update(['default_currency' => 'KES', 'country_code' => 'KE']);
        $client = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'API Order Client', 'email' => 'api-order-client@example.test',
            'password' => bcrypt('StrongPass#2026'), 'role' => 'user', 'status' => 'active',
        ]);
        $headers = $this->apiHeaders($client, 'api-order-'.Str::lower(Str::random(8)));
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'API Test Package', 'slug' => 'api-test-package-'.Str::lower(Str::random(8)),
            'package_type' => 'service', 'price' => '2500.00', 'currency' => 'KES',
            'billing_cycle' => 'monthly', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = (string) Str::uuid();
        $payload = [
            'package_id' => $packageId, 'details' => ['region' => 'Nairobi', 'setup' => ['ssl' => true]],
            'domain' => 'api-order.example.test', 'idempotency_key' => $key,
        ];

        $first = $this->withHeaders($headers)->postJson('/api/v1/remitova/orders', $payload)
            ->assertCreated()->assertJsonPath('status', 'pending');
        $orderId = $first->json('id');

        $this->withHeaders(array_merge($headers, ['Idempotency-Key' => $key]))->postJson('/api/v1/remitova/orders', [
            'domain' => 'API-ORDER.EXAMPLE.TEST',
            'details' => ['setup' => ['ssl' => true], 'region' => 'Nairobi'],
            'package_id' => (string) $packageId,
        ])->assertOk()->assertJsonPath('replayed', true)
            ->assertJsonPath('id', $orderId)
            ->assertJsonPath('invoice_id', $first->json('invoice_id'))
            ->assertJsonPath('service_instance_id', $first->json('service_instance_id'));

        $this->assertSame(1, DB::table('remitova_orders')->where('api_idempotency_key', $key)->count());
        $this->assertSame(1, DB::table('remitova_invoices')->where('order_id', $orderId)->count());
        $this->assertSame(1, DB::table('remitova_service_instances')->where('order_id', $orderId)->count());
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'api.order_created')->where('subject_id', $orderId)->count());

        $this->withHeaders($headers)->postJson('/api/v1/remitova/orders', [
            'package_id' => $packageId, 'details' => ['region' => 'Mombasa'], 'idempotency_key' => $key,
        ])->assertStatus(409);
        $this->assertSame(1, DB::table('remitova_orders')->where('user_id', $client->id)->count());
    }

    public function test_api_order_requires_a_uuid_idempotency_key(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $client = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'API Missing Key Client', 'email' => 'api-missing-key@example.test',
            'password' => bcrypt('StrongPass#2026'), 'role' => 'user', 'status' => 'active',
        ]);
        $headers = $this->apiHeaders($client, 'api-no-key-'.Str::lower(Str::random(8)));

        $this->withHeaders($headers)->postJson('/api/v1/remitova/orders', ['service_id' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
    }
}
