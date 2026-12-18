<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * WHMCS-parity action API (`/api.php`): identifier + secret authentication and
 * the core localAPI-style commands (GetClientsDetails, GetTransactions,
 * AddOrder with idempotency, OpenTicket, SendEmail).
 */
class RemitovaActionApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::setValue('api.action_identifier', 'test-identifier', 'api_credentials', 'string');
        Setting::setValue('api.action_secret', 'test-secret-value', 'api_credentials', 'string');
        Setting::setValue('api.action_ip_allowlist', '', 'api_credentials', 'string');
        Setting::clearCache();
    }

    private function authParams(array $extra = []): array
    {
        return array_merge([
            'identifier' => 'test-identifier',
            'secret' => 'test-secret-value',
        ], $extra);
    }

    public function test_rejects_wrong_credentials_with_a_whmcs_shaped_error(): void
    {
        $response = $this->postJson('/api.php', [
            'action' => 'GetClients',
            'identifier' => 'wrong',
            'secret' => 'wrong',
        ]);

        $response->assertOk()
            ->assertJsonPath('result', 'error')
            ->assertJsonPath('errorcode', 'authentication');
    }

    public function test_rejects_unknown_actions(): void
    {
        $response = $this->postJson('/api.php', $this->authParams(['action' => 'TotallyBogusAction']));

        $response->assertOk()
            ->assertJsonPath('result', 'error')
            ->assertJsonPath('errorcode', 'invalidaction');
    }

    public function test_get_clients_details_returns_the_requested_client(): void
    {
        $seedId = DB::table('users')->insertGetId([
            'name' => 'Action Api Client',
            'email' => 'action.api.client@example.test',
            'password' => bcrypt('ClientPass!2026'),
            'role' => 'user',
            'phone' => '+254722000111',
            'county' => 'Nairobi',
            'is_verified' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson('/api.php', $this->authParams([
            'action' => 'GetClientsDetails',
            'clientid' => $seedId,
        ]));

        $response->assertOk()
            ->assertJsonPath('result', 'success')
            ->assertJsonPath('client.id', $seedId)
            ->assertJsonPath('client.email', 'action.api.client@example.test')
            ->assertJsonPath('client.fullname', 'Action Api Client');
    }

    public function test_get_transactions_lists_gateway_transactions(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Tx Client',
            'email' => 'tx.client@example.test',
            'password' => bcrypt('ClientPass!2026'),
            'role' => 'user',
            'county' => 'Nairobi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('remitova_transactions')->insert([
            'user_id' => $userId,
            'invoice_id' => null,
            'gateway' => 'mpesa',
            'gateway_reference' => 'SDF2KL9X10',
            'status' => 'completed',
            'amount' => 1500.00,
            'currency' => 'KES',
            'metadata' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson('/api.php', $this->authParams([
            'action' => 'GetTransactions',
            'clientid' => $userId,
        ]));

        $response->assertOk()
            ->assertJsonPath('result', 'success')
            ->assertJsonPath('totalresults', 1)
            ->assertJsonPath('transactions.0.gateway', 'mpesa')
            ->assertJsonPath('transactions.0.status', 'completed');
    }

    public function test_add_order_is_idempotent_for_repeat_requests(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Order Client',
            'email' => 'order.client@example.test',
            'password' => bcrypt('ClientPass!2026'),
            'role' => 'user',
            'county' => 'Nairobi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $packageId = DB::table('service_packages')->insertGetId([
            'name' => 'Action API Shared Hosting',
            'slug' => 'action-api-shared-hosting',
            'package_type' => 'service',
            'price' => 49.00,
            'currency' => 'USD',
            'billing_cycle' => 'monthly',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = $this->authParams([
            'action' => 'AddOrder',
            'clientid' => $userId,
            'packageid' => $packageId,
            'idempotencykey' => 'idem-order-0001',
        ]);

        $first = $this->postJson('/api.php', $payload);
        $first->assertOk()
            ->assertJsonPath('result', 'success')
            ->assertJsonPath('status', 'pending');

        $second = $this->postJson('/api.php', $payload);
        $second->assertOk()
            ->assertJsonPath('result', 'success')
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('orderid', $first->json('orderid'));

        $this->assertSame(1, DB::table('remitova_orders')
            ->where('api_idempotency_key', 'idem-order-0001')
            ->count());
    }

    public function test_open_ticket_creates_a_support_ticket(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Ticket Client',
            'email' => 'ticket.client@example.test',
            'password' => bcrypt('ClientPass!2026'),
            'role' => 'user',
            'county' => 'Nairobi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson('/api.php', $this->authParams([
            'action' => 'OpenTicket',
            'userid' => $userId,
            'subject' => 'API-created billing question',
            'message' => 'Please explain the March invoice line items.',
        ]));

        $response->assertOk()
            ->assertJsonPath('result', 'success')
            ->assertJsonPath('status', 'open');

        $ticket = DB::table('remitova_tickets')->where('id', $response->json('ticketid'))->first();
        $this->assertNotNull($ticket);
        $this->assertSame('API-created billing question', $ticket->subject);
        $this->assertSame('open', $ticket->status);
        $this->assertStringContainsString('March invoice', (string) $ticket->messages);
    }

    public function test_send_email_delivers_through_the_configured_mailer(): void
    {
        // phpunit.xml pins MAIL_MAILER=array, so no network send occurs here.
        $userId = DB::table('users')->insertGetId([
            'name' => 'Mail Client',
            'email' => 'mail.client@example.test',
            'password' => bcrypt('ClientPass!2026'),
            'role' => 'user',
            'county' => 'Nairobi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson('/api.php', $this->authParams([
            'action' => 'SendEmail',
            'clientid' => $userId,
            'subject' => 'Your invoice is ready',
            'message' => 'Hello from the Remitova action API.',
        ]));

        $response->assertOk()
            ->assertJsonPath('result', 'success')
            ->assertJsonPath('email', 'mail.client@example.test');
    }
}
