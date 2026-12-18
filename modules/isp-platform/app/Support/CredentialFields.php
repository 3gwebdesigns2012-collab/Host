<?php
namespace App\Support;

/**
 * Which keys (never JSON) an administrator or reseller enters for a provider. One source of truth shared by
 * the APIs (they return the list so the console can render proper labelled inputs) and the validators.
 *
 * @phpstan-type Field array{key: string, label: string, type: string, required: bool, hint: string, placeholder: string, options?: array<string,string>, default?: string}
 */
final class CredentialFields
{
    /** @return Field */
    private static function field(string $key, string $label, string $type = 'text', bool $required = true, string $hint = '', string $placeholder = ''): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'required' => $required, 'hint' => $hint, 'placeholder' => $placeholder];
    }

    /** @return Field */
    private static function environment(string $hint = 'Sandbox for provider test keys; Live for real money.'): array
    {
        return ['key' => 'environment', 'label' => 'Environment', 'type' => 'select', 'required' => true, 'hint' => $hint, 'placeholder' => '', 'options' => ['sandbox' => 'Sandbox (test)', 'live' => 'Live'], 'default' => 'sandbox'];
    }

    /**
     * Keys a reseller stores to accept a payment method from its customers (payment_method_catalog codes).
     * Empty list = the method needs no credentials (cash, vouchers, statement import …).
     *
     * @return Field[]
     */
    public static function paymentMethod(string $code): array
    {
        $fields = match ($code) {
            'mpesa_daraja' => [
                self::field('consumer_key', 'Daraja consumer key', 'text', true, 'Safaricom Daraja app → My Apps → Consumer Key.'),
                self::field('consumer_secret', 'Daraja consumer secret', 'password', true, 'Shown once by Daraja; stored encrypted.'),
                self::field('short_code', 'Short code (Paybill or Till number)', 'text', true, 'The Lipa na M-Pesa number your customers pay.'),
                self::field('passkey', 'STK passkey', 'password', true, 'Lipa na M-Pesa Online passkey for STK pushes.'),
                self::environment('Sandbox uses the Daraja sandbox endpoints; Live uses production.'),
                ['key' => 'transaction_type', 'label' => 'Transaction type', 'type' => 'select', 'required' => false, 'hint' => 'Paybill numbers use CustomerPayBillOnline, Till numbers CustomerBuyGoodsOnline.', 'placeholder' => '', 'options' => ['CustomerPayBillOnline' => 'Customer Pay Bill (Paybill)', 'CustomerBuyGoodsOnline' => 'Customer Buy Goods (Till)'], 'default' => 'CustomerPayBillOnline'],
            ],
            'snapcashpay' => [
                self::field('api_key', 'SnapCashPay API key', 'password', true, 'Merchant dashboard → API → secret key.'),
                self::field('webhook_secret', 'Webhook signing secret', 'password', true, 'Used to verify payment callbacks (x-snap-signature).'),
                self::environment(),
            ],
            'paystack' => [
                self::field('secret_key', 'Paystack secret key', 'password', true, 'Starts with sk_test_ or sk_live_.'),
                self::field('public_key', 'Paystack public key', 'text', false, 'Starts with pk_test_ or pk_live_; used by the hosted checkout.'),
                self::environment(),
            ],
            'paypal' => [
                self::field('client_id', 'PayPal client ID', 'text', true, 'PayPal developer dashboard → your app → Live or Sandbox account.'),
                self::field('client_secret', 'PayPal secret', 'password', true),
                self::field('webhook_id', 'Webhook ID', 'text', false, 'Only when you register the webhook below in the PayPal dashboard; callbacks are then verified with PayPal.'),
                self::environment(),
            ],
            'payhero' => [
                self::field('token', 'PayHero API token', 'password', true),
                self::field('channel_id', 'Channel ID', 'text', true, 'The payment channel created in the PayHero dashboard.'),
                self::field('webhook_secret', 'Webhook secret', 'password', true, 'Signs every callback (x-payhero-signature).'),
                self::environment(),
            ],
            'intasend' => [
                self::field('secret_key', 'IntaSend secret key', 'password', true),
                self::field('publishable_key', 'IntaSend publishable key', 'text', false),
                self::field('callback_token', 'Callback token', 'password', true, 'Sent with every callback as ?token=…'),
                self::environment(),
            ],
            'iotec' => [
                self::field('api_token', 'iotec API token', 'password', true),
                self::field('callback_token', 'Callback token', 'password', true),
                self::environment(),
            ],
            'kopokopo' => [
                self::field('client_id', 'Kopo Kopo client ID', 'text', true),
                self::field('client_secret', 'Kopo Kopo client secret', 'password', true, 'Also signs webhooks (X-KopoKopo-Signature).'),
                self::field('till_number', 'Till number', 'text', true, 'Your Lipa na M-Pesa Till number.'),
                self::environment(),
            ],
            'bank_transfer' => [
                self::field('bank_name', 'Bank name', 'text', true, 'Shown to customers as the account to pay into.'),
                self::field('account_name', 'Account name', 'text', true),
                self::field('account_number', 'Account number', 'text', true),
            ],
            default => [],
        };
        return self::aggregatorRequired($code, $fields);
    }

    /**
     * Aggregator adapters (config/aggregators.php) follow AggregatorProfile: only the keys the collection
     * request itself needs are required to activate; the callback-signing key and the environment can follow
     * later (the checkout says what is missing) — activation stays as lenient as before the labelled fields.
     *
     * @param Field[] $fields
     * @return Field[]
     */
    private static function aggregatorRequired(string $code, array $fields): array
    {
        $profiles = (array) config('aggregators', []);
        if (!isset($profiles[$code]) || $fields === []) { return $fields; }
        // Collection keys gate the activation; a separate callback-signing key can follow later (the checkout names it).
        $auth = (array) config('aggregators.'.$code.'.collection.auth', []);
        $required = [];
        if (in_array($auth['type'] ?? '', ['basic_token', 'bearer'], true)) { $required[] = (string)($auth['credential'] ?? ''); }
        if (($auth['type'] ?? '') === 'oauth2_client_credentials') { foreach ((array)($auth['credential'] ?? []) as $key) { $required[] = (string)$key; } }
        foreach (\Illuminate\Support\Arr::dot((array) config('aggregators.'.$code.'.collection.body', [])) as $value) {
            if (is_string($value) && preg_match('/^\{credential:([a-z_]+)\}$/', $value, $m) === 1) { $required[] = $m[1]; }
        }
        $required = array_values(array_unique(array_filter($required)));
        if ($required === []) { $required = \App\Services\Payments\AggregatorProfile::requiredCredentials($code); }
        foreach ($fields as $i => $f) {
            if ($f['key'] === 'environment') {
                $fields[$i]['required'] = false;
                $fields[$i]['hint'] = 'Leave empty for the provider sandbox (test) environment; choose Live for real money.';
            } elseif (!in_array($f['key'], $required, true)) {
                $fields[$i]['required'] = false;
                if (in_array($f['key'], ['callback_token', 'webhook_secret'], true)) { $fields[$i]['hint'] = trim(($f['hint'] ?? '').' Needed before payment confirmations (callbacks) can be accepted.'); }
            }
        }
        return $fields;
    }

    /**
     * Keys the platform owner stores so resellers can pay their RemitOva package invoices.
     * Mirrors paymentMethod() with the extra paybill details the owner shows to resellers.
     *
     * @return Field[]
     */
    public static function platformGateway(string $provider): array
    {
        $fields = self::paymentMethod($provider);
        if ($provider === 'mpesa_daraja') {
            $fields[] = self::field('paybill_number', 'Paybill number shown to resellers', 'text', false, 'Printed in the console as the manual Lipa na M-Pesa option; leave empty to hide it.');
        }
        if ($provider === 'paypal') {
            $fields[] = ['key' => 'usd_rate', 'label' => 'Shillings per USD (KES → USD)', 'type' => 'text', 'required' => false, 'hint' => 'PayPal does not accept KES: invoices are converted to USD at this rate (e.g. 129). Required for KES invoices.', 'placeholder' => '129'];
        }
        return $fields;
    }

    /** Keys for an SMS provider (reseller scope and platform scope use the same providers). @return Field[] */
    public static function sms(string $provider): array
    {
        return match ($provider) {
            'vertext' => [
                self::field('api_key', 'Vertext API key', 'password', true, 'Vertext dashboard → API keys.'),
                self::field('sender_id', 'Sender ID', 'text', false, 'Registered alphanumeric sender ID; defaults to the account default.'),
            ],
            'africas_talking' => [
                self::field('username', 'Africa\'s Talking username', 'text', true),
                self::field('api_key', 'API key', 'password', true, 'Africa\'s Talking dashboard → Settings → API Key.'),
                self::field('sender_id', 'Sender ID', 'text', false, 'Leave empty to use the account default.'),
            ],
            default => [],
        };
    }

    /** RouterOS / router API login stored (encrypted) with a router. @return Field[] */
    public static function router(string $vendor = 'mikrotik'): array
    {
        return [
            self::field('username', 'Router API username', 'text', true, 'A RouterOS user with API access (e.g. a dedicated netbill user, not the full admin).'),
            self::field('password', 'Router API password', 'password', true, 'Encrypted at rest and never shown again.'),
        ];
    }

    /** Validation rules for a set of fields, used by the APIs that store credentials. @return array<string,string> */
    public static function rules(array $fields): array
    {
        $rules = [];
        foreach ($fields as $f) {
            $rules['credentials.'.$f['key']] = ($f['required'] ? 'required' : 'nullable').'|string|max:'.($f['type'] === 'password' ? 512 : 190);
            if (isset($f['options'])) { $rules['credentials.'.$f['key']] .= '|in:'.implode(',', array_keys($f['options'])); }
        }
        return $rules;
    }

    /**
     * Keep only the declared keys (ignore anything else the client sends) and drop empty optional values.
     *
     * @param Field[] $fields
     * @return array<string,string>
     */
    public static function filter(array $fields, array $input): array
    {
        $clean = [];
        foreach ($fields as $f) {
            $key = $f['key'];
            if (!array_key_exists($key, $input) || !is_scalar($input[$key])) { continue; }
            $value = trim((string)$input[$key]);
            if ($value === '') { continue; }
            $clean[$key] = $value;
        }
        return $clean;
    }
}
