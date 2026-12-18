<?php

namespace Tests\Feature;

use Tests\TestCase;

final class LegacyRouteCompatibilityTest extends TestCase
{
    public function test_every_menu_tab_and_service_has_its_own_page(): void
    {
        $home = $this->get('/')->assertOk()->assertSee('site-nav', false)->assertSee('Operator Login');
        self::assertStringNotContainsString('href="#services"', $home->getContent(), 'Menu tabs must link to pages, not anchors.');
        self::assertStringNotContainsString('href="#packages"', $home->getContent());
        self::assertStringContainsString('href="/services"', $home->getContent());
        foreach (['/services', '/packages', '/pricing', '/features', '/billing', '/about', '/contact', '/faq', '/support'] as $path) {
            $this->get($path)->assertOk()->assertSee('site-nav', false)->assertSee('Operator Login');
        }
        // RemitOva sells internet billing: every billing service has its own page (slugs from SiteMenu).
        foreach (\App\Support\SiteMenu::SERVICES as $service) {
            $this->get('/services/' . $service['slug'])->assertOk()->assertSee($service['title']);
        }
        // Former consumer-internet service pages resolve to the services list instead of 404.
        foreach (['internet-access', 'online-billing', 'network-monitoring', 'technical-support', 'business-solutions', 'wifi-hotspots', 'fiber-internet'] as $slug) {
            $this->get('/services/' . $slug)->assertRedirect('/services');
        }
        // Billing packages come from platform_plans (seeded): one page per package; former consumer plans redirect.
        foreach (['starter', 'growth', 'enterprise'] as $slug) {
            $this->get('/packages/' . $slug)->assertOk();
        }
        foreach (['home', 'business', 'hotspot'] as $slug) {
            $this->get('/packages/' . $slug)->assertRedirect('/packages');
        }
        $this->get('/services/does-not-exist')->assertNotFound();
        $this->get('/packages/does-not-exist')->assertNotFound();
    }

    public function test_legacy_reseller_and_admin_urls_resolve_to_laravel_consoles(): void
    {
        foreach ([
            '/reseller/dashboard' => '/dashboard',
            '/reseller/settings' => '/security',
            '/reseller/profile' => '/security',
        ] as $path => $expectedPath) {
            $response = $this->get($path);
            self::assertTrue($response->isRedirect(), "Legacy reseller route {$path} returned HTTP {$response->getStatusCode()}.");
            self::assertSame($expectedPath, parse_url($response->headers->get('Location'), PHP_URL_PATH));
        }
        // The legacy section URLs are now dedicated console pages (12.05) instead of redirects to the long page.
        foreach (['routers', 'themes', 'packages', 'gateways', 'sms', 'customers', 'reports', 'billing'] as $section) {
            $response = $this->get('/reseller/'.$section);
            self::assertSame(200, $response->getStatusCode(), "Legacy reseller route /reseller/{$section} is a console page.");
            $html = (string)$response->getContent();
            self::assertMatchesRegularExpression('/<body\b[^>]*\bdata-console-section="'.preg_quote($section, '/').'"/', $html);
            self::assertStringContainsString('<nav class="dashbar sections"', $html);
            self::assertStringContainsString('href="/reseller/'.$section.'" class="active" aria-current="page"', $html);
        }

        foreach ([
            '/admin/dashboard', '/admin/resellers', '/admin/reseller-plans',
            '/admin/sms', '/admin/sms-settings', '/admin/gateways', '/admin/themes',
            '/admin/revenue', '/admin/audit-log', '/admin/fraud', '/admin/settings', '/admin/users',
        ] as $path) {
            $response = $this->get($path);
            self::assertTrue($response->isRedirect(), "Legacy admin route {$path} returned HTTP {$response->getStatusCode()}.");
            self::assertSame('/admin', parse_url($response->headers->get('Location'), PHP_URL_PATH));
        }
    }

    public function test_legal_pages_are_available_as_laravel_views(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Privacy Policy');
        $this->get('/terms')->assertOk()->assertSee('Terms of Service');
    }
}
