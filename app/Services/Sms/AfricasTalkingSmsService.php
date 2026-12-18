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

class AfricasTalkingSmsService implements SmsProviderInterface
{
    public function driverName(): string
    {
        return 'africastalking';
    }

    protected function username(): string
    {
        return trim((string) Setting::getValue('sms.at_username', config('services.africastalking.username', 'sandbox')));
    }

    protected function apiKey(): string
    {
        return trim((string) Setting::getValue('sms.at_api_key', config('services.africastalking.api_key', '')));
    }

    protected function senderId(): string
    {
        return trim((string) Setting::getValue('sms.at_sender_id', config('services.africastalking.sender_id', '')));
    }

    protected function endpoint(): string
    {
        return $this->username() === 'sandbox'
            ? 'https://api.sandbox.africastalking.com/version1/messaging'
            : 'https://api.africastalking.com/version1/messaging';
    }

    protected function normalizeE164(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone));
        if (str_starts_with($digits, '0')) {
            return '+254'.substr($digits, 1);
        }
        if (str_starts_with($digits, '254')) {
            return '+'.$digits;
        }

        return '+'.$digits;
    }

    public function sendSingle(string $to, string $message): array
    {
        return $this->dispatch([$to], $message);
    }

    public function sendBulk(array $recipients, string $message, ?string $campaign = null): array
    {
        return $this->dispatch($recipients, $message);
    }

    protected function dispatch(array $recipients, string $message): array
    {
        $endpoint = $this->endpoint();
        $apiKey = $this->apiKey();
        $formatted = array_values(array_unique(array_filter(array_map(
            fn (string $r): string => $this->normalizeE164($r),
            $recipients
        ))));

        if ($apiKey === '') {
            return [
                'success' => true,
                'status' => 'simulated',
                'endpoint' => $endpoint,
                'http_status' => 201,
                'message_id' => 'AT-SIM-'.strtoupper(substr(md5(microtime()), 0, 10)),
                'cost' => 0.0,
                'error' => null,
                'raw' => ['simulated' => true, 'to' => $formatted],
            ];
        }

        try {
            $payload = [
                'username' => $this->username(),
                'to' => implode(',', $formatted),
                'message' => $message,
            ];
            if ($this->senderId() !== '') {
                $payload['from'] = $this->senderId();
            }

            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(10)
                ->withHeaders([
                    'apiKey' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->post($endpoint, $payload);

            $json = $response->json() ?? [];
            $ok = $response->successful();
            $firstRecipient = $json['SMSMessageData']['Recipients'][0] ?? [];

            return [
                'success' => $ok,
                'status' => $ok ? 'sent' : 'failed',
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'message_id' => (string) ($firstRecipient['messageId'] ?? ''),
                'cost' => isset($firstRecipient['cost']) ? (float) preg_replace('/[^0-9.]/', '', (string) $firstRecipient['cost']) : null,
                'error' => $ok ? null : (string) ($json['SMSMessageData']['Message'] ?? 'HTTP '.$response->status()),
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
                'raw' => ['exception' => $e->getMessage()],
            ];
        }
    }

    public function checkBalance(): array
    {
        $apiKey = $this->apiKey();
        $username = $this->username();

        if ($apiKey === '') {
            return [
                'success' => false,
                'provider' => 'africastalking',
                'balance' => null,
                'currency' => 'KES',
                'units' => null,
                'message' => "Africa's Talking API key not configured yet.",
                'raw' => [],
            ];
        }

        $url = $username === 'sandbox'
            ? 'https://api.sandbox.africastalking.com/version1/user'
            : 'https://api.africastalking.com/version1/user';

        try {
            $response = Http::connectTimeout(3)
                ->timeout(8)
                ->withHeaders(['apiKey' => $apiKey, 'Accept' => 'application/json'])
                ->get($url, ['username' => $username]);

            $json = $response->json() ?? [];

            // AT returns the balance in several shapes depending on app/account type:
            //   {"UserData": {"balance": "KES 12,345.67"}}
            //   {"data": {"balance": "KES 12,345.67"}}
            //   {"UserData": {"balance": 12345.67}}
            $raw = $json['UserData']['balance']
                ?? $json['data']['balance']
                ?? $json['balance']
                ?? null;

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'provider' => 'africastalking',
                    'balance' => null,
                    'currency' => 'KES',
                    'units' => null,
                    'message' => 'Africa\'s Talking returned HTTP '.$response->status()
                        .($response->status() === 401 || $response->status() === 403
                            ? ' — check the API key belongs to username "'.$username.'".'
                            : '.'),
                    'raw' => is_array($json) ? $json : [],
                ];
            }

            if ($raw === null) {
                return [
                    'success' => false,
                    'provider' => 'africastalking',
                    'balance' => null,
                    'currency' => 'KES',
                    'units' => null,
                    'message' => 'Connected, but Africa\'s Talking did not return a balance value.',
                    'raw' => is_array($json) ? $json : [],
                ];
            }

            // The value is a *string* like "KES 12,345.67" — strip the currency prefix.
            $stringBalance = trim((string) $raw);
            $currency = 'KES';
            if (preg_match('/^([A-Z]{3})\s*/', $stringBalance, $m)) {
                $currency = $m[1];
                $stringBalance = trim(substr($stringBalance, strlen($m[0])));
            }
            $numeric = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $stringBalance));

            return [
                'success' => true,
                'provider' => 'africastalking',
                'balance' => $stringBalance !== '' ? $stringBalance : '0.00',
                'currency' => $currency,
                'units' => $numeric !== '' ? (float) $numeric : 0.0,
                'message' => "Fetched live balance from Africa's Talking (username: {$username}).",
                'raw' => is_array($json) ? $json : [],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'provider' => 'africastalking',
                'balance' => null,
                'currency' => 'KES',
                'units' => null,
                'message' => 'Could not reach Africa\'s Talking: '.$e->getMessage(),
                'raw' => [],
            ];
        }
    }
}
