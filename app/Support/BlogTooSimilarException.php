<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace App\Support;

use RuntimeException;

/**
 * Thrown when generated or submitted blog content is at/above the 0.99
 * similarity threshold against an existing published post.
 */
class BlogTooSimilarException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly float $similarity = 1.0,
        public readonly ?string $matchedTitle = null,
    ) {
        parent::__construct($message);
    }
}
