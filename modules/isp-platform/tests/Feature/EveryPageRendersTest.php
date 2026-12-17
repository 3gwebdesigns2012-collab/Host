<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every Blade page must compile and render. API tests stay green while a page shell is broken: a stray
 * "{{" inside an inline script (Blade turns it into a PHP echo) took the live platform console down with
 * "Unclosed '{' does not match ')'" although nothing else failed. Each page is rendered without a token —
 * the console shells are static HTML that fetch their data from the API in the browser.
 */
final class EveryPageRendersTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string}> */
    public static function pages(): array
    {
        return [
            'home' => ['/'],
            'services' => ['/services'],
            'packages' => ['/packages'],
            'pricing' => ['/pricing'],
            'features' => ['/features'],
            'billing' => ['/billing'],
            'about' => ['/about'],
            'contact' => ['/contact'],
            'faq' => ['/faq'],
            'support' => ['/support'],
            'privacy' => ['/privacy'],
            'terms' => ['/terms'],
            'login' => ['/login'],
            'register' => ['/register'],
            'verify' => ['/verify'],
            'forgot password' => ['/forgot-password'],
            'reseller dashboard' => ['/dashboard'],
            'reseller radius page' => ['/reseller/radius'],
            'reseller access page' => ['/reseller/access'],
            'reseller team page' => ['/reseller/team'],
            'reseller tickets page' => ['/reseller/tickets'],
            'reseller portal design page' => ['/reseller/portaldesign'],
            'reseller sms tools page' => ['/reseller/smstools'],
            'client dashboard' => ['/client/dashboard'],
            'client billing' => ['/client/billing'],
            'platform console' => ['/admin'],
            'platform console login' => ['/admin/login'],
            'platform console two-factor' => ['/admin/mfa'],
            'two-factor challenge' => ['/mfa'],
            'two-factor recovery' => ['/recover-2fa'],
            'HTML sitemap' => ['/sitemap'],
            'security settings' => ['/security'],
            'platform status page' => ['/status'],
            'knowledge base' => ['/kb'],
            'changelog' => ['/changelog'],
            'public blog' => ['/blog'],
        ];
    }

    #[DataProvider('pages')]
    public function test_page_compiles_and_renders(string $path): void
    {
        // Exceptions are re-thrown so a Blade/PHP compile error is reported verbatim instead of "received 500".
        $this->withoutExceptionHandling();
        $response = $this->get($path);
        $html = (string) $response->getContent();
        self::assertSame(200, $response->getStatusCode(), "GET {$path}");
        self::assertStringContainsString('<html', $html);
        self::assertStringNotContainsString('<?php', $html, "GET {$path}: uncompiled Blade output");
    }
}
