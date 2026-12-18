<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use App\Models\CmsPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every published CMS page must serve its own branded og:image card at
 * /og/page/{slug}.jpg (logo watermark + RemitOva name, 1200×630), even when no
 * SeoSetting key exists for it — the CMS title/subtitle drive the card copy.
 */
class OgCmsPageFallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_generated_og_card_is_served_for_a_published_cms_page_without_seo_settings(): void
    {
        CmsPage::query()->create([
            'page_key' => 'og-test-page',
            'slug' => 'og-test-page',
            'title' => 'Fractional CTO Services Kenya',
            'subtitle' => 'Embedded technical leadership for growing teams.',
            'template' => 'default',
            'is_published' => true,
            'is_system' => false,
            'show_in_header' => false,
            'show_in_footer' => false,
            'sort_order' => 900,
        ]);

        $response = $this->get('/og/page/og-test-page.jpg');

        $response->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertGreaterThan(5000, strlen($response->getContent()), 'The og card must be a rendered image.');
        $this->assertStringContainsString('og-page-', (string) $response->headers->get('ETag'));
    }

    public function test_unknown_page_key_falls_back_to_the_branded_default_card(): void
    {
        $response = $this->get('/og/page/definitely-not-a-real-page-key.jpg');

        // The controller renders the default branded card instead of 404ing so
        // every URL can carry an og:image.
        $response->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
    }
}
