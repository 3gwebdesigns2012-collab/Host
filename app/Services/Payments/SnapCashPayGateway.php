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
 * SnapCashPay (Snap Pay Solutions Ltd, snapcashpay.com) Payment Gateway — Merchant API v1.
 *
 * Official reference: https://snapcashpay.com/docs (API v1 / 2026-11-19):
 *   - Live base URL:    https://snapcashpay.com/api/v1     (keys starting with `sk_live_`)
 *   - Sandbox base URL: https://uat.snapcashpay.com/api/v1 (keys starting with `sk_test_`; simulated, no real phone prompt)
 *   - Collect prompt:   POST /collections  (requires `Idempotency-Key`, whole-unit `amount`, `phone`, `network`, `client_reference`)
 *   - Check status:     GET  /collections/{reference}      (fallback: GET /collections?client_reference={ref})
 *   - Kenya networks:   `mpesa_ke` (Safaricom M-Pesa), `airtel_ke` (Airtel Money Kenya)
 *   - Webhooks:         `X-Snap-Signature-V2: t=<unix>,v1=<hmac>` over `"{t}.{rawBody}"`,
 *                       or legacy `X-Snap-Signature: sha256=<hmac>` over `{rawBody}`.
 */
class SnapCashPayGateway implements PaymentGatewayInterface
{
    public const LIVE_BASE_URL = 'https://snapcashpay.com/api/v1';

    public const SANDBOX_BASE_URL = 'https://uat.snapcashpay.com/api/v1';

    private const WEBHOOK_TIMESTAMP_TOLERANCE = 300; // +/- 5 minutes per official docs

    public function slug(): string
    {
        return 'snapcashpay';
    }

    /**
     * Normalize a Kenyan mobile phone number to `2547XXXXXXXX` or `2541XXXXXXXX`.
     */
    public static function normalizeKenyaPhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '00254') && strlen($digits) === 14) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 10 && in_array($digits[1], ['7', '1'], true)) {
            $digits = '254'.substr($digits, 1);
        } elseif (strlen($digits) === 9 && in_array($digits[0], ['7', '1'], true)) {
            $digits = '254'.$digits;
        }

        return $digits;
    }

    public static function isValidKenyaMobile(string $raw): bool
    {
        $normalized = self::normalizeKenyaPhone($raw);

        return preg_match('/^254(7|1)\d{8}$/', $normalized) === 1;
    }

    /**
     * Heuristic channel detection when caller omits `snapcashpay_channel`.
     * Explicit customer selection (`mpesa` or `airtel`) always takes precedence (supports ported numbers).
     */
    public static function detectKenyaChannel(string $normalizedPhone): string
    {
        $p = self::normalizeKenyaPhone($normalizedPhone);
        if (preg_match('/^254(73\d|75[0-6]|762|78\d|10\d)/', $p) === 1) {
            return 'airtel';
        }

        return 'mpesa';
    }

    public static function resolveNetwork(string $channel, string $normalizedPhone = ''): string
    {
        $ch = strtolower(trim($channel));
        if (in_array($ch, ['airtel', 'airtel_ke', 'atl'], true)) {
            return 'airtel_ke';
        }
        if (in_array($ch, ['mpesa', 'mpesa_ke', 'm-pesa'], true)) {
            return 'mpesa_ke';
        }

        return self::detectKenyaChannel($normalizedPhone) === 'airtel' ? 'airtel_ke' : 'mpesa_ke';
    }

    public static function channelLabel(string $networkOrChannel): string
    {
        $key = strtolower(trim($networkOrChannel));
        if (in_array($key, ['airtel', 'airtel_ke', 'airtel_ug', 'atl'], true)) {
            return 'Airtel Money';
        }
        if (in_array($key, ['mtn', 'mtn_ug'], true)) {
            return 'MTN MoMo';
        }

        return 'M-Pesa';
    }

    /**
     * Resolve the bare network name required by Snap Pay Payouts API v1 (`POST /payouts`).
     *
     * Note: Collections uses suffixed names (`mpesa_ke`, `airtel_ke`, `mtn_ug`, `airtel_ug`),
     * whereas Payouts requires bare names (`mpesa`, `airtel`, `mtn`) paired with `recipient_country`.
     */
    public static function resolvePayoutNetwork(string $channel, string $normalizedPhone = '', string $country = 'KE'): string
    {
        $ch = strtolower(trim($channel));
        if (in_array($ch, ['airtel', 'airtel_ke', 'airtel_ug', 'airtel_money', 'atl'], true)) {
            return 'airtel';
        }
        if (in_array($ch, ['mtn', 'mtn_ug', 'mtn_momo'], true)) {
            return 'mtn';
        }
        if (in_array($ch, ['mpesa', 'mpesa_ke', 'mpesa_b2c', 'm-pesa'], true)) {
            return 'mpesa';
        }

        $cc = strtoupper(trim($country));
        if ($cc === 'UG') {
            $digits = self::normalizePayoutPhone($normalizedPhone, 'UG');
            if (preg_match('/^256(70|74|75)\d{7}$/', $digits) === 1) {
                return 'airtel';
            }

            return 'mtn';
        }

        return self::detectKenyaChannel($normalizedPhone) === 'airtel' ? 'airtel' : 'mpesa';
    }

    /**
     * Normalize a KE or UG mobile phone number to international digits (`2547...` / `2567...`).
     */
    public static function normalizePayoutPhone(string $raw, string $country = 'KE'): string
    {
        $cc = strtoupper(trim($country));
        if ($cc === 'UG') {
            $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';
            if (str_starts_with($digits, '00256') && strlen($digits) === 14) {
                return substr($digits, 2);
            }
            if (str_starts_with($digits, '0') && strlen($digits) === 10) {
                return '256'.substr($digits, 1);
            }
            if (strlen($digits) === 9) {
                return '256'.$digits;
            }

            return $digits;
        }

        return self::normalizeKenyaPhone($raw);
    }

    /**
     * Whether this SnapCashPay gateway record has credentials capable of calling `POST /payouts`.
     * Live payouts are enabled per merchant account by Snap Pay; sandbox (`sk_test_`) allows all accounts.
     */
    public function isPayoutConfigured(PaymentGateway $gateway): bool
    {
        $apiKey = trim($gateway->credential('api_key', ''));
        if ($apiKey === '') {
            return false;
        }

        $customBase = trim($gateway->credential('base_url', ''));
        if ($customBase !== '' && self::isLegacyWrongHost($customBase)) {
            return false;
        }

        return true;
    }

    /**
     * Disburse an automatic agent withdrawal via Snap Pay Merchant API v1 (`POST /payouts`).
     *
     * Supports `mobile` (KE M-Pesa/Airtel, UG MTN/Airtel), `paybill` (KES), and `till` (KES).
     *
     * @param  array<string,mixed>  $params
     * @return array{ok:bool,status:string,gateway_reference:?string,network_receipt:?string,fee:float,message:string,error_code:?string,retryable:bool,raw:array<string,mixed>}
     */
    public function initiatePayout(PaymentGateway $gateway, array $params): array
    {
        $apiKey = trim($gateway->credential('api_key', ''));
        if ($apiKey === '') {
            return [
                'ok' => false,
                'status' => 'pending',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'SnapCashPay API key is not configured.',
                'error_code' => 'not_configured',
                'retryable' => false,
                'raw' => [],
            ];
        }

        $customBase = trim($gateway->credential('base_url', ''));
        if ($customBase !== '' && self::isLegacyWrongHost($customBase)) {
            return [
                'ok' => false,
                'status' => 'pending',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Invalid SnapCashPay Base URL configured. Clear Base URL in Admin → Payment Gateways to auto-route to snapcashpay.com/api/v1.',
                'error_code' => 'invalid_base_url',
                'retryable' => false,
                'raw' => [],
            ];
        }

        $currency = strtoupper(trim((string) ($params['currency'] ?? 'KES')));
        $country = strtoupper(trim((string) ($params['recipient_country'] ?? ($currency === 'UGX' ? 'UG' : 'KE'))));
        $recipientType = strtolower(trim((string) ($params['recipient_type'] ?? 'mobile')));
        if (! in_array($recipientType, ['mobile', 'paybill', 'till'], true)) {
            $recipientType = 'mobile';
        }

        // Per Snap Pay API v1 docs, KES and UGX payouts are whole shillings.
        $wholeAmount = (int) round((float) ($params['amount'] ?? 0));
        if ($wholeAmount < 1) {
            return [
                'ok' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Net payout amount must be at least 1 '.$currency.'.',
                'error_code' => 'invalid_amount',
                'retryable' => false,
                'raw' => [],
            ];
        }

        $clientRef = substr(preg_replace('/[^A-Za-z0-9._:-]/', '-', (string) ($params['client_reference'] ?? 'WDR-'.time())) ?? 'WDR', 0, 64);
        $rawIdem = (string) ($params['idempotency_key'] ?? ('payout-'.$clientRef));
        $idempotencyKey = substr(preg_replace('/[^A-Za-z0-9_-]/', '-', $rawIdem) ?? ('payout-'.$clientRef), 0, 64);
        if (strlen($idempotencyKey) < 8) {
            $idempotencyKey = str_pad($idempotencyKey, 8, '0');
        }

        $recipientName = substr(trim((string) ($params['recipient_name'] ?? 'Sales Agent')) ?: 'Sales Agent', 0, 128);
        $narration = substr(trim((string) ($params['narration'] ?? 'Sales agent commission withdrawal')), 0, 140);

        $body = [
            'amount' => $wholeAmount,
            'currency' => $currency,
            'recipient_type' => $recipientType,
            'recipient_name' => $recipientName,
            'narration' => $narration,
            'client_reference' => $clientRef,
            'purpose' => (string) ($params['purpose'] ?? 'commission'),
            'relationship' => (string) ($params['relationship'] ?? 'agent'),
        ];

        if ($recipientType === 'paybill') {
            $paybill = preg_replace('/\D+/', '', (string) ($params['paybill_number'] ?? '')) ?? '';
            $account = substr(trim((string) ($params['account_number'] ?? '')), 0, 20);
            if ($currency !== 'KES' || ! preg_match('/^\d{5,7}$/', $paybill) || $account === '') {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'gateway_reference' => null,
                    'network_receipt' => null,
                    'fee' => 0.0,
                    'message' => 'Valid Kenyan M-Pesa Paybill number (5–7 digits) and account number are required.',
                    'error_code' => 'invalid_paybill',
                    'retryable' => false,
                    'raw' => [],
                ];
            }
            $body['paybill_number'] = $paybill;
            $body['account_number'] = $account;
        } elseif ($recipientType === 'till') {
            $till = preg_replace('/\D+/', '', (string) ($params['till_number'] ?? '')) ?? '';
            if ($currency !== 'KES' || ! preg_match('/^\d{5,7}$/', $till)) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'gateway_reference' => null,
                    'network_receipt' => null,
                    'fee' => 0.0,
                    'message' => 'Valid Kenyan M-Pesa Till number (5–7 digits) is required.',
                    'error_code' => 'invalid_till',
                    'retryable' => false,
                    'raw' => [],
                ];
            }
            $body['till_number'] = $till;
        } else {
            $normalizedPhone = self::normalizePayoutPhone((string) ($params['recipient_phone'] ?? ''), $country);
            $validPhone = $country === 'UG'
                ? preg_match('/^256\d{9}$/', $normalizedPhone) === 1
                : preg_match('/^254(7|1)\d{8}$/', $normalizedPhone) === 1;
            if (! $validPhone) {
                return [
                    'ok' => false,
                    'status' => 'failed',
                    'gateway_reference' => null,
                    'network_receipt' => null,
                    'fee' => 0.0,
                    'message' => 'Enter a valid recipient mobile money number (e.g. 0712345678 or 254712345678).',
                    'error_code' => 'invalid_phone',
                    'retryable' => false,
                    'raw' => [],
                ];
            }

            $network = self::resolvePayoutNetwork((string) ($params['network'] ?? ''), $normalizedPhone, $country);
            $body['recipient_phone'] = $normalizedPhone;
            $body['recipient_country'] = $country;
            $body['network'] = $network;
        }

        $baseUrl = $this->payoutsBaseUrl($gateway);
        $endpoint = $baseUrl.'/payouts';

        try {
            $resp = Http::timeout(45)
                ->acceptJson()
                ->asJson()
                ->withToken($apiKey)
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->post($endpoint, $body);

            $decoded = $resp->json();
            $json = is_array($decoded)
                ? $decoded
                : ['http_status' => $resp->status(), 'raw_body' => self::cleanUtf8((string) $resp->body(), 1500)];
            $node = (is_array($json['data'] ?? null) && ! array_key_exists('reference', $json) && ! array_key_exists('status', $json))
                ? $json['data']
                : $json;
            $statusCode = $resp->status();

            if (in_array($statusCode, [200, 201, 202], true)) {
                $rawStatus = strtolower(self::scalarText($node['status'] ?? null, 'processing'));
                $gwRefRaw = self::scalarText($node['reference'] ?? ($node['id'] ?? null));
                $gwRef = $gwRefRaw !== '' ? mb_substr($gwRefRaw, 0, 120) : null;
                $receiptRaw = self::scalarText($node['network_receipt'] ?? null);
                $receipt = $receiptRaw !== '' ? mb_substr($receiptRaw, 0, 120) : null;
                $fee = is_numeric($node['fee'] ?? null) ? (float) $node['fee'] : 0.0;

                if (in_array($rawStatus, ['succeeded', 'success', 'settled', 'completed'], true)) {
                    return [
                        'ok' => true,
                        'status' => 'success',
                        'gateway_reference' => $gwRef,
                        'network_receipt' => $receipt,
                        'fee' => $fee,
                        'message' => 'Instant payout completed via SnapCashPay'.($receipt ? " (Receipt: {$receipt})" : '').'.',
                        'error_code' => null,
                        'retryable' => false,
                        'raw' => $json,
                    ];
                }

                if (in_array($rawStatus, ['failed', 'rejected', 'cancelled', 'canceled'], true)) {
                    $reason = self::scalarText(
                        $node['failure_reason'] ?? ($node['failure_message'] ?? ($node['message'] ?? null)),
                        'Payout declined immediately by mobile money network.'
                    );
                    $failCode = self::scalarText($node['failure_code'] ?? null, 'network_declined');

                    return [
                        'ok' => false,
                        'status' => 'failed',
                        'gateway_reference' => $gwRef,
                        'network_receipt' => null,
                        'fee' => 0.0,
                        'message' => $reason,
                        'error_code' => $failCode,
                        'retryable' => false,
                        'raw' => $json,
                    ];
                }

                return [
                    'ok' => true,
                    'status' => 'processing',
                    'gateway_reference' => $gwRef,
                    'network_receipt' => $receipt,
                    'fee' => $fee,
                    'message' => 'Automatic payout submitted to SnapCashPay'.($gwRef ? " (Ref: {$gwRef})" : '').'. Awaiting instant network confirmation.',
                    'error_code' => null,
                    'retryable' => false,
                    'raw' => $json,
                ];
            }

            [$errCode, $errMsg] = self::extractApiError($json, $statusCode, 'SnapCashPay payout request');

            // If live API payouts are not yet switched on for the merchant account, keep payout queued
            // for admin follow-up instead of falsely failing/refunding.
            if ($statusCode === 403 && in_array($errCode, ['payouts_disabled', 'payout_not_enabled', 'business_pending', 'forbidden'], true)) {
                return [
                    'ok' => false,
                    'status' => 'pending',
                    'gateway_reference' => null,
                    'network_receipt' => null,
                    'fee' => 0.0,
                    'message' => 'SnapCashPay live API payouts are not enabled on this merchant account yet ('.$errMsg.'). Payout queued for manual approval.',
                    'error_code' => $errCode,
                    'retryable' => true,
                    'raw' => $json,
                ];
            }

            if ($statusCode === 401) {
                $errMsg = 'SnapCashPay API key rejected (HTTP 401): '.$errMsg.' Check API KEY and live/sandbox mode in Admin → Payment Gateways.';
            } elseif ($statusCode === 404 && ! is_array($decoded)) {
                $errMsg = 'SnapCashPay payout endpoint returned HTTP 404 ('.$endpoint.'). Clear custom Base URL in Admin → Payment Gateways.';
            }

            $retryable = $statusCode >= 500 || in_array($errCode, ['insufficient_balance', 'payout_refused', 'sub_merchant_check_unavailable'], true);

            return [
                'ok' => false,
                'status' => $statusCode >= 500 ? 'pending' : 'failed',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => $errMsg,
                'error_code' => $errCode,
                'retryable' => $retryable,
                'raw' => $json,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 'pending',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Network timeout reaching SnapCashPay payout API: '.self::cleanUtf8($e->getMessage(), 300).' (reuse same Idempotency-Key when retrying).',
                'error_code' => 'connection_error',
                'retryable' => true,
                'raw' => ['exception' => self::cleanUtf8($e->getMessage(), 500)],
            ];
        }
    }

    /**
     * Poll live status of a SnapCashPay payout via `GET /payouts/{reference}` (with `client_reference` fallback).
     *
     * @return array{ok:bool,status:string,gateway_reference:?string,network_receipt:?string,failure_reason:?string,raw:array<string,mixed>}
     */
    public function queryPayoutStatus(PaymentGateway $gateway, string $reference, ?string $clientReference = null): array
    {
        $apiKey = trim($gateway->credential('api_key', ''));
        if ($apiKey === '') {
            return [
                'ok' => false,
                'status' => 'pending',
                'gateway_reference' => null,
                'network_receipt' => null,
                'failure_reason' => 'SnapCashPay API key is not configured.',
                'raw' => [],
            ];
        }

        $baseUrl = $this->payoutsBaseUrl($gateway);

        try {
            $row = null;
            if (trim($reference) !== '') {
                $resp = Http::timeout(25)->acceptJson()->withToken($apiKey)
                    ->get($baseUrl.'/payouts/'.urlencode(trim($reference)));
                if ($resp->successful() && is_array($resp->json())) {
                    $decoded = $resp->json();
                    $row = (is_array($decoded['data'] ?? null) && ! array_key_exists('status', $decoded))
                        ? $decoded['data']
                        : $decoded;
                }
            }

            if ($row === null && $clientReference !== null && trim($clientReference) !== '') {
                $resp = Http::timeout(25)->acceptJson()->withToken($apiKey)
                    ->get($baseUrl.'/payouts', ['client_reference' => trim($clientReference), 'per_page' => 1]);
                if ($resp->successful()) {
                    $items = $resp->json('data');
                    if (is_array($items) && isset($items[0]) && is_array($items[0])) {
                        $row = $items[0];
                    }
                }
            }

            if ($row === null) {
                return [
                    'ok' => false,
                    'status' => 'pending',
                    'gateway_reference' => null,
                    'network_receipt' => null,
                    'failure_reason' => 'Payout record not found on SnapCashPay.',
                    'raw' => [],
                ];
            }

            $mapped = $this->mapStatus(self::scalarText($row['status'] ?? null, 'processing'));
            if ($mapped === 'pending') {
                $mapped = 'processing';
            }

            $gwRefRaw = self::scalarText($row['reference'] ?? null);
            $receiptRaw = self::scalarText($row['network_receipt'] ?? null);
            $failRaw = self::scalarText($row['failure_reason'] ?? ($row['failure_message'] ?? null));

            return [
                'ok' => true,
                'status' => $mapped,
                'gateway_reference' => $gwRefRaw !== '' ? mb_substr($gwRefRaw, 0, 120) : null,
                'network_receipt' => $receiptRaw !== '' ? mb_substr($receiptRaw, 0, 120) : null,
                'failure_reason' => $failRaw !== '' ? $failRaw : null,
                'raw' => $row,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 'processing',
                'gateway_reference' => null,
                'network_receipt' => null,
                'failure_reason' => 'Status check failed: '.self::cleanUtf8($e->getMessage(), 300),
                'raw' => [],
            ];
        }
    }

    /**
     * Resolve the normalized Snap Pay API v1 base URL for `/payouts` endpoints,
     * stripping accidental endpoint suffixes (`/collections`, `/payouts`, etc.)
     * and ensuring bare `snapcashpay.com` / `uat.snapcashpay.com` URLs include `/api/v1`.
     */
    public function payoutsBaseUrl(PaymentGateway $gateway): string
    {
        $base = rtrim($this->resolvedBaseUrl($gateway), '/');
        $clean = preg_replace('#/(collections|payouts|payment-links|merchant/collect|payments/initiate)$#i', '', $base) ?? $base;
        $clean = rtrim($clean, '/');

        $parts = parse_url($clean);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = trim((string) ($parts['path'] ?? ''), '/');
        if (in_array($host, ['snapcashpay.com', 'www.snapcashpay.com', 'uat.snapcashpay.com'], true) && $path === '') {
            return $clean.'/api/v1';
        }

        return $clean;
    }

    /**
     * Safely coerce arbitrary JSON values (string, int, array, object, null) to plain UTF-8 text
     * without ever triggering PHP 8.3 `Array to string conversion` ErrorExceptions.
     */
    private static function scalarText(mixed $value, string $fallback = ''): string
    {
        if (is_string($value)) {
            $t = trim(self::cleanUtf8($value, 1000));

            return $t !== '' ? $t : $fallback;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_array($value)) {
            foreach (['message', 'detail', 'error', 'code', 'reason'] as $k) {
                if (isset($value[$k]) && is_scalar($value[$k]) && trim((string) $value[$k]) !== '') {
                    return trim(self::cleanUtf8((string) $value[$k], 1000));
                }
            }
            $flat = [];
            array_walk_recursive($value, static function (mixed $item) use (&$flat): void {
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $flat[] = trim((string) $item);
                }
            });
            if ($flat !== []) {
                return self::cleanUtf8(implode('; ', array_slice(array_unique($flat), 0, 5)), 1000);
            }
        }

        return $fallback;
    }

    /**
     * Strip invalid UTF-8 byte sequences and truncate long responses before DB JSON storage.
     */
    private static function cleanUtf8(string $value, int $maxLen = 2000): string
    {
        $clean = $value;
        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($clean, 'UTF-8', 'UTF-8');
            if (is_string($converted)) {
                $clean = $converted;
            }
        } elseif (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $clean);
            if (is_string($converted)) {
                $clean = $converted;
            }
        }

        if ($maxLen > 0 && mb_strlen($clean, 'UTF-8') > $maxLen) {
            return mb_substr($clean, 0, $maxLen, 'UTF-8');
        }

        return $clean;
    }

    /**
     * Extract `[errorCode, humanMessage]` safely from any Snap Pay or upstream JSON/validation error body.
     *
     * @param  array<string,mixed>  $json
     * @return array{0:string,1:string}
     */
    private static function extractApiError(array $json, int $statusCode, string $fallbackPrefix): array
    {
        $rawErr = $json['error'] ?? null;
        if (is_array($rawErr)) {
            $errCode = strtolower(self::scalarText($rawErr['code'] ?? ($rawErr['type'] ?? null), 'http_'.$statusCode));
            $errMsg = self::scalarText($rawErr['message'] ?? ($json['message'] ?? $rawErr));
        } else {
            $errCode = strtolower(self::scalarText($rawErr, 'http_'.$statusCode));
            $errMsg = self::scalarText($json['message'] ?? null);
        }

        if (is_array($json['errors'] ?? null) && $json['errors'] !== []) {
            $details = self::scalarText($json['errors']);
            if ($details !== '' && ($errMsg === '' || ! str_contains($errMsg, $details))) {
                $errMsg = $errMsg !== '' ? "{$errMsg} ({$details})" : $details;
            }
        }

        $hint = self::scalarText($json['hint'] ?? null);
        if ($hint !== '' && $errMsg !== '' && ! str_contains($errMsg, $hint) && mb_strlen($errMsg) < 180) {
            $errMsg .= ' — '.$hint;
        }

        if ($errMsg === '') {
            $errMsg = "{$fallbackPrefix} returned HTTP {$statusCode}.";
        }

        return [$errCode !== '' ? $errCode : 'http_'.$statusCode, $errMsg];
    }

    public static function isLegacyWrongHost(string $url): bool
    {
        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));

        return in_array($host, ['api.snapcashpay.com', 'sandbox-api.snapcashpay.com'], true);
    }

    public function resolvedBaseUrl(PaymentGateway $gateway): string
    {
        $custom = trim($gateway->credential('base_url', ''));
        if ($custom !== '') {
            return rtrim($custom, '/');
        }

        // Per Snap Pay API v1 docs, sandbox (`sk_test_`) and live (`sk_live_`) are strictly
        // isolated hosts: a test key only works on `uat.snapcashpay.com` and a live key only
        // on `snapcashpay.com`. Auto-match key prefix first so mis-toggled env flags cannot
        // send a live key to UAT or a test key to production.
        $apiKey = trim($gateway->credential('api_key', ''));
        if (str_starts_with($apiKey, 'sk_test_')) {
            return self::SANDBOX_BASE_URL;
        }
        if (str_starts_with($apiKey, 'sk_live_')) {
            return self::LIVE_BASE_URL;
        }

        return $gateway->environment === 'sandbox'
            ? self::SANDBOX_BASE_URL
            : self::LIVE_BASE_URL;
    }

    protected function collectionsEndpoint(PaymentGateway $gateway): string
    {
        $base = $this->resolvedBaseUrl($gateway);
        if (preg_match('#/(collections|payment-links|merchant/collect|payments/initiate)$#i', $base)) {
            return $base;
        }

        return $base.'/collections';
    }

    protected function statusEndpoint(PaymentGateway $gateway, string $reference): string
    {
        $base = $this->resolvedBaseUrl($gateway);
        $cleanBase = preg_replace('#/(collections|payment-links|merchant/collect|payments/initiate)$#i', '', $base) ?? $base;

        return rtrim($cleanBase, '/').'/collections/'.rawurlencode($reference);
    }

    protected function sanitizeClientReference(string $reference): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._:-]/', '-', trim($reference)) ?? '';
        $clean = substr($clean, 0, 64);

        return $clean !== '' ? $clean : 'RMT-'.date('YmdHis');
    }

    protected function buildIdempotencyKey(string $reference, string $provided = ''): string
    {
        $raw = trim($provided) !== '' ? trim($provided) : 'col-'.$reference;
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '-', $raw) ?? '';
        $clean = substr($clean, 0, 64);
        if (strlen($clean) < 8) {
            $clean = str_pad($clean, 8, '0');
        }

        return $clean;
    }

    protected function extractRedirectUrl(array $json): ?string
    {
        $candidates = [
            $json['data']['checkout_url'] ?? null,
            $json['data']['payment_url'] ?? null,
            $json['data']['authorization_url'] ?? null,
            $json['data']['redirect_url'] ?? null,
            $json['data']['hosted_url'] ?? null,
            $json['data']['url'] ?? null,
            $json['data']['link'] ?? null,
            $json['checkout_url'] ?? null,
            $json['payment_url'] ?? null,
            $json['authorization_url'] ?? null,
            $json['redirect_url'] ?? null,
            $json['hosted_url'] ?? null,
            $json['url'] ?? null,
            $json['link'] ?? null,
        ];

        foreach ($candidates as $url) {
            if (is_string($url) && filter_var(trim($url), FILTER_VALIDATE_URL)) {
                $scheme = strtolower((string) parse_url(trim($url), PHP_URL_SCHEME));
                if (in_array($scheme, ['https', 'http'], true)) {
                    return trim($url);
                }
            }
        }

        return null;
    }

    protected function mapStatus(string $rawState): string
    {
        $state = strtolower(trim($rawState));

        if (in_array($state, [
            'succeeded', 'success', 'completed', 'paid', 'settled',
            'payment.succeeded', 'payment.success', 'collection.succeeded', 'transaction.succeeded', 'charge.success',
            'payout.succeeded', 'payout.success', 'payout.completed', 'payout.settled',
        ], true)) {
            return 'success';
        }

        if (in_array($state, ['reversed', 'payment.reversed', 'collection.reversed', 'payout.reversed'], true)) {
            return 'refunded';
        }

        if (in_array($state, [
            'failed', 'cancelled', 'canceled', 'declined', 'rejected', 'expired',
            'payment.failed', 'payment.expired', 'transaction.failed',
            'payout.failed', 'payout.rejected', 'payout.cancelled',
            'scheduled_payout.failed', 'scheduled_payout.missed',
        ], true)) {
            return 'failed';
        }

        return 'pending';
    }

    public function initiate(PaymentGateway $gateway, float $amount, string $currency, string $reference, array $metadata = []): array
    {
        $apiKey = trim($gateway->credential('api_key'));
        $merchantId = trim($gateway->credential('merchant_id'));

        if ($apiKey === '') {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => 'SnapCashPay is not currently configured. Please choose another payment method or contact support.',
                'admin_error' => 'SnapCashPay API key is not configured. Add your sk_live_ or sk_test_ API key in Admin → Payment Gateways (merchant_id is optional).',
                'raw' => ['missing_credentials' => true, 'reference' => $reference],
            ];
        }

        $curr = strtoupper(trim($currency ?: 'KES'));
        if ($curr !== 'KES') {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => "SnapCashPay Kenya mobile money prompts require currency KES (received {$curr}). Please switch currency to KES or choose another payment method.",
                'raw' => ['invalid_currency' => $curr],
            ];
        }

        $rawPhone = (string) ($metadata['phone'] ?? '');
        $normalizedPhone = self::normalizeKenyaPhone($rawPhone);
        $requestedChannel = strtolower(trim((string) ($metadata['snapcashpay_channel'] ?? '')));
        $network = self::resolveNetwork($requestedChannel, $normalizedPhone);
        $label = self::channelLabel($network);

        if (! self::isValidKenyaMobile($rawPhone)) {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => "Please enter a valid Kenyan {$label} phone number (e.g. ".($network === 'airtel_ke' ? '0733123456 or 0100123456' : '0712345678 or 0112345678').') to receive the payment prompt.',
                'raw' => ['invalid_phone' => $rawPhone, 'network' => $network],
            ];
        }

        // Official Snap Pay v1 `POST /collections`: whole number in major units (KES has no cents), 1..10,000,000.
        $wholeAmount = max(1, (int) round($amount));
        $clientRef = $this->sanitizeClientReference($reference);
        $idempotencyKey = $this->buildIdempotencyKey($reference, (string) ($metadata['idempotency_key'] ?? ''));

        $headers = [
            'Authorization' => 'Bearer '.$apiKey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Idempotency-Key' => $idempotencyKey,
        ];
        if ($merchantId !== '') {
            $headers['X-Merchant-Id'] = $merchantId;
        }

        $payload = [
            'amount' => $wholeAmount,
            'currency' => $curr,
            'phone' => $normalizedPhone,
            'network' => $network,
            'client_reference' => $clientRef,
            'description' => mb_substr(trim((string) ($metadata['description'] ?? 'Remitova service payment')), 0, 120),
        ];

        $notifyUrl = url('/api/v1/payments/snapcashpay/webhook');
        if (str_starts_with(strtolower($notifyUrl), 'https://')) {
            $payload['notify_url'] = $notifyUrl;
        }

        $endpoint = $this->collectionsEndpoint($gateway);

        try {
            $res = Http::timeout(30)
                ->withHeaders($headers)
                ->post($endpoint, $payload);

            $rawBody = $res->body();
            $json = $res->json();
            $isValidJson = is_array($json);
            if (! $isValidJson) {
                $json = ['raw_body' => mb_substr($rawBody, 0, 500)];
            }

            $dataNode = is_array($json['data'] ?? null) ? $json['data'] : [];
            $state = strtolower(trim((string) ($json['status'] ?? $dataNode['status'] ?? '')));
            $redirectUrl = $isValidJson ? $this->extractRedirectUrl($json) : null;

            $gwRef = trim((string) (
                $json['reference']
                ?? $dataNode['transaction_id']
                ?? $dataNode['reference']
                ?? $dataNode['id']
                ?? $json['transaction_id']
                ?? $json['id']
                ?? ''
            ));

            $errorCode = strtolower(trim((string) ($json['error'] ?? $json['failure_code'] ?? $dataNode['failure_code'] ?? '')));
            $failureReason = trim((string) (
                $json['failure_reason']
                ?? $dataNode['failure_reason']
                ?? ''
            ));
            $apiMessage = trim((string) (
                $failureReason !== ''
                    ? $failureReason
                    : ($json['message'] ?? $dataNode['message'] ?? ($json['errors'] ?? null ? json_encode($json['errors']) : '') ?? ($json['details'] ?? null ? json_encode($json['details']) : '') ?? '')
            ));

            // Strict validation: never claim a prompt was sent unless Snap Pay returned
            // a 2xx JSON response containing a collection reference (or redirect URL)
            // and a non-failed status (per docs, HTTP 202 can still carry `status: "failed"`).
            $isErrorFlag = ! $isValidJson
                || ($json['success'] ?? null) === false
                || $errorCode !== ''
                || in_array($state, ['error', 'failed', 'false', 'cancelled', 'canceled', 'declined', 'expired', 'reversed'], true)
                || ($gwRef === '' && $redirectUrl === null);

            $ok = $res->successful() && ! $isErrorFlag;

            if (! $ok) {
                if (! $isValidJson) {
                    $adminMsg = "SnapCashPay returned a non-JSON response (HTTP {$res->status()} at {$endpoint}). Verify the Base URL in Admin → Payment Gateways (leave blank to use https://snapcashpay.com/api/v1 for sk_live_ keys or https://uat.snapcashpay.com/api/v1 for sk_test_ keys).";
                    $customerMsg = "We could not deliver the {$label} payment prompt right now. Please try again or choose another payment method.";
                } else {
                    $hint = trim((string) ($json['hint'] ?? ''));
                    $adminMsg = $errorCode === 'webhook_required'
                        ? "SnapCashPay HTTP {$res->status()} (webhook_required): Save HTTPS Webhook URL {$notifyUrl} in Business → Settings → WooCommerce & API → Webhooks."
                        : "SnapCashPay rejected {$label} collection (HTTP {$res->status()} at {$endpoint}".($errorCode !== '' ? ", code={$errorCode}" : '').')'.($apiMessage !== '' ? ": {$apiMessage}" : '').($hint !== '' ? " Hint: {$hint}" : '');

                    // Keep customer-facing message clear and free of API/host/sandbox/admin jargon.
                    $isSafeCustomerReason = $apiMessage !== ''
                        && ! preg_match('/\b(sandbox|uat\.|sk_test|sk_live|webhook_required|unauthenticated|key_expired|key_revoked|api\s*key|bearer|endpoint|merchant\s*portal)\b/i', $apiMessage);
                    $customerMsg = $isSafeCustomerReason
                        ? "SnapCashPay {$label} prompt could not be sent: {$apiMessage}"
                        : "We could not send the {$label} payment prompt to +{$normalizedPhone}. Please check that the number matches {$label} and try again, or switch to another payment method.";
                }

                return [
                    'success' => false,
                    'status' => 'failed',
                    'gateway_reference' => $gwRef !== '' ? $gwRef : null,
                    'redirect_url' => null,
                    'snapcashpay_network' => $network,
                    'message' => $customerMsg,
                    'admin_error' => $adminMsg,
                    'raw' => $json,
                ];
            }

            $isInstantSuccess = in_array($state, ['succeeded', 'success', 'completed', 'paid', 'settled'], true) && $redirectUrl === null;
            $defaultMsg = $redirectUrl
                ? 'Redirecting to SnapCashPay secure checkout…'
                : ($isInstantSuccess
                    ? "{$label} payment confirmed immediately."
                    : "{$label} payment prompt sent to +{$normalizedPhone}. Enter your {$label} PIN on your phone to approve KES ".number_format($wholeAmount).'.');

            return [
                'success' => true,
                'status' => $isInstantSuccess ? 'success' : 'pending',
                'gateway_reference' => $gwRef !== '' ? $gwRef : $reference,
                'redirect_url' => $redirectUrl,
                'charge_status' => $state !== '' ? $state : 'processing',
                'snapcashpay_network' => $network,
                'network_receipt' => $json['network_receipt'] ?? $dataNode['network_receipt'] ?? null,
                'display_text' => $defaultMsg,
                'message' => ($redirectUrl === null && $apiMessage !== '' && ! preg_match('/\b(sandbox|uat\.|sk_test|sk_live)\b/i', $apiMessage))
                    ? $apiMessage
                    : $defaultMsg,
                'raw' => $json,
            ];
        } catch (Throwable $e) {
            $errText = $e->getMessage();
            $adminHint = '';
            if (stripos($errText, 'Could not resolve host') !== false || stripos($errText, 'cURL error 6') !== false) {
                $host = (string) (parse_url($endpoint, PHP_URL_HOST) ?: $endpoint);
                $adminHint = " DNS lookup failed for {$host}. In Admin → Settings → Payment Gateways → SnapCashPay, leave Base URL blank to use official https://snapcashpay.com/api/v1 (live sk_live_) or https://uat.snapcashpay.com/api/v1 (sandbox sk_test_).";
            }

            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'snapcashpay_network' => $network,
                'message' => 'SnapCashPay is temporarily unreachable. Please try again or switch to another active payment method.',
                'admin_error' => 'Could not connect to SnapCashPay ('.$endpoint.'): '.$errText.$adminHint,
                'raw' => ['exception' => $errText, 'endpoint' => $endpoint],
            ];
        }
    }

    public function verify(PaymentGateway $gateway, string $reference): array
    {
        $apiKey = trim($gateway->credential('api_key'));
        if ($apiKey === '') {
            return [
                'success' => false,
                'status' => 'pending',
                'gateway_reference' => $reference,
                'amount' => null,
                'message' => 'SnapCashPay is not configured; cannot verify payment status.',
                'raw' => ['missing_credentials' => true],
            ];
        }

        try {
            $headers = ['Authorization' => 'Bearer '.$apiKey, 'Accept' => 'application/json'];
            $merchantId = trim($gateway->credential('merchant_id'));
            if ($merchantId !== '') {
                $headers['X-Merchant-Id'] = $merchantId;
            }

            $res = Http::timeout(20)
                ->withHeaders($headers)
                ->get($this->statusEndpoint($gateway, $reference));

            $json = $res->json();

            // If queried with our internal client_reference (`KAD-TX-...`) and 404 returned,
            // fall back to `GET /collections?client_reference=...` per official API v1 docs.
            if ($res->status() === 404 && str_starts_with($reference, 'KAD-')) {
                $listRes = Http::timeout(20)
                    ->withHeaders($headers)
                    ->get($this->collectionsEndpoint($gateway), ['client_reference' => $reference, 'per_page' => 10]);
                $listJson = $listRes->json();
                if ($listRes->successful() && is_array($listJson) && is_array($listJson['data'] ?? null) && $listJson['data'] !== []) {
                    $rows = $listJson['data'];
                    $picked = $rows[0];
                    foreach ($rows as $row) {
                        if (is_array($row) && $this->mapStatus((string) ($row['status'] ?? '')) === 'success') {
                            $picked = $row;
                            break;
                        }
                    }
                    $res = $listRes;
                    $json = $picked;
                }
            }

            if (! is_array($json)) {
                return [
                    'success' => false,
                    'status' => 'pending',
                    'gateway_reference' => $reference,
                    'amount' => null,
                    'message' => 'Still awaiting a valid status response from SnapCashPay.',
                    'raw' => ['raw_body' => mb_substr($res->body(), 0, 500)],
                ];
            }

            $dataNode = is_array($json['data'] ?? null) ? $json['data'] : $json;
            $rawState = strtolower(trim((string) ($dataNode['status'] ?? $json['status'] ?? 'pending')));
            $mapped = $this->mapStatus($rawState);
            if ($mapped === 'refunded') {
                $mapped = 'failed';
            }

            $failureReason = trim((string) ($dataNode['failure_reason'] ?? $json['failure_reason'] ?? ''));
            $networkReceipt = $dataNode['network_receipt'] ?? $json['network_receipt'] ?? null;
            $amountRaw = $dataNode['amount'] ?? $json['amount'] ?? null;
            $currency = strtoupper(trim((string) ($dataNode['currency'] ?? $json['currency'] ?? '')));

            $message = $failureReason !== ''
                ? $failureReason
                : (string) ($json['message'] ?? ($mapped === 'success'
                    ? 'SnapCashPay payment confirmed'.($networkReceipt ? " (Receipt: {$networkReceipt})" : '').'.'
                    : ($mapped === 'failed'
                        ? ($rawState === 'expired' ? 'Payment prompt expired before approval. Please try again.' : 'Payment was declined or cancelled.')
                        : 'Payment prompt is still awaiting PIN approval on your phone.')));

            return [
                'success' => $res->successful(),
                'status' => $mapped,
                'gateway_status' => $rawState,
                'gateway_reference' => (string) ($dataNode['reference'] ?? $dataNode['transaction_id'] ?? $json['transaction_id'] ?? $reference),
                'amount' => is_numeric($amountRaw) ? (float) $amountRaw : null,
                'currency' => $currency,
                'network_receipt' => is_string($networkReceipt) && $networkReceipt !== '' ? $networkReceipt : null,
                'message' => $message,
                'raw' => $json,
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
            'refund_reference' => 'SCP-REF-'.strtoupper(substr(md5($transactionId.microtime()), 0, 10)),
            'message' => 'SnapCashPay refund recorded (confirm settlement via SnapCashPay merchant dashboard).',
            'raw' => ['transaction_id' => $transactionId, 'amount' => $amount, 'reason' => $reason],
        ];
    }

    /**
     * Verify `X-Snap-Signature-V2: t=<unix>,v1=<hex>[,v1=<old_hex>]` over `"{t}.{rawBody}"`
     * with +/- 5 minute replay protection (official Snap Pay webhook v1.1 spec).
     *
     * @param  array<int,string>  $secrets
     */
    protected function verifySignatureV2(string $rawBody, string $header, array $secrets): bool
    {
        $t = null;
        $v1List = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            $k = strtolower(trim($k));
            $v = trim($v);
            if ($k === 't') {
                $t = $v;
            } elseif ($k === 'v1' && $v !== '') {
                $v1List[] = $v;
            }
        }

        if ($t === null || ! ctype_digit($t) || $v1List === []) {
            return false;
        }
        if (abs(time() - (int) $t) > self::WEBHOOK_TIMESTAMP_TOLERANCE) {
            return false;
        }

        $signed = $t.'.'.$rawBody;
        foreach ($secrets as $secret) {
            $expected = hash_hmac('sha256', $signed, $secret);
            foreach ($v1List as $given) {
                if (hash_equals($expected, $given)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Verify legacy `X-Snap-Signature: sha256=<hex>` (or bare `<hex>`) over exact raw body.
     *
     * @param  array<int,string>  $secrets
     */
    protected function verifyLegacySignature(string $rawBody, string $header, array $secrets): bool
    {
        $sig = trim($header);
        if ($sig === '') {
            return false;
        }

        foreach ($secrets as $secret) {
            $hex = hash_hmac('sha256', $rawBody, $secret);
            if (hash_equals($hex, $sig) || hash_equals('sha256='.$hex, $sig)) {
                return true;
            }
        }

        return false;
    }

    public function webhookHandle(PaymentGateway $gateway, Request $request): array
    {
        $rawSecret = trim($gateway->credential('api_secret'));
        // Allow comma-separated secrets during Snap Pay webhook secret rotation overlap.
        $secrets = array_values(array_filter(array_map('trim', explode(',', $rawSecret)), static fn (string $s): bool => $s !== ''));
        $rawBody = $request->getContent();

        $sigV2 = trim((string) ($request->header('X-Snap-Signature-V2') ?? ''));
        $legacySig = trim((string) (
            $request->header('X-Snap-Signature')
            ?? $request->header('X-SnapCashPay-Signature')
            ?? $request->header('X-SnapPay-Signature')
            ?? $request->header('X-Signature')
            ?? ''
        ));

        if ($secrets === []) {
            $valid = true;
        } elseif ($sigV2 !== '') {
            $valid = $this->verifySignatureV2($rawBody, $sigV2, $secrets);
        } else {
            $valid = $this->verifyLegacySignature($rawBody, $legacySig, $secrets);
        }

        $payload = $request->all();
        $event = strtolower(self::scalarText($payload['event'] ?? $request->header('X-Snap-Event')));
        $dataNode = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        if ($event === 'webhook.test') {
            return [
                'valid_signature' => $valid,
                'is_test_ping' => true,
                'reference' => self::scalarText($payload['event_id'] ?? null, 'webhook.test'),
                'gateway_reference' => '',
                'status' => 'pending',
                'amount' => null,
                'raw' => $payload,
                'error' => $valid ? null : 'Invalid SnapCashPay HMAC signature.',
            ];
        }

        $rawState = self::scalarText(
            $dataNode['event_status']
            ?? $dataNode['status']
            ?? $payload['status']
            ?? ($event !== '' ? $event : null),
            'pending'
        );
        $mapped = $this->mapStatus($rawState);

        $clientRef = self::scalarText(
            $dataNode['client_reference']
            ?? $payload['client_reference']
            ?? $payload['reference']
            ?? $payload['order_reference']
            ?? $dataNode['order_reference']
            ?? $dataNode['reference']
            ?? null
        );
        $gwRef = self::scalarText(
            $dataNode['reference']
            ?? $dataNode['transaction_id']
            ?? $payload['transaction_id']
            ?? $dataNode['id']
            ?? null
        );
        $amountRaw = $dataNode['amount'] ?? $payload['amount'] ?? null;
        $networkReceipt = self::scalarText($dataNode['network_receipt'] ?? ($payload['network_receipt'] ?? null));
        $failureReason = self::scalarText($dataNode['failure_reason'] ?? ($dataNode['failure_message'] ?? ($payload['failure_reason'] ?? null)));

        $isPayoutEvent = str_starts_with($event, 'payout.')
            || str_starts_with($event, 'scheduled_payout.')
            || strtolower(self::scalarText($dataNode['object'] ?? null)) === 'payout';

        return [
            'valid_signature' => $valid,
            'event' => $event,
            'is_payout' => $isPayoutEvent,
            'reference' => $clientRef,
            'gateway_reference' => $gwRef,
            'status' => $mapped,
            'amount' => is_numeric($amountRaw) ? (float) $amountRaw : null,
            'network_receipt' => $networkReceipt !== '' ? $networkReceipt : null,
            'failure_reason' => $failureReason !== '' ? $failureReason : null,
            'raw' => $payload,
            'error' => $valid ? null : 'Invalid SnapCashPay HMAC signature.',
        ];
    }
}
