<?php
namespace Tests\Feature;

use Tests\TestCase;

final class SecurityHeadersTest extends TestCase
{
    public function test_html_response_has_matching_nonce_and_security_headers(): void
    {
        $response=$this->get('/login');
        $response->assertOk()->assertHeader('X-Content-Type-Options','nosniff')->assertHeader('X-Frame-Options','DENY');
        $policy=(string)$response->headers->get('Content-Security-Policy');
        preg_match("~script-src[^;]*'nonce-([^']+)'~",$policy,$matches);
        self::assertNotEmpty($matches[1] ?? null);
        self::assertStringContainsString('nonce="'.$matches[1].'"',$response->getContent());
        self::assertStringNotContainsString("script-src 'self' 'unsafe-inline'",$policy);
    }

    public function test_remote_https_images_are_limited_to_portal_cms_and_admin_email_preview_pages(): void
    {
        $portal = (string)$this->get('/hotspot/preview/classic-blue')->headers->get('Content-Security-Policy');
        self::assertStringContainsString("img-src 'self' data: https:;", $portal);
        $home = (string)$this->get('/')->headers->get('Content-Security-Policy');
        self::assertStringContainsString("img-src 'self' data:;", $home);
        self::assertStringNotContainsString("img-src 'self' data: https:", $home);

        $admin = $this->get('/admin')->assertOk();
        self::assertStringContainsString("img-src 'self' data: https:", (string)$admin->headers->get('Content-Security-Policy'));
    }
}
