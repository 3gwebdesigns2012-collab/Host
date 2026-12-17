<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Contracts;

interface KycProviderInterface
{
    public function name(): string;

    public function verifyOrganization(array $payload): array;
}
