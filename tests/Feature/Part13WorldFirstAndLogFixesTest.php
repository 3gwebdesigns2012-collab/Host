<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression coverage for paginated Remitova sitemaps and retired automotive endpoints.
 */
class Part13WorldFirstAndLogFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_index_is_a_sitemapindex_not_a_giant_urlset(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $body = $response->getContent();

        $this->assertStringContainsString('<sitemapindex', $body);
        $this->assertStringNotContainsString('<urlset', $body);
        $this->assertLessThanOrEqual(50, substr_count($body, '<sitemap>'), 'Index must reference at most 50 child sitemaps.');
    }

    public function test_active_sitemap_pages_carry_at_most_fifty_urls(): void
    {
        foreach ([
            '/sitemap-pages-1.xml',
            '/sitemap-services-1.xml',
            '/sitemap-blog-1.xml',
            '/sitemap-cms-1.xml',
            '/sitemap-images-1.xml',
        ] as $path) {
            $response = $this->get($path);
            $response->assertOk();
            $this->assertLessThanOrEqual(
                50,
                substr_count($response->getContent(), '<url>'),
                "{$path} must not exceed 50 <url> entries."
            );
        }

        foreach (['/sitemap-cars-1.xml', '/sitemap-dealers-1.xml'] as $legacyPath) {
            $legacy = $this->get($legacyPath)->assertRedirect();
            $this->assertSame('/sitemap.xml', parse_url((string) $legacy->headers->get('Location'), PHP_URL_PATH));
        }
    }

    public function test_retired_world_first_and_vehicle_roi_routes_redirect_to_service_catalogue(): void
    {
        $this->get('/world-first')->assertRedirect('/services');
        $this->get('/world-first/parts')->assertRedirect('/services');
        $this->get('/world-first/commercial-roi')->assertRedirect('/services');
    }
}
