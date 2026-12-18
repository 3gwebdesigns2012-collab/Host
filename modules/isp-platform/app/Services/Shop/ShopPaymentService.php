<?php

namespace App\Services\Shop;

use App\Services\Billing\PlatformBillingService;
use App\Services\Billing\PlatformPaymentGateways;
use App\Services\Payments\MpesaDarajaService;
use App\Services\Payments\SnapCashPayClient;
use App\Services\Payments\SnapCashWebhook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Online checkout for guest shop orders, reusing the platform owner's encrypted gateway credentials. */
final class ShopPaymentService
{
    private const PROVIDERS = [
        'mpesa_daraja' => ['label' => 'M-Pesa STK Push', 'kind' => 'push'],
        'paystack' => ['label' => 'Paystack (cards and mobile money)', 'kind' => 'redirect'],
        'paypal' => ['label' => 'PayPal', 'kind' => 'redirect'],
        'snapcashpay' => ['label' => 'SnapCashPay', 'kind' => 'push'],
    ];

    public function __construct(
        private readonly ShopSettingsService $settings,
        private readonly PlatformBillingService $billing,
        private readonly PlatformPaymentGateways $platformGateways,
        private readonly MpesaDarajaService $mpesa,
    ) {}

    /** @return array<int,array{code:string,label:string,kind:string}> */
    public function availableMethods(): array
    {
        $settings = $this->settings->get();
        $options = [];
        foreach ($settings['enabled_online_methods'] as $provider) {
            if (! isset(self::PROVIDERS[$provider]) || $this->credentials($provider) === null) {
                continue;
            }
            $options[] = ['code' => $provider, 'label' => self::PROVIDERS[$provider]['label'], 'kind' => self::PROVIDERS[$provider]['kind']];
        }
        if ($settings['cash_on_delivery_enabled']) {
            $options[] = ['code' => 'cash_on_delivery', 'label' => 'Payment on delivery', 'kind' => 'manual'];
        }
        return $options;
    }

    /** @return array<int,array{code:string,label:string,configured:bool,enabled:bool,kind:string,callback_url:?string,webhook_url:?string}> */
    public function adminProviders(): array
    {
        $enabled = $this->settings->get()['enabled_online_methods'];
        $out = [];
        foreach (self::PROVIDERS as $code => $meta) {
            $out[] = [
                'code' => $code,
                'label' => $meta['label'],
                'configured' => $this->credentials($code) !== null,
                'enabled' => in_array($code, $enabled, true),
                'kind' => $meta['kind'],
                'callback_url' => $code === 'mpesa_daraja' ? url('/api/shop/payments/mpesa/callback') : null,
                'webhook_url' => in_array($code, ['paystack', 'paypal', 'snapcashpay'], true) ? url('/api/shop/payments/'.$code.'/webhook') : null,
            ];
        }
        return $out;
    }

    /** Begin a fresh provider attempt. The caller handles an exception and leaves the order visible to administrators. */
    public function start(object $order, string $provider, string $phone): array
    {
        abort_unless(in_array($provider, array_keys(self::PROVIDERS), true), 422, 'Choose a supported online payment method.');
        $method = collect($this->availableMethods())->firstWhere('code', $provider);
        abort_unless($method, 409, ucfirst($provider).' is not enabled or configured for shop checkout.');
        $credentials = $this->credentials($provider);
        abort_if($credentials === null, 409, ucfirst($provider).' is not configured yet.');
        abort_unless(! in_array((string) $order->order_status, ['cancelled', 'delivered'], true), 409, 'This order cannot start another payment.');
        abort_unless((string) $order->payment_status !== 'paid', 409, 'This order has already been paid.');

        $reference = 'SHOP-'.Str::upper(Str::random(24));
        DB::table('shop_orders')->where('id', $order->id)->update([
            'gateway' => $provider,
            'payment_method' => $provider,
            'payment_status' => 'processing',
            'payment_reference' => $reference,
            'gateway_reference' => null,
            'checkout_request_id' => null,
            'payment_phone' => $phone !== '' ? $phone : null,
            'payment_metadata' => null,
            'updated_at' => now(),
        ]);
        $order = DB::table('shop_orders')->where('id', $order->id)->first();

        try {
            return match ($provider) {
                'mpesa_daraja' => $this->startMpesa($order, $credentials, $phone),
                'paystack' => $this->startPaystack($order, $credentials),
                'paypal' => $this->startPaypal($order, $credentials),
                'snapcashpay' => $this->startSnapCashPay($order, $credentials, $phone),
            };
        } catch (Throwable $e) {
            // A timeout is ambiguous: retain the order and reservation so a late successful callback cannot
            // charge an order whose stock was returned to the public catalogue.
            report($e);
            throw $e;
        }
    }

    /** Verify a browser return with the provider; never trust query parameters as proof of payment. @return array{status:string,order_id:?int} */
    public function verifyReturn(string $provider, Request $request): array
    {
        if ($provider === 'paystack') {
            $reference = trim((string) $request->query('reference', ''));
            $order = $reference !== '' ? DB::table('shop_orders')->where('payment_reference', $reference)->where('gateway', 'paystack')->first() : null;
            if (! $order) {
                return ['status' => 'unknown', 'order_id' => null];
            }
            if ($order->payment_status === 'paid') {
                return ['status' => 'paid', 'order_id' => (int) $order->id];
            }
            $credentials = $this->credentials('paystack');
            if ($credentials === null) {
                return ['status' => 'unknown', 'order_id' => (int) $order->id];
            }
            try {
                $data = $this->paystackHttp($credentials)->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference))->throw()->json('data') ?? [];
                if (strtolower((string) ($data['status'] ?? '')) !== 'success') {
                    return ['status' => 'pending', 'order_id' => (int) $order->id];
                }
                if ((string) ($data['reference'] ?? '') !== $reference
                    || (int) ($data['amount'] ?? -1) !== (int) $order->total_minor
                    || strtoupper((string) ($data['currency'] ?? 'KES')) !== (string) $order->currency) {
                    return ['status' => 'amount_mismatch', 'order_id' => (int) $order->id];
                }
                return ['status' => 'paid', 'order_id' => (int) $order->id, 'provider_reference' => (string) ($data['id'] ?? $reference)];
            } catch (Throwable) {
                return ['status' => 'pending', 'order_id' => (int) $order->id];
            }
        }

        if ($provider === 'paypal') {
            $paypalOrderId = trim((string) $request->query('token', ''));
            $order = $paypalOrderId !== '' ? DB::table('shop_orders')->where('gateway_reference', $paypalOrderId)->where('gateway', 'paypal')->first() : null;
            if (! $order) {
                return ['status' => 'unknown', 'order_id' => null];
            }
            if ($order->payment_status === 'paid') {
                return ['status' => 'paid', 'order_id' => (int) $order->id];
            }
            $credentials = $this->credentials('paypal');
            if ($credentials === null) {
                return ['status' => 'unknown', 'order_id' => (int) $order->id];
            }
            try {
                $response = $this->paypalHttp($credentials)->post('/v2/checkout/orders/'.rawurlencode($paypalOrderId).'/capture')->throw();
                $body = $response->json() ?? [];
                if (strtolower((string) ($body['status'] ?? '')) !== 'completed') {
                    return ['status' => in_array(strtolower((string) ($body['status'] ?? '')), ['approved', 'created'], true) ? 'pending' : 'failed', 'order_id' => (int) $order->id];
                }
                $capture = $body['purchase_units'][0]['payments']['captures'][0] ?? [];
                if (! $this->paypalAmountMatches($order, $credentials, $capture['amount'] ?? null)) {
                    return ['status' => 'amount_mismatch', 'order_id' => (int) $order->id];
                }
                return ['status' => 'paid', 'order_id' => (int) $order->id, 'provider_reference' => (string) ($capture['id'] ?? $paypalOrderId)];
            } catch (Throwable) {
                return ['status' => 'pending', 'order_id' => (int) $order->id];
            }
        }

        return ['status' => 'pending', 'order_id' => null];
    }

    /** Signed provider webhooks for Paystack, PayPal and SnapCashPay. @return array{status:string,event:?string,order_id:?int,provider_reference?:string} */
    public function webhook(Request $request, string $provider): array
    {
        abort_unless(in_array($provider, ['paystack', 'paypal', 'snapcashpay'], true), 404);
        $credentials = $this->credentials($provider);
        abort_if($credentials === null, 501, ucfirst($provider).' is not configured.');
        $body = $request->getContent();
        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            return ['status' => 'ignored', 'event' => null, 'order_id' => null];
        }
        $headers = [];
        foreach ($request->headers->all() as $key => $value) {
            $headers[strtolower($key)] = is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
        }

        if ($provider === 'paystack') {
            $expected = hash_hmac('sha512', $body, (string) $credentials['secret_key']);
            if (! hash_equals($expected, (string) ($headers['x-paystack-signature'] ?? ''))) {
                return ['status' => 'invalid_signature', 'event' => null, 'order_id' => null];
            }
            $event = (string) ($payload['event'] ?? '');
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            if ($event !== 'charge.success') {
                return ['status' => 'ignored', 'event' => $event, 'order_id' => null];
            }
            $reference = (string) ($data['reference'] ?? '');
            $order = $reference !== '' ? DB::table('shop_orders')->where('payment_reference', $reference)->where('gateway', 'paystack')->first() : null;
            if (! $order || (string) $order->payment_status === 'paid') {
                return ['status' => 'ignored', 'event' => $event, 'order_id' => null];
            }
            if (strtolower((string) ($data['status'] ?? '')) !== 'success'
                || (int) ($data['amount'] ?? -1) !== (int) $order->total_minor
                || strtoupper((string) ($data['currency'] ?? 'KES')) !== (string) $order->currency) {
                return ['status' => 'amount_mismatch', 'event' => $event, 'order_id' => (int) $order->id];
            }
            return ['status' => 'paid', 'event' => $event, 'order_id' => (int) $order->id, 'provider_reference' => (string) ($data['id'] ?? $reference)];
        }

        if ($provider === 'snapcashpay') {
            if (! app(SnapCashWebhook::class)->verify($body, $headers, (string) ($credentials['webhook_secret'] ?? ''))) {
                return ['status' => 'invalid_signature', 'event' => null, 'order_id' => null];
            }
            $event = strtolower((string) ($payload['type'] ?? $payload['event'] ?? ''));
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
            if (isset($data['payment']) && is_array($data['payment'])) {
                $data = array_merge($data, $data['payment']);
            }
            if ($event !== 'payment.succeeded') {
                return ['status' => 'ignored', 'event' => $event, 'order_id' => null];
            }
            $reference = '';
            foreach (['client_reference', 'merchant_reference', 'external_reference', 'payment_reference', 'collection_reference', 'transaction_ref'] as $key) {
                if (isset($data[$key]) && is_scalar($data[$key])) {
                    $reference = (string) $data[$key];
                    break;
                }
            }
            $order = $reference !== '' ? DB::table('shop_orders')->where('payment_reference', $reference)->where('gateway', 'snapcashpay')->first() : null;
            if (! $order || (string) $order->payment_status === 'paid') {
                return ['status' => 'ignored', 'event' => $event, 'order_id' => null];
            }
            if ((isset($data['currency']) && strtoupper((string) $data['currency']) !== (string) $order->currency)
                || ! $this->decimalAmountMatches((int) $order->total_minor, $data['amount'] ?? null)) {
                return ['status' => 'amount_mismatch', 'event' => $event, 'order_id' => (int) $order->id];
            }
            return ['status' => 'paid', 'event' => $event, 'order_id' => (int) $order->id, 'provider_reference' => (string) ($data['reference'] ?? $data['transaction_ref'] ?? $reference)];
        }

        $event = (string) ($payload['event_type'] ?? '');
        $webhookId = (string) ($credentials['webhook_id'] ?? '');
        if ($webhookId === '') {
            return ['status' => 'webhook_id_missing', 'event' => $event, 'order_id' => null];
        }
        $verification = $this->paypalHttp($credentials)->asJson()->post('/v1/notifications/verify-webhook-signature', [
            'transmission_id' => (string) ($headers['paypal-transmission-id'] ?? ''),
            'transmission_time' => (string) ($headers['paypal-transmission-time'] ?? ''),
            'cert_url' => (string) ($headers['paypal-cert-url'] ?? ''),
            'auth_algo' => (string) ($headers['paypal-auth-algo'] ?? ''),
            'transmission_sig' => (string) ($headers['paypal-transmission-sig'] ?? ''),
            'webhook_id' => $webhookId,
        ]);
        if (strtolower((string) ($verification->json('verification_status') ?? '')) !== 'success') {
            return ['status' => 'invalid_signature', 'event' => $event, 'order_id' => null];
        }
        if ($event !== 'PAYMENT.CAPTURE.COMPLETED') {
            return ['status' => 'ignored', 'event' => $event, 'order_id' => null];
        }
        $resource = is_array($payload['resource'] ?? null) ? $payload['resource'] : [];
        $customId = (string) ($resource['custom_id'] ?? '');
        $orderId = preg_match('/^shop-order:(\d+)$/', $customId, $matches) === 1 ? (int) $matches[1] : 0;
        $order = $orderId > 0 ? DB::table('shop_orders')->where('id', $orderId)->where('gateway', 'paypal')->first() : null;
        if (! $order || (string) $order->payment_status === 'paid') {
            return ['status' => 'ignored', 'event' => $event, 'order_id' => null];
        }
        if (! $this->paypalAmountMatches($order, $credentials, $resource['amount'] ?? null)) {
            return ['status' => 'amount_mismatch', 'event' => $event, 'order_id' => (int) $order->id];
        }
        return ['status' => 'paid', 'event' => $event, 'order_id' => (int) $order->id, 'provider_reference' => (string) ($resource['id'] ?? '')];
    }

    /** Process the Daraja callback only after matching the request ID, amount, phone and receipt number. */
    public function mpesaCallback(array $body): array
    {
        $callback = is_array($body['Body']['stkCallback'] ?? null) ? $body['Body']['stkCallback'] : $body;
        $checkoutId = trim((string) ($callback['CheckoutRequestID'] ?? ''));
        $order = $checkoutId !== '' ? DB::table('shop_orders')->where('checkout_request_id', $checkoutId)->where('gateway', 'mpesa_daraja')->first() : null;
        if (! $order) {
            return ['status' => 'ignored', 'order_id' => null];
        }
        if ((int) ($callback['ResultCode'] ?? -1) !== 0) {
            DB::table('shop_orders')->where('id', $order->id)->where('payment_status', 'processing')->update(['payment_status' => 'failed', 'updated_at' => now()]);
            return ['status' => 'failed', 'order_id' => (int) $order->id];
        }
        $values = [];
        foreach ((array) ($callback['CallbackMetadata']['Item'] ?? []) as $item) {
            if (is_array($item) && isset($item['Name'])) {
                $values[(string) $item['Name']] = $item['Value'] ?? null;
            }
        }
        $amount = (int) ($values['Amount'] ?? -1);
        $phone = MpesaDarajaService::normalisePhone((string) ($values['PhoneNumber'] ?? ''));
        $expectedPhone = MpesaDarajaService::normalisePhone((string) ($order->payment_phone ?? ''));
        $receipt = trim((string) ($values['MpesaReceiptNumber'] ?? ''));
        if ($amount !== intdiv((int) $order->total_minor, 100) || $phone === '' || ($expectedPhone !== '' && ! hash_equals($expectedPhone, $phone)) || $receipt === '') {
            return ['status' => 'amount_mismatch', 'order_id' => (int) $order->id];
        }
        return ['status' => 'paid', 'order_id' => (int) $order->id, 'provider_reference' => $receipt];
    }

    private function startMpesa(object $order, array $credentials, string $phone): array
    {
        $phone = MpesaDarajaService::normalisePhone($phone);
        abort_unless($phone !== '', 422, 'Enter a valid Kenyan M-Pesa phone number.');
        abort_unless(SnapCashPayClient::isWholeShillings((int) $order->total_minor), 422, 'M-Pesa prompts can only collect whole Kenya Shillings.');
        $response = $this->mpesa->stkPush($credentials, $phone, intdiv((int) $order->total_minor, 100), (string) $order->payment_reference, url('/api/shop/payments/mpesa/callback'));
        $checkoutId = trim((string) ($response['CheckoutRequestID'] ?? ''));
        abort_if($checkoutId === '', 502, 'M-Pesa did not accept the payment request.');
        DB::table('shop_orders')->where('id', $order->id)->update(['checkout_request_id' => $checkoutId, 'payment_phone' => $phone, 'updated_at' => now()]);
        return ['mode' => 'push', 'message' => 'Check your phone and enter your M-Pesa PIN. We will update this page when the payment is confirmed.'];
    }

    private function startPaystack(object $order, array $credentials): array
    {
        $response = $this->paystackHttp($credentials)->post('https://api.paystack.co/transaction/initialize', [
            'email' => (string) $order->customer_email,
            'amount' => (int) $order->total_minor,
            'currency' => (string) $order->currency,
            'reference' => (string) $order->payment_reference,
            'callback_url' => url('/shop/payment/paystack/return'),
            'metadata' => ['custom_fields' => [
                ['display_name' => 'Order', 'variable_name' => 'order_reference', 'value' => (string) $order->reference],
                ['display_name' => 'Customer', 'variable_name' => 'customer_name', 'value' => (string) $order->customer_name],
            ]],
        ])->throw();
        $url = trim((string) ($response->json('data.authorization_url') ?? ''));
        abort_if($url === '', 502, 'Paystack did not return a checkout link.');
        DB::table('shop_orders')->where('id', $order->id)->update(['payment_status' => 'pending', 'updated_at' => now()]);
        return ['mode' => 'redirect', 'redirect_url' => $url, 'message' => 'Continue to Paystack to finish payment.'];
    }

    private function startPaypal(object $order, array $credentials): array
    {
        $payable = $this->paypalAmount($order, $credentials);
        $response = $this->paypalHttp($credentials)->post('/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => (string) $order->payment_reference,
                'invoice_id' => (string) $order->reference,
                'custom_id' => 'shop-order:'.$order->id,
                'description' => 'RemitOva shop order '.(string) $order->reference,
                'amount' => ['currency_code' => $payable['currency'], 'value' => number_format($payable['minor'] / 100, 2, '.', '')],
            ]],
            'application_context' => [
                'brand_name' => (string) (\App\Services\Platform\PlatformSettings::value('brand', 'name', 'RemitOva')),
                'return_url' => url('/shop/payment/paypal/return'),
                'cancel_url' => url('/shop'),
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ],
        ])->throw();
        $approve = collect((array) ($response->json('links') ?? []))->firstWhere('rel', 'approve');
        $url = trim((string) ($approve['href'] ?? ''));
        $paypalOrderId = trim((string) ($response->json('id') ?? ''));
        abort_if($url === '' || $paypalOrderId === '', 502, 'PayPal did not return an approval link.');
        DB::table('shop_orders')->where('id', $order->id)->update(['gateway_reference' => $paypalOrderId, 'payment_status' => 'pending', 'updated_at' => now()]);
        return ['mode' => 'redirect', 'redirect_url' => $url, 'message' => 'Continue to PayPal to finish payment.'];
    }

    private function startSnapCashPay(object $order, array $credentials, string $phone): array
    {
        $phone = MpesaDarajaService::normalisePhone($phone);
        abort_unless($phone !== '', 422, 'Enter a valid Kenyan mobile-money phone number.');
        abort_unless(SnapCashPayClient::isWholeShillings((int) $order->total_minor), 422, 'SnapCashPay prompts can only collect whole Kenya Shillings.');
        $payload = SnapCashPayClient::collectPayload(
            (int) $order->total_minor,
            (string) $order->currency,
            $phone,
            'mpesa',
            (string) $order->payment_reference,
            url('/api/shop/payments/snapcashpay/webhook'),
            'Shop order '.(string) $order->reference,
        );
        $response = SnapCashPayClient::forCredentials($credentials)->collect($payload, 'shop-order-'.$order->id.'-'.(string) $order->payment_reference);
        $providerReference = (string) ($response['reference'] ?? $response['transaction_ref'] ?? $response['collection_reference'] ?? $response['id'] ?? '');
        if ($providerReference !== '') {
            DB::table('shop_orders')->where('id', $order->id)->update(['gateway_reference' => $providerReference, 'updated_at' => now()]);
        }
        return ['mode' => 'push', 'message' => 'A SnapCashPay request was sent to '.$phone.'. Enter your mobile-money PIN, then wait for confirmation.'];
    }

    /** @return array{currency:string,minor:int} */
    private function paypalAmount(object $order, array $credentials): array
    {
        $currency = strtoupper((string) $order->currency);
        if ($currency === 'USD') {
            return ['currency' => 'USD', 'minor' => (int) $order->total_minor];
        }
        $rate = (float) ($credentials['usd_rate'] ?? 0);
        abort_if($rate <= 0, 422, 'PayPal needs a valid KES-to-USD rate in the PayPal gateway settings.');
        return ['currency' => 'USD', 'minor' => (int) round(((int) $order->total_minor) / $rate)];
    }

    private function paypalAmountMatches(object $order, array $credentials, mixed $amount): bool
    {
        if (! is_array($amount) || strtoupper((string) ($amount['currency_code'] ?? '')) !== 'USD') {
            return false;
        }
        try {
            return $this->decimalAmountMatches($this->paypalAmount($order, $credentials)['minor'], $amount['value'] ?? null);
        } catch (Throwable) {
            return false;
        }
    }

    private function decimalAmountMatches(int $expectedMinor, mixed $amount): bool
    {
        if (! is_scalar($amount) || preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', (string) $amount, $matches) !== 1) {
            return false;
        }
        $actualMinor = ((int) $matches[1] * 100) + (int) str_pad($matches[2] ?? '0', 2, '0');
        return $actualMinor === $expectedMinor;
    }

    /** @return array<string,string>|null */
    private function credentials(string $provider): ?array
    {
        if ($provider === 'mpesa_daraja') {
            return $this->billing->credentials();
        }
        if (isset(self::PROVIDERS[$provider])) {
            return $this->platformGateways->credentials($provider);
        }
        return null;
    }

    private function paystackHttp(array $credentials): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()->asJson()->withToken((string) ($credentials['secret_key'] ?? ''))->timeout(25);
    }

    private function paypalHttp(array $credentials): \Illuminate\Http\Client\PendingRequest
    {
        $environment = (string) ($credentials['environment'] ?? 'sandbox');
        $base = $environment === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $cacheKey = 'shop:paypal:token:'.hash('sha256', (string) ($credentials['client_id'] ?? '').$environment);
        $token = Cache::get($cacheKey);
        if (! is_string($token) || $token === '') {
            $response = Http::acceptJson()->asForm()->withBasicAuth((string) ($credentials['client_id'] ?? ''), (string) ($credentials['client_secret'] ?? ''))->timeout(25)
                ->post($base.'/v1/oauth2/token', ['grant_type' => 'client_credentials'])->throw();
            $token = trim((string) ($response->json('access_token') ?? ''));
            if ($token === '') {
                throw new RuntimeException('PayPal did not return an access token.');
            }
            Cache::put($cacheKey, $token, max(60, (int) ($response->json('expires_in') ?? 32400) - 300));
        }
        return Http::acceptJson()->asJson()->withToken($token)->timeout(25)->withOptions(['base_uri' => $base]);
    }
}
