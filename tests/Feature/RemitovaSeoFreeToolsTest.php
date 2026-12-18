<?php

namespace Tests\Feature;

use App\Services\Remitova\SeoFreeTools;
use InvalidArgumentException;
use Tests\TestCase;

class RemitovaSeoFreeToolsTest extends TestCase
{
    public function test_free_tool_catalog_contains_twenty_distinct_utilities(): void
    {
        $this->assertCount(20, app(SeoFreeTools::class)->tools());
        $this->get(route('remitova.seo-tools'))
            ->assertOk()
            ->assertSee('20 free SEO utilities')
            ->assertSee('XML sitemap builder')
            ->assertSee('JSON-LD syntax validator');
    }

    public function test_sitemap_and_campaign_builders_return_escaped_or_valid_urls_without_fetching_them(): void
    {
        $tools = app(SeoFreeTools::class);
        $sitemap = $tools->run('sitemap_builder', ['urls' => "https://example.test/\nhttps://example.test/a?x=1&y=2"]);
        $this->assertStringContainsString('&amp;y=2', $sitemap['output']);
        $this->assertStringNotContainsString('<script>', $sitemap['output']);

        $utm = $tools->run('utm_builder', [
            'page_url' => 'https://example.test/landing', 'keyword' => 'email newsletter',
            'title' => 'summer launch', 'description' => 'q1 promo',
        ]);
        $this->assertStringContainsString('utm_source=email%20newsletter', $utm['output']);
        $this->assertStringContainsString('utm_campaign=q1%20promo', $utm['output']);
    }

    public function test_technical_audits_inspect_only_submitted_html_and_reject_unsafe_url_inputs(): void
    {
        $tools = app(SeoFreeTools::class);
        $audit = $tools->run('image_alt_audit', ['html' => '<img src="/logo.png"><img src="/hero.png" alt="Company team">']);
        $this->assertStringContainsString('Missing alt text', $audit['rows'][0]['value']);
        $this->assertStringContainsString('Alt: Company team', $audit['rows'][1]['value']);

        $this->expectException(InvalidArgumentException::class);
        $tools->run('sitemap_builder', ['urls' => "file:///etc/passwd"]);
    }
}
