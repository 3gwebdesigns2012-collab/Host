<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace App\Support;

use App\Models\BlogPost;
use Throwable;

/**
 * Generation-time near-duplicate guard for blog articles.
 *
 * The published-article duplicate detector (BlogDuplicateDetector) silently
 * unpublishes exact/near matches at a 0.62 Jaccard threshold. This guard is the
 * stricter generation gate: anything at or above 0.99 similarity to an existing
 * post must be REJECTED or REGENERATED before it is ever written.
 */
class BlogGenerationGuard
{
    /** Reject/regenerate anything at or above this similarity to an existing post. */
    public const SIMILARITY_THRESHOLD = 0.99;

    /** Attempts a generateUnique() callback may make before giving up. */
    public const DEFAULT_MAX_ATTEMPTS = 5;

    /**
     * Similarity between two texts in [0, 1] using normalized similar_text.
     */
    public static function similarity(string $a, string $b): float
    {
        $left = BlogDuplicateDetector::normalize($a);
        $right = BlogDuplicateDetector::normalize($b);

        if ($left === '' || $right === '') {
            return 0.0;
        }

        if ($left === $right) {
            return 1.0;
        }

        $percent = 0.0;
        similar_text($left, $right, $percent);

        return max(0.0, min(1.0, $percent / 100));
    }

    /**
     * Highest similarity of the candidate against any existing published post.
     *
     * @return array{post_id: int|null, title: string|null, similarity: float}
     */
    public static function mostSimilar(string $title, string $content, ?int $excludeId = null, ?int $tenantId = null): array
    {
        $best = ['post_id' => null, 'title' => null, 'similarity' => 0.0];

        try {
            $query = BlogPost::query()->published();
            if ($excludeId !== null) {
                $query->whereKeyNot($excludeId);
            }
            if ($tenantId !== null) {
                $query->where(function ($q) use ($tenantId) {
                    $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId);
                });
            }

            foreach ($query->get(['id', 'title', 'content']) as $post) {
                $score = max(
                    self::similarity($content, (string) $post->content),
                    self::similarity($title, (string) $post->title),
                );

                if ($score > $best['similarity']) {
                    $best = [
                        'post_id' => (int) $post->id,
                        'title' => (string) $post->title,
                        'similarity' => $score,
                    ];
                }
            }
        } catch (Throwable) {
            // Table missing (fresh install) — treat as no existing posts.
        }

        return $best;
    }

    public static function isTooSimilar(string $title, string $content, ?int $excludeId = null, ?int $tenantId = null, float $threshold = self::SIMILARITY_THRESHOLD): bool
    {
        return self::mostSimilar($title, $content, $excludeId, $tenantId)['similarity'] >= $threshold;
    }

    /**
     * Reject content at/above the threshold by throwing BlogTooSimilarException.
     */
    public static function assertFresh(string $title, string $content, ?int $excludeId = null, ?int $tenantId = null, float $threshold = self::SIMILARITY_THRESHOLD): void
    {
        $match = self::mostSimilar($title, $content, $excludeId, $tenantId);

        if ($match['similarity'] >= $threshold) {
            throw new BlogTooSimilarException(
                sprintf(
                    'Content is %.2f%% similar to an existing post and was rejected (threshold %.0f%%).',
                    $match['similarity'] * 100,
                    $threshold * 100,
                ),
                $match['similarity'],
                $match['title'],
            );
        }
    }

    /**
     * Run a content generator until it produces a fresh article.
     *
     * The callback receives a 1-based attempt number and must return an array
     * with 'title' and 'content' keys. Attempts whose similarity to an existing
     * post is >= 0.99 are regenerated; after $maxAttempts fresh attempts the
     * guard rejects by throwing BlogTooSimilarException.
     *
     * @param  callable(int): array{title: string, content: string}  $generator
     * @return array{title: string, content: string, attempts: int}
     *
     * @throws BlogTooSimilarException
     */
    public static function generateUnique(callable $generator, ?int $excludeId = null, ?int $tenantId = null, int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS, float $threshold = self::SIMILARITY_THRESHOLD): array
    {
        $last = null;

        for ($attempt = 1; $attempt <= max(1, $maxAttempts); $attempt++) {
            $candidate = $generator($attempt);
            $title = (string) ($candidate['title'] ?? '');
            $content = (string) ($candidate['content'] ?? '');
            $last = ['title' => $title, 'content' => $content];

            $match = self::mostSimilar($title, $content, $excludeId, $tenantId);
            if ($match['similarity'] < $threshold) {
                return $last + ['attempts' => $attempt];
            }
        }

        throw new BlogTooSimilarException(
            sprintf(
                'Generator produced content at/above %.0f%% similarity after %d attempts; rejected.',
                $threshold * 100,
                max(1, $maxAttempts),
            ),
            $last !== null ? self::mostSimilar($last['title'], $last['content'], $excludeId, $tenantId)['similarity'] : 1.0,
            $last['title'] ?? null,
        );
    }
}
