<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Contracts;

interface ImageEnhancerInterface
{
    public function name(): string;

    public function enhance(string $imageUrl, string $mode = 'upscale'): array;
}
