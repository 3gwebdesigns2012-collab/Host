<?php
namespace App\Services\Payments;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Snap Pay (SnapCashPay) Merchant API v1 client — https://snapcashpay.com/docs
 *
 *   sandbox   https://uat.snapcashpay.com/api/v1    key sk_test_…
 *   live      https://snapcashpay.com/api/v1         key sk_live_…
 *
 * The two environments are completely separate: a sandbox key only works on the sandbox URL and a live key
 * only on the live URL. Every request is `Authorization: Bearer <key>` + `Accept: application/json`; writes take an
 * `Idempotency-Key` (8–64 of [A-Za-z0-9_-]); amounts are whole major units on the way in and decimal strings on
 * the way out; errors are `{error, message}` JSON.
 *
 * The "platform API" hosts used by Snap Pay's WooCommerce plugin (api.snapcashpay.com / sandbox-api.snapcashpay.com,
 * `merchant/*` paths) are a different product and answer 404 for collections; they are migrated to the hosts above.
 */
final class SnapCashPayClient
{
    public const LIVE = 'https://snapcashpay.com/api/v1';
    public const SANDBOX = 'https://uat.snapcashpay.com/api/v1';

    /** Mobile-money networks Snap Pay collects on; our checkout "channel" => the API's `network`. Telkom Money is not one of them. */
    public const NETWORKS = ['mpesa' => 'mpesa_ke', 'airtel' => 'airtel_ke'];

    /** Hosts saved by earlier releases; they are migrated, never used. */
    private const LEGACY_HOSTS = [
        'https://api.snapcashpay.com/api/v1' => self::LIVE, 'https://sandbox-api.snapcashpay.com/api/v1' => self::SANDBOX,
        'https://snapcashpay.com/api/v1' => self::LIVE, 'https://uat.snapcashpay.com/api/v1' => self::SANDBOX,
    ];

    public function __construct(private readonly string $baseUrl, private readonly string $apiKey) {}

    public static function environment(array $credentials): string
    {
        return ($credentials['environment'] ?? '') === 'live' ? 'live' : 'sandbox';
    }

    /** The documented host for the saved environment. A base_url is honoured only when it is HTTPS on a snapcashpay.com host (support may issue a different endpoint). */
    public static function baseUrl(array $credentials): string
    {
        $override = rtrim(trim((string)($credentials['base_url'] ?? '')), '/');
        if (isset(self::LEGACY_HOSTS[$override])) { return self::LEGACY_HOSTS[$override]; }
        if ($override !== '' && preg_match('#^https://([a-z0-9-]+\.)*snapcashpay\.com/#i', $override.'/') === 1) { return $override; }
        return self::environment($credentials) === 'live' ? self::LIVE : self::SANDBOX;
    }

    public static function forCredentials(array $credentials): self
    {
        return new self(self::baseUrl($credentials), trim((string)($credentials['api_key'] ?? '')));
    }

    /** Plain-language reason the saved credentials cannot work, or null when they look right. */
    public static function credentialProblem(array $credentials): ?string
    {
        $key = trim((string)($credentials['api_key'] ?? ''));
        $environment = self::environment($credentials);
        if ($key === '') { return 'Enter the SnapCashPay API key.'; }
        if (str_starts_with($key, 'sk_test_') && $environment === 'live') { return 'That is a SnapCashPay test key (sk_test_…). Choose the Sandbox environment, or paste the live key (sk_live_…).'; }
        if (str_starts_with($key, 'sk_live_') && $environment !== 'live') { return 'That is a SnapCashPay live key (sk_live_…). Choose the Live environment, or paste the test key (sk_test_…).'; }
        return null;
    }

    /** The API's `network` for a checkout channel, or null when Snap Pay does not collect on that rail. */
    public static function networkFor(string $channel): ?string
    {
        return self::NETWORKS[$channel] ?? null;
    }

    /**
     * Body of POST /collections (Collect a payment): one prompt to the payer's phone.
     *
     * `amount` is a whole number of shillings (mobile money takes no cents), `client_reference` is our own id and
     * comes back on every read and webhook, `notify_url` sends this collection's webhooks to the reseller-scoped
     * receiver even when the account's default Webhook URL points elsewhere.
     *
     * @param int $amountMinor price in minor units; must be whole shillings (see assertWholeShillings)
     */
    public static function collectPayload(int $amountMinor, string $currency, string $phone, string $channel, string $reference, string $callbackUrl, string $description = 'Internet bundle'): array
    {
        $network = self::networkFor($channel) ?? 'mpesa_ke';
        return [
            'amount' => intdiv($amountMinor, 100),
            'currency' => $currency,
            'phone' => $phone,
            'network' => $network,
            'client_reference' => $reference,
            'description' => mb_substr($description !== '' ? $description : 'Internet bundle', 0, 120),
            'notify_url' => $callbackUrl,
        ];
    }

    /** Mobile money collects whole shillings only; a price with cents cannot be prompted for. */
    public static function isWholeShillings(int $amountMinor): bool
    {
        return $amountMinor >= 100 && $amountMinor % 100 === 0;
    }

    /**
     * A 202 whose collection is already `failed` means the network refused the prompt: nothing was sent.
     * Returns the provider's plain-words reason, or null when the prompt went out.
     */
    public static function collectionProblem(array $response): ?string
    {
        $status = strtolower((string)($response['status'] ?? ''));
        if (! in_array($status, ['failed', 'expired', 'cancelled'], true)) { return null; }
        $reason = trim((string)($response['failure_reason'] ?? $response['message'] ?? ''));
        $code = trim((string)($response['failure_code'] ?? ''));
        return 'SnapCashPay reports that the network refused the prompt'.($code !== '' ? ' ('.$code.')' : '').($reason !== '' ? ': '.$reason : '.');
    }

    /**
     * Why a collect call failed, and whether the answer is final.
     *
     * @return array{definitive: bool, reason: string}
     */
    public static function explainFailure(Throwable $e): array
    {
        if ($e instanceof SnapCashPayRefused) { return ['definitive' => true, 'reason' => $e->reason]; }
        if ($e instanceof RequestException) {
            $status = $e->response->status();
            $body = $e->response->json();
            $detail = is_array($body) ? trim((string)($body['message'] ?? $body['error'] ?? '')) : '';
            if ($detail === '') { $detail = trim(preg_replace('/\s+/', ' ', mb_substr(strip_tags((string)$e->response->body()), 0, 160))); }
            if ($detail === '') { $detail = 'no reason given'; }
            $code = is_array($body) && ! empty($body['error']) ? ' ['.(string)$body['error'].']' : '';
            if ($status === 429) {
                $retry = (string)($e->response->header('Retry-After')[0] ?? '');
                return ['definitive' => true, 'reason' => sprintf('SnapCashPay is rate-limiting prompts right now (HTTP 429%s)%s: %s', $code, $retry !== '' ? ', retry after '.$retry.' s' : '', $detail)];
            }
            if ($status >= 400 && $status < 500) {
                return ['definitive' => true, 'reason' => sprintf('SnapCashPay refused the request (HTTP %d%s): %s', $status, $code, $detail)];
            }
            return ['definitive' => false, 'reason' => sprintf('SnapCashPay did not confirm the request (HTTP %d): %s', $status, $detail)];
        }
        return ['definitive' => false, 'reason' => 'SnapCashPay could not be reached: '.mb_substr($e->getMessage(), 0, 160)];
    }

    private function request(string $method, string $path, array $data = [], ?string $idempotencyKey = null): array
    {
        if ($this->apiKey === '') { throw new \RuntimeException('SnapCashPay API key is not configured'); }
        $url = rtrim($this->baseUrl, '/').'/'.ltrim($path, '/');
        $request = Http::acceptJson()->asJson()->withToken($this->apiKey)->timeout(30);
        if ($idempotencyKey !== null && $idempotencyKey !== '') { $request = $request->withHeaders(['Idempotency-Key' => self::idempotencyKey($idempotencyKey)]); }
        $response = $request->send(strtoupper($method), $url, in_array(strtoupper($method), ['GET', 'DELETE'], true) ? ['query' => $data] : ['json' => $data]);
        $response->throw();
        return $response->json() ?? [];
    }

    /** The API accepts 8–64 letters, digits, `-` or `_`; anything else is replaced by a stable digest of the original key. */
    public static function idempotencyKey(string $key): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '', $key);
        if ($clean === '' || strlen($clean) < 8 || strlen($clean) > 64) { return substr(hash('sha256', $key), 0, 40); }
        return $clean;
    }

    /** POST /collections — throws SnapCashPayRefused when the 202 already says the network refused the prompt. */
    public function collect(array $payload, string $idempotencyKey): array
    {
        $response = $this->request('POST', 'collections', $payload, $idempotencyKey);
        $problem = self::collectionProblem($response);
        if ($problem !== null) { throw new SnapCashPayRefused($problem, (string)($response['reference'] ?? '')); }
        return $response;
    }

    /** GET /collections/{reference} — the collection, current. */
    public function transaction(string $reference): array { return $this->request('GET', 'collections/'.rawurlencode($reference)); }

    /** GET /collections?client_reference=&status=&from=&to=&per_page=&page= */
    public function transactions(array $query = []): array
    {
        if (isset($query['limit'])) { $query['per_page'] = $query['limit']; unset($query['limit']); }
        return $this->request('GET', 'collections', $query);
    }

    /** GET /balance — the business balance plus one row per wallet (KES, UGX). */
    public function wallet(): array { return $this->request('GET', 'balance'); }

    /** POST /payouts — amount, currency?, recipient_phone, recipient_name, recipient_country, network, narration?, client_reference? */
    public function payout(array $payload, string $idempotencyKey): array { return $this->request('POST', 'payouts', $payload, $idempotencyKey); }
    public function payoutStatus(string $reference): array { return $this->request('GET', 'payouts/'.rawurlencode($reference)); }
    public function payouts(array $query = []): array
    {
        if (isset($query['limit'])) { $query['per_page'] = $query['limit']; unset($query['limit']); }
        return $this->request('GET', 'payouts', $query);
    }

    /** GET /rates?from=KES&to=UGX&amount= */
    public function rates(array $params = []): array { return $this->request('GET', 'rates', $params); }

    /** POST /accounts/lookup {phone, country, network?} */
    public function lookup(array $params): array
    {
        if (isset($params['account'])) { $params['phone'] = $params['account']; unset($params['account']); }
        return $this->request('POST', 'accounts/lookup', $params);
    }

    /** POST /payment-links {title, amount, currency?, description?, client_reference?, return_url?, notify_url?, expires_in_minutes?} */
    public function paymentLink(array $params, string $idempotencyKey): array { return $this->request('POST', 'payment-links', $params, $idempotencyKey); }
    public function paymentLinkStatus(string $reference): array { return $this->request('GET', 'payment-links/'.rawurlencode($reference)); }
    public function cancelPaymentLink(string $reference): array { return $this->request('POST', 'payment-links/'.rawurlencode($reference).'/cancel'); }

    /** Conversions between the KES and UGX wallets: quote (locks a rate), then convert. */
    public function quoteConversion(array $params): array { return $this->request('POST', 'conversions/quote', $params); }
    public function convert(array $params, string $idempotencyKey): array { return $this->request('POST', 'conversions', $params, $idempotencyKey); }

    /* ---- names the rest of the platform already calls; same endpoints ---- */
    public function collection(array $payload, string $idempotencyKey): array { return $this->collect($payload, $idempotencyKey); }
    public function collectionStatus(string $reference): array { return $this->transaction($reference); }
    public function balance(): array { return $this->wallet(); }
    public function payment(string $reference): array { return $this->transaction($reference); }
    public function withdrawal(array $payload, string $idempotencyKey): array { return $this->payout($payload, $idempotencyKey); }
    public function withdrawalStatus(string $reference): array { return $this->payoutStatus($reference); }
    public function withdrawals(array $query = []): array { return $this->payouts($query); }
}
