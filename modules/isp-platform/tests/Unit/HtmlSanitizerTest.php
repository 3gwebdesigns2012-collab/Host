<?php

namespace Tests\Unit;

use App\Support\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

final class HtmlSanitizerTest extends TestCase
{
    public function test_article_images_always_have_an_alt_attribute(): void
    {
        $clean = HtmlSanitizer::clean('<p>Illustration:</p><img src="/og/cms/guide-image.svg">');
        preg_match_all('/<img\b[^>]*>/i', $clean, $images);
        foreach ($images[0] as $image) {
            $this->assertMatchesRegularExpression('/\balt\s*=/i', $image);
        }
        if (class_exists(\DOMDocument::class)) {
            $this->assertStringContainsString('alt="Article image"', $clean);
        } else {
            $this->assertSame([], $images[0]);
        }
    }
}
