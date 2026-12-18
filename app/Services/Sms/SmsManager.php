<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services\Sms;

use App\Contracts\SmsProviderInterface;
use App\Models\Setting;
use App\Models\SmsLog;

/**
 * Central SMS gateway router.
 *
 * Reads the admin-selected active sender (`vertext` or `africastalking`) from the `settings` table
 * and persists EVERY outbound SMS into `sms_logs` for safety & legal compliance.
 * OTP messages ALWAYS use the single-recipient endpoint (never bulk).
 */
class SmsManager
{
    public function __construct(
        protected VertextSmsService $vertext,
        protected AfricasTalkingSmsService $africasTalking,
        protected TwilioSmsService $twilio,
    ) {}

    public function activeProviderName(): string
    {
        $configured = strtolower(trim((string) Setting::getValue('sms.active_provider', 'vertext')));

        return in_array($configured, ['vertext', 'africastalking'], true) ? $configured : 'vertext';
    }

    public function provider(?string $name = null): SmsProviderInterface
    {
        $target = strtolower((string) ($name ?: $this->activeProviderName()));

        return match ($target) {
            'africastalking' => $this->africasTalking,
            'twilio' => $this->twilio,
            default => $this->vertext,
        };
    }

    /**
     * Send an SMS to ONE recipient and record it in `sms_logs`.
     * Used for OTP verification, single admin messages, and lead notifications.
     */
    public function sendSingle(
        string $to,
        string $message,
        string $type = 'single',
        ?int $userId = null,
        ?int $sentBy = null,
        ?string $overrideProvider = null
    ): SmsLog {
        $driver = $this->provider($overrideProvider);
        $result = $driver->sendSingle($to, $message);

        // Optional smart global multi-provider router failover (20 global SMS providers ranked by balance, country & telco)
        if (! $result['success'] && Setting::getValue('sms.smart_router_enabled', false)) {
            $smartLog = app(\App\Services\SmartMessagingRouterService::class)->send('sms', $to, $message, $type);
            if (in_array($smartLog->status, ['sent', 'simulated'], true)) {
                return SmsLog::query()->create([
                    'user_id' => $userId,
                    'sent_by' => $sentBy ?? auth()->id(),
                    'recipient_phone' => trim($to),
                    'message' => $message,
                    'type' => $type,
                    'campaign' => null,
                    'provider' => (string) ($smartLog->provider_slug ?: 'smart_router'),
                    'endpoint' => 'smart_router',
                    'status' => $smartLog->status === 'sent' ? 'sent' : 'queued',
                    'provider_message_id' => $smartLog->provider_message_id,
                    'http_status' => $smartLog->http_status ?? 200,
                    'cost' => $smartLog->cost_charged,
                    'currency' => $smartLog->currency ?: 'USD',
                    'error_message' => null,
                    'provider_response' => ['routing_reason' => $smartLog->routing_reason],
                    'ip_address' => request()?->ip(),
                ]);
            }
        }

        // Optional Twilio fallback if enabled and primary failed
        if (! $result['success'] && Setting::getValue('sms.twilio_fallback_enabled', false)) {
            $fallbackResult = $this->twilio->sendSingle($to, $message);
            if ($fallbackResult['success']) {
                $driver = $this->twilio;
                $result = $fallbackResult;
            }
        }

        return SmsLog::query()->create([
            'user_id' => $userId,
            'sent_by' => $sentBy ?? auth()->id(),
            'recipient_phone' => trim($to),
            'message' => $message,
            'type' => $type,
            'campaign' => null,
            'provider' => $driver->driverName(),
            'endpoint' => $result['endpoint'] ?? null,
            'status' => $result['status'] ?? 'failed',
            'provider_message_id' => ($result['message_id'] ?? '') !== '' ? $result['message_id'] : null,
            'http_status' => $result['http_status'] ?? null,
            'cost' => $result['cost'] ?? null,
            'currency' => 'KES',
            'error_message' => $result['error'] ?? null,
            'provider_response' => $result['raw'] ?? [],
            'ip_address' => request()?->ip(),
        ]);
    }

    /**
     * Send a bulk campaign SMS to multiple recipients and log one audit row per recipient.
     *
     * @param  array<int, string>  $recipients
     * @return array{provider:string,result:array,logs:array<int, SmsLog>}
     */
    public function sendBulk(
        array $recipients,
        string $message,
        ?string $campaign = null,
        ?int $sentBy = null,
        ?string $overrideProvider = null
    ): array {
        $cleaned = array_values(array_unique(array_filter(array_map(
            static fn (string $r): string => trim($r),
            $recipients
        ))));

        $driver = $this->provider($overrideProvider);
        $result = $driver->sendBulk($cleaned, $message, $campaign);
        $perCost = (isset($result['cost']) && $result['cost'] !== null && count($cleaned) > 0)
            ? round((float) $result['cost'] / count($cleaned), 4)
            : null;

        $logs = [];
        foreach ($cleaned as $phone) {
            $logs[] = SmsLog::query()->create([
                'user_id' => null,
                'sent_by' => $sentBy ?? auth()->id(),
                'recipient_phone' => $phone,
                'message' => $message,
                'type' => 'bulk',
                'campaign' => $campaign ?: 'Bulk Campaign',
                'provider' => $driver->driverName(),
                'endpoint' => $result['endpoint'] ?? null,
                'status' => $result['status'] ?? 'failed',
                'provider_message_id' => ($result['message_id'] ?? '') !== '' ? $result['message_id'] : null,
                'http_status' => $result['http_status'] ?? null,
                'cost' => $perCost,
                'currency' => 'KES',
                'error_message' => $result['error'] ?? null,
                'provider_response' => $result['raw'] ?? [],
                'ip_address' => request()?->ip(),
            ]);
        }

        return [
            'provider' => $driver->driverName(),
            'result' => $result,
            'logs' => $logs,
        ];
    }

    public function checkBalance(?string $provider = null): array
    {
        return $this->provider($provider)->checkBalance();
    }

    /**
     * Evaluate whether the active SMS gateway currently has enough live credit balance
     * to dispatch a phone OTP before attempting SMS delivery.
     *
     * @return array{has_balance:bool,units:?float,balance:?string,provider:string,reason:?string,unverified?:bool}
     */
    public function hasAvailableBalance(float $minUnits = 1.0, ?string $provider = null): array
    {
        $active = $provider ?: $this->activeProviderName();

        // Allow admin manual override / cached testing balance when configured
        $override = Setting::getValue('sms.balance_override_mode', 'live'); // live|force_available|force_empty
        if ($override === 'force_available') {
            return [
                'has_balance' => true,
                'units' => 999.0,
                'balance' => '999 (Admin override)',
                'provider' => $active,
                'reason' => null,
            ];
        }
        if ($override === 'force_empty') {
            return [
                'has_balance' => false,
                'units' => 0.0,
                'balance' => '0 (Admin override)',
                'provider' => $active,
                'reason' => 'insufficient_sms_balance',
            ];
        }

        $res = $this->checkBalance($active);
        if (! ($res['success'] ?? false)) {
            // A balance we could not READ is not the same thing as a balance we
            // know to be ZERO. Treating them alike silently downgraded every SMS
            // OTP to email, which looked like "SMS is broken" while the gateway
            // was actually fine. Let the send be attempted; the provider returns
            // an explicit "insufficient credit" error if the account really is
            // empty, and that is logged against the message.
            return [
                'has_balance' => true,
                'units' => null,
                'balance' => null,
                'provider' => $active,
                'reason' => 'sms_balance_unreadable_send_attempted',
                'unverified' => true,
            ];
        }

        $units = $res['units'] ?? null;
        if ($units === null && isset($res['balance'])) {
            $numeric = preg_replace('/[^0-9.\-]/', '', (string) $res['balance']);
            $units = is_numeric($numeric) ? (float) $numeric : null;
        }

        $sufficient = $units !== null && $units >= $minUnits;

        return [
            'has_balance' => $sufficient,
            'units' => $units,
            'balance' => $res['balance'] !== null ? (string) $res['balance'] : '0',
            'provider' => $active,
            'reason' => $sufficient ? null : 'insufficient_sms_balance',
        ];
    }
}
