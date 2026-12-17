<?php

namespace Tests\Unit;

use App\Support\BlogContentSimilarity;
use PHPUnit\Framework\TestCase;

final class BlogContentSimilarityTest extends TestCase
{
    public function test_similarity_threshold_is_exactly_ninety_percent(): void
    {
        $this->assertSame(58 / 64, BlogContentSimilarity::score('0000000000000000', '0101010101010000'));
        $this->assertSame(57 / 64, BlogContentSimilarity::score('0000000000000000', '0101010101010100'));

        $index = new BlogContentSimilarity();
        $index->add('0000000000000000');
        $this->assertTrue($index->hasNearDuplicate('0101010101010000'));
        $this->assertFalse($index->hasNearDuplicate('0101010101010100'));
    }

    public function test_fingerprint_normalizes_html_and_is_stable(): void
    {
        $plain = 'Kenya router operators should test the gateway before changing a route.';
        $fingerprint = BlogContentSimilarity::fingerprint($plain);
        $this->assertSame(16, strlen($fingerprint));
        $this->assertSame(
            $fingerprint,
            BlogContentSimilarity::fingerprint('<p>Kenya router operators should test the gateway before changing a route.</p>'),
        );
        $this->assertSame(1.0, BlogContentSimilarity::score(
            BlogContentSimilarity::fingerprint($plain),
            BlogContentSimilarity::fingerprint($plain),
        ));
    }
}
