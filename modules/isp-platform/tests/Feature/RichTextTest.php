<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TinyMCE 6.8.3 (Community Edition, no API key) on the platform's text areas: the pages that have text boxes
 * ship the loader (public/assets/rich-text.js) and their Content-Security-Policy allows jsDelivr, while
 * every other page keeps the tight policy and downloads nothing.
 */
final class RichTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_consoles_and_public_forms_ship_the_loader_and_allow_jsdelivr(): void
    {
        foreach (['/dashboard', '/admin', '/contact', '/privacy/request'] as $path) {
            $response = $this->get($path);
            $response->assertOk();
            self::assertStringContainsString('assets/rich-text.js', (string) $response->getContent(), $path.' ships the editor loader');
            $policy = (string) $response->headers->get('Content-Security-Policy');
            self::assertMatchesRegularExpression('~script-src[^;]*https://cdn\.jsdelivr\.net~', $policy, $path.' may load the editor');
            self::assertMatchesRegularExpression('~style-src[^;]*https://cdn\.jsdelivr\.net~', $policy, $path.' may load the editor skin');
            self::assertStringNotContainsString("'unsafe-inline'", substr($policy, 0, strpos($policy, 'style-src')), $path.' still has a nonce-only script-src');
        }
        self::assertStringContainsString('<script src="/assets/rich-text.js" defer></script>', (string) $this->get('/dashboard')->getContent());
        self::assertStringContainsString('<script src="/assets/rich-text.js" defer></script>', (string) $this->get('/admin')->getContent());
        // Public forms load the editor only when a visitor first uses a text box.
        self::assertStringContainsString('data-rich-text="lazy"', (string) $this->get('/contact')->getContent());
        self::assertStringContainsString('data-rich-text="lazy"', (string) $this->get('/privacy/request')->getContent());
    }

    public function test_pages_without_text_areas_do_not_allow_jsdelivr(): void
    {
        foreach (['/', '/login', '/privacy', '/terms'] as $path) {
            $response = $this->get($path);
            $response->assertOk();
            self::assertStringNotContainsString('assets/rich-text.js', (string) $response->getContent(), $path.' has no text box');
            self::assertStringNotContainsString('jsdelivr', (string) $response->headers->get('Content-Security-Policy'), $path.' keeps the tight policy');
        }
    }

    public function test_the_loader_pins_tinymce_6_8_3_from_jsdelivr_without_an_api_key(): void
    {
        $js = (string) file_get_contents(public_path('assets/rich-text.js'));
        self::assertStringContainsString("var VERSION = '6.8.3';", $js);
        self::assertStringContainsString("var CDN = 'https://cdn.jsdelivr.net/npm/tinymce@' + VERSION;", $js);
        self::assertStringContainsString("var INTEGRITY = 'sha384-", $js);     // the npm release hash of tinymce.min.js
        self::assertStringContainsString('s.integrity = INTEGRITY;', $js);
        self::assertStringNotContainsString('api_key', $js);
        self::assertStringNotContainsString('license_key', $js);
    }

    public function test_fields_that_must_stay_plain_text_boxes_are_marked(): void
    {
        $dashboard = (string) $this->get('/dashboard')->assertOk()->getContent();
        $admin = (string) $this->get('/admin')->assertOk()->getContent();
        self::assertMatchesRegularExpression('~<textarea[^>]*id="routerScanPaste"[^>]*data-rich="off"~', $dashboard);   // pasted router scan text
        self::assertMatchesRegularExpression('~<textarea[^>]*name="to"[^>]*data-rich="off"~', $dashboard);              // SMS recipients
        self::assertMatchesRegularExpression('~<textarea[^>]*id="pdCss"[^>]*data-rich="off"~', $dashboard);               // CSS
        self::assertMatchesRegularExpression('~<textarea[^>]*id="pdStrings"[^>]*data-rich="off"~', $dashboard);           // key = value lines
        self::assertMatchesRegularExpression('~<textarea[^>]*name="ip_whitelist"[^>]*data-rich="off"~', $dashboard);     // one address per line
        self::assertSame(2, preg_match_all('~<textarea[^>]*name="features"[^>]*data-rich="off"~', $admin), 'plan features are one per line');   // one feature per line
        // The record catalogue marks the three HTML fields (knowledge base, walled garden, portal splash) as rich.
        $catalog = \App\Support\RecordCatalog::all();
        self::assertTrue(($catalog['kb-articles']['fields']['body']['rich'] ?? false) === true);
        self::assertTrue(($catalog['walled-garden']['fields']['body_html']['rich'] ?? false) === true);
        self::assertTrue(($catalog['portal-experience-settings']['fields']['splash_html']['rich'] ?? false) === true);
        self::assertArrayNotHasKey('rich', $catalog['changelogs']['fields']['body']);             // one change per line
    }
}
