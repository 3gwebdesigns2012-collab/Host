<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Paystack Multi-Currency Gateway (Part 19 Pillar AZ) — Kenya M-Pesa STK Push,
 * Airtel Money Prompt (via Charge API), On-Site Embedded Card Checkout (via Initialize + InlineJS v2)
 * & HMAC SHA-512 Webhooks.
 *
 * Channels supported via `$metadata['paystack_channel']`:
 *   - `mpesa`  -> POST /charge  { mobile_money: { phone: "+2547...", provider: "mpesa" } }
 *   - `airtel` -> POST /charge  { mobile_money: { phone: "+2547...", provider: "atl" } }
 *   - `card`   -> POST /transaction/initialize { channels: ["card"] } (resumed on-site via /checkout/pay/{ref})
 *   - ``/auto  -> POST /transaction/initialize { channels: ["card", "mobile_money"] }
 */
class PaystackGateway implements PaymentGatewayInterface
{
    public const ALLOWED_CHANNELS = ['mpesa', 'airtel', 'card'];

    public const TERMINAL_VERIFY_FAILURE_STATUSES = ['failed', 'reversed'];

    public function slug(): string
    {
        return 'paystack';
    }

    public static function isValidAccessCode(?string $code): bool
    {
        $trimmed = trim((string) $code);

        return $trimmed !== ''
            && strtolower($trimmed) !== 'popup'
            && preg_match('/^[A-Za-z0-9_-]{4,64}$/', $trimmed) === 1;
    }

    public static function isSafeCheckoutUrl(?string $url): bool
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return false;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        return $scheme === 'https' && $host === 'checkout.paystack.com';
    }

    /**
     * Normalize Kenyan mobile numbers to Paystack's recommended `+254XXXXXXXXX` format.
     */
    public static function normalizeKenyaPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '+254'.substr($digits, 1);
        }
        if (strlen($digits) === 9 && (str_starts_with($digits, '7') || str_starts_with($digits, '1'))) {
            return '+254'.$digits;
        }
        if (str_starts_with($digits, '254') && strlen($digits) === 12) {
            return '+'.$digits;
        }

        return '+'.$digits;
    }

    public static function isValidKenyaMobile(string $phone): bool
    {
        return preg_match('/^\+254[71]\d{8}$/', self::normalizeKenyaPhone($phone)) === 1;
    }

    public function initiate(PaymentGateway $gateway, float $amount, string $currency, string $reference, array $metadata = []): array
    {
        $secretKey = trim($gateway->credential('secret_key'));
        if ($secretKey === '') {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => 'Paystack secret_key is not configured. Add your Paystack API keys in Admin → Payment Gateways.',
                'raw' => ['missing_credentials' => true, 'reference' => $reference],
            ];
        }

        $channel = strtolower(trim((string) ($metadata['paystack_channel'] ?? '')));
        $curr = strtoupper(trim($currency ?: 'KES'));

        // Direct mobile-money STK / USSD prompt via Paystack Charge API (M-Pesa / Airtel Money)
        if (in_array($channel, ['mpesa', 'airtel'], true)) {
            return $this->initiateMobileMoneyCharge($gateway, $secretKey, $channel, $amount, $curr, $reference, $metadata);
        }

        // Card-only redirect or multi-channel Paystack hosted checkout
        try {
            $callbackUrl = (string) (
                $metadata['callback_return_url']
                ?? url('/checkout/callback/paystack?reference='.urlencode($reference))
            );

            $payload = [
                'email' => (string) ($metadata['email'] ?: \App\Support\BrandingConfig::site()['email_noreply']),
                'amount' => max(100, (int) round($amount * 100)), // Paystack minor units (cents/kobo)
                'currency' => $curr,
                'reference' => $reference,
                'callback_url' => $callbackUrl,
                'channels' => $channel === 'card' ? ['card'] : ['card', 'mobile_money'],
                'metadata' => array_merge($metadata, [
                    'selected_channel' => $channel ?: 'hosted',
                    'cancel_action' => (string) ($metadata['return_url'] ?? url('/sell/pricing')),
                ]),
            ];

            if ($subaccount = trim($gateway->credential('default_subaccount'))) {
                $payload['subaccount'] = $subaccount;
            }

            $res = Http::timeout(25)
                ->withToken($secretKey)
                ->acceptJson()
                ->post('https://api.paystack.co/transaction/initialize', $payload);

            $json = $res->json();
            $json = is_array($json) ? $json : ['raw_body' => mb_substr($res->body(), 0, 500)];
            $ok = $res->successful() && (bool) ($json['status'] ?? false);

            $rawAuthUrl = $ok ? trim((string) ($json['data']['authorization_url'] ?? '')) : '';
            $authUrl = self::isSafeCheckoutUrl($rawAuthUrl) ? $rawAuthUrl : '';
            $accessCode = $ok ? trim((string) ($json['data']['access_code'] ?? '')) : '';

            if ($ok && ! self::isValidAccessCode($accessCode) && $authUrl !== '') {
                $pathSlug = trim((string) parse_url($authUrl, PHP_URL_PATH), '/');
                if (self::isValidAccessCode($pathSlug)) {
                    $accessCode = $pathSlug;
                } else {
                    $accessCode = '';
                }
            }

            $validCode = self::isValidAccessCode($accessCode) ? $accessCode : null;

            return [
                'success' => $ok,
                'status' => $ok ? 'pending' : 'failed',
                'gateway_reference' => (string) ($json['data']['reference'] ?? $reference),
                'redirect_url' => $authUrl !== '' ? $authUrl : null,
                'authorization_url' => $authUrl !== '' ? $authUrl : null,
                'access_code' => $validCode,
                'embedded_checkout' => $ok && ($validCode !== null || $authUrl !== ''),
                'message' => $ok
                    ? 'Secure on-site card checkout is ready. Enter your Visa or Mastercard details below.'
                    : 'Paystack error (HTTP '.$res->status().'): '.(string) ($json['message'] ?? 'Could not initialize Paystack checkout.'),
                'raw' => $json,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => 'Could not connect to Paystack: '.$e->getMessage(),
                'raw' => ['exception' => $e->getMessage()],
            ];
        }
    }

    protected function initiateMobileMoneyCharge(
        PaymentGateway $gateway,
        string $secretKey,
        string $channel,
        float $amount,
        string $currency,
        string $reference,
        array $metadata
    ): array {
        $label = $channel === 'airtel' ? 'Airtel Money' : 'M-Pesa';
        $providerCode = $channel === 'airtel' ? 'atl' : 'mpesa';

        $rawPhone = (string) ($metadata['phone'] ?? '');
        $normalizedPhone = self::normalizeKenyaPhone($rawPhone);

        if (! self::isValidKenyaMobile($rawPhone)) {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => "Please enter a valid Kenyan {$label} phone number (e.g. 0712345678 or 0112345678) to receive the payment prompt.",
                'raw' => ['invalid_phone' => $rawPhone, 'channel' => $channel],
            ];
        }

        if ($currency !== 'KES') {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => "Paystack {$label} in Kenya requires currency KES (received {$currency}). Please switch currency to KES or choose Card payment.",
                'raw' => ['invalid_currency' => $currency, 'channel' => $channel],
            ];
        }

        try {
            $payload = [
                'email' => (string) ($metadata['email'] ?: \App\Support\BrandingConfig::site()['email_noreply']),
                'amount' => max(100, (int) round($amount * 100)), // KES cents
                'currency' => 'KES',
                'reference' => $reference,
                'mobile_money' => [
                    'phone' => $normalizedPhone,
                    'provider' => $providerCode,
                ],
                'metadata' => array_merge($metadata, [
                    'selected_channel' => $channel,
                    'mobile_money_provider' => $providerCode,
                    'mobile_money_phone' => $normalizedPhone,
                ]),
            ];

            if ($subaccount = trim($gateway->credential('default_subaccount'))) {
                $payload['subaccount'] = $subaccount;
            }

            $res = Http::timeout(30)
                ->withToken($secretKey)
                ->acceptJson()
                ->post('https://api.paystack.co/charge', $payload);

            $json = $res->json();
            $json = is_array($json) ? $json : ['raw_body' => mb_substr($res->body(), 0, 500)];

            $apiOk = $res->successful() && (bool) ($json['status'] ?? false);
            $chargeState = strtolower((string) ($json['data']['status'] ?? ''));
            $displayText = trim((string) ($json['data']['display_text'] ?? $json['data']['message'] ?? $json['message'] ?? ''));
            $gwRef = (string) ($json['data']['reference'] ?? $reference);

            if (! $apiOk || in_array($chargeState, ['failed', 'abandoned', 'reversed'], true)) {
                $reason = $displayText !== '' ? $displayText : 'Paystack could not send the payment prompt.';

                return [
                    'success' => false,
                    'status' => 'failed',
                    'gateway_reference' => $gwRef ?: null,
                    'redirect_url' => null,
                    'message' => "Paystack {$label} prompt failed (HTTP {$res->status()}): {$reason}",
                    'raw' => $json,
                ];
            }

            $requiresOtp = $chargeState === 'send_otp';
            $isInstantSuccess = $chargeState === 'success';
            $defaultMsg = $requiresOtp
                ? "Enter the OTP sent by {$label} to {$normalizedPhone} to complete payment."
                : ($isInstantSuccess
                    ? "{$label} payment confirmed immediately."
                    : "{$label} payment prompt sent to {$normalizedPhone}. Enter your {$label} PIN on your phone within 3 minutes to approve KES ".number_format($amount, 2).'.');

            return [
                'success' => true,
                'status' => $isInstantSuccess ? 'success' : 'pending',
                'gateway_reference' => $gwRef,
                'redirect_url' => null,
                'requires_otp' => $requiresOtp,
                'display_text' => $displayText !== '' ? $displayText : $defaultMsg,
                'charge_status' => $chargeState ?: 'pay_offline',
                'message' => $displayText !== '' && $chargeState !== 'pay_offline' ? $displayText : $defaultMsg,
                'raw' => $json,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => "Could not connect to Paystack for {$label} prompt: ".$e->getMessage(),
                'raw' => ['exception' => $e->getMessage()],
            ];
        }
    }

    /**
     * Submit mobile-money OTP when Paystack Charge API responds with `data.status = send_otp`.
     *
     * @return array{success:bool,status:string,message:string,raw:array<string,mixed>}
     */
    public function submitOtp(PaymentGateway $gateway, string $reference, string $otp): array
    {
        $secretKey = trim($gateway->credential('secret_key'));
        if ($secretKey === '') {
            return ['success' => false, 'status' => 'pending', 'message' => 'Paystack secret key not configured.', 'raw' => []];
        }

        try {
            $res = Http::timeout(25)
                ->withToken($secretKey)
                ->acceptJson()
                ->post('https://api.paystack.co/charge/submit_otp', [
                    'otp' => trim($otp),
                    'reference' => $reference,
                ]);

            $json = $res->json();
            $json = is_array($json) ? $json : [];
            $state = strtolower((string) ($json['data']['status'] ?? ''));
            $msg = (string) ($json['data']['display_text'] ?? $json['data']['gateway_response'] ?? $json['message'] ?? 'OTP submitted.');

            if (! $res->successful() || ! (bool) ($json['status'] ?? false) || $state === 'failed') {
                return ['success' => false, 'status' => $state === 'failed' ? 'failed' : 'pending', 'message' => $msg, 'raw' => $json];
            }

            return [
                'success' => true,
                'status' => $state === 'success' ? 'success' : 'pending',
                'message' => $msg,
                'raw' => $json,
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'status' => 'pending', 'message' => $e->getMessage(), 'raw' => []];
        }
    }

    public function verify(PaymentGateway $gateway, string $reference): array
    {
        $secretKey = trim($gateway->credential('secret_key'));
        if ($secretKey === '') {
            return ['success' => false, 'status' => 'pending', 'gateway_reference' => $reference, 'amount' => null, 'message' => 'Paystack secret key not configured.', 'raw' => ['missing_credentials' => true]];
        }

        try {
            $res = Http::timeout(20)
                ->withToken($secretKey)
                ->acceptJson()
                ->get('https://api.paystack.co/transaction/verify/'.urlencode($reference));

            $json = $res->json();
            $json = is_array($json) ? $json : [];
            $state = strtolower((string) ($json['data']['status'] ?? 'pending'));

            // Paystack returns `abandoned` for initialized transactions the customer has not completed yet.
            // Only terminal statuses (`failed`, `reversed`) should mark a local transaction as failed.
            $mapped = $state === 'success'
                ? 'success'
                : (in_array($state, self::TERMINAL_VERIFY_FAILURE_STATUSES, true) ? 'failed' : 'pending');

            $defaultMsg = $state === 'abandoned'
                ? 'Checkout has not been completed yet. Enter your card details to finish payment.'
                : ($state === 'ongoing'
                    ? 'Payment is currently in progress. Complete any bank verification prompt to confirm.'
                    : 'Verified');
            $gatewayMessage = trim((string) ($json['data']['gateway_response'] ?? $json['data']['message'] ?? ''));
            $historyError = '';
            $logHistory = $json['data']['log']['history'] ?? null;
            if (is_array($logHistory)) {
                foreach (array_reverse($logHistory) as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $eType = strtolower((string) ($entry['type'] ?? ''));
                    $eMsg = trim((string) ($entry['message'] ?? ''));
                    if ($eMsg !== '' && in_array($eType, ['error', 'auth'], true)) {
                        $historyError = $eMsg;
                        break;
                    }
                }
            }
            $message = $gatewayMessage !== ''
                ? $gatewayMessage
                : ($historyError !== ''
                    ? $historyError
                    : ($mapped === 'pending' ? $defaultMsg : (string) ($json['message'] ?? $defaultMsg)));

            return [
                'success' => $res->successful() && (bool) ($json['status'] ?? false),
                'status' => $mapped,
                'paystack_status' => $state,
                'gateway_reference' => (string) ($json['data']['reference'] ?? $reference),
                'amount' => isset($json['data']['amount']) ? round(((float) $json['data']['amount']) / 100, 2) : null,
                'currency' => strtoupper(trim((string) ($json['data']['currency'] ?? ''))),
                'message' => $message,
                'raw' => $json,
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'status' => 'pending', 'gateway_reference' => $reference, 'amount' => null, 'message' => $e->getMessage(), 'raw' => []];
        }
    }

    public function refund(PaymentGateway $gateway, string $transactionId, float $amount, string $reason = ''): array
    {
        $secretKey = trim($gateway->credential('secret_key'));
        if ($secretKey === '') {
            return [
                'success' => true,
                'status' => 'refunded',
                'refund_reference' => 'PSTK-REF-'.strtoupper(substr(md5($transactionId.microtime()), 0, 10)),
                'message' => 'Paystack test refund recorded.',
                'raw' => ['simulated' => true],
            ];
        }

        try {
            $res = Http::timeout(25)->withToken($secretKey)->post('https://api.paystack.co/refund', [
                'transaction' => $transactionId,
                'amount' => (int) round($amount * 100),
                'merchant_note' => $reason ?: 'Admin initiated refund',
            ]);
            $json = $res->json() ?? [];
            $ok = $res->successful() && (bool) ($json['status'] ?? false);

            return [
                'success' => $ok,
                'status' => $ok ? 'refunded' : 'failed',
                'refund_reference' => (string) ($json['data']['id'] ?? ''),
                'message' => (string) ($json['message'] ?? 'Refund requested.'),
                'raw' => is_array($json) ? $json : [],
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'status' => 'failed', 'refund_reference' => null, 'message' => $e->getMessage(), 'raw' => []];
        }
    }

    public function webhookHandle(PaymentGateway $gateway, Request $request): array
    {
        $secretKey = trim($gateway->credential('secret_key'));
        $rawBody = $request->getContent();
        $signature = (string) $request->header('x-paystack-signature', '');
        $valid = $secretKey === '' || ($signature !== '' && hash_equals(hash_hmac('sha512', $rawBody, $secretKey), $signature));

        $payload = $request->all();
        $event = strtolower((string) ($payload['event'] ?? ''));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $status = match ($event) {
            'charge.success' => 'success',
            'charge.failed' => 'failed',
            'refund.processed' => 'refunded',
            default => strtolower((string) ($data['status'] ?? 'pending')) === 'success' ? 'success' : 'ignored',
        };

        return [
            'valid_signature' => $valid,
            'reference' => (string) ($data['reference'] ?? ''),
            'gateway_reference' => (string) ($data['id'] ?? $data['reference'] ?? ''),
            'status' => $status,
            'amount' => isset($data['amount']) ? round(((float) $data['amount']) / 100, 2) : null,
            'raw' => $payload,
            'error' => $valid ? null : 'Invalid Paystack HMAC-SHA512 signature.',
        ];
    }
}
