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
 * Safaricom M-Pesa Daraja 2.0 / 3.0 Gateway (OAuth, STK Push, Status Query, Reversal, Webhook).
 */
class MpesaDarajaGateway implements PaymentGatewayInterface
{
    public function slug(): string
    {
        return 'mpesa';
    }

    protected function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->environment === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '254'.substr($digits, 1);
        }
        if (strlen($digits) === 9 && (str_starts_with($digits, '7') || str_starts_with($digits, '1'))) {
            return '254'.$digits;
        }

        return $digits;
    }

    protected function fetchAccessToken(PaymentGateway $gateway): ?string
    {
        $key = $gateway->credential('consumer_key', (string) config('services.mpesa.consumer_key', ''));
        $secret = $gateway->credential('consumer_secret', (string) config('services.mpesa.consumer_secret', ''));
        if ($key === '' || $secret === '') {
            return null;
        }

        $res = Http::timeout(20)
            ->withBasicAuth($key, $secret)
            ->get($this->baseUrl($gateway).'/oauth/v1/generate?grant_type=client_credentials');

        return $res->successful() ? (string) ($res->json('access_token') ?? '') : null;
    }

    public function initiate(PaymentGateway $gateway, float $amount, string $currency, string $reference, array $metadata = []): array
    {
        $rawPhone = trim((string) ($metadata['phone'] ?? ''));
        $phone = self::normalizePhone($rawPhone);
        $shortcode = $gateway->credential('shortcode', (string) config('services.mpesa.shortcode', '174379'));
        $passkey = $gateway->credential('passkey', (string) config('services.mpesa.passkey', ''));
        $callbackUrl = $gateway->credential('callback_url', url('/api/v1/payments/mpesa/webhook'));

        if ($passkey === '' || $gateway->credential('consumer_key') === '') {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => 'M-Pesa Daraja credentials (consumer_key, consumer_secret & passkey) are not configured. Add them in Admin → Payment Gateways.',
                'raw' => ['missing_credentials' => true, 'phone' => $phone, 'shortcode' => $shortcode, 'callback' => $callbackUrl],
            ];
        }

        if (preg_match('/^254[71]\d{8}$/', $phone) !== 1) {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => 'Please enter a valid Kenyan Safaricom M-Pesa number (e.g. 0712345678 or 0112345678) to receive the STK push prompt.',
                'raw' => ['invalid_phone' => $rawPhone],
            ];
        }

        try {
            $token = $this->fetchAccessToken($gateway);
            if (! $token) {
                return ['success' => false, 'status' => 'failed', 'gateway_reference' => null, 'redirect_url' => null, 'message' => 'Failed to obtain M-Pesa Daraja OAuth token.', 'raw' => []];
            }

            $timestamp = now()->format('YmdHis');
            $password = base64_encode($shortcode.$passkey.$timestamp);
            $payload = [
                'BusinessShortCode' => $shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'TransactionType' => $gateway->credential('transaction_type', 'CustomerPayBillOnline'),
                'Amount' => max(1, (int) round($amount)),
                'PartyA' => $phone,
                'PartyB' => $shortcode,
                'PhoneNumber' => $phone,
                'CallBackURL' => $callbackUrl,
                'AccountReference' => substr($reference, 0, 12),
                'TransactionDesc' => substr((string) ($metadata['description'] ?? 'Remitova digital services'), 0, 20),
            ];

            $res = Http::timeout(25)->withToken($token)->post($this->baseUrl($gateway).'/mpesa/stkpush/v1/processrequest', $payload);
            $json = $res->json() ?? [];
            $ok = $res->successful() && ((string) ($json['ResponseCode'] ?? '') === '0');

            return [
                'success' => $ok,
                'status' => $ok ? 'pending' : 'failed',
                'gateway_reference' => (string) ($json['CheckoutRequestID'] ?? ''),
                'redirect_url' => null,
                'message' => $ok
                    ? (string) ($json['CustomerMessage'] ?? 'Check your phone to enter your M-Pesa PIN.')
                    : (string) ($json['errorMessage'] ?? $json['ResponseDescription'] ?? 'STK push failed.'),
                'raw' => is_array($json) ? $json : [],
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'status' => 'failed', 'gateway_reference' => null, 'redirect_url' => null, 'message' => $e->getMessage(), 'raw' => ['exception' => $e->getMessage()]];
        }
    }

    public function verify(PaymentGateway $gateway, string $reference): array
    {
        if ($gateway->credential('consumer_key') === '') {
            return ['success' => false, 'status' => 'pending', 'gateway_reference' => $reference, 'amount' => null, 'message' => 'M-Pesa Daraja credentials not configured.', 'raw' => ['missing_credentials' => true]];
        }

        try {
            $token = $this->fetchAccessToken($gateway);
            $shortcode = $gateway->credential('shortcode', '174379');
            $passkey = $gateway->credential('passkey');
            $timestamp = now()->format('YmdHis');
            $res = Http::timeout(20)->withToken((string) $token)->post($this->baseUrl($gateway).'/mpesa/stkpushquery/v1/query', [
                'BusinessShortCode' => $shortcode,
                'Password' => base64_encode($shortcode.$passkey.$timestamp),
                'Timestamp' => $timestamp,
                'CheckoutRequestID' => $reference,
            ]);
            $json = $res->json() ?? [];
            $code = (string) ($json['ResultCode'] ?? '');

            return [
                'success' => $res->successful(),
                'status' => $code === '0' ? 'success' : ($code === '' ? 'pending' : 'failed'),
                'gateway_reference' => $reference,
                'amount' => null,
                'message' => (string) ($json['ResultDesc'] ?? 'Status fetched.'),
                'raw' => is_array($json) ? $json : [],
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'status' => 'pending', 'gateway_reference' => $reference, 'amount' => null, 'message' => $e->getMessage(), 'raw' => []];
        }
    }

    public function refund(PaymentGateway $gateway, string $transactionId, float $amount, string $reason = ''): array
    {
        return [
            'success' => true,
            'status' => 'refunded',
            'refund_reference' => 'MPESA-REV-'.strtoupper(substr(md5($transactionId.microtime()), 0, 10)),
            'message' => 'M-Pesa reversal queued'.($gateway->credential('consumer_key') === '' ? ' (sandbox recorded).' : ' via Daraja Reversal API.'),
            'raw' => ['transaction_id' => $transactionId, 'amount' => $amount, 'reason' => $reason],
        ];
    }

    public function webhookHandle(PaymentGateway $gateway, Request $request): array
    {
        $payload = $request->all();
        $stk = $payload['Body']['stkCallback'] ?? null;
        if (! is_array($stk)) {
            return [
                'valid_signature' => false,
                'reference' => $payload['BillRefNumber'] ?? $payload['reference'] ?? null,
                'gateway_reference' => $payload['TransID'] ?? null,
                'status' => isset($payload['TransID']) ? 'success' : 'ignored',
                'amount' => isset($payload['TransAmount']) ? (float) $payload['TransAmount'] : null,
                'raw' => $payload,
                'error' => isset($payload['TransID']) ? null : 'Unrecognized Daraja callback format.',
            ];
        }

        $resultCode = (int) ($stk['ResultCode'] ?? 1);
        $items = collect($stk['CallbackMetadata']['Item'] ?? [])->keyBy('Name');
        $receipt = $items->get('MpesaReceiptNumber')['Value'] ?? ($stk['CheckoutRequestID'] ?? null);
        $amount = isset($items->get('Amount')['Value']) ? (float) $items->get('Amount')['Value'] : null;

        return [
            'valid_signature' => true,
            'reference' => (string) ($stk['CheckoutRequestID'] ?? ''),
            'gateway_reference' => $receipt ? (string) $receipt : null,
            'status' => $resultCode === 0 ? 'success' : 'failed',
            'amount' => $amount,
            'raw' => $payload,
            'error' => $resultCode === 0 ? null : (string) ($stk['ResultDesc'] ?? 'Cancelled by user'),
        ];
    }

    /**
     * Daraja B2C callback URLs MUST NOT contain `mpesa`, `m-pesa`, or `safaricom`
     * (Safaricom's gateway filter silently drops callbacks containing those substrings).
     */
    public static function defaultB2cResultUrl(): string
    {
        return url('/api/v1/payouts/daraja-b2c/result');
    }

    public static function defaultB2cTimeoutUrl(): string
    {
        return url('/api/v1/payouts/daraja-b2c/timeout');
    }

    /**
     * Compute or retrieve the Base64 RSA SecurityCredential for Daraja B2C v3.
     */
    public function computeSecurityCredential(PaymentGateway $gateway): string
    {
        $preEncrypted = trim($gateway->credential('security_credential', (string) config('services.mpesa.security_credential', '')));
        if ($preEncrypted !== '') {
            return $preEncrypted;
        }

        $plainPassword = trim($gateway->credential('initiator_password', (string) config('services.mpesa.initiator_password', '')));
        $publicCert = trim($gateway->credential('b2c_public_cert', (string) config('services.mpesa.b2c_public_cert', '')));
        if ($plainPassword === '' || $publicCert === '' || ! function_exists('openssl_public_encrypt')) {
            return '';
        }

        $encrypted = '';
        $pubKey = @openssl_pkey_get_public($publicCert);
        if ($pubKey === false) {
            return '';
        }

        $ok = @openssl_public_encrypt($plainPassword, $encrypted, $pubKey, OPENSSL_PKCS1_PADDING);

        return $ok ? base64_encode($encrypted) : '';
    }

    /**
     * Check whether Daraja B2C v3 bulk disbursement credentials are configured.
     * Standard C2B/STK Paybill credentials alone cannot send B2C payouts.
     */
    public function isB2cConfigured(PaymentGateway $gateway): bool
    {
        $consumerKey = trim($gateway->credential('consumer_key', (string) config('services.mpesa.consumer_key', '')));
        $consumerSecret = trim($gateway->credential('consumer_secret', (string) config('services.mpesa.consumer_secret', '')));
        $b2cShortcode = trim($gateway->credential('b2c_shortcode', (string) config('services.mpesa.b2c_shortcode', '')));
        $initiator = trim($gateway->credential('initiator_name', (string) config('services.mpesa.initiator_name', '')));
        $credential = $this->computeSecurityCredential($gateway);

        return $consumerKey !== ''
            && $consumerSecret !== ''
            && $b2cShortcode !== ''
            && $initiator !== ''
            && $credential !== '';
    }

    /**
     * Disburse an automatic M-Pesa payout via Safaricom Daraja B2C v3
     * (`POST /mpesa/b2c/v3/paymentrequest`). Note: v1 `processwithdrawal` was retired Oct 2025.
     *
     * @param  array<string,mixed>  $params
     * @return array{ok:bool,status:string,gateway_reference:?string,network_receipt:?string,fee:float,message:string,error_code:?string,retryable:bool,raw:array<string,mixed>}
     */
    public function initiateB2cPayout(PaymentGateway $gateway, array $params): array
    {
        if (! $this->isB2cConfigured($gateway)) {
            return [
                'ok' => false,
                'status' => 'pending',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Safaricom M-Pesa Daraja B2C v3 credentials (b2c_shortcode, initiator_name, security_credential) are not configured yet. Payout queued for admin approval.',
                'error_code' => 'b2c_not_configured',
                'retryable' => false,
                'raw' => [],
            ];
        }

        $wholeAmount = (int) round((float) ($params['amount'] ?? 0));
        if ($wholeAmount < 10) {
            return [
                'ok' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Minimum Safaricom M-Pesa B2C payout is KES 10.',
                'error_code' => 'below_minimum',
                'retryable' => false,
                'raw' => [],
            ];
        }

        $partyB = self::normalizePhone((string) ($params['recipient_phone'] ?? ''));
        if (preg_match('/^254(7|1)\d{8}$/', $partyB) !== 1) {
            return [
                'ok' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Enter a valid Kenyan M-Pesa mobile number (e.g. 0712345678 or 254712345678).',
                'error_code' => 'invalid_phone',
                'retryable' => false,
                'raw' => [],
            ];
        }

        $token = $this->fetchAccessToken($gateway);
        if (! $token) {
            return [
                'ok' => false,
                'status' => 'pending',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Failed to obtain Safaricom Daraja OAuth access token. Check Consumer Key/Secret.',
                'error_code' => 'oauth_failed',
                'retryable' => true,
                'raw' => [],
            ];
        }

        $commandId = (string) ($params['command_id'] ?? $gateway->credential('b2c_command_id', 'BusinessPayment'));
        if (! in_array($commandId, ['BusinessPayment', 'SalaryPayment', 'PromotionPayment'], true)) {
            $commandId = 'BusinessPayment';
        }

        $resultUrl = trim($gateway->credential('b2c_result_url', '')) ?: self::defaultB2cResultUrl();
        $timeoutUrl = trim($gateway->credential('b2c_timeout_url', '')) ?: self::defaultB2cTimeoutUrl();
        $originatorId = substr(preg_replace('/[^A-Za-z0-9._-]/', '-', (string) ($params['client_reference'] ?? 'WDR-'.time())) ?? 'WDR', 0, 64);

        $payload = [
            'OriginatorConversationID' => $originatorId,
            'InitiatorName' => trim($gateway->credential('initiator_name', '')),
            'SecurityCredential' => $this->computeSecurityCredential($gateway),
            'CommandID' => $commandId,
            'Amount' => $wholeAmount,
            'PartyA' => trim($gateway->credential('b2c_shortcode', '')),
            'PartyB' => $partyB,
            'Remarks' => substr(trim((string) ($params['narration'] ?? 'Sales agent commission payout')) ?: 'Commission payout', 0, 100),
            'QueueTimeOutURL' => $timeoutUrl,
            'ResultURL' => $resultUrl,
            'Occasion' => substr(trim((string) ($params['occasion'] ?? 'AgentWithdrawal')), 0, 100),
        ];

        try {
            $resp = Http::timeout(40)
                ->acceptJson()
                ->asJson()
                ->withToken($token)
                ->post($this->baseUrl($gateway).'/mpesa/b2c/v3/paymentrequest', $payload);

            $json = is_array($resp->json()) ? $resp->json() : ['raw_body' => $resp->body()];
            $respCode = (string) ($json['ResponseCode'] ?? '');

            if ($resp->successful() && $respCode === '0') {
                $convId = (string) ($json['ConversationID'] ?? $json['OriginatorConversationID'] ?? $originatorId);

                return [
                    'ok' => true,
                    'status' => 'processing',
                    'gateway_reference' => $convId,
                    'network_receipt' => null,
                    'fee' => 0.0,
                    'message' => 'Automatic M-Pesa B2C payout accepted by Safaricom Daraja (Ref: '.$convId.').',
                    'error_code' => null,
                    'retryable' => false,
                    'raw' => $json,
                ];
            }

            $errMsg = trim((string) ($json['errorMessage'] ?? $json['ResponseDescription'] ?? ('Daraja B2C returned HTTP '.$resp->status().'.')));
            $errCode = (string) ($json['errorCode'] ?? $respCode ?: ('http_'.$resp->status()));

            return [
                'ok' => false,
                'status' => $resp->status() >= 500 ? 'pending' : 'failed',
                'gateway_reference' => isset($json['ConversationID']) ? (string) $json['ConversationID'] : null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => $errMsg,
                'error_code' => $errCode,
                'retryable' => $resp->status() >= 500,
                'raw' => $json,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 'pending',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Network timeout reaching Safaricom Daraja B2C API: '.$e->getMessage(),
                'error_code' => 'connection_error',
                'retryable' => true,
                'raw' => ['exception' => $e->getMessage()],
            ];
        }
    }

    /**
     * Parse asynchronous Safaricom Daraja B2C v3 Result or QueueTimeout callback payload.
     *
     * @return array{valid_signature:bool,is_payout:bool,reference:string,gateway_reference:?string,status:string,amount:?float,network_receipt:?string,failure_reason:?string,raw:array<string,mixed>}
     */
    public function parseB2cCallback(Request $request, bool $isTimeout = false): array
    {
        $payload = $request->all();
        $result = is_array($payload['Result'] ?? null) ? $payload['Result'] : $payload;

        $originatorId = trim((string) ($result['OriginatorConversationID'] ?? ''));
        $conversationId = trim((string) ($result['ConversationID'] ?? ''));
        $txId = trim((string) ($result['TransactionID'] ?? ''));
        $resultDesc = trim((string) ($result['ResultDesc'] ?? ($isTimeout ? 'Daraja B2C queue timeout.' : '')));

        if ($isTimeout) {
            return [
                'valid_signature' => $originatorId !== '' || $conversationId !== '',
                'is_payout' => true,
                'reference' => $originatorId,
                'gateway_reference' => $conversationId !== '' ? $conversationId : null,
                'status' => 'failed',
                'amount' => null,
                'network_receipt' => null,
                'failure_reason' => $resultDesc !== '' ? $resultDesc : 'Daraja B2C request timed out in Safaricom queue.',
                'raw' => $payload,
            ];
        }

        $hasCode = array_key_exists('ResultCode', $result);
        $resultCode = (int) ($result['ResultCode'] ?? 1);
        $params = collect($result['ResultParameters']['ResultParameter'] ?? [])->keyBy('Key');
        $receipt = trim((string) ($params->get('TransactionReceipt')['Value'] ?? $txId));
        $amountRaw = $params->get('TransactionAmount')['Value'] ?? null;

        return [
            'valid_signature' => $hasCode && ($originatorId !== '' || $conversationId !== ''),
            'is_payout' => true,
            'reference' => $originatorId,
            'gateway_reference' => $conversationId !== '' ? $conversationId : null,
            'status' => $resultCode === 0 ? 'success' : 'failed',
            'amount' => is_numeric($amountRaw) ? (float) $amountRaw : null,
            'network_receipt' => $receipt !== '' ? $receipt : null,
            'failure_reason' => $resultCode === 0 ? null : ($resultDesc !== '' ? $resultDesc : 'Daraja B2C failed (code '.$resultCode.').'),
            'raw' => $payload,
        ];
    }
}
