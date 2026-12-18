<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Contracts\KycProviderInterface;

class ManualKycService implements KycProviderInterface
{
    public function name(): string
    {
        return 'manual_kyc';
    }

    public function verifyOrganization(array $payload): array
    {
        $kraPin = strtoupper(trim((string) ($payload['kra_pin'] ?? '')));
        $validPin = (bool) preg_match('/^[AP]\d{9}[A-Z]$/', $kraPin);

        return [
            'status' => $validPin ? 'pending_admin_review' : 'invalid_format',
            'kra_pin_valid_format' => $validPin,
            'message' => $validPin
                ? 'KRA PIN format validated. Queued for admin verification on iTax & eCitizen.'
                : 'Expected KRA PIN format: P051234567A or A001234567B.',
        ];
    }
}
