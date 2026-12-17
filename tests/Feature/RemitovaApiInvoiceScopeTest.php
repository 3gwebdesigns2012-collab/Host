<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RemitovaApiInvoiceScopeTest extends TestCase
{
    use RefreshDatabase;

    private function credential(User $user, array $scopes, string $identifier): array
    {
        $secret = 'test-secret-'.$identifier;
        DB::table('remitova_api_credentials')->insert([
            'user_id' => $user->id, 'identifier' => $identifier, 'secret_hash' => Hash::make($secret),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode($scopes), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['X-Remitova-Identifier' => $identifier, 'X-Remitova-Secret' => $secret];
    }

    private function invoice(string $number, User $user, int $tenantId): int
    {
        return DB::table('remitova_invoices')->insertGetId([
            'number' => $number, 'user_id' => $user->id, 'tenant_id' => $tenantId,
            'status' => 'due', 'issued_at' => now()->toDateString(), 'due_at' => now()->addDays(14)->toDateString(),
            'subtotal' => 100, 'tax_total' => 16, 'total' => 116, 'amount_paid' => 20,
            'currency' => 'KES', 'lines' => json_encode([['description' => 'Hosting', 'amount' => 100]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_client_api_key_reads_only_its_own_invoices_and_requires_invoice_scope(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $client = User::query()->create(['tenant_id' => $tenantId, 'name' => 'API Client', 'email' => 'api-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $other = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Other Client', 'email' => 'api-other@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $ownInvoice = $this->invoice('INV-API-OWN', $client, $tenantId);
        $otherInvoice = $this->invoice('INV-API-OTHER', $other, $tenantId);
        $headers = $this->credential($client, ['invoices:read'], 'api-client-invoice-key');

        $this->withHeaders($headers)->getJson('/api/v1/remitova/invoices')
            ->assertOk()->assertJsonPath('data.data.0.number', 'INV-API-OWN')
            ->assertJsonMissing(['number' => 'INV-API-OTHER']);
        $this->withHeaders($headers)->getJson('/api/v1/remitova/invoices/'.$ownInvoice)
            ->assertOk()->assertJsonPath('data.number', 'INV-API-OWN')->assertJsonPath('data.balance_due', 96);
        $this->withHeaders($headers)->getJson('/api/v1/remitova/invoices/'.$otherInvoice)->assertNotFound();

        $withoutInvoiceScope = $this->credential($client, ['clients:read'], 'api-client-no-invoice-scope');
        $this->withHeaders($withoutInvoiceScope)->getJson('/api/v1/remitova/invoices')->assertForbidden();
    }

    public function test_tenant_admin_invoice_client_and_transaction_reads_do_not_cross_tenant(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $otherTenant = Tenant::query()->create([
            'name' => 'API Other Tenant', 'slug' => 'api-other-tenant', 'country_code' => 'KE',
            'country_name' => 'Kenya', 'primary_domain' => 'api-other.example.test', 'status' => 'active',
        ]);
        $admin = User::query()->create(['tenant_id' => $tenantId, 'name' => 'API Admin', 'email' => 'api-admin@example.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
        $client = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Local Client', 'email' => 'local-api@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $otherClient = User::query()->create(['tenant_id' => $otherTenant->id, 'name' => 'Remote Client', 'email' => 'remote-api@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $localInvoice = $this->invoice('INV-API-LOCAL', $client, $tenantId);
        $remoteInvoice = $this->invoice('INV-API-REMOTE', $otherClient, $otherTenant->id);
        DB::table('remitova_transactions')->insert([
            ['user_id' => $client->id, 'invoice_id' => $localInvoice, 'gateway' => 'test', 'gateway_reference' => 'API-LOCAL-TX', 'status' => 'completed', 'amount' => 20, 'currency' => 'KES', 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $otherClient->id, 'invoice_id' => $remoteInvoice, 'gateway' => 'test', 'gateway_reference' => 'API-REMOTE-TX', 'status' => 'completed', 'amount' => 20, 'currency' => 'KES', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $headers = $this->credential($admin, ['invoices:read', 'transactions:read', 'clients:read'], 'api-tenant-admin-key');

        $this->withHeaders($headers)->getJson('/api/v1/remitova/invoices')->assertOk()
            ->assertJsonFragment(['number' => 'INV-API-LOCAL'])->assertJsonMissing(['number' => 'INV-API-REMOTE']);
        $this->withHeaders($headers)->getJson('/api/v1/remitova/invoices/'.$remoteInvoice)->assertNotFound();
        $this->withHeaders($headers)->getJson('/api/v1/remitova/clients/'.$otherClient->id)->assertNotFound();
        $this->withHeaders($headers)->getJson('/api/v1/remitova/transactions')->assertOk()
            ->assertJsonFragment(['gateway_reference' => 'API-LOCAL-TX'])->assertJsonMissing(['gateway_reference' => 'API-REMOTE-TX']);
        $localTransactionId = (int) DB::table('remitova_transactions')->where('gateway_reference', 'API-LOCAL-TX')->value('id');
        $this->withHeaders($headers)->getJson('/api/v1/remitova/transactions?client_id='.$client->id.'&invoice_id='.$localInvoice.'&transaction_id='.$localTransactionId.'&transid=API-LOCAL-TX&per_page=1')
            ->assertOk()->assertJsonPath('data.data.0.gateway_reference', 'API-LOCAL-TX')
            ->assertJsonCount(1, 'data.data');
        $this->withHeaders($headers)->getJson('/api/v1/remitova/transactions?client_id='.$otherClient->id)
            ->assertOk()->assertJsonCount(0, 'data.data');
        $this->withHeaders($headers)->getJson('/api/v1/remitova/transactions?per_page=0')->assertUnprocessable();
    }
}
