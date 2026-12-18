<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Unit;

use App\Models\SecurityAuditLog;
use App\Support\HtmlSanitizer;
use App\Support\SsrfGuard;
use PHPUnit\Framework\TestCase;

class SecurityAndSanitizerUnitTest extends TestCase
{
    public function test_ssrf_guard_allows_public_https_urls(): void
    {
        $this->assertTrue(SsrfGuard::isSafeExternalUrl('https://open.er-api.com/v6/latest/KES'));
        $this->assertTrue(SsrfGuard::isSafeExternalUrl('https://api.paystack.co/transaction/verify/ref123'));
        $this->assertTrue(SsrfGuard::isSafeExternalUrl('https://graph.facebook.com:443/v20.0/12345/messages'));
    }

    public function test_ssrf_guard_blocks_internal_private_metadata_and_bad_schemes(): void
    {
        $blocked = [
            '',
            'http://open.er-api.com/v6/latest/KES',
            'file:///etc/passwd',
            'gopher://127.0.0.1:6379/_INFO',
            'https://localhost/admin',
            'https://sub.localhost/api',
            'https://127.0.0.1/secret',
            'https://0.0.0.0/',
            'https://[::1]/secret',
            'https://169.254.169.254/latest/meta-data/',
            'https://metadata.google.internal/computeMetadata/v1/',
            'https://10.0.0.1/internal',
            'https://172.16.5.4/internal',
            'https://192.168.1.1/router',
            'https://db.internal/dump',
            'https://printer.local/status',
            'https://user:pass@api.example.com/v1',
            'https://api.example.com:6379/',
            "https://api.example.com/v1\r\nX-Injected: 1",
        ];

        foreach ($blocked as $url) {
            $this->assertFalse(SsrfGuard::isSafeExternalUrl($url), "Expected SsrfGuard to block: {$url}");
        }
    }

    public function test_html_sanitizer_strips_xss_vectors_and_keeps_safe_markup(): void
    {
        $dirty = '<p>Hello <strong>World</strong></p><script>alert(1)</script><img src=x onerror="alert(2)"><a href="javascript:alert(3)">click</a>';
        $clean = HtmlSanitizer::clean($dirty);

        $this->assertStringContainsString('Hello', $clean);
        $this->assertStringContainsString('<strong>World</strong>', $clean);
        $this->assertStringNotContainsString('<script', strtolower($clean));
        $this->assertStringNotContainsString('onerror', strtolower($clean));
        $this->assertStringNotContainsString('javascript:', strtolower($clean));
    }

    public function test_html_sanitizer_keeps_safe_inline_blog_images_and_normalises_relative_src(): void
    {
        $dirty = '<figure class="image"><img src="/uploads/blog/hero.jpg" alt="Team" width="800" height="450"><figcaption>Team at work</figcaption></figure>'
            .'<p><img src="images/chart.png" alt="Chart"></p>'
            .'<p><img src="https://cdn.example.com/pic.jpg" alt="CDN"></p>'
            .'<p><img src="//cdn.example.com/proto.jpg" alt="Proto"></p>';

        $clean = HtmlSanitizer::clean($dirty);

        $this->assertStringContainsString('<img src="/uploads/blog/hero.jpg"', $clean);
        $this->assertStringContainsString('<figure class="image">', $clean);
        $this->assertStringContainsString('<figcaption>Team at work</figcaption>', $clean);
        $this->assertStringContainsString('<img src="/images/chart.png"', $clean);
        $this->assertStringContainsString('src="https://cdn.example.com/pic.jpg"', $clean);
        $this->assertStringContainsString('src="//cdn.example.com/proto.jpg"', $clean);
        $this->assertStringNotContainsString('src="images/chart.png"', $clean);
    }

    public function test_html_sanitizer_drops_inline_images_with_dangerous_or_missing_src(): void
    {
        $dirty = '<p><img src="javascript:alert(1)" alt="x"></p>'
            .'<p><img src="data:text/html;base64,PHNjcmlwdD4=" alt="y"></p>'
            .'<p><img alt="no source at all"></p>';

        $clean = HtmlSanitizer::clean($dirty);

        $this->assertStringNotContainsString('<img', $clean);
        $this->assertStringNotContainsString('javascript:', strtolower($clean));
        $this->assertStringNotContainsString('data:text/html', strtolower($clean));
    }

    public function test_csv_safe_neutralizes_spreadsheet_formula_injection(): void
    {
        $this->assertStringStartsWith("'", SecurityAuditLog::csvSafe('=CMD()'));
        $this->assertStringStartsWith("'", SecurityAuditLog::csvSafe('+1+1'));
        $this->assertStringStartsWith("'", SecurityAuditLog::csvSafe('-2+3'));
        $this->assertStringStartsWith("'", SecurityAuditLog::csvSafe('@SUM(A1:A2)'));
        $this->assertSame('Safe log message', SecurityAuditLog::csvSafe('Safe log message'));
    }
}
