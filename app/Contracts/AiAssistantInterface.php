<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Contracts;

interface AiAssistantInterface
{
    public function providerName(): string;

    public function complete(string $prompt, ?string $systemPrompt = null, int $maxTokens = 600): array;
}
