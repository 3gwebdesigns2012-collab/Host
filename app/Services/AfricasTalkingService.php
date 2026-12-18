<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Services\Sms\SmsManager;

/**
 * Backwards-compatible wrapper so legacy callers route through the admin-selected
 * active SMS gateway (Vertext or Africa's Talking) and log every SMS in `sms_logs`.
 */
class AfricasTalkingService
{
    public function __construct(
        protected SmsManager $smsManager,
    ) {}

    public function sendSms(string $phone, string $message, string $type = 'lead_alert', ?int $userId = null): array
    {
        $log = $this->smsManager->sendSingle($phone, $message, $type, $userId);

        return [
            'success' => in_array($log->status, ['sent', 'simulated'], true),
            'provider' => $log->provider,
            'status' => $log->status,
            'log_id' => $log->id,
        ];
    }
}
