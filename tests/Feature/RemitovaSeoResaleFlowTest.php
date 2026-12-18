<?php

namespace Tests\Feature;

use App\Jobs\FulfillPaidSeoOrder;
use App\Jobs\IndexSeoCampaignLinks;
use App\Jobs\RefreshSeoCampaignIndexing;
use App\Models\IntegrationConfig;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\Remitova\BillingService;
use App\Services\Remitova\DataForSeoClient;
use App\Services\Remitova\SeoIndexerManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemitovaSeoResaleFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_seo_report_order_is_invoiced_then_provider_fulfilled_after_full_payment(): void
    {
        Bus::fake();
        $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        PaymentGateway::query()->create([
            'name' => 'Test Pay', 'slug' => 'test-pay', 'provider' => 'test-pay',
            'environment' => 'sandbox', 'is_active' => true, 'is_default' => true,
            'supported_currencies' => ['USD'], 'min_amount' => 0.01, 'max_amount' => 100000,
        ]);
        $customer = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'SEO Customer', 'email' => 'seo-customer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        IntegrationConfig::query()->create([
            'tenant_id' => null, 'provider' => 'dataforseo',
            'secrets' => json_encode(['login' => 'provider-login', 'password' => 'provider-password']),
            'settings' => [], 'is_enabled' => true,
        ]);
        $projectId = DB::table('remitova_seo_projects')->insertGetId([
            'user_id' => $customer->id, 'tenant_id' => $tenantId, 'domain' => 'example.test',
            'settings' => json_encode([]), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $productId = DB::table('remitova_seo_products')->insertGetId([
            'tenant_id' => $tenantId, 'name' => 'Live SERP Report', 'report_type' => 'google_serp', 'description' => 'Live provider-backed Google organic report.',
            'provider_cost_estimate' => 1.00, 'markup_percent' => 100, 'retail_price' => 2.00,
            'currency' => 'USD', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($customer)->post(route('remitova.seo-services.purchase'), [
            'product_id' => $productId, 'project_id' => $projectId,
            'keyword' => 'hosting Nairobi', 'location' => 'Nairobi, Kenya',
        ])->assertRedirect('/invoices')->assertSessionHas('success');

        $seoOrder = DB::table('remitova_seo_orders')->first();
        $invoice = DB::table('remitova_invoices')->where('id', $seoOrder->invoice_id)->first();
        $this->assertSame('awaiting_payment', $seoOrder->status);
        $this->assertSame('due', $invoice->status);
        $this->assertSame(2.0, (float) $invoice->subtotal);

        app(BillingService::class)->recordPayment((int) $invoice->id, (float) $invoice->total, 'test', 'SEO-PAID-001');
        Bus::assertDispatched(FulfillPaidSeoOrder::class, fn ($job) => $job->seoOrderId === (int) $seoOrder->id);
        $this->assertSame('paid', DB::table('remitova_invoices')->where('id', $invoice->id)->value('status'));

        Http::fake(['api.dataforseo.com/*' => Http::response([
            'status_code' => 20000,
            'tasks' => [['result' => [['items' => [
                ['type' => 'organic', 'domain' => 'example.test', 'rank_group' => 4, 'url' => 'https://example.test/page', 'title' => 'Example page', 'description' => 'An SEO test result.'],
                ['type' => 'paid', 'domain' => 'advertiser.test', 'rank_group' => 1, 'url' => 'https://advertiser.test/'],
            ]]]]],
        ], 200)]);
        (new FulfillPaidSeoOrder((int) $seoOrder->id))->handle(app(DataForSeoClient::class));

        $completed = DB::table('remitova_seo_orders')->where('id', $seoOrder->id)->first();
        $this->assertSame('completed', $completed->status);
        $this->assertSame(4, json_decode((string) $completed->result, true)['target_position']);
        $this->assertSame(1, json_decode((string) $completed->result, true)['results_count']);
        $this->assertSame($customer->id, $completed->user_id);
    }
    public function test_paid_backlink_summary_sku_is_fulfilled_and_exposes_only_returned_metrics(): void
    {
        $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        $customer = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Backlink Customer', 'email' => 'backlink-customer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        IntegrationConfig::query()->create([
            'tenant_id' => null, 'provider' => 'dataforseo',
            'secrets' => json_encode(['login' => 'provider-login', 'password' => 'provider-password']),
            'settings' => [], 'is_enabled' => true,
        ]);
        $projectId = DB::table('remitova_seo_projects')->insertGetId([
            'user_id' => $customer->id, 'tenant_id' => $tenantId, 'domain' => 'example.test',
            'settings' => json_encode([]), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $productId = DB::table('remitova_seo_products')->insertGetId([
            'tenant_id' => $tenantId, 'name' => 'Backlink summary', 'report_type' => 'backlink_summary',
            'description' => 'Live backlink summary.', 'provider_cost_estimate' => 1, 'markup_percent' => 100,
            'retail_price' => 2, 'currency' => 'USD', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-BACKLINK-TEST', 'user_id' => $customer->id, 'tenant_id' => $tenantId,
            'status' => 'paid', 'issued_at' => now()->toDateString(), 'due_at' => now()->toDateString(),
            'subtotal' => 2, 'tax_total' => 0, 'total' => 2, 'amount_paid' => 2, 'currency' => 'USD',
            'lines' => json_encode([]), 'immutable_hash' => hash('sha256', '[]'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $seoOrderId = DB::table('remitova_seo_orders')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $customer->id, 'seo_project_id' => $projectId,
            'product_id' => $productId, 'invoice_id' => $invoiceId, 'provider' => 'dataforseo',
            'report_type' => 'backlink_summary', 'status' => 'queued', 'keyword' => '', 'location' => 'Global',
            'currency' => 'USD', 'retail_price' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(['api.dataforseo.com/*' => Http::response([
            'status_code' => 20000,
            'tasks' => [['status_code' => 20000, 'result' => [['items' => [[
                'target' => 'example.test', 'backlinks' => 73, 'referring_domains' => 19,
            ]]]]]],
        ], 200)]);

        (new FulfillPaidSeoOrder($seoOrderId))->handle(app(DataForSeoClient::class));

        $completed = DB::table('remitova_seo_orders')->where('id', $seoOrderId)->first();
        $report = json_decode((string) $completed->result, true);
        $this->assertSame('completed', $completed->status);
        $this->assertSame('google_backlink_summary', $report['type']);
        $this->assertSame(['backlinks' => 73, 'referring_domains' => 19], $report['metrics']);
    }

    public function test_paid_campaign_completion_automatically_submits_recorded_urls_to_configured_indexer(): void
    {
        Bus::fake();
        Http::fake([
            'api.speedyindex.com/v2/task/google/indexer/create' => Http::response([
                'code' => 0, 'task_id' => 'speedy-task-123', 'type' => 'google/indexer',
            ], 200),
            'api.speedyindex.com/v2/task/google/indexer/status' => Http::response([
                'code' => 0, 'result' => [[
                    'id' => 'speedy-task-123', 'size' => 2, 'processed_count' => 2,
                    'indexed_count' => 1, 'is_completed' => true,
                ]],
            ], 200),
            'api.speedyindex.com/v2/task/google/indexer/fullreport' => Http::response([
                'code' => 0, 'result' => [
                    'id' => 'speedy-task-123', 'size' => 2, 'processed_count' => 2,
                    'indexed_links' => [['url' => 'https://publisher.test/article']],
                    'unindexed_links' => [['url' => 'https://another-publisher.test/post', 'error_code' => 404]],
                ],
            ], 200),
        ]);
        $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        PaymentGateway::query()->create([
            'name' => 'Test Pay', 'slug' => 'test-pay', 'provider' => 'test-pay',
            'environment' => 'sandbox', 'is_active' => true, 'is_default' => true,
            'supported_currencies' => ['USD'], 'min_amount' => 0.01, 'max_amount' => 100000,
        ]);
        $customer = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Campaign Customer', 'email' => 'campaign-customer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $admin = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Campaign Admin', 'email' => 'campaign-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin', 'county' => 'Nairobi',
        ]);
        IntegrationConfig::query()->create([
            'tenant_id' => $tenantId, 'provider' => 'speedyindex',
            'secrets' => json_encode(['api_key' => 'speedy-test-key']), 'settings' => [], 'is_enabled' => true,
        ]);
        $projectId = DB::table('remitova_seo_projects')->insertGetId([
            'user_id' => $customer->id, 'tenant_id' => $tenantId, 'domain' => 'example.test',
            'settings' => json_encode([]), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $productId = DB::table('remitova_seo_products')->insertGetId([
            'tenant_id' => $tenantId, 'name' => 'Manual link campaign', 'report_type' => 'manual_link_campaign',
            'description' => 'Manual operator fulfilment.', 'indexer_provider' => 'speedyindex', 'provider_cost_estimate' => 4, 'markup_percent' => 50,
            'retail_price' => 6, 'currency' => 'USD', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($customer)->post(route('remitova.seo-services.purchase'), [
            'product_id' => $productId, 'project_id' => $projectId,
            'target_page' => 'https://example.test/landing',
            'campaign_keywords' => "web hosting\nmanaged hosting",
            'anchor_texts' => "hosting plans\nmanaged web hosting",
        ])->assertRedirect('/invoices');

        $seoOrder = DB::table('remitova_seo_orders')->first();
        $invoice = DB::table('remitova_invoices')->where('id', $seoOrder->invoice_id)->first();
        $invoiceLines = json_decode((string) $invoice->lines, true);
        $request = json_decode((string) $seoOrder->campaign_request, true);
        $this->assertSame('awaiting_payment', $seoOrder->status);
        $this->assertSame(['web hosting', 'managed hosting'], $request['keywords']);
        $this->assertSame('manual_link_campaign', $seoOrder->provider);
        $this->assertStringContainsString('automatic speedyindex URL submission', $invoiceLines[0]['description']);

        app(BillingService::class)->recordPayment((int) $invoice->id, (float) $invoice->total, 'test', 'CAMPAIGN-PAID-001');
        (new FulfillPaidSeoOrder((int) $seoOrder->id))->handle(app(DataForSeoClient::class));
        $this->assertSame('awaiting_provider', DB::table('remitova_seo_orders')->where('id', $seoOrder->id)->value('status'));
        Http::assertNothingSent();

        $this->actingAs($admin)->patch(route('admin.remitova.seo-services.orders.campaign', $seoOrder->id), [
            'status' => 'in_progress', 'provider_reference' => 'MANUAL-123',
        ])->assertSessionHasNoErrors();
        $this->patch(route('admin.remitova.seo-services.orders.campaign', $seoOrder->id), [
            'status' => 'completed', 'delivery_urls_text' => '',
        ])->assertSessionHasErrors('delivery_urls_text');
        $this->assertSame('in_progress', DB::table('remitova_seo_orders')->where('id', $seoOrder->id)->value('status'));
        $this->patch(route('admin.remitova.seo-services.orders.campaign', $seoOrder->id), [
            'status' => 'completed', 'delivery_urls_text' => "https://publisher.test/article\nhttps://another-publisher.test/post",
            'customer_update' => 'Placement details recorded by the operator.',
        ])->assertSessionHasNoErrors();

        $completed = DB::table('remitova_seo_orders')->where('id', $seoOrder->id)->first();
        $report = json_decode((string) $completed->result, true);
        $this->assertSame('completed', $completed->status);
        $this->assertSame('MANUAL-123', $completed->provider_reference);
        $this->assertCount(2, $report['delivered_links']);
        $this->assertNotNull($completed->fulfilled_at);
        $this->assertSame('queued', $completed->indexer_status);
        Bus::assertDispatched(IndexSeoCampaignLinks::class, fn ($job) => $job->seoOrderId === (int) $seoOrder->id);
        (new IndexSeoCampaignLinks((int) $seoOrder->id))->handle(app(SeoIndexerManager::class));
        $indexedOrder = DB::table('remitova_seo_orders')->where('id', $seoOrder->id)->first();
        $this->assertSame('submitted', $indexedOrder->indexer_status);
        $this->assertSame('speedy-task-123', $indexedOrder->indexer_task_id);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://api.speedyindex.com/v2/task/google/indexer/create'
            && $request->hasHeader('Authorization', 'speedy-test-key')
            && $request->data()['urls'] === $report['delivered_links']);
        $this->post(route('admin.remitova.seo-services.orders.indexing-refresh', $seoOrder->id))->assertSessionHasNoErrors();
        Bus::assertDispatched(RefreshSeoCampaignIndexing::class, fn ($job) => $job->seoOrderId === (int) $seoOrder->id);
        (new RefreshSeoCampaignIndexing((int) $seoOrder->id))->handle(app(SeoIndexerManager::class));
        $refreshed = DB::table('remitova_seo_orders')->where('id', $seoOrder->id)->first();
        $indexReport = json_decode((string) $refreshed->indexer_result, true);
        $this->assertSame('completed', $refreshed->indexer_status);
        $this->assertSame(1, $indexReport['indexed_count']);
        $this->assertSame(404, $indexReport['unindexed_links'][0]['error_code']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.speedyindex.com/v2/task/google/indexer/status'
            && $request->data()['task_ids'] === ['speedy-task-123']);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.speedyindex.com/v2/task/google/indexer/fullreport'
            && $request->data()['task_id'] === 'speedy-task-123');
        $this->assertSame(2, DB::table('remitova_audit_logs')->where('action', 'seo_campaign.updated')->count());
        $this->get(route('admin.remitova.seo-services'))->assertOk()
            ->assertSee('Manual campaign request')
            ->assertSee('Admin steps')
            ->assertSee('mark Completed to share them with the customer');
        $this->actingAs($customer)->get(route('remitova.portal.seo'))->assertOk()
            ->assertSee('Recorded delivery')
            ->assertSee('https://publisher.test/article')
            ->assertSee('https://another-publisher.test/post');
    }

    public function test_seo_link_indexer_api_connection_verification_and_submission(): void
    {
        Http::fake(['seolinkindexer.com/api/v1' => Http::sequence()
            ->push(['data' => ['amount' => 20, 'total_credits' => 100, 'used_credits' => 10]], 200)
            ->push(['success' => 'Links submitted successfully!'], 200)
            ->push(['data' => [[
                'id' => 42, 'name' => 'Remitova SEO campaign 42',
                'links' => [['id' => 1, 'batch_id' => 42, 'url' => 'https://publisher.test/post', 'status' => 'indexed', 'indexed_at' => '2026-12-16T10:00:00Z']],
            ]]], 200)]);
        $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        $config = IntegrationConfig::query()->create([
            'tenant_id' => $tenantId, 'provider' => 'seolinkindexer',
            'secrets' => json_encode(['api_key' => 'seo-link-indexer-test-key']), 'settings' => [], 'is_enabled' => false,
        ]);
        $manager = app(SeoIndexerManager::class);
        $manager->verify('seolinkindexer', $tenantId);
        $config->is_enabled = true;
        $config->save();

        $result = $manager->submit('seolinkindexer', $tenantId, 42, ['https://publisher.test/post']);

        $this->assertSame('accepted', $result['submission_status']);
        $this->assertSame(1, $result['url_count']);
        $status = $manager->refresh('seolinkindexer', $tenantId, 42, null);
        $this->assertSame('completed', $status['state']);
        $this->assertSame('indexed', $status['links'][0]['status']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://seolinkindexer.com/api/v1'
            && ($request->data()['action'] ?? null) === 'url-submit'
            && ($request->data()['key'] ?? null) === 'seo-link-indexer-test-key'
            && ($request->data()['links'] ?? null) === 'https://publisher.test/post');
        Http::assertSent(fn ($request) => $request->url() === 'https://seolinkindexer.com/api/v1'
            && ($request->data()['action'] ?? null) === 'indexing-list');
    }

}
