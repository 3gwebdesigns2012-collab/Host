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

/**
 * Vertext Kenya SMS API provider.
 *
 * - Single SMS (incl. OTP): POST https://api.vertext.co.ke/v1/sms/send
 * - Bulk SMS Campaign:      POST https://api.vertext.co.ke/v1/sms/bulk
 * - Account Balance:        GET  https://api.vertext.co.ke/v1/sms/balance
 */
class VertextSmsService implements SmsProviderInterface
{
    public const DEFAULT_BASE_URL = 'https://api.vertext.co.ke/v1';

    public function driverName(): string
    {
        return 'vertext';
    }

    protected function apiKey(): string
    {
        return trim((string) Setting::getValue('sms.vertext_api_key', config('services.vertext.api_key', '')));
    }

    protected function baseUrl(): string
    {
        $url = rtrim(trim((string) Setting::getValue('sms.vertext_base_url', config('services.vertext.base_url', self::DEFAULT_BASE_URL))), '/');

        if ($url === '') {
            return self::DEFAULT_BASE_URL;
        }

        return str_ends_with($url, '/v1') ? $url : $url.'/v1';
    }

    /**
     * Format phone for Vertext Kenya (accepts 07XXXXXXXX / 01XXXXXXXX).
     */
    public function formatKenyanPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone));
        if (str_starts_with($digits, '254') && strlen($digits) === 12) {
            return '0'.substr($digits, 3);
        }
        if (strlen($digits) === 9 && (str_starts_with($digits, '7') || str_starts_with($digits, '1'))) {
            return '0'.$digits;
        }

        return $digits;
    }

    /**
     * Send to ONE recipient via POST /v1/sms/send (mandatory for account OTP codes).
     */
    public function sendSingle(string $to, string $message): array
    {
        $endpoint = $this->baseUrl().'/sms/send';
        $apiKey = $this->apiKey();
        $recipient = $this->formatKenyanPhone($to);

        if ($apiKey === '') {
            return [
                'success' => true,
                'status' => 'simulated',
                'endpoint' => $endpoint,
                'http_status' => 200,
                'message_id' => 'VTX-SIM-'.strtoupper(substr(md5($recipient.microtime()), 0, 10)),
                'cost' => 0.0,
                'error' => null,
                'raw' => [
                    'simulated' => true,
                    'note' => 'Vertext API key not configured yet; configure in Admin → SMS Center or Settings.',
                    'to' => $recipient,
                ],
            ];
        }

        try {
            // asJson() is mandatory here. Passing an array to post() while setting
            // Content-Type: application/json by hand sends a FORM body carrying a
            // JSON header — malformed, and the gateway rejects it.
            $response = Http::connectTimeout(3)
                ->timeout(10)
                ->withHeaders(['X-API-Key' => $apiKey, 'Accept' => 'application/json'])
                ->asJson()
                ->post($endpoint, [
                    'to' => $recipient,
                    'message' => $message,
                ]);

            $json = $response->json() ?? ['body' => $response->body()];
            $ok = $response->successful() && (($json['success'] ?? true) !== false);

            return [
                'success' => $ok,
                'status' => $ok ? 'sent' : 'failed',
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'message_id' => (string) ($json['message_id'] ?? $json['id'] ?? $json['data']['id'] ?? ''),
                'cost' => isset($json['cost']) ? (float) $json['cost'] : (isset($json['data']['cost']) ? (float) $json['data']['cost'] : null),
                'error' => $ok ? null : (string) ($json['message'] ?? $json['error'] ?? 'HTTP '.$response->status()),
                'raw' => is_array($json) ? $json : ['raw' => $json],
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

    /**
     * Send bulk campaign SMS via POST /v1/sms/bulk.
     *
     * @param  array<int, string>  $recipients
     */
    public function sendBulk(array $recipients, string $message, ?string $campaign = null): array
    {
        $endpoint = $this->baseUrl().'/sms/bulk';
        $apiKey = $this->apiKey();
        $formatted = array_values(array_unique(array_filter(array_map(
            fn (string $r): string => $this->formatKenyanPhone($r),
            $recipients
        ))));

        $campaignName = $campaign && trim($campaign) !== '' ? trim($campaign) : 'Remitova Campaign';

        if ($apiKey === '') {
            return [
                'success' => true,
                'status' => 'simulated',
                'endpoint' => $endpoint,
                'http_status' => 200,
                'message_id' => 'VTX-BULK-SIM-'.strtoupper(substr(md5(microtime()), 0, 8)),
                'cost' => 0.0,
                'error' => null,
                'raw' => [
                    'simulated' => true,
                    'to' => $formatted,
                    'campaign' => $campaignName,
                    'note' => 'Configure Vertext API key in Admin → SMS Center to dispatch live SMS.',
                ],
            ];
        }

        try {
            // Same as sendSingle(): the gateway expects a JSON body, so asJson().
            // Note `to` is a JSON ARRAY for bulk, a single string for /sms/send.
            $response = Http::connectTimeout(3)
                ->timeout(10)
                ->withHeaders(['X-API-Key' => $apiKey, 'Accept' => 'application/json'])
                ->asJson()
                ->post($endpoint, [
                    'to' => $formatted,
                    'message' => $message,
                    'campaign' => $campaignName,
                ]);

            $json = $response->json() ?? ['body' => $response->body()];
            $ok = $response->successful() && (($json['success'] ?? true) !== false);

            return [
                'success' => $ok,
                'status' => $ok ? 'sent' : 'failed',
                'endpoint' => $endpoint,
                'http_status' => $response->status(),
                'message_id' => (string) ($json['batch_id'] ?? $json['campaign_id'] ?? $json['id'] ?? $json['data']['id'] ?? ''),
                'cost' => isset($json['cost']) ? (float) $json['cost'] : (isset($json['data']['cost']) ? (float) $json['data']['cost'] : null),
                'error' => $ok ? null : (string) ($json['message'] ?? $json['error'] ?? 'HTTP '.$response->status()),
                'raw' => is_array($json) ? $json : ['raw' => $json],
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

    /**
     * Candidate locations for a monetary balance inside a gateway JSON reply.
     * Vertext does not publish its response schema, so we probe the shapes used
     * by Kenyan SMS gateways instead of assuming a single key.
     */
    private const BALANCE_KEYS = [
        'balance', 'credits', 'credit', 'sms_balance', 'smsBalance',
        'account_balance', 'accountBalance', 'available_balance',
        'availableBalance', 'wallet_balance', 'walletBalance',
        'amount', 'remaining', 'credit_balance',
    ];

    /**
     * Walk the decoded reply looking for the first key that looks like a balance.
     *
     * @return array{0: mixed, 1: string}|array{0: null, 1: ''}
     */
    protected function extractBalance(array $json): array
    {
        $containers = [$json];
        foreach ([
            'data', 'Data', 'account', 'Account', 'result', 'Result',
            'user', 'User', 'UserData', 'wallet', 'Wallet', 'meta', 'Meta',
        ] as $wrap) {
            if (isset($json[$wrap]) && is_array($json[$wrap])) {
                $containers[] = $json[$wrap];
            }
        }

        foreach ($containers as $bag) {
            foreach (self::BALANCE_KEYS as $key) {
                if (! array_key_exists($key, $bag)) {
                    continue;
                }
                $value = $bag[$key];
                // Accept scalars, and nested {"amount": ...} / {"value": ...} objects.
                if (is_array($value)) {
                    foreach (['amount', 'value', 'balance'] as $inner) {
                        if (isset($value[$inner]) && is_scalar($value[$inner])) {
                            return [$value[$inner], $key.'.'.$inner];
                        }
                    }

                    continue;
                }
                if (is_scalar($value) && trim((string) $value) !== '') {
                    return [$value, $key];
                }
            }
        }

        return [null, ''];
    }

    /**
     * Trim a JSON reply so it is safe to display in a flash message.
     */
    protected function shortJson(array $json): string
    {
        $encoded = json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (! is_string($encoded)) {
            return '(unreadable)';
        }

        return strlen($encoded) > 180 ? substr($encoded, 0, 180).'…' : $encoded;
    }

    /**
     * Credential styles to attempt when asking Vertext for a balance.
     *
     * Vertext Digital (sam.co.ke) resells Africa's Talking and publishes no API
     * documentation, so we cannot know its auth scheme in advance. A key issued
     * by their own portal and a key copied from Africa's Talking look identical
     * but are sent differently. Probing is the only reliable way to find out.
     *
     * @return array<int, array{label:string, headers:array<string,string>, query:array<string,string>, form:array<string,string>}>
     */
    protected function balanceAuthAttempts(string $apiKey): array
    {
        $attempts = [
            [
                'label' => 'X-API-Key header',
                'headers' => ['X-API-Key' => $apiKey],
                'query' => [],
                'form' => [],
            ],
            [
                'label' => 'apiKey header',
                'headers' => ['apiKey' => $apiKey],
                'query' => [],
                'form' => [],
            ],
            [
                'label' => 'Authorization: Bearer',
                'headers' => ['Authorization' => 'Bearer '.$apiKey],
                'query' => [],
                'form' => [],
            ],
        ];

        // Vertext documents `X-API-Key` + GET (which is attempt #1). The other
        // three styles are kept only as cheap fallbacks: if the first returns
        // 401/403 the key may have been issued with a different scheme.
        return $attempts;
    }

    /**
     * Ask Vertext for the account balance.
     *
     * Every outbound call is hard-capped. A gateway that accepts the connection
     * and then never answers used to hold a PHP worker for 30 seconds; on shared
     * hosting a few of those exhaust the pool and the *next* admin request dies
     * as HTTP 504.
     */
    public function checkBalance(): array
    {
        $endpoint = $this->baseUrl().'/sms/balance';
        $apiKey = $this->apiKey();

        if ($apiKey === '') {
            return $this->balanceFailure(
                'Vertext API key not configured yet. Add your X-API-Key in SMS settings.',
                $endpoint
            );
        }

        $tried = [];
        $lastMessage = null;
        $lastRaw = [];

        foreach ($this->balanceAuthAttempts($apiKey) as $attempt) {
            $headers = array_merge(['Accept' => 'application/json'], $attempt['headers']);

            try {
                $request = Http::connectTimeout(3)->timeout(8)->withHeaders($headers);

                $response = ($attempt['query'] !== [] || $attempt['form'] !== [])
                    ? $request->get($endpoint, array_merge($attempt['query'], $attempt['form']))
                    : $request->get($endpoint);
            } catch (Throwable $e) {
                $tried[] = $attempt['label'].' → network error';
                $lastMessage = 'Could not reach Vertext: '.$e->getMessage();

                continue;
            }

            $status = $response->status();
            $body = (string) $response->body();
            $decoded = $response->json();
            $json = is_array($decoded) ? $decoded : [];
            $lastRaw = $json !== [] ? $json : ['raw_body' => $body];

            if (! $response->successful()) {
                $tried[] = $attempt['label'].' → HTTP '.$status;
                $lastMessage = 'Vertext returned HTTP '.$status
                    .($status === 404 ? ' for '.$endpoint.' — the base URL or /sms/balance path is probably wrong.' : '.')
                    .' Reply: '.$this->shortJson($json);

                // 401/403 means this credential style was rejected; try the next.
                // Anything else means we reached the endpoint, so probing further
                // will not help.
                if (! in_array($status, [401, 403], true)) {
                    break;
                }

                continue;
            }

            // 2xx — the interesting case.
            // The documented reply is {"balance": <n>}, but a bare scalar body
            // (e.g. `12345`) is also plausible; treat it as the balance.
            if ($json === [] && is_numeric(trim($body))) {
                $json = ['balance' => trim($body)];
            }

            [$rawValue, $sourceKey] = $this->extractBalance($json);

            if ($rawValue !== null) {
                return $this->balanceSuccess((string) $rawValue, $json, $sourceKey, $endpoint);
            }

            // No balance field. Report what actually came back rather than
            // assuming the body was empty — a scalar or unexpected shape is a
            // different problem from a genuinely blank reply.
            if (trim($body) === '') {
                $tried[] = $attempt['label'].' → HTTP '.$status.' with EMPTY body';
                $lastMessage = 'Vertext accepted the credentials (HTTP '.$status.') but sent back an EMPTY reply — '
                    .'no balance data at all. Endpoint: '.$endpoint;

                continue;
            }

            $tried[] = $attempt['label'].' → HTTP '.$status.' body without a balance field';
            $lastMessage = 'Vertext replied HTTP '.$status.' but the body held no balance field. Body: '
                .(strlen($body) > 300 ? substr($body, 0, 300).'…' : $body);

            continue;
        }

        return $this->balanceFailure(
            ($lastMessage ?? 'Could not read a balance from Vertext.')
                .' Tried: '.implode('; ', $tried).' (endpoint: '.$endpoint.')',
            $endpoint,
            $lastRaw
        );
    }

    protected function balanceSuccess(string $rawValue, array $json, string $sourceKey, string $endpoint): array
    {
        // Values arrive as "KES 12,345.67", "KSh 12345.67" or a bare number.
        $stringBalance = trim($rawValue);
        $currency = (string) ($json['currency'] ?? $json['data']['currency'] ?? 'KES');

        if (preg_match('/^([A-Za-z]{2,4})\s*/', $stringBalance, $m)) {
            $prefix = strtoupper($m[1]);
            // "KSh" is Kenya shillings; normalise the common spellings.
            $currency = in_array($prefix, ['KSH', 'KES', 'KSHS'], true) ? 'KES' : $prefix;
            $stringBalance = trim(substr($stringBalance, strlen($m[0])));
        }

        $numeric = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $stringBalance));

        return [
            'success' => true,
            'provider' => 'vertext',
            'balance' => $stringBalance !== '' ? $stringBalance : '0.00',
            'currency' => $currency,
            'units' => ($numeric !== '' && is_numeric($numeric)) ? (float) $numeric : null,
            'message' => 'Live balance fetched from '.$endpoint.' ('.$sourceKey.').',
            'raw' => $json,
        ];
    }

    protected function balanceFailure(string $message, string $endpoint, array $raw = []): array
    {
        return [
            'success' => false,
            'provider' => 'vertext',
            'balance' => null,
            'currency' => 'KES',
            'units' => null,
            'message' => $message,
            'endpoint' => $endpoint,
            'raw' => $raw,
        ];
    }
}
