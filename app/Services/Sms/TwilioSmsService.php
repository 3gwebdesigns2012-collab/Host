<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services\Sms;

use App\Contracts\SmsProviderInterface;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

class TwilioSmsService implements SmsProviderInterface
{
    public function driverName(): string
    {
        return 'twilio';
    }

    public function sendSingle(string $to, string $message): array
    {
        $sid = trim((string) Setting::getValue('sms.twilio_sid', config('services.twilio.sid', '')));
        $token = trim((string) Setting::getValue('sms.twilio_token', config('services.twilio.token', '')));
        $from = trim((string) Setting::getValue('sms.twilio_from', config('services.twilio.from', '')));
        $endpoint = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";

        if ($sid === '' || $token === '' || $from === '') {
            return [
                'success' => false,
                'status' => 'failed',
                'endpoint' => 'https://api.twilio.com',
                'http_status' => null,
                'message_id' => null,
                'cost' => null,
                'error' => 'Twilio fallback credentials are not configured.',
                'raw' => [],
            ];
        }

        $digits = preg_replace('/\D+/', '', $to);
        $e164 = str_starts_with($digits, '0') ? '+254'.substr($digits, 1) : '+'.$digits;

        try {
            $response = Http::connectTimeout(3)
                ->withBasicAuth($sid, $token)
                ->asForm()
                ->timeout(20)
                ->post($endpoint, [
                    'From' => $from,
                    'To' => $e164,
                    'Body' => $message,
                ]);
            $json = $response->json() ?? [];

            return [
                'success' => $response->successful(),
                'status' => $response->successful() ? 'sent' : 'failed',
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'message_id' => (string) ($json['sid'] ?? ''),
                'cost' => null,
                'error' => $response->successful() ? null : (string) ($json['message'] ?? 'Twilio error'),
                'raw' => is_array($json) ? $json : [],
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'status' => 'failed',
                'endpoint' => $endpoint,
                'http_status' => null,
                'message_id' => null,
                'cost' => null,
                'error' => $e->getMessage(),
                'raw' => [],
            ];
        }
    }

    public function sendBulk(array $recipients, string $message, ?string $campaign = null): array
    {
        $last = ['success' => false, 'status' => 'failed', 'endpoint' => 'twilio', 'http_status' => null, 'message_id' => null, 'cost' => null, 'error' => 'No recipients', 'raw' => []];
        foreach ($recipients as $phone) {
            $last = $this->sendSingle($phone, $message);
        }

        return $last;
    }

    public function checkBalance(): array
    {
        return [
            'success' => false,
            'provider' => 'twilio',
            'balance' => null,
            'currency' => 'USD',
            'units' => null,
            'message' => 'Check balance in Twilio Console.',
            'raw' => [],
        ];
    }
}
