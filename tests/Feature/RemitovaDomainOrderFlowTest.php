<?php

namespace Tests\Feature;

use App\Jobs\ProvisionPaidDomainOrder;
use App\Models\IntegrationConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemitovaDomainOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_available_domain_order_creates_a_customer_invoice_and_waits_for_payment_and_registrar_confirmation(): void
    {
        $client = User::query()->create([
            'name' => 'Domain Client', 'email' => 'domain-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        DB::table('remitova_domain_pricing')->insert([
            'tld' => 'com', 'currency' => 'KES', 'registration_price' => 1200,
            'renewal_price' => 1500, 'transfer_price' => 1000, 'min_years' => 1,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(['https://rdap.org/domain/example-remitova.com' => Http::response([], 404)]);

        $this->actingAs($client)->post('/domains/request', [
            'domain' => 'example-remitova.com', 'customer_note' => 'Please register for our company.',
            'registrant_name' => 'Remitova Test Client', 'registrant_email' => $client->email,
            'registrant_phone' => '+254700000000', 'registrant_address' => '1 Test Street',
            'registrant_city' => 'Nairobi', 'registrant_postal_code' => '00100', 'registrant_country' => 'KE',
        ])->assertRedirect('/invoices')->assertSessionHas('success');

        $request = DB::table('remitova_domain_requests')->where('domain', 'example-remitova.com')->first();
        $this->assertNotNull($request);
        $this->assertSame('pending', $request->status);
        $this->assertNotNull($request->order_id);
        $this->assertNotNull($request->invoice_id);
        $this->assertDatabaseHas('remitova_invoices', [
            'id' => $request->invoice_id, 'user_id' => $client->id,
            'total' => 1200, 'currency' => 'KES', 'status' => 'due',
        ]);
        $this->assertDatabaseHas('remitova_orders', ['id' => $request->order_id, 'user_id' => $client->id, 'status' => 'pending']);
        $this->assertDatabaseMissing('remitova_domains', ['domain' => 'example-remitova.com']);
    }

    public function test_paid_domain_is_registered_through_the_enabled_custom_json_adapter_and_contact_data_is_encrypted(): void
    {
        $client = User::query()->create([
            'name' => 'Registrar Client', 'email' => 'registrar-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        DB::table('remitova_domain_pricing')->insert([
            'tld' => 'com', 'currency' => 'KES', 'registration_price' => 1200,
            'renewal_price' => 1500, 'transfer_price' => 1000, 'min_years' => 1,
            'registrar_provider' => 'custom_api', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(['https://rdap.org/domain/auto-remitova.com' => Http::response([], 404)]);
        $this->actingAs($client)->post('/domains/request', [
            'domain' => 'auto-remitova.com', 'registrant_name' => 'Registrar Client',
            'registrant_email' => $client->email, 'registrant_phone' => '+254700000001',
            'registrant_address' => '1 Registrar Road', 'registrant_city' => 'Nairobi',
            'registrant_postal_code' => '00100', 'registrant_country' => 'KE',
        ])->assertRedirect('/invoices');

        $request = DB::table('remitova_domain_requests')->where('domain', 'auto-remitova.com')->first();
        $this->assertNotNull($request);
        $this->assertStringNotContainsString('Registrar Client', (string) $request->registrant_contact);
        DB::table('remitova_invoices')->where('id', $request->invoice_id)->update(['status' => 'paid', 'amount_paid' => 1200]);
        DB::table('remitova_domain_requests')->where('id', $request->id)->update(['status' => 'paid']);
        IntegrationConfig::query()->create([
            'provider' => 'custom_registrar', 'secrets' => json_encode(['api_key' => 'test-registrar-key']),
            'settings' => ['base_url' => 'https://registrar.example.test/api', 'registrar_name' => 'Test Registrar'],
            'is_enabled' => true,
        ]);
        Http::fake(['https://registrar.example.test/api' => Http::sequence()
            ->push(['status' => 'success', 'data' => [['tld' => 'com']]])
            ->push([
                'status' => 'success', 'message' => 'Registration accepted',
                'data' => ['registrar_reference' => 'REG-123', 'expires_at' => now()->addYearNoOverflow()->toDateString()],
            ])]);
        $registrar = app(\App\Services\Remitova\CustomApiRegistrar::class);
        $this->assertTrue($registrar->testConnection()['ok']);

        (new ProvisionPaidDomainOrder((int) $request->order_id))->handle($registrar);

        $this->assertDatabaseHas('remitova_domain_requests', ['id' => $request->id, 'status' => 'registered']);
        $this->assertDatabaseHas('remitova_domains', [
            'domain' => 'auto-remitova.com', 'registrar' => 'Test Registrar', 'registrar_reference' => 'REG-123', 'status' => 'active',
        ]);
        $this->assertDatabaseHas('remitova_orders', ['id' => $request->order_id, 'status' => 'active']);
        Http::assertSent(fn ($outbound) => $outbound->method() === 'POST'
            && $outbound['api_key'] === 'test-registrar-key'
            && $outbound['action'] === 'RegisterDomain'
            && $outbound['params']['contactdetails']['name'] === 'Registrar Client'
            && isset($outbound['params']['idempotency_key']));
    }
}
