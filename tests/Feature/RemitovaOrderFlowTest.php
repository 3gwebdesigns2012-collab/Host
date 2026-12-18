<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ProvisionPaidDomainOrder;
use App\Jobs\ProvisionPaidHostingOrder;
use App\Models\Setting;
use App\Models\User;
use App\Services\Orders\EntitlementService;
use App\Services\Orders\FulfillmentService;
use App\Services\Orders\OrderLifecycle;
use App\Services\Orders\OrderNumber;
use App\Services\Remitova\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Order flow, recording and post-payment visibility backbone:
 * tables, validated state machine with history + audit, fulfillment ledger
 * with backoff/dead-letter, entitlements, client area and customer-scoped API.
 */
class RemitovaOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeClient(string $email): User
    {
        return User::query()->create([
            'tenant_id' => 1, 'name' => 'Order Flow Client', 'email' => $email,
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
    }

    private function makeOrder(User $client, string $status = 'pending', string $number = ''): int
    {
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => $number !== '' ? $number : OrderNumber::next(),
            'user_id' => $client->id, 'tenant_id' => 1, 'status' => $status,
            'subtotal' => 10, 'tax_total' => 0, 'total' => 10, 'currency' => 'USD',
            'details' => json_encode(['type' => 'hosting']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_order_items')->insert([
            'order_id' => $orderId, 'description' => 'Standard flow line item',
            'product_type' => 'service', 'quantity' => 1,
            'unit_price' => 10, 'amount' => 10, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        OrderLifecycle::recordCreated($orderId, $status, 'customer', $client->id, $client->email);

        return $orderId;
    }

    public function test_order_flow_tables_and_columns_exist(): void
    {
        $schema = DB::getSchemaBuilder();
        $this->assertTrue($schema->hasTable('remitova_order_items'));
        $this->assertTrue($schema->hasTable('remitova_order_status_history'));
        $this->assertTrue($schema->hasTable('remitova_order_fulfillments'));
        $this->assertTrue($schema->hasTable('remitova_entitlements'));
        $this->assertTrue($schema->hasColumn('remitova_orders', 'paid_at'));
        $this->assertTrue($schema->hasColumn('remitova_orders', 'activated_at'));
        $this->assertTrue($schema->hasColumn('remitova_orders', 'cancelled_at'));
        $this->assertTrue($schema->hasColumn('remitova_orders', 'source'));
    }

    public function test_transitions_write_history_and_audit_with_actor_and_reason(): void
    {
        $client = $this->makeClient('lifecycle@example.test');
        $orderId = $this->makeOrder($client);

        OrderLifecycle::transition($orderId, 'paid', 'gateway', null, 'Payment captured', ['reference' => 'TX-1']);
        OrderLifecycle::transition($orderId, 'processing', 'system', null, 'Fulfillment queued');
        OrderLifecycle::transition($orderId, 'active', 'cron', null, 'Provisioned');

        $this->assertDatabaseHas('remitova_orders', ['id' => $orderId, 'status' => 'active']);
        $this->assertNotNull(DB::table('remitova_orders')->where('id', $orderId)->value('paid_at'));
        $this->assertNotNull(DB::table('remitova_orders')->where('id', $orderId)->value('activated_at'));

        $history = DB::table('remitova_order_status_history')->where('order_id', $orderId)->orderBy('id')->get();
        $this->assertSame(['pending', 'paid', 'processing', 'active'], $history->pluck('to_status')->all());
        $this->assertSame('gateway', $history[1]->actor_type);
        $this->assertSame('Payment captured', $history[1]->reason);
        $this->assertNotNull($history[1]->metadata);

        $audits = DB::table('remitova_audit_logs')
            ->where('subject_type', 'order')->where('subject_id', $orderId)
            ->where('action', 'order.status_changed')->count();
        $this->assertSame(3, $audits);
    }

    public function test_invalid_and_terminal_transitions_are_rejected(): void
    {
        $client = $this->makeClient('lifecycle2@example.test');
        $orderId = $this->makeOrder($client, 'pending');

        $this->expectException(RuntimeException::class);
        try {
            OrderLifecycle::transition($orderId, 'active', 'system', null, 'skip the queue');
        } finally {
            // Terminal states never reopen.
            DB::table('remitova_orders')->where('id', $orderId)->update(['status' => 'cancelled']);
            OrderLifecycle::recordCreated($orderId, 'cancelled', 'customer', $client->id);
            $this->assertFalse(OrderLifecycle::tryTransition($orderId, 'pending', 'system'));
            $this->assertTrue(OrderLifecycle::isTerminal('cancelled'));
            $this->assertTrue(OrderLifecycle::isTerminal('refunded'));
            $this->assertTrue(OrderLifecycle::isTerminal('terminated'));
        }
    }

    public function test_order_numbers_follow_the_ord_year_sequence_format_and_stay_unique(): void
    {
        $client = $this->makeClient('ordernum@example.test');
        $orderId = $this->makeOrder($client); // allocates and persists sequence #1
        $first = (string) DB::table('remitova_orders')->where('id', $orderId)->value('number');
        $second = OrderNumber::next();

        $this->assertMatchesRegularExpression('/^ORD-\d{4}-\d{6}$/', $first);
        $this->assertNotSame($first, $second);
        $this->assertSame(2, substr_count($first, '-'));
        $this->assertDoesNotMatchRegularExpression('/^ORD-\d{4}-000000$/', $first);
    }

    public function test_payment_marks_order_paid_then_processing_and_begins_idempotent_fulfillment(): void
    {
        $client = $this->makeClient('pay-order@example.test');
        $orderId = $this->makeOrder($client, 'pending');
        $instanceId = DB::table('remitova_service_instances')->insertGetId([
            'tenant_id' => 1, 'user_id' => $client->id, 'order_id' => $orderId,
            'name' => 'Flow test instance', 'status' => 'pending',
            'billing_cycle' => 'monthly', 'amount' => 10, 'currency' => 'USD',
            'configuration' => json_encode(['type' => 'hosting']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $flowLines = [['description' => 'Flow test instance', 'quantity' => 1, 'unit_price' => 10, 'amount' => 10, 'currency' => 'USD']];
        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-FLOW-'.strtoupper(bin2hex(random_bytes(4))),
            'user_id' => $client->id, 'tenant_id' => 1, 'order_id' => $orderId,
            'service_instance_id' => $instanceId, 'status' => 'due',
            'issued_at' => now()->toDateString(), 'due_at' => now()->addDays(7)->toDateString(),
            'subtotal' => 10, 'tax_total' => 0, 'total' => 10, 'amount_paid' => 0,
            'currency' => 'USD', 'lines' => json_encode($flowLines),
            'immutable_hash' => hash('sha256', json_encode($flowLines)),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($client);
        app(BillingService::class)->recordPayment($invoiceId, 10, 'test', 'FLOW-TX-'.strtoupper(bin2hex(random_bytes(3))));

        $order = DB::table('remitova_orders')->where('id', $orderId)->first();
        $this->assertSame('processing', $order->status);
        $this->assertNotNull($order->paid_at);

        $toStatuses = DB::table('remitova_order_status_history')->where('order_id', $orderId)->pluck('to_status')->all();
        $this->assertContains('paid', $toStatuses);
        $this->assertContains('processing', $toStatuses);

        $fulfillment = DB::table('remitova_order_fulfillments')
            ->where('order_id', $orderId)->where('type', 'hosting_provision')->first();
        $this->assertNotNull($fulfillment);
        // In the sync-queue test environment the afterCommit job runs immediately; with no
        // API-mapped provider package it correctly completes as a manual-queue deferral.
        $this->assertSame('completed', $fulfillment->status);
        $this->assertSame(
            'deferred_manual_queue',
            json_decode((string) $fulfillment->result, true)['outcome'] ?? null
        );

        // Enqueue is idempotent: a second begin reuses the same ledger row.
        $again = FulfillmentService::begin($orderId, 'hosting_provision', 'HostingProvisioner');
        $this->assertSame((int) $fulfillment->id, (int) $again->id);
        $this->assertSame(1, DB::table('remitova_order_fulfillments')->where('order_id', $orderId)->count());
    }

    public function test_fulfillment_backoff_schedule_and_dead_letter_after_five_failures(): void
    {
        $client = $this->makeClient('fulfill@example.test');
        $orderId = $this->makeOrder($client, 'processing');
        FulfillmentService::begin($orderId, 'hosting_provision', 'HostingProvisioner');
        $key = FulfillmentService::keyFor('hosting_provision', $orderId);

        $this->assertSame(60, FulfillmentService::markFailed($key, 'panel timeout'));
        $this->assertSame(300, FulfillmentService::markFailed($key, 'panel timeout'));
        $this->assertSame(1800, FulfillmentService::markFailed($key, 'panel timeout'));
        $this->assertSame(7200, FulfillmentService::markFailed($key, 'panel timeout'));
        $this->assertNull(FulfillmentService::markFailed($key, 'fifth failure'));

        $row = DB::table('remitova_order_fulfillments')->where('idempotency_key', $key)->first();
        $this->assertSame('dead_letter', $row->status);
        $this->assertSame(5, (int) $row->attempts);
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'order.fulfillment_dead_letter', 'subject_type' => 'order_fulfillment']);

        // Admin manual retry resets the row to queued and the job can be re-dispatched.
        $retried = FulfillmentService::retryManually((int) $row->id, null);
        $this->assertSame('queued', $retried->status);

        // Due rows surface to the every-minute retry scheduler.
        DB::table('remitova_order_fulfillments')->where('id', $row->id)->update([
            'status' => 'retrying', 'next_retry_at' => now()->subMinute(),
        ]);
        $due = FulfillmentService::dueForRetry();
        $this->assertTrue($due->contains(fn ($dueRow) => (int) $dueRow->id === (int) $row->id));
    }

    public function test_entitlement_grant_consume_revoke_and_signed_download_tokens(): void
    {
        $client = $this->makeClient('entitle@example.test');
        $orderId = $this->makeOrder($client, 'paid');

        $ent = EntitlementService::grant($client->id, 'download', 'Brand Kit Pack', [
            'order_id' => $orderId, 'tenant_id' => 1,
            'file_path' => 'products/brand-kit.zip', 'quantity' => 2,
        ]);
        $this->assertSame(2.0, EntitlementService::balance($ent));
        $this->assertTrue(EntitlementService::isActive($ent));

        $this->assertTrue(EntitlementService::consume((int) $ent->id));
        $this->assertTrue(EntitlementService::consume((int) $ent->id));
        $this->assertFalse(EntitlementService::consume((int) $ent->id), 'exhausted entitlements must not consume');

        $fresh = DB::table('remitova_entitlements')->where('id', $ent->id)->first();
        $token = EntitlementService::downloadToken($fresh);
        $this->assertTrue(EntitlementService::verifyDownloadToken($fresh, $token));
        $this->assertFalse(EntitlementService::verifyDownloadToken($fresh, 'tampered-token'));

        EntitlementService::revoke((int) $ent->id, 'Refunded');
        $revoked = DB::table('remitova_entitlements')->where('id', $ent->id)->first();
        $this->assertNotNull($revoked->revoked_at);
        $this->assertNull($revoked->license_key);
        $this->assertFalse(EntitlementService::isActive($revoked));
        $this->assertNull(EntitlementService::downloadUrl($revoked), 'revoked entitlements must not produce download links');
    }

    public function test_paid_order_with_digital_line_item_issues_an_entitlement(): void
    {
        $client = $this->makeClient('digital@example.test');
        $orderId = $this->makeOrder($client, 'paid');
        DB::table('remitova_order_items')->insert([
            'order_id' => $orderId, 'description' => 'UI Kit Download',
            'product_type' => 'digital_product', 'quantity' => 1,
            'unit_price' => 19, 'amount' => 19, 'currency' => 'USD',
            'metadata' => json_encode(['download_path' => 'products/ui-kit.zip']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $issued = EntitlementService::issueForPaidOrder($orderId);
        $this->assertCount(1, $issued);
        $this->assertDatabaseHas('remitova_entitlements', [
            'order_id' => $orderId, 'user_id' => $client->id, 'type' => 'download',
            'file_path' => 'products/ui-kit.zip',
        ]);

        // Second call is idempotent (same order + type + name).
        $this->assertCount(1, EntitlementService::issueForPaidOrder($orderId));
    }

    public function test_client_area_orders_show_status_history_and_downloads_page_renders(): void
    {
        $client = $this->makeClient('portal-flow@example.test');
        $orderId = $this->makeOrder($client, 'pending');
        OrderLifecycle::transition($orderId, 'paid', 'gateway', null, 'Portal test payment');
        EntitlementService::grant($client->id, 'download', 'Ebook', [
            'order_id' => $orderId, 'file_path' => 'products/ebook.pdf', 'quantity' => 1,
        ]);

        $this->actingAs($client);
        $this->get('/portal/orders')->assertOk()->assertSee('Status history');

        $this->get('/portal/downloads')->assertOk()
            ->assertSee('Downloads & licenses')
            ->assertSee('Ebook')
            ->assertSee('Download');
    }

    public function test_admin_order_flow_page_lists_orders_and_dead_letters_with_retry(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Flow Admin', 'email' => 'flow-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $client = $this->makeClient('admin-flow@example.test');
        $orderId = $this->makeOrder($client, 'processing');
        FulfillmentService::begin($orderId, 'hosting_provision', 'HostingProvisioner');
        DB::table('remitova_order_fulfillments')->where('order_id', $orderId)->update([
            'status' => 'dead_letter', 'attempts' => 5, 'last_error' => 'registrar refused',
        ]);
        $fulfillmentId = DB::table('remitova_order_fulfillments')->where('order_id', $orderId)->value('id');

        $this->actingAs($admin);
        $this->get('/admin/remitova/orders')->assertOk()
            ->assertSee('Order flow')
            ->assertSee('dead-lettered')
            ->assertSee('registrar refused');

        $this->get('/admin/remitova/orders?order='.$orderId)->assertOk()
            ->assertSee('Status history');

        \Illuminate\Support\Facades\Bus::fake([ProvisionPaidHostingOrder::class]);
        $this->post('/admin/remitova/orders/fulfillments/'.$fulfillmentId.'/retry')
            ->assertRedirect();
        $this->assertDatabaseHas('remitova_order_fulfillments', ['id' => $fulfillmentId, 'status' => 'queued']);
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'order.fulfillment_manual_retry']);
        \Illuminate\Support\Facades\Bus::assertDispatched(ProvisionPaidHostingOrder::class);
    }

    public function test_customer_scoped_action_api_commands_never_cross_clients(): void
    {
        Setting::setValue('api.action_identifier', 'orderflow-id', 'api_credentials', 'string');
        Setting::setValue('api.action_secret', 'orderflow-secret-value', 'api_credentials', 'string');
        Setting::setValue('api.action_ip_allowlist', '', 'api_credentials', 'string');
        Setting::clearCache();

        $clientA = $this->makeClient('api-a@example.test');
        $clientB = $this->makeClient('api-b@example.test');
        $orderA = $this->makeOrder($clientA, 'active');
        $orderB = $this->makeOrder($clientB, 'pending');
        DB::table('remitova_service_instances')->insert([
            'tenant_id' => 1, 'user_id' => $clientA->id, 'order_id' => $orderA,
            'name' => 'API product A', 'status' => 'active', 'billing_cycle' => 'monthly',
            'amount' => 5, 'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('remitova_domains')->insert([
            'tenant_id' => 1, 'user_id' => $clientA->id, 'order_id' => $orderA,
            'domain' => 'client-a.example.test', 'registrar' => 'TestRegistrar',
            'status' => 'active', 'registered_at' => now()->toDateString(),
            'expires_at' => now()->addYear()->toDateString(), 'auto_renew' => true, 'locked' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        EntitlementService::grant($clientA->id, 'license', 'Suite Key', ['order_id' => $orderA, 'quantity' => 1]);

        $auth = ['identifier' => 'orderflow-id', 'secret' => 'orderflow-secret-value'];

        $orders = $this->postJson('/api.php', $auth + ['action' => 'GetOrders', 'clientid' => $clientA->id])->assertOk();
        $orders->assertJsonPath('result', 'success');
        $numbers = array_column($orders->json('orders'), 'ordernumber');
        $this->assertCount(1, $numbers);
        $this->assertSame(
            DB::table('remitova_orders')->where('id', $orderA)->value('number'),
            $numbers[0]
        );

        // Client B cannot read client A's order by id.
        $this->postJson('/api.php', $auth + ['action' => 'GetOrder', 'clientid' => $clientB->id, 'orderid' => $orderA])
            ->assertOk()->assertJsonPath('result', 'error');

        $detail = $this->postJson('/api.php', $auth + ['action' => 'GetOrder', 'clientid' => $clientA->id, 'orderid' => $orderA])
            ->assertOk()->assertJsonPath('result', 'success');
        $this->assertNotEmpty($detail->json('items'));
        $this->assertNotEmpty($detail->json('statushistory'));

        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-API-'.strtoupper(bin2hex(random_bytes(3))), 'user_id' => $clientA->id,
            'tenant_id' => 1, 'order_id' => $orderA, 'status' => 'due',
            'issued_at' => now()->toDateString(), 'due_at' => now()->addDays(7)->toDateString(),
            'subtotal' => 5, 'tax_total' => 0, 'total' => 5, 'amount_paid' => 0, 'currency' => 'USD',
            'lines' => json_encode([['description' => 'API product A', 'quantity' => 1, 'unit_price' => 5, 'amount' => 5, 'currency' => 'USD']]),
            'immutable_hash' => hash('sha256', 'api'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/api.php', $auth + ['action' => 'GetInvoice', 'clientid' => $clientB->id, 'invoiceid' => $invoiceId])
            ->assertOk()->assertJsonPath('result', 'error');
        $this->postJson('/api.php', $auth + ['action' => 'GetInvoice', 'clientid' => $clientA->id, 'invoiceid' => $invoiceId])
            ->assertOk()->assertJsonPath('result', 'success')->assertJsonPath('invoicenum', DB::table('remitova_invoices')->where('id', $invoiceId)->value('number'));

        $products = $this->postJson('/api.php', $auth + ['action' => 'GetClientsProducts', 'clientid' => $clientA->id])->assertOk();
        $this->assertSame('API product A', $products->json('products.0.name'));
        $this->postJson('/api.php', $auth + ['action' => 'GetClientsProducts', 'clientid' => $clientB->id])
            ->assertOk()->assertJsonPath('totalresults', 0);

        $domains = $this->postJson('/api.php', $auth + ['action' => 'GetDomains', 'clientid' => $clientA->id])->assertOk();
        $this->assertSame('client-a.example.test', $domains->json('domains.0.domain'));
        $this->postJson('/api.php', $auth + ['action' => 'GetDomains', 'clientid' => $clientB->id])
            ->assertOk()->assertJsonPath('totalresults', 0);

        $ents = $this->postJson('/api.php', $auth + ['action' => 'GetEntitlements', 'clientid' => $clientA->id])->assertOk();
        $this->assertSame('Suite Key', $ents->json('entitlements.0.name'));
        $this->postJson('/api.php', $auth + ['action' => 'GetEntitlements', 'clientid' => $clientB->id])
            ->assertOk()->assertJsonPath('totalresults', 0);

        // Missing clientid is a hard error for every customer-scoped command.
        foreach (['GetOrders', 'GetClientsProducts', 'GetDomains', 'GetEntitlements'] as $scoped) {
            $this->postJson('/api.php', $auth + ['action' => $scoped])
                ->assertOk()->assertJsonPath('result', 'error');
        }
    }

    public function test_provisioning_jobs_record_fulfillment_outcomes_and_dead_letter_redispatch(): void
    {
        $client = $this->makeClient('jobs-flow@example.test');
        $orderId = $this->makeOrder($client, 'processing');
        // The hosting job only proceeds past its guard when a fully paid invoice exists.
        DB::table('remitova_invoices')->insert([
            'number' => 'INV-JOBS-'.strtoupper(bin2hex(random_bytes(3))),
            'user_id' => $client->id, 'tenant_id' => 1, 'order_id' => $orderId,
            'status' => 'paid', 'issued_at' => now()->toDateString(),
            'due_at' => now()->toDateString(), 'subtotal' => 10, 'tax_total' => 0,
            'total' => 10, 'amount_paid' => 10, 'currency' => 'USD',
            'lines' => json_encode([['description' => 'Standard flow line item', 'quantity' => 1, 'unit_price' => 10, 'amount' => 10, 'currency' => 'USD']]),
            'immutable_hash' => hash('sha256', json_encode([['description' => 'Standard flow line item', 'quantity' => 1, 'unit_price' => 10, 'amount' => 10, 'currency' => 'USD']])),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        FulfillmentService::begin($orderId, 'hosting_provision', 'HostingProvisioner');
        $key = FulfillmentService::keyFor('hosting_provision', $orderId);

        // A job run with nothing eligible completes as a manual-queue deferral.
        (new ProvisionPaidHostingOrder($orderId))->handle(app(\App\Services\Remitova\HostingProvisioner::class));
        $row = DB::table('remitova_order_fulfillments')->where('idempotency_key', $key)->first();
        $this->assertSame('completed', $row->status);
        $this->assertSame('deferred_manual_queue', json_decode((string) $row->result, true)['outcome'] ?? null);

        // Domain job without a claim completes as deferred rather than hanging forever.
        $domainOrderId = $this->makeOrder($client, 'processing');
        FulfillmentService::begin($domainOrderId, 'domain_register', 'CustomApiRegistrar');
        (new ProvisionPaidDomainOrder($domainOrderId))->handle(app(\App\Services\Remitova\CustomApiRegistrar::class));
        $domainRow = DB::table('remitova_order_fulfillments')->where('order_id', $domainOrderId)->first();
        $this->assertSame('completed', $domainRow->status);
    }
}
