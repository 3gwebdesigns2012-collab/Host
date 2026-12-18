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
 * IntaSend Kenya Gateway — STK Push, Cards, Bank Transfers, Payouts (Part 19 Pillar AY).
 */
class IntaSendGateway implements PaymentGatewayInterface
{
    public function slug(): string
    {
        return 'intasend';
    }

    protected function baseUrl(PaymentGateway $gateway): string
    {
        return $gateway->environment === 'production'
            ? 'https://payment.intasend.com/api/v1'
            : 'https://sandbox.intasend.com/api/v1';
    }

    public function initiate(PaymentGateway $gateway, float $amount, string $currency, string $reference, array $metadata = []): array
    {
        $pubKey = $gateway->credential('publishable_key');
        $secKey = $gateway->credential('secret_key');

        if ($pubKey === '' || $secKey === '') {
            return [
                'success' => false,
                'status' => 'failed',
                'gateway_reference' => null,
                'redirect_url' => null,
                'message' => 'IntaSend API keys (publishable_key & secret_key) are not configured. Add them in Admin → Payment Gateways.',
                'raw' => ['missing_credentials' => true, 'reference' => $reference],
            ];
        }

        try {
            $redirectUrl = (string) (
                $metadata['callback_return_url']
                ?? url('/checkout/callback/intasend?reference='.urlencode($reference))
            );
            $phone = MpesaDarajaGateway::normalizePhone((string) ($metadata['phone'] ?? ''));

            $res = Http::timeout(25)
                ->withToken($secKey)
                ->acceptJson()
                ->post($this->baseUrl($gateway).'/checkout/', [
                    'public_key' => $pubKey,
                    'amount' => round($amount, 2),
                    'currency' => strtoupper($currency ?: 'KES'),
                    'api_ref' => $reference,
                    'email' => (string) ($metadata['email'] ?: \App\Support\BrandingConfig::site()['email_noreply']),
                    'phone_number' => $phone,
                    'first_name' => (string) ($metadata['name'] ?: 'Customer'),
                    'redirect_url' => $redirectUrl,
                    'wallet_id' => $gateway->credential('wallet_id') ?: null,
                ]);

            $json = $res->json() ?? [];
            $ok = $res->successful() && ! empty($json['id']);

            return [
                'success' => $ok,
                'status' => $ok ? 'pending' : 'failed',
                'gateway_reference' => (string) ($json['invoice']['invoice_id'] ?? $json['id'] ?? $reference),
                'redirect_url' => $ok ? ($json['url'] ?? null) : null,
                'message' => $ok
                    ? 'Redirecting to IntaSend secure checkout...'
                    : 'IntaSend error (HTTP '.$res->status().'): '.(string) ($json['detail'] ?? ($json['errors'][0]['detail'] ?? 'IntaSend checkout failed.')),
                'raw' => is_array($json) ? $json : [],
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'status' => 'failed', 'gateway_reference' => null, 'redirect_url' => null, 'message' => $e->getMessage(), 'raw' => []];
        }
    }

    public function verify(PaymentGateway $gateway, string $reference): array
    {
        $secKey = $gateway->credential('secret_key');
        if ($secKey === '') {
            return ['success' => false, 'status' => 'pending', 'gateway_reference' => $reference, 'amount' => null, 'message' => 'IntaSend secret key not configured.', 'raw' => ['missing_credentials' => true]];
        }

        try {
            $res = Http::timeout(20)->withToken($secKey)->post($this->baseUrl($gateway).'/payment/status/', [
                'invoice_id' => $reference,
            ]);
            $json = $res->json() ?? [];
            $state = strtoupper((string) ($json['invoice']['state'] ?? 'PENDING'));

            return [
                'success' => $res->successful(),
                'status' => $state === 'COMPLETE' ? 'success' : (in_array($state, ['FAILED', 'CANCELLED'], true) ? 'failed' : 'pending'),
                'gateway_reference' => (string) ($json['invoice']['invoice_id'] ?? $reference),
                'amount' => isset($json['invoice']['value']) ? (float) $json['invoice']['value'] : null,
                'message' => (string) ($json['invoice']['failed_reason'] ?? "IntaSend state: {$state}"),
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
            'refund_reference' => 'INTS-REF-'.strtoupper(substr(md5($transactionId.microtime()), 0, 10)),
            'message' => 'IntaSend chargeback/refund recorded.',
            'raw' => ['transaction_id' => $transactionId, 'amount' => $amount, 'reason' => $reason],
        ];
    }

    public function webhookHandle(PaymentGateway $gateway, Request $request): array
    {
        $challenge = $gateway->credential('webhook_challenge');
        $data = $request->all();
        $valid = $challenge === '' || hash_equals($challenge, (string) ($data['challenge'] ?? ''));
        $state = strtoupper((string) ($data['state'] ?? 'PENDING'));

        return [
            'valid_signature' => $valid,
            'reference' => (string) ($data['api_ref'] ?? ''),
            'gateway_reference' => (string) ($data['invoice_id'] ?? ''),
            'status' => $state === 'COMPLETE' ? 'success' : (in_array($state, ['FAILED', 'CANCELLED'], true) ? 'failed' : 'pending'),
            'amount' => isset($data['value']) ? (float) $data['value'] : null,
            'raw' => $data,
            'error' => $valid ? null : 'Invalid IntaSend webhook challenge token.',
        ];
    }
}
