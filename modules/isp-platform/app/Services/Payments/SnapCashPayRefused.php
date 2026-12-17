<?php
namespace App\Services\Payments;

use RuntimeException;

/**
 * SnapCashPay answered a write with 2xx but the object already says the network refused it
 * (a collection that is `failed` on creation). Nothing was sent, so the caller must not
 * report a prompt as pending. SnapCashPayClient::explainFailure() treats it as definitive.
 */
final class SnapCashPayRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $reference = '')
    {
        parent::__construct($reason);
    }
}
