<?php
namespace App\Services\Billing;

use App\Services\Payments\SnapCashWebhook;
use App\Support\CredentialFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * How resellers pay their RemitOva package invoices (feature 5.38, extended): M-Pesa STK + Paybill, Paystack,
 * PayPal and SnapCashPay, with the platform's own keys (entered key by key in the console, never as JSON),
 * automatic subscription activation once a verified payment lands, and manual settlement by the admin.
 *
 * Every provider funnels into PlatformBillingService::settle(), so activation rules live in one place.
 */
final class PlatformPaymentGateways
{
    public const PROVIDERS = [
        'mpesa_daraja' => ['label' => 'M-Pesa (Daraja)', 'description' => 'STK push to the reseller\'s phone and Paybill payments from the M-Pesa menu.'],
        'paystack' => ['label' => 'Paystack', 'description' => 'Hosted checkout — cards, M-Pesa and Airtel Money. The reseller is redirected to Paystack and returns here automatically.'],
        'paypal' => ['label' => 'PayPal', 'description' => 'PayPal checkout for international resellers (PayPal balance and cards).'],
        'snapcashpay' => ['label' => 'SnapCashPay', 'description' => 'SnapCashPay collection request (M-Pesa / Airtel Money push) confirmed by a signed callback.'],
    ];

    public function __construct(private readonly PlatformBillingService $billing) {}

    /** Stored keys for a provider (null when not configured). @return array<string,string>|null */
    public function credentials(string $provider): ?array
    {
        $row = DB::table('platform_payment_credentials')->where('scope_key', 'platform')->where('provider', $provider)->where('enabled', true)->first();
        if (! $row) { return null; }
        try { $credentials = json_decode(Crypt::decryptString((string)$row->credentials_encrypted), true) ?: []; } catch (Throwable) { return null; }
        foreach ($this->requiredKeys($provider) as $key) { if (empty($credentials[$key])) { return null; } }
        return $credentials;
    }

    /** @return string[] */
    public function requiredKeys(string $provider): array
    {
        $keys = [];
        foreach (CredentialFields::platformGateway($provider) as $field) { if ($field['required']) { $keys[] = $field['key']; } }
        return $keys;
    }

    /** Admin view: every gateway with its key fields, configuration state and the URLs to register at the provider. @return array<int, array<string, mixed>> */
    public function summary(): array
    {
        $out = [];
        foreach (self::PROVIDERS as $code => $meta) {
            $credentials = $this->credentials($code);
            $row = DB::table('platform_payment_credentials')->where('scope_key', 'platform')->where('provider', $code)->first();
            $stored = [];
            if ($row) { try { $stored = json_decode(Crypt::decryptString((string)$row->credentials_encrypted), true) ?: []; } catch (Throwable) { $stored = []; } }
            $out[] = [
                'code' => $code,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'enabled' => (bool)($row->enabled ?? false),
                'configured' => $credentials !== null,
                'environment' => (string)($stored['environment'] ?? ''),
                'set_keys' => array_values(array_intersect(array_keys($stored), array_map(static fn($f) => $f['key'], CredentialFields::platformGateway($code)))),
                'missing' => array_values(array_diff($this->requiredKeys($code), array_keys($stored))),
                'updated_at' => $row?->updated_at,
                'fields' => CredentialFields::platformGateway($code),
                'return_url' => in_array($code, ['paystack', 'paypal'], true) ? url('/platform/pay/'.$code.'/return') : null,
                'webhook_url' => in_array($code, ['paystack', 'paypal', 'snapcashpay'], true) ? url('/api/platform/'.$code.'/webhook') : null,
                'callback_url' => $code === 'mpesa_daraja' ? url('/api/platform/mpesa/callback') : null,
            ];
        }
        return $out;
    }

    /** Store the owner's keys for a gateway (only declared keys are kept; secrets are never returned). */
    public function save(string $provider, array $keys, bool $enabled = true, ?int $actorId = null): array
    {
        abort_unless(isset(self::PROVIDERS[$provider]), 404, 'Unknown payment gateway.');
        $fields = CredentialFields::platformGateway($provider);
        $row = DB::table('platform_payment_credentials')->where('scope_key', 'platform')->where('provider', $provider)->first();
        $stored = [];
        if ($row) { try { $stored = json_decode(Crypt::decryptString((string)$row->credentials_encrypted), true) ?: []; } catch (Throwable) { $stored = []; } }
        // Blank keys keep the stored value; the merged set must still contain every required key.
        $clean = array_merge($stored, CredentialFields::filter($fields, $keys));
        $labels = []; foreach ($fields as $f) { $labels[$f['key']] = $f['label']; }
        foreach ($this->requiredKeys($provider) as $key) { if (empty($clean[$key])) { abort(422, 'Missing '.($labels[$key] ?? $key).'.'); } }
        if (!isset($clean['environment'])) { $clean['environment'] = 'sandbox'; }
        if (isset($clean['usd_rate']) && (!is_numeric($clean['usd_rate']) || (float)$clean['usd_rate'] <= 0)) { abort(422, 'The KES to USD rate must be a positive number, e.g. 129.'); }
        if (isset($clean['usd_rate'])) { $clean['usd_rate'] = (string)(float)$clean['usd_rate']; }
        DB::table('platform_payment_credentials')->updateOrInsert(['scope_key' => 'platform', 'provider' => $provider], ['credentials_encrypted' => Crypt::encryptString(json_encode($clean, JSON_UNESCAPED_SLASHES)), 'enabled' => $enabled, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('audit_events')->insert(['actor_id' => $actorId, 'event' => 'platform.payment_gateway_saved', 'subject_type' => 'platform', 'subject_id' => $provider, 'metadata' => json_encode(['keys' => array_keys($clean), 'environment' => $clean['environment'], 'enabled' => $enabled]), 'created_at' => now()]);
        return ['code' => $provider, 'enabled' => $enabled, 'configured' => $this->credentials($provider) !== null, 'set_keys' => array_keys($clean)];
    }

    /** What the reseller console offers for paying an invoice. @return array<int, array<string, mixed>> */
    public function paymentOptions(): array
    {
        $mpesa = $this->billing->credentialsSummary();
        $paybill = (string)($mpesa['paybill_number'] ?? '');
        $options = [];
        $options[] = ['code' => 'mpesa_stk', 'label' => 'M-Pesa STK push', 'kind' => 'push', 'available' => (bool)$mpesa['configured'], 'hint' => 'Enter your M-Pesa number; a payment request appears on your phone.'];
        $options[] = ['code' => 'mpesa_paybill', 'label' => 'Lipa na M-Pesa Paybill', 'kind' => 'claim', 'available' => (bool)$mpesa['configured'] && $paybill !== '', 'paybill_number' => $paybill, 'hint' => 'Pay from the M-Pesa menu to Paybill '.$paybill.', account number = invoice reference, then record the M-Pesa code.'];
        foreach (['paystack', 'paypal', 'snapcashpay'] as $provider) {
            $credentials = $this->credentials($provider);
            $options[] = ['code' => $provider, 'label' => self::PROVIDERS[$provider]['label'], 'kind' => $provider === 'snapcashpay' ? 'push' : 'redirect', 'available' => $credentials !== null, 'environment' => (string)($credentials['environment'] ?? ''), 'hint' => self::PROVIDERS[$provider]['description'].($provider === 'paypal' ? ' PayPal charges in USD at the platform\'s rate.' : '')];
        }
        $bank = \App\Services\Platform\PlatformSettings::get('payments');
        $options[] = ['code' => 'bank_transfer', 'label' => 'Bank transfer or cash', 'kind' => 'manual', 'available' => true, 'hint' => 'Pay to the RemitOva account below (or in cash) and share the receipt; the RemitOva team activates your package after confirmation.', 'bank' => ['bank_name' => (string)($bank['bank_name'] ?? ''), 'account_name' => (string)($bank['account_name'] ?? ''), 'account_number' => (string)($bank['account_number'] ?? ''), 'note' => (string)($bank['manual_payment_note'] ?? '')]];
        return $options;
    }

    /**
     * Start a payment for an invoice with a gateway. Returns mode=redirect (send the browser to redirect_url)
     * or mode=push (the provider asks the customer's phone for a PIN).
     *
     * @return array{mode: string, redirect_url?: string, message: string, invoice: object, reference?: string}
     */
    public function start(string $provider, object $invoice, ?string $phone, ?string $email): array
    {
        abort_unless(isset(self::PROVIDERS[$provider]) && $provider !== 'mpesa_daraja', 404, 'Unknown payment gateway.');
        $credentials = $this->credentials($provider);
        abort_if($credentials === null, 409, ucfirst($provider).' is not configured yet. Use another payment method.');
        abort_unless(in_array($invoice->status, ['pending', 'processing', 'failed'], true), 409, 'This invoice is '.$invoice->status.' and cannot be paid again.');
        $environment = (string)($credentials['environment'] ?? 'sandbox');
        $reference = (string)$invoice->reference.'-'.Str::lower(Str::random(6));
        try {
            return match ($provider) {
                'paystack' => $this->startPaystack($invoice, $credentials, $reference, $email),
                'paypal' => $this->startPaypal($invoice, $credentials, $reference),
                'snapcashpay' => $this->startSnapCashPay($invoice, $credentials, $environment, $reference, (string)$phone),
            };
        } catch (HttpException $e) { throw $e; } catch (Throwable $e) {
            Log::warning('platform.payment_gateway_error', ['gateway' => $provider, 'invoice' => $invoice->id, 'error' => $e->getMessage()]);
            abort(502, ucfirst($provider).' could not start the payment ('.$e->getMessage().'). Try another method or pay by Paybill.');
        }
    }

    /** Called by the browser return URL: confirm with the provider and settle when paid. @return string paid|pending|failed|unknown */
    public function verifyReturn(string $provider, string $reference): string
    {
        $invoice = $this->invoiceByReference($reference);
        if (! $invoice) { return 'unknown'; }
        if ($invoice->status === 'paid') { return 'paid'; }
        $credentials = $this->credentials($provider);
        if ($credentials === null) { return 'unknown'; }
        $environment = (string)($credentials['environment'] ?? 'sandbox');
        try {
            if ($provider === 'paystack') {
                $data = $this->paystackHttp($credentials)->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference))->throw()->json('data');
                return $this->applyPaystackEvent($invoice, $data ?? []);
            }
            if ($provider === 'paypal') {
                $orderId = (string)($invoice->gateway_reference ?: $reference);
                $response = $this->paypalHttp($credentials, $environment)->post('/v2/checkout/orders/'.rawurlencode($orderId).'/capture')->throw();
                $body = $response->json();
                $status = strtolower((string)($body['status'] ?? ''));
                if ($status === 'completed') {
                    $capture = $body['purchase_units'][0]['payments']['captures'][0] ?? [];
                    $amount = (string)($capture['amount']['value'] ?? '');
                    if ($amount !== '' && (int)round((float)$amount * 100) !== $this->paypalAmount($invoice, $credentials)['minor']) { return 'failed'; }
                    $this->billing->settle($invoice, 'paypal', (string)($capture['id'] ?? $orderId), null, null, ['gateway' => 'paypal', 'gateway_reference' => $orderId]);
                    return 'paid';
                }
                return in_array($status, ['approved', 'created', 'saved', 'payer_action_required'], true) ? 'pending' : 'failed';
            }
        } catch (Throwable) {
            return 'pending';
        }
        return 'unknown';
    }

    /** Signed provider callbacks (Paystack, PayPal, SnapCashPay). @return array{status: string, event: ?string} */
    public function webhook(Request $request, string $provider): array
    {
        $credentials = $this->credentials($provider);
        abort_if($credentials === null, 501, ucfirst($provider).' is not configured.');
        $body = $request->getContent();
        $headers = [];
        foreach ($request->headers->all() as $key => $value) { $headers[strtolower($key)] = is_array($value) ? (string)($value[0] ?? '') : (string)$value; }
        $payload = json_decode($body, true);
        if (! is_array($payload)) { return ['status' => 'ignored', 'event' => null]; }

        if ($provider === 'paystack') {
            $expected = hash_hmac('sha512', $body, (string)$credentials['secret_key']);
            if (! hash_equals($expected, (string)($headers['x-paystack-signature'] ?? ''))) { return ['status' => 'invalid_signature', 'event' => null]; }
            $event = (string)($payload['event'] ?? '');
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $invoice = $this->invoiceByReference((string)($data['reference'] ?? $data['reference'] ?? ''));
            if (! $invoice || !in_array($invoice->status, ['pending', 'processing', 'failed'], true)) { return ['status' => 'ignored', 'event' => $event]; }
            if ($event === 'charge.success') { return ['status' => $this->applyPaystackEvent($invoice, $data), 'event' => $event]; }
            if (in_array($event, ['charge.failed', 'charge.abandoned'], true)) { $this->billing->resetToPending($invoice, $event); return ['status' => 'failed', 'event' => $event]; }
            return ['status' => 'ignored', 'event' => $event];
        }

        if ($provider === 'snapcashpay') {
            $valid = app(SnapCashWebhook::class)->verify($body, $headers, (string)($credentials['webhook_secret'] ?? ''));
            if (! $valid) { return ['status' => 'invalid_signature', 'event' => null]; }
            return ['status' => $this->applySnapCashEvent($payload), 'event' => (string)($payload['type'] ?? $payload['event'] ?? '')];
        }

        if ($provider === 'paypal') {
            $environment = (string)($credentials['environment'] ?? 'sandbox');
            $webhookId = (string)($credentials['webhook_id'] ?? '');
            if ($webhookId === '') { return ['status' => 'webhook_id_missing', 'event' => null]; }
            $verification = $this->paypalHttp($credentials, $environment)->asJson()->post('/v1/notifications/verify-webhook-signature', [
                'transmission_id' => (string)($headers['paypal-transmission-id'] ?? ''), 'transmission_time' => (string)($headers['paypal-transmission-time'] ?? ''),
                'cert_url' => (string)($headers['paypal-cert-url'] ?? ''), 'auth_algo' => (string)($headers['paypal-auth-algo'] ?? ''),
                'transmission_sig' => (string)($headers['paypal-transmission-sig'] ?? ''), 'webhook_id' => $webhookId,
            ]);
            $status = strtolower((string)($verification->json('verification_status') ?? ''));
            if ($status !== 'success') { return ['status' => 'invalid_signature', 'event' => null]; }
            $event = (string)($payload['event_type'] ?? '');
            $resource = is_array($payload['resource'] ?? null) ? $payload['resource'] : [];
            $customId = (string)($resource['custom_id'] ?? '');
            $invoice = str_starts_with($customId, 'platform-invoice:') ? DB::table('platform_invoices')->where('id', (int)substr($customId, strlen('platform-invoice:')))->first() : $this->invoiceByReference((string)($resource['invoice_id'] ?? $resource['reference_id'] ?? ''));
            if (! $invoice || !in_array($invoice->status, ['pending', 'processing', 'failed'], true)) { return ['status' => 'ignored', 'event' => $event]; }
            if ($event === 'PAYMENT.CAPTURE.COMPLETED' || $event === 'CHECKOUT.ORDER.APPROVED') {
                $amount = (string)($resource['amount']['value'] ?? '');
                if ($amount !== '' && (int)round((float)$amount * 100) !== $this->paypalAmount($invoice, $credentials)['minor']) { return ['status' => 'amount_mismatch', 'event' => $event]; }
                $orderId = (string)($invoice->gateway_reference ?: ($resource['supplementary_data']['related_ids']['order_id'] ?? ''));
                $this->billing->settle($invoice, 'paypal', (string)($resource['id'] ?? $orderId), null, null, ['gateway' => 'paypal', 'gateway_reference' => $orderId ?: null]);
                return ['status' => 'paid', 'event' => $event];
            }
            return ['status' => 'ignored', 'event' => $event];
        }
        return ['status' => 'ignored', 'event' => null];
    }

    // ---- providers -------------------------------------------------------------------------------------

    private function startPaystack(object $invoice, array $credentials, string $reference, ?string $email): array
    {
        abort_unless(filter_var((string)$email, FILTER_VALIDATE_EMAIL), 422, 'An e-mail address is required for the Paystack checkout.');
        $response = $this->paystackHttp($credentials)->post('https://api.paystack.co/transaction/initialize', [
            'email' => $email, 'amount' => (int)$invoice->amount_minor, 'currency' => (string)$invoice->currency, 'reference' => $reference,
            'callback_url' => url('/platform/pay/paystack/return'),
            'metadata' => ['custom_fields' => [['display_name' => 'Invoice', 'variable_name' => 'invoice', 'value' => (string)$invoice->reference], ['display_name' => 'Package', 'variable_name' => 'package', 'value' => 'RemitOva package invoice']]],
        ])->throw();
        $url = (string)($response->json('data.authorization_url') ?? '');
        abort_if($url === '', 502, 'Paystack did not return a checkout link.');
        $this->billing->markProcessing($invoice, 'paystack', $reference);
        return ['mode' => 'redirect', 'redirect_url' => $url, 'reference' => $reference, 'message' => 'Redirecting to Paystack…', 'invoice' => $this->refresh($invoice)];
    }

    private function startPaypal(object $invoice, array $credentials, string $reference): array
    {
        $environment = (string)($credentials['environment'] ?? 'sandbox');
        $payable = $this->paypalAmount($invoice, $credentials);
        $amount = number_format($payable['minor'] / 100, 2, '.', '');
        $response = $this->paypalHttp($credentials, $environment)->post('/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $reference, 'invoice_id' => (string)$invoice->reference, 'custom_id' => 'platform-invoice:'.$invoice->id,
                'description' => 'RemitOva package invoice '.(string)$invoice->reference,
                'amount' => ['currency_code' => $payable['currency'], 'value' => $amount],
            ]],
            'application_context' => ['brand_name' => 'RemitOva', 'return_url' => url('/platform/pay/paypal/return'), 'cancel_url' => url('/reseller/billing?platform_payment=cancelled'), 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING'],
        ])->throw();
        $approve = collect((array)($response->json('links') ?? []))->firstWhere('rel', 'approve');
        $url = (string)($approve['href'] ?? '');
        $orderId = (string)($response->json('id') ?? '');
        abort_if($url === '' || $orderId === '', 502, 'PayPal did not return an approval link.');
        $this->billing->markProcessing($invoice, 'paypal', $orderId);
        return ['mode' => 'redirect', 'redirect_url' => $url, 'reference' => $orderId, 'message' => 'Redirecting to PayPal…', 'invoice' => $this->refresh($invoice)];
    }

    private function startSnapCashPay(object $invoice, array $credentials, string $environment, string $reference, string $phone): array
    {
        $phone = \App\Services\Payments\MpesaDarajaService::normalisePhone($phone);
        abort_unless(preg_match('/^254[17]\d{8}$/', $phone) === 1, 422, 'Enter a valid M-Pesa number (07… or 254…).');
        abort_unless(\App\Services\Payments\SnapCashPayClient::isWholeShillings((int)$invoice->amount_minor), 422, 'Mobile money prompts are for whole shillings; this invoice has cents.');
        $payload = \App\Services\Payments\SnapCashPayClient::collectPayload((int)$invoice->amount_minor, (string)$invoice->currency, $phone, 'mpesa', $reference, url('/api/platform/snapcashpay/webhook'), 'Platform fee');
        try {
            $response = \App\Services\Payments\SnapCashPayClient::forCredentials($credentials + ['environment' => $environment])->collect($payload, 'platform-invoice-'.$invoice->id.'-'.$reference);
        } catch (\Throwable $e) {
            // Never report a pending payment when the provider refused: no prompt was sent, nothing was charged.
            // A timeout or 5xx is ambiguous (the prompt may have been pushed), so the attempt is left for the callback.
            $failure = \App\Services\Payments\SnapCashPayClient::explainFailure($e); report($e);
            if ($failure['definitive']) { abort(502, 'No payment prompt was sent and nothing has been charged. '.$failure['reason']); }
            abort(503, 'We could not confirm the request with SnapCashPay, so a prompt may not have been sent. '.$failure['reason']);
        }
        $providerReference = (string)($response['reference'] ?? $response['transaction_ref'] ?? $response['collection_reference'] ?? $response['id'] ?? $reference);
        $this->billing->markProcessing($invoice, 'snapcashpay', $providerReference, ['phone' => $phone, 'attempt_reference' => $reference]);
        return ['mode' => 'push', 'reference' => $providerReference, 'message' => 'Payment request sent to '.$phone.'. Enter your M-Pesa PIN; the package activates as soon as SnapCashPay confirms.', 'invoice' => $this->refresh($invoice)];
    }

    private function applyPaystackEvent(object $invoice, array $data): string
    {
        $status = strtolower((string)($data['status'] ?? ''));
        if ($status === 'success') {
            if (isset($data['amount']) && (int)$data['amount'] !== (int)$invoice->amount_minor) { return 'amount_mismatch'; }
            $this->billing->settle($invoice, 'paystack', (string)($data['reference'] ?? $invoice->gateway_reference ?? $invoice->reference), null, null, ['gateway' => 'paystack', 'gateway_reference' => (string)($data['reference'] ?? $invoice->gateway_reference)]);
            return 'paid';
        }
        if (in_array($status, ['pending', 'ongoing', 'queued'], true)) { return 'pending'; }
        if ($invoice->status === 'processing') { $this->billing->resetToPending($invoice, 'paystack:'.$status); }
        return 'failed';
    }

    private function applySnapCashEvent(array $payload): string
    {
        $type = strtolower((string)($payload['type'] ?? $payload['event'] ?? ''));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        if (isset($data['payment']) && is_array($data['payment'])) { $data = array_merge($data, $data['payment']); }
        $reference = '';
        // Snap Pay echoes our id as client_reference and adds its own as reference (the invoice's gateway_reference).
        foreach (['client_reference', 'merchant_reference', 'external_reference', 'payment_reference', 'collection_reference', 'transaction_ref', 'reference'] as $key) { if (!empty($data[$key]) && is_scalar($data[$key])) { $reference = (string)$data[$key]; break; } }
        $invoice = $this->invoiceByReference($reference);
        if (! $invoice || !in_array($invoice->status, ['pending', 'processing', 'failed'], true)) { return 'ignored'; }
        if ($type === 'payment.succeeded') {
            $amount = $data['amount'] ?? null; $currency = $data['currency'] ?? null;
            if ($currency && strtoupper((string)$currency) !== (string)$invoice->currency) { return 'currency_mismatch'; }
            if ($amount !== null) {
                if (!preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', (string)$amount, $m)) { return 'amount_mismatch'; }
                if (((int)$m[1]) * 100 + (int)str_pad($m[2] ?? '0', 2, '0') !== (int)$invoice->amount_minor) { return 'amount_mismatch'; }
            }
            $providerReference = (string)($data['reference'] ?? $data['payment_reference'] ?? $invoice->gateway_reference ?? $reference);
            $this->billing->settle($invoice, 'snapcashpay', $providerReference, null, null, ['gateway' => 'snapcashpay']);
            return 'paid';
        }
        if (in_array($type, ['payment.failed', 'payment.expired', 'payment.cancelled'], true)) { $this->billing->resetToPending($invoice, 'snapcashpay:'.$type); return 'failed'; }
        return 'ignored';
    }

    private function invoiceByReference(string $reference): ?object
    {
        $reference = trim($reference);
        if ($reference === '') { return null; }
        return DB::table('platform_invoices')->where('gateway_reference', $reference)->orWhere('reference', $reference)->orderByDesc('id')->first()
            ?? DB::table('platform_invoices')->where('reference', preg_replace('/-[a-z0-9]{6}$/', '', $reference))->orderByDesc('id')->first();
    }

    private function paystackHttp(array $credentials): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()->asJson()->withToken((string)$credentials['secret_key'])->timeout(25);
    }

    private function paypalHttp(array $credentials, string $environment): \Illuminate\Http\Client\PendingRequest
    {
        $base = $environment === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $cacheKey = 'platform:paypal:token:'.md5((string)$credentials['client_id'].$environment);
        $token = Cache::get($cacheKey);
        if (! is_string($token) || $token === '') {
            $response = Http::acceptJson()->asForm()->withBasicAuth((string)$credentials['client_id'], (string)$credentials['client_secret'])->timeout(25)
                ->post($base.'/v1/oauth2/token', ['grant_type' => 'client_credentials'])->throw();
            $token = (string)($response->json('access_token') ?? '');
            if ($token === '') { throw new RuntimeException('PayPal did not return an access token.'); }
            Cache::put($cacheKey, $token, max(60, (int)($response->json('expires_in') ?? 32400) - 300));
        }
        return Http::acceptJson()->asJson()->withToken($token)->timeout(25)->withOptions(['base_uri' => $base]);
    }

    /** PayPal only settles a few currencies (no KES): convert the invoice at the owner's rate. @return array{currency: string, minor: int} */
    private function paypalAmount(object $invoice, array $credentials): array
    {
        $currency = strtoupper((string)$invoice->currency);
        if ($currency === 'USD') { return ['currency' => 'USD', 'minor' => (int)$invoice->amount_minor]; }
        $rate = (float)($credentials['usd_rate'] ?? 0);
        if ($rate <= 0) { abort(422, 'PayPal needs the '.$currency.' to USD rate first: the platform owner sets it under Payment gateways → PayPal.'); }
        return ['currency' => 'USD', 'minor' => (int)round(((int)$invoice->amount_minor) / $rate)];
    }

    private function refresh(object $invoice): object
    {
        return DB::table('platform_invoices')->where('id', $invoice->id)->first();
    }
}
