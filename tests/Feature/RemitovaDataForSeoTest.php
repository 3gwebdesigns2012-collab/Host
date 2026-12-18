<?php

namespace Tests\Feature;

use App\Models\IntegrationConfig;
use App\Services\Remitova\DataForSeoClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class RemitovaDataForSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_rank_check_uses_provider_data_and_returns_domain_match_only(): void
    {
        IntegrationConfig::query()->create([
            'tenant_id' => null, 'provider' => 'dataforseo',
            'secrets' => json_encode(['login' => 'account-login', 'password' => 'private-password']),
            'settings' => [], 'is_enabled' => true,
        ]);
        Http::fake(['api.dataforseo.com/*' => Http::response([
            'status_code' => 20000,
            'tasks' => [['result' => [['items' => [
                ['type' => 'organic', 'domain' => 'unrelated.test', 'rank_group' => 2, 'url' => 'https://unrelated.test/'],
                ['type' => 'organic', 'domain' => 'www.example.test', 'rank_group' => 8, 'url' => 'https://www.example.test/page', 'title' => 'Example page'],
            ]]]]],
        ], 200)]);

        $result = app(DataForSeoClient::class)->liveRankings(null, 'example.test', 'test keyword');

        $this->assertSame(8, $result['position']);
        $this->assertSame('test keyword', $result['keyword']);
        $this->assertSame('https://www.example.test/page', $result['result_url']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v3/serp/google/organic/live/advanced')
            && $request['0']['keyword'] === 'test keyword'
            && $request->hasHeader('Authorization'));
    }

    public function test_disabled_provider_cannot_make_live_rank_requests(): void
    {
        IntegrationConfig::query()->create([
            'tenant_id' => null, 'provider' => 'dataforseo',
            'secrets' => json_encode(['login' => 'account-login', 'password' => 'private-password']),
            'settings' => [], 'is_enabled' => false,
        ]);
        $this->expectException(RuntimeException::class);
        app(DataForSeoClient::class)->liveRankings(null, 'example.test', 'test keyword');
    }
    public function test_live_backlink_summary_contains_only_metrics_returned_by_provider(): void
    {
        IntegrationConfig::query()->create([
            'tenant_id' => null, 'provider' => 'dataforseo',
            'secrets' => json_encode(['login' => 'account-login', 'password' => 'private-password']),
            'settings' => [], 'is_enabled' => true,
        ]);
        Http::fake(['api.dataforseo.com/*' => Http::response([
            'status_code' => 20000,
            'tasks' => [['status_code' => 20000, 'result' => [['items' => [[
                'target' => 'example.test', 'backlinks' => 123, 'referring_domains' => 45, 'rank' => 7.2,
            ]]]]]],
        ], 200)]);

        $report = app(DataForSeoClient::class)->liveBacklinkSummary(null, 'example.test');

        $this->assertSame('google_backlink_summary', $report['type']);
        $this->assertSame('example.test', $report['target_domain']);
        $this->assertSame(['backlinks' => 123, 'referring_domains' => 45, 'rank' => 7.2], $report['metrics']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v3/backlinks/summary/live')
            && $request['0']['target'] === 'example.test'
            && $request['0']['include_subdomains'] === true);
    }

}
