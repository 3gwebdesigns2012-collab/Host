<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\PaymentGateway;
use App\Models\PaymentWebhookLog;
use App\Models\Setting;
use App\Models\Transaction;
use App\Services\DocumentVerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Shared multi-gateway pipeline for Remitova invoices, career fees, agent verification,
 * wallet top-ups, webhook verification, refunds, and eTIMS/QR receipts.
 */
class PaymentGatewayManager
{
    public function __construct(
        protected MpesaDarajaGateway $mpesa,
        protected SnapCashPayGateway $snapCashPay,
        protected IntaSendGateway $intaSend,
        protected PaystackGateway $paystack,
        protected DocumentVerificationService $documentVerification,
    ) {}

    public function driver(string $providerOrSlug): PaymentGatewayInterface
    {
        return match (strtolower(trim($providerOrSlug))) {
            'snapcashpay' => $this->snapCashPay,
            'intasend' => $this->intaSend,
            'paystack' => $this->paystack,
            default => $this->mpesa,
        };
    }

    /**
     * Normalize legacy gateway aliases to canonical `payment_gateways.slug` values.
     */
    public function normalizeSlug(string $slug): string
    {
        $clean = strtolower(trim($slug));

        return match ($clean) {
            'mpesa_stk', 'mpesa_b2c', 'mpesa_kenya', 'vodacom_mpesa' => 'mpesa',
            'bank' => 'bank_transfer',
            default => $clean,
        };
    }

    /**
     * Active gateways available for checkout, filtered optionally by currency.
     * Strictly returns ONLY rows where `is_active = true`. On secondary tenants that have
     * configured `tenant_payment_gateways`, restricts strictly to active tenant gateways too.
     *
     * @return Collection<int, PaymentGateway>
     */
    public function activeGateways(?string $currency = null): Collection
    {
        $all = PaymentGateway::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->get();

        try {
            $activeTenant = function_exists('tenant') ? tenant() : null;
            if ($activeTenant instanceof \App\Models\Tenant
                && ! $activeTenant->is_primary
                && \Illuminate\Support\Facades\Schema::hasTable('tenant_payment_gateways')) {
                $tenantRows = \App\Models\TenantPaymentGateway::query()
                    ->where('tenant_id', $activeTenant->id)
                    ->orderByDesc('is_default')
                    ->orderBy('priority')
                    ->get();
                if ($tenantRows->isNotEmpty()) {
                    $activeTenantSlugs = $tenantRows
                        ->where('is_active', true)
                        ->map(fn ($r) => $this->normalizeSlug((string) ($r->provider ?: $r->gateway_slug)))
                        ->unique()
                        ->all();
                    $all = $all->filter(fn (PaymentGateway $g) => in_array($this->normalizeSlug((string) $g->slug), $activeTenantSlugs, true))->values();
                }
            }
        } catch (Throwable) {
        }

        if ($currency) {
            return $all->filter(static fn (PaymentGateway $g): bool => $g->supportsCurrency($currency))->values();
        }

        return $all;
    }

    public function defaultGateway(?string $currency = 'USD'): ?PaymentGateway
    {
        $active = $this->activeGateways($currency);

        return $active->firstWhere('is_default', true) ?? $active->first();
    }

    public function hasConfiguredGateways(): bool
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('payment_gateways')) {
            return false;
        }

        if (! PaymentGateway::query()->exists() && ! app()->runningUnitTests()) {
            try {
                app(\App\Services\DeploymentUpgradeService::class)->ensurePaymentGateways();
            } catch (Throwable) {
                // Keep safe fallback if running during early boot
            }
        }

        return PaymentGateway::query()->exists();
    }

    public function isActive(string $slug, ?string $currency = null): bool
    {
        $slug = trim(strtolower($slug));
        if ($slug === '') {
            return false;
        }

        return $this->activeGateways($currency)->contains(
            static fn (PaymentGateway $g): bool => strtolower((string) $g->slug) === $slug
        );
    }

    /**
     * Slugs of strictly Admin-activated gateways (ordered by priority).
     *
     * @return array<int, string>
     */
    public function activeSlugs(?string $currency = null): array
    {
        return $this->activeGateways($currency)
            ->pluck('slug')
            ->map(static fn ($s): string => (string) $s)
            ->values()
            ->all();
    }

    /**
     * Allowed gateway slugs for transaction validation.
     * Whenever `payment_gateways` has >= 1 row, ONLY `is_active = true` rows are permitted
     * (even if admin deactivated every gateway, returning []).
     * In isolated unit tests where `payment_gateways` was never seeded (0 rows), falls back
     * to `$legacyTestFallback` so unrelated RefreshDatabase tests keep working.
     *
     * @param  array<int, string>  $legacyTestFallback
     * @return array<int, string>
     */
    public function allowedCheckoutSlugs(?string $currency = null, array $legacyTestFallback = ['mpesa']): array
    {
        if (! $this->hasConfiguredGateways()) {
            return app()->runningUnitTests() ? $legacyTestFallback : [];
        }

        return $this->activeSlugs($currency);
    }

    /**
     * Allowed form gateway slugs including safe legacy aliases (e.g. `mpesa_stk` -> `mpesa`)
     * strictly when the underlying canonical gateway is `is_active = true`.
     *
     * @param  array<int, string>  $legacyTestFallback
     * @return array<int, string>
     */
    public function allowedFormSlugs(?string $currency = null, array $legacyTestFallback = ['mpesa', 'mpesa_stk']): array
    {
        if (! $this->hasConfiguredGateways()) {
            return app()->runningUnitTests() ? $legacyTestFallback : [];
        }

        $active = $this->activeSlugs($currency);
        $allowed = $active;
        if (in_array('mpesa', $active, true)) {
            $allowed[] = 'mpesa_stk';
            $allowed[] = 'mpesa_b2c';
        }
        if (in_array('bank_transfer', $active, true)) {
            $allowed[] = 'bank';
        }

        return array_values(array_unique($allowed));
    }

    public function assertGatewayActive(string $slug, ?string $currency = null): PaymentGateway
    {
        $canonical = $this->normalizeSlug($slug);
        $gateway = PaymentGateway::query()->where('slug', $canonical)->first()
            ?? PaymentGateway::query()->where('slug', $slug)->first();
        if (! $gateway) {
            throw new InvalidArgumentException("Unknown payment gateway [{$slug}]. Please select an active payment method.");
        }
        if (! $gateway->is_active) {
            throw new InvalidArgumentException("Payment method [{$gateway->name}] is currently disabled by the administrator. Please select an active payment method.");
        }
        if ($currency && is_array($gateway->supported_currencies) && $gateway->supported_currencies !== []
            && ! in_array(strtoupper($currency), array_map('strtoupper', $gateway->supported_currencies), true)) {
            throw new InvalidArgumentException("Payment method [{$gateway->name}] does not support {$currency}.");
        }

        return $gateway;
    }

    public function suggestFallback(string $failedSlug, ?string $currency = 'USD'): ?PaymentGateway
    {
        return $this->activeGateways($currency)->first(static fn (PaymentGateway $g): bool => $g->slug !== $failedSlug);
    }

    /**
     * Unified payment initiation with idempotency protection, active-gateway enforcement,
     * and fee calculation.
     *
     * @param  array<string, mixed>  $metadata
     * @return array{transaction:Transaction,result:array,fallback:?PaymentGateway}
     */
    public function initiate(
        string $gatewaySlug,
        float $amount,
        string $currency = 'USD',
        string $purpose = 'general',
        array $metadata = [],
        ?int $userId = null,
        ?string $idempotencyKey = null
    ): array {
        if ($idempotencyKey) {
            $existing = Transaction::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                $existingMeta = (array) ($existing->metadata_json ?? []);

                return [
                    'transaction' => $existing,
                    'result' => [
                        'success' => $existing->status !== 'failed',
                        'status' => $existing->status,
                        'gateway_reference' => $existing->gateway_reference,
                        'redirect_url' => $existingMeta['redirect_url'] ?? null,
                        'authorization_url' => $existingMeta['authorization_url'] ?? ($existingMeta['redirect_url'] ?? null),
                        'access_code' => $existingMeta['paystack_access_code'] ?? null,
                        'embedded_checkout' => $this->supportsEmbeddedCheckout($existing),
                        'message' => $existingMeta['init_message'] ?? 'Idempotent transaction returned (duplicate charge prevented).',
                        'raw' => [],
                    ],
                    'fallback' => null,
                ];
            }
        }

        $gateway = $this->assertGatewayActive($gatewaySlug, $currency);
        $globalTest = Setting::getBool('payments.global_test_mode', false);
        $effectiveEnv = $globalTest ? 'sandbox' : (string) ($gateway->environment ?: 'sandbox');

        // Clone before applying effective environment so we NEVER overwrite `payment_gateways.environment` in DB!
        $runtimeGateway = clone $gateway;
        $runtimeGateway->environment = $effectiveEnv;

        $reference = 'RMV-TX-'.date('Ymd').'-'.strtoupper(Str::random(6));
        $fee = $gateway->calculateFee($amount);

        if (empty($metadata['callback_return_url'])) {
            $metadata['callback_return_url'] = url('/checkout/callback/'.$gateway->slug.'?reference='.urlencode($reference));
        }

        $tx = Transaction::query()->create([
            'user_id' => $userId ?? auth()->id(),
            'gateway' => $gateway->slug,
            'purpose' => $purpose,
            'amount' => round($amount, 2),
            'fee_amount' => $fee,
            'currency' => strtoupper($currency ?: 'USD'),
            'reference' => $reference,
            'idempotency_key' => $idempotencyKey,
            'status' => 'pending',
            'payer_phone' => $metadata['phone'] ?? null,
            'payer_email' => $metadata['email'] ?? null,
            'payer_name' => $metadata['name'] ?? null,
            'is_test' => $effectiveEnv !== 'production',
            'metadata_json' => $metadata,
        ]);

        $driver = $this->driver($runtimeGateway->provider);
        $result = $driver->initiate($runtimeGateway, $amount, $currency, $reference, $metadata);

        $meta = (array) ($tx->metadata_json ?? []);
        if (! empty($result['redirect_url'])) {
            $meta['redirect_url'] = $result['redirect_url'];
        }
        if (! empty($result['authorization_url'])) {
            $meta['authorization_url'] = (string) $result['authorization_url'];
        }
        if (! empty($result['access_code'])) {
            $meta['paystack_access_code'] = (string) $result['access_code'];
        }
        if (! empty($result['embedded_checkout'])) {
            $meta['embedded_checkout'] = true;
        }
        if (! empty($result['requires_otp'])) {
            $meta['requires_otp'] = true;
        }
        if (! empty($result['display_text'])) {
            $meta['display_text'] = (string) $result['display_text'];
        }
        if (! empty($result['charge_status'])) {
            $meta['charge_status'] = (string) $result['charge_status'];
        }
        if (! empty($result['snapcashpay_network'])) {
            $meta['snapcashpay_network'] = (string) $result['snapcashpay_network'];
        }
        if (! empty($result['network_receipt'])) {
            $meta['network_receipt'] = (string) $result['network_receipt'];
        }
        $meta['init_message'] = $result['message'] ?? '';
        $meta['effective_environment'] = $effectiveEnv;

        $tx->update([
            'gateway_reference' => ($result['gateway_reference'] ?? '') !== '' ? $result['gateway_reference'] : null,
            'status' => $result['success'] ? (($result['status'] ?? '') === 'success' ? 'pending' : ($result['status'] ?: 'pending')) : 'failed',
            'metadata_json' => $meta,
        ]);

        // If gateway immediately reports success, persist it through markPaid() for
        // consistent receipt, invoice, and idempotent Remitova-order handling.
        if ($result['success'] && ($result['status'] ?? '') === 'success') {
            $tx = $this->markPaid($tx->fresh(), ($result['gateway_reference'] ?? '') ?: $tx->reference, (array) ($result['raw'] ?? []));
        }

        if ($result['success']) {
            PaymentGateway::query()->whereKey($gateway->id)->update([
                'last_success_at' => now(),
                'last_error_message' => null,
            ]);
        } else {
            PaymentGateway::query()->whereKey($gateway->id)->update([
                'last_error_at' => now(),
                'last_error_message' => Str::limit((string) ($result['admin_error'] ?? $result['message'] ?? 'Initiation error'), 250),
            ]);
        }

        return [
            'transaction' => $tx->fresh(),
            'result' => $result,
            'fallback' => $result['success'] ? null : $this->suggestFallback($gateway->slug, $currency),
        ];
    }

    /**
     * Admin-configurable Paystack card presentation mode:
     * - 'embedded' (default): on-site /checkout/pay/{ref} branded page with docked InlineJS v2 frame
     * - 'popup': on-site /checkout/pay/{ref} branded page opening Paystack's native full-screen overlay on button click
     * - 'redirect': direct top-level redirect to https://checkout.paystack.com/{access_code} (best for strict mobile 3DS banks)
     */
    public function paystackCardMode(): string
    {
        $mode = strtolower(trim((string) Setting::getValue('payments.paystack_card_mode', 'embedded')));

        return in_array($mode, ['embedded', 'popup', 'redirect'], true) ? $mode : 'embedded';
    }

    /**
     * Whether a pending transaction should be completed via our on-site branded
     * embedded checkout page (/checkout/pay/{reference}) instead of redirecting off-site.
     */
    public function supportsEmbeddedCheckout(Transaction $tx): bool
    {
        if ($tx->gateway !== 'paystack' || $tx->status !== 'pending') {
            return false;
        }

        if ($this->paystackCardMode() === 'redirect') {
            return false;
        }

        $meta = (array) ($tx->metadata_json ?? []);
        $accessCode = (string) ($meta['paystack_access_code'] ?? '');
        $authUrl = (string) ($meta['authorization_url'] ?? ($meta['redirect_url'] ?? ''));

        return PaystackGateway::isValidAccessCode($accessCode)
            || PaystackGateway::isSafeCheckoutUrl($authUrl);
    }

    /**
     * Resolve a safe first-party https://checkout.paystack.com/{access_code} URL for direct
     * top-level 3D Secure bank authentication (bypassing cross-site iframe cookie/popup limits).
     * Always verifies the current transaction first to prevent duplicate charges.
     *
     * @return array{ok:bool,status:string,url:?string,transaction:Transaction,message:string}
     */
    public function resolveDirectPaystackCheckoutUrl(Transaction $tx, bool $forceFresh = false): array
    {
        if ($tx->gateway !== 'paystack') {
            return [
                'ok' => false,
                'status' => (string) $tx->status,
                'url' => null,
                'transaction' => $tx,
                'message' => 'Direct bank 3DS handoff is only available for Paystack card sessions.',
            ];
        }

        $verified = $this->verifyAndFulfill($tx);
        /** @var Transaction $current */
        $current = $verified['transaction'];
        if ($verified['status'] === 'success' || $current->status === 'success') {
            return [
                'ok' => true,
                'status' => 'success',
                'url' => null,
                'transaction' => $current,
                'message' => "Payment confirmed ({$current->reference}). Check your Remitova order or invoice for the next step.",
            ];
        }

        $meta = (array) ($current->metadata_json ?? []);
        $existingUrl = trim((string) ($meta['authorization_url'] ?? ($meta['redirect_url'] ?? '')));
        $lastVerifyState = strtolower((string) ($meta['last_verify_status'] ?? ''));

        if (
            ! $forceFresh
            && $current->status === 'pending'
            && PaystackGateway::isSafeCheckoutUrl($existingUrl)
            && ! in_array($lastVerifyState, ['failed', 'reversed'], true)
        ) {
            return [
                'ok' => true,
                'status' => 'pending',
                'url' => $existingUrl,
                'transaction' => $current,
                'message' => 'Redirecting to Paystack for direct 3D Secure bank verification.',
            ];
        }

        $retryMeta = array_diff_key($meta, array_flip([
            'paystack_access_code',
            'authorization_url',
            'redirect_url',
            'embedded_checkout',
            'requires_otp',
            'display_text',
            'charge_status',
            'init_message',
            'effective_environment',
            'last_verify_status',
            'last_gateway_response',
            'last_gateway_channel',
            'last_verified_at',
            'fulfilled_at',
            'gateway_raw',
            'webhook_raw',
            'superseded_by_reference',
            'callback_return_url',
        ]));

        $retryMeta['paystack_channel'] = 'card';
        $retryMeta['retry_of_reference'] = $current->reference;
        $retryMeta['email'] = (string) ($retryMeta['email'] ?? $current->payer_email ?? $current->user?->email ?? '');
        $retryMeta['name'] = (string) ($retryMeta['name'] ?? $current->payer_name ?? $current->user?->name ?? '');
        $retryMeta['phone'] = (string) ($retryMeta['phone'] ?? $current->payer_phone ?? $current->user?->phone ?? '');

        $res = $this->initiate(
            gatewaySlug: 'paystack',
            amount: (float) $current->amount,
            currency: (string) ($current->currency ?: 'USD'),
            purpose: (string) ($current->purpose ?: 'general'),
            metadata: $retryMeta,
            userId: $current->user_id ? (int) $current->user_id : null,
            idempotencyKey: null
        );

        /** @var Transaction $newTx */
        $newTx = $res['transaction'];
        $freshUrl = trim((string) ($res['result']['authorization_url'] ?? $res['result']['redirect_url'] ?? ''));

        if (! empty($res['result']['success']) && PaystackGateway::isSafeCheckoutUrl($freshUrl)) {


            $meta['superseded_by_reference'] = $newTx->reference;
            $current->update(['metadata_json' => $meta]);

            return [
                'ok' => true,
                'status' => 'pending',
                'url' => $freshUrl,
                'transaction' => $newTx,
                'message' => 'Created a fresh direct bank 3D Secure checkout session.',
            ];
        }

        return [
            'ok' => false,
            'status' => (string) $current->status,
            'url' => null,
            'transaction' => $current,
            'message' => (string) ($res['result']['message'] ?? 'Could not create a fresh card checkout session. Please try again or pay with M-Pesa.'),
        ];
    }

    /**
     * Poll the live payment gateway for a pending transaction and idempotently fulfill if paid.
     *
     * @return array{ok:bool,status:string,message:string,transaction:Transaction}
     */
    public function verifyAndFulfill(Transaction $tx): array
    {
        if ($tx->status === 'success') {
            $this->fulfillPaidTransaction($tx);

            return [
                'ok' => true,
                'status' => 'success',
                'message' => 'Payment already confirmed and fulfilled.',
                'transaction' => $tx->fresh(),
            ];
        }

        $gateway = PaymentGateway::query()->where('slug', $tx->gateway)->first();
        if (! $gateway) {
            return [
                'ok' => false,
                'status' => $tx->status,
                'message' => 'Gateway record not found for verification.',
                'transaction' => $tx,
            ];
        }

        $globalTest = Setting::getBool('payments.global_test_mode', false);
        $runtimeGateway = clone $gateway;
        $runtimeGateway->environment = ($globalTest || $tx->is_test) ? 'sandbox' : (string) ($gateway->environment ?: 'sandbox');

        // M-Pesa Daraja (CheckoutRequestID), IntaSend (invoice_id) & SnapCashPay (`SNP-...` collection reference)
        // verify by gateway_reference; Paystack verifies by our order reference.
        $refToCheck = in_array($runtimeGateway->provider, ['mpesa', 'intasend', 'snapcashpay'], true)
            ? (string) ($tx->gateway_reference ?: $tx->reference)
            : (string) ($tx->reference ?: $tx->gateway_reference);
        $check = $this->driver($runtimeGateway->provider)->verify($runtimeGateway, $refToCheck);

        if (($check['status'] ?? '') === 'success' && ! empty($check['success'])) {
            $verifiedAmount = $check['amount'] ?? null;
            if ($verifiedAmount !== null && (float) $tx->amount > 0 && ((float) $verifiedAmount + 0.01) < (float) $tx->amount) {
                return [
                    'ok' => false,
                    'status' => 'pending',
                    'message' => 'Verified payment amount ('.$tx->currency.' '.number_format((float) $verifiedAmount, 2).') does not match amount due ('.$tx->currency.' '.number_format((float) $tx->amount, 2).'). Please contact support.',
                    'transaction' => $tx->fresh(),
                ];
            }

            $verifiedCurrency = strtoupper(trim((string) ($check['currency'] ?? '')));
            if ($verifiedCurrency !== '' && $verifiedCurrency !== strtoupper((string) $tx->currency)) {
                return [
                    'ok' => false,
                    'status' => 'pending',
                    'message' => "Verified currency ({$verifiedCurrency}) does not match invoice currency ({$tx->currency}). Please contact support.",
                    'transaction' => $tx->fresh(),
                ];
            }

            if (! empty($check['network_receipt'])) {
                $paidMeta = (array) ($tx->metadata_json ?? []);
                $paidMeta['network_receipt'] = (string) $check['network_receipt'];
                $tx->update(['metadata_json' => $paidMeta]);
            }

            $tx = $this->markPaid($tx, $check['gateway_reference'] ?: $tx->gateway_reference, (array) ($check['raw'] ?? []));

            return [
                'ok' => true,
                'status' => 'success',
                'message' => (string) ($check['message'] ?? 'Payment verified and activated!'),
                'transaction' => $tx,
            ];
        }

        $meta = (array) ($tx->metadata_json ?? []);
        $rawArr = is_array($check['raw'] ?? null) ? $check['raw'] : [];
        $rawData = is_array($rawArr['data'] ?? null) ? $rawArr['data'] : $rawArr;
        $gwResponse = trim((string) ($rawData['failure_reason'] ?? $rawData['gateway_response'] ?? $check['message'] ?? ''));
        $verifyState = strtolower(trim((string) ($check['paystack_status'] ?? $check['gateway_status'] ?? $rawData['status'] ?? $check['status'] ?? '')));
        if ($verifyState !== '') {
            $meta['last_verify_status'] = $verifyState;
        }
        if ($gwResponse !== '') {
            $meta['last_gateway_response'] = Str::limit($gwResponse, 240);
        }
        if (! empty($rawData['channel'])) {
            $meta['last_gateway_channel'] = (string) $rawData['channel'];
        } elseif (! empty($rawData['network'])) {
            $meta['last_gateway_channel'] = (string) $rawData['network'];
        }
        $meta['last_verified_at'] = now()->toIso8601String();

        if (($check['status'] ?? '') === 'failed') {
            $tx->update([
                'status' => 'failed',
                'metadata_json' => $meta,
            ]);

            if ($gwResponse !== '') {
                PaymentGateway::query()->whereKey($gateway->id)->update([
                    'last_error_at' => now(),
                    'last_error_message' => Str::limit("Verify {$tx->reference}: {$gwResponse}", 250),
                ]);
            }

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => (string) ($check['message'] ?? 'Payment was declined or cancelled.'),
                'transaction' => $tx->fresh(),
            ];
        }

        $tx->update(['metadata_json' => $meta]);

        return [
            'ok' => false,
            'status' => $tx->status,
            'message' => (string) ($check['message'] ?? 'Payment is still awaiting confirmation from '.$gateway->name.'.'),
            'transaction' => $tx->fresh(),
        ];
    }

    /**
     * Submit an OTP for a pending Paystack mobile-money charge (`send_otp`).
     *
     * @return array{ok:bool,status:string,message:string,transaction:Transaction}
     */
    public function submitPaystackOtp(Transaction $tx, string $otp): array
    {
        if ($tx->status === 'success') {
            $this->fulfillPaidTransaction($tx);

            return ['ok' => true, 'status' => 'success', 'message' => 'Payment already confirmed.', 'transaction' => $tx->fresh()];
        }

        $gateway = PaymentGateway::query()->where('slug', $tx->gateway)->first();
        if (! $gateway || $gateway->provider !== 'paystack') {
            return ['ok' => false, 'status' => $tx->status, 'message' => 'OTP submission is only supported for Paystack charges.', 'transaction' => $tx];
        }

        $driver = new PaystackGateway();
        $res = $driver->submitOtp($gateway, (string) ($tx->gateway_reference ?: $tx->reference), $otp);

        $meta = (array) ($tx->metadata_json ?? []);
        if ($res['success']) {
            $meta['requires_otp'] = false;
            $meta['init_message'] = $res['message'];
            $tx->update(['metadata_json' => $meta]);
        }

        if ($res['status'] === 'success') {
            return $this->verifyAndFulfill($tx->fresh());
        }

        if ($res['status'] === 'failed') {
            $tx->update(['status' => 'failed']);

            return ['ok' => false, 'status' => 'failed', 'message' => $res['message'], 'transaction' => $tx->fresh()];
        }

        return ['ok' => $res['success'], 'status' => 'pending', 'message' => $res['message'], 'transaction' => $tx->fresh()];
    }

    /**
     * Inspect whether a gateway has its required encrypted credentials configured & its active endpoint URL.
     *
     * @return array{configured:bool,missing:array<int,string>,endpoint:string,effective_env:string,forced_sandbox:bool}
     */
    public function checkGatewayReadiness(PaymentGateway $gateway): array
    {
        $globalTest = Setting::getBool('payments.global_test_mode', false);
        $effectiveEnv = $globalTest ? 'sandbox' : (string) ($gateway->environment ?: 'sandbox');
        $forcedSandbox = $globalTest && $gateway->environment === 'production';

        $required = match ($gateway->provider) {
            'snapcashpay' => ['api_key'],
            'mpesa' => ['consumer_key', 'consumer_secret', 'passkey'],
            'intasend' => ['publishable_key', 'secret_key'],
            'paystack' => ['secret_key'],
            default => [],
        };

        $missing = [];
        foreach ($required as $k) {
            if (trim($gateway->credential($k)) === '') {
                $missing[] = $k;
            }
        }

        $runtime = clone $gateway;
        $runtime->environment = $effectiveEnv;
        $endpoint = match ($gateway->provider) {
            'snapcashpay' => (new SnapCashPayGateway())->resolvedBaseUrl($runtime),
            'mpesa' => $effectiveEnv === 'production' ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke',
            'intasend' => $effectiveEnv === 'production' ? 'https://payment.intasend.com/api/v1' : 'https://sandbox.intasend.com/api/v1',
            'paystack' => 'https://api.paystack.co',
            default => '',
        };

        return [
            'configured' => $missing === [],
            'missing' => $missing,
            'endpoint' => $endpoint,
            'effective_env' => $effectiveEnv,
            'forced_sandbox' => $forcedSandbox,
        ];
    }

    /**
     * Handle inbound webhook with signature verification & raw payload audit log.
     */
    public function handleWebhook(string $gatewaySlug, Request $request): array
    {
        $gateway = PaymentGateway::query()->where('slug', $gatewaySlug)->first();
        if (! $gateway) {
            return ['ok' => false, 'status' => 404, 'message' => 'Unknown payment gateway'];
        }

        $parsed = $this->driver($gateway->provider)->webhookHandle($gateway, $request);

        $log = PaymentWebhookLog::query()->create([
            'gateway' => $gateway->slug,
            'reference' => $parsed['reference'] ?: null,
            'signature_valid' => (bool) $parsed['valid_signature'],
            'status' => $parsed['valid_signature'] ? 'received' : 'failed',
            'ip_address' => $request->ip(),
            'headers_json' => [
                'user-agent' => $request->userAgent(),
                'content-type' => $request->header('content-type'),
            ],
            'payload_raw' => Str::limit($request->getContent() ?: (json_encode($request->all()) ?: ''), 15000),
            'error_message' => $parsed['error'] ?? null,
        ]);

        if (! $parsed['valid_signature']) {
            return ['ok' => false, 'status' => 401, 'message' => $parsed['error'] ?? 'Invalid webhook signature', 'log_id' => $log->id];
        }

        if (! empty($parsed['is_test_ping'])) {
            $log->update(['status' => 'processed', 'error_message' => null]);
            $gateway->update(['last_success_at' => now()]);

            return ['ok' => true, 'status' => 200, 'message' => 'Test webhook received'];
        }

        if (! empty($parsed['is_payout'])) {
            $payoutRes = app(\App\Services\AgentPayoutDispatcherService::class)
                ->handleWebhookResult($gateway->slug, $parsed);
            $log->update([
                'status' => $payoutRes['matched'] ? 'processed' : 'ignored',
                'reference' => $payoutRes['payout_ref'] ?: $log->reference,
                'error_message' => $payoutRes['matched'] ? null : 'Payout reference not matched',
            ]);
            if ($payoutRes['matched']) {
                $gateway->update(['last_success_at' => now()]);
            }

            return $payoutRes;
        }

        $ref = (string) ($parsed['reference'] ?? '');
        $gwRef = (string) ($parsed['gateway_reference'] ?? '');

        $tx = null;
        if ($ref !== '' || $gwRef !== '') {
            $tx = Transaction::query()
                ->where(function ($q) use ($ref, $gwRef) {
                    if ($ref !== '') {
                        $q->where('reference', $ref)->orWhere('gateway_reference', $ref);
                    }
                    if ($gwRef !== '') {
                        $method = $ref !== '' ? 'orWhere' : 'where';
                        $q->{$method}('gateway_reference', $gwRef);
                    }
                })
                ->first();
        }

        if ($tx) {
            $newStatus = $parsed['status'];
            $txMeta = (array) ($tx->metadata_json ?? []);
            if (! empty($parsed['network_receipt'])) {
                $txMeta['network_receipt'] = (string) $parsed['network_receipt'];
            }
            if (! empty($parsed['failure_reason'])) {
                $txMeta['last_gateway_response'] = Str::limit((string) $parsed['failure_reason'], 240);
            }

            if ($newStatus === 'success') {
                if ($txMeta !== (array) ($tx->metadata_json ?? [])) {
                    $tx->update(['metadata_json' => $txMeta]);
                }
                $this->markPaid($tx, $gwRef ?: $tx->gateway_reference, $parsed['raw']);
            } elseif ($newStatus === 'refunded') {
                $tx->update([
                    'status' => 'refunded',
                    'metadata_json' => $txMeta,
                    'webhook_payload_json' => $parsed['raw'],
                ]);
            } elseif ($newStatus === 'failed' && $tx->status !== 'success') {
                // Never downgrade an already-confirmed payment on late/out-of-order failed webhooks.
                $tx->update([
                    'status' => 'failed',
                    'metadata_json' => $txMeta,
                    'webhook_payload_json' => $parsed['raw'],
                ]);
            }
            $log->update(['status' => 'processed', 'reference' => $tx->reference]);
            $gateway->update(['last_success_at' => now()]);
        } else {
            $log->update(['status' => 'ignored', 'error_message' => 'Transaction reference not matched']);
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Webhook processed', 'transaction_ref' => $tx?->reference];
    }

    /**
     * Mark transaction successful and auto-register a verifiable receipt in `verified_documents`.
     */
    public function markPaid(Transaction $tx, ?string $gatewayRef = null, array $webhookPayload = []): Transaction
    {
        $etimsEnabled = (bool) Setting::getValue('payments.etims_enabled', false);
        $etimsNo = $tx->etims_invoice_no;
        if ($etimsEnabled && ! $etimsNo) {
            $etimsNo = 'KRA-ETIMS-'.date('Y').'-'.str_pad((string) $tx->id, 6, '0', STR_PAD_LEFT);
        }

        $doc = $this->documentVerification->register([
            'document_type' => 'payment_receipt',
            'title' => 'Official Payment Receipt — '.ucwords(str_replace('_', ' ', $tx->purpose)),
            'reference_number' => $tx->reference,
            'holder_name' => $tx->payer_name ?: ($tx->user?->name ?? 'Valued Customer'),
            'holder_email' => $tx->payer_email ?: $tx->user?->email,
            'holder_phone' => $tx->payer_phone ?: $tx->user?->phone,
            'amount_kes' => (float) $tx->amount,
            'currency' => $tx->currency,
            'subject_type' => Transaction::class,
            'subject_id' => $tx->id,
            'metadata_json' => [
                'gateway' => strtoupper($tx->gateway),
                'gateway_reference' => $gatewayRef ?? $tx->gateway_reference,
                'purpose' => $tx->purpose,
                'etims_invoice_no' => $etimsNo,
                'test_mode' => (bool) $tx->is_test,
            ],
        ]);

        $tx->update([
            'status' => 'success',
            'gateway_reference' => $gatewayRef ?: $tx->gateway_reference,
            'verification_code' => $doc->verification_code,
            'etims_invoice_no' => $etimsNo,
            'paid_at' => $tx->paid_at ?? now(),
            'webhook_payload_json' => $webhookPayload !== [] ? $webhookPayload : $tx->webhook_payload_json,
        ]);

        $fresh = $tx->fresh();
        $this->fulfillPaidTransaction($fresh);

        return $fresh->fresh();
    }

    /**
     * Fulfill a Remitova invoice only after payment has been genuinely confirmed (webhook, gateway verify, or Admin mark-paid).
     */
    public function fulfillPaidTransaction(Transaction $tx): void
    {
        if ($tx->status !== 'success') {
            return;
        }

        $meta = (array) ($tx->metadata_json ?? []);
        if (! empty($meta['fulfilled_at'])) {
            return;
        }

        try {
            if ($tx->purpose === 'isp_reseller_plan') {
                app(\App\Services\IspResellerProvisioningService::class)->fulfill($tx);
                $meta['fulfilled_at'] = now()->toIso8601String();
                $tx->update(['metadata_json' => $meta]);
            } elseif ($tx->purpose === 'isp_package') {
                // Backwards-compatible fulfillment for earlier Remitova customer-access transactions.
                app(\App\Services\IspPackageFulfillmentService::class)->fulfill($tx);
                $meta['fulfilled_at'] = now()->toIso8601String();
                $tx->update(['metadata_json' => $meta]);
            } elseif ($tx->purpose === 'remitova_invoice' && ! empty($meta['remitova_invoice_id'])) {
                app(\App\Services\Remitova\BillingService::class)->recordPayment(
                    (int) $meta['remitova_invoice_id'],
                    (float) $tx->amount,
                    (string) $tx->gateway,
                    (string) ($tx->gateway_reference ?: $tx->reference),
                    ['payment_transaction_id' => $tx->id, 'gateway_reference' => $tx->gateway_reference]
                );
                $meta['fulfilled_at'] = now()->toIso8601String();
                $tx->update(['metadata_json' => $meta]);
            } elseif ($tx->purpose === 'sales_agent_verification_fee') {
                app(\App\Services\CareerFeeAndOnboardingService::class)->fulfillSalesAgentVerificationTransaction($tx);
                $freshMeta = (array) ($tx->fresh()?->metadata_json ?? $meta);
                $freshMeta['fulfilled_at'] = $freshMeta['fulfilled_at'] ?? now()->toIso8601String();
                $tx->update(['metadata_json' => $freshMeta]);
            } elseif ($tx->purpose === 'job_application_fee') {
                app(\App\Services\CareerFeeAndOnboardingService::class)->fulfillDeferredJobApplicationTransaction($tx);
                $freshMeta = (array) ($tx->fresh()?->metadata_json ?? $meta);
                $freshMeta['fulfilled_at'] = $freshMeta['fulfilled_at'] ?? now()->toIso8601String();
                $tx->update(['metadata_json' => $freshMeta]);
            } elseif ($tx->purpose === 'agent_wallet_topup' && $tx->user_id) {
                $agent = \App\Models\SalesAgentProfile::query()->where('user_id', $tx->user_id)->first();
                if ($agent) {
                    $alreadyCredited = \App\Models\AgentWalletTransaction::query()
                        ->where('reference_type', 'transaction')
                        ->where('reference_id', (string) $tx->id)
                        ->exists();
                    if (! $alreadyCredited) {
                        app(\App\Services\AgentWalletService::class)->credit(
                            $agent,
                            (float) $tx->amount,
                            'topup',
                            "Wallet top-up via {$tx->gateway} ({$tx->reference})",
                            'transaction',
                            (string) $tx->id,
                            'user:'.$agent->user_id
                        );
                    }
                    $meta['fulfilled_at'] = now()->toIso8601String();
                    $tx->update(['metadata_json' => $meta]);
                }
            }
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Payment fulfillment error for '.$tx->reference.': '.$e->getMessage());
            if (in_array($tx->purpose, ['isp_reseller_plan', 'isp_package'], true)
                && $tx->status === 'success' && config('queue.default') !== 'sync') {
                try {
                    $job = $tx->purpose === 'isp_reseller_plan'
                        ? new \App\Jobs\FulfillIspResellerPlan((int) $tx->id)
                        : new \App\Jobs\FulfillIspCustomerBundle((int) $tx->id);
                    dispatch($job)->afterCommit();
                } catch (Throwable $dispatchException) {
                    report($dispatchException);
                }
            }
        }
    }

    /**
     * Record an offline / manual bank transfer payment by admin.
     */
    public function recordManualPayment(array $data): Transaction
    {
        $reference = 'RMV-MAN-'.date('Ymd').'-'.strtoupper(Str::random(6));
        $tx = Transaction::query()->create([
            'user_id' => $data['user_id'] ?? null,
            'gateway' => $data['gateway'] ?? 'bank_transfer',
            'purpose' => $data['purpose'] ?? 'manual',
            'amount' => round((float) $data['amount'], 2),
            'fee_amount' => 0,
            'currency' => strtoupper((string) ($data['currency'] ?? (function_exists('tenant_currency') ? tenant_currency() : 'USD'))),
            'reference' => $reference,
            'gateway_reference' => $data['gateway_reference'] ?? $reference,
            'status' => 'pending',
            'payer_name' => $data['payer_name'] ?? null,
            'payer_email' => $data['payer_email'] ?? null,
            'payer_phone' => $data['payer_phone'] ?? null,
            'is_manual' => true,
            'is_test' => false,
            'metadata_json' => [
                'notes' => $data['notes'] ?? 'Recorded manually by admin',
                'recorded_by' => auth()->id(),
            ],
        ]);

        return $this->markPaid($tx, $tx->gateway_reference);
    }

    /**
     * Full or partial refund through the underlying gateway driver.
     */
    public function refund(Transaction $tx, ?float $amount = null, string $reason = ''): array
    {
        $refundAmt = $amount !== null ? min((float) $tx->amount - (float) $tx->refunded_amount, max(0.01, $amount)) : ((float) $tx->amount - (float) $tx->refunded_amount);
        if ($refundAmt <= 0) {
            return ['success' => false, 'message' => 'Transaction has already been fully refunded.'];
        }

        $gateway = PaymentGateway::query()->where('slug', $tx->gateway)->first();
        if ($gateway) {
            $res = $this->driver($gateway->provider)->refund($gateway, (string) ($tx->gateway_reference ?: $tx->reference), $refundAmt, $reason);
            if (! $res['success']) {
                return $res;
            }
        } else {
            $res = ['success' => true, 'refund_reference' => 'MAN-REF-'.strtoupper(Str::random(8)), 'message' => 'Manual refund recorded.'];
        }

        $totalRefunded = round((float) $tx->refunded_amount + $refundAmt, 2);
        $meta = (array) ($tx->metadata_json ?? []);
        $meta['refunds'][] = [
            'amount' => $refundAmt,
            'reason' => $reason,
            'reference' => $res['refund_reference'] ?? null,
            'by' => auth()->id(),
            'at' => now()->toIso8601String(),
        ];

        $tx->update([
            'refunded_amount' => $totalRefunded,
            'status' => $totalRefunded >= (float) $tx->amount ? 'refunded' : 'partially_refunded',
            'refunded_at' => now(),
            'metadata_json' => $meta,
        ]);

        return ['success' => true, 'message' => $res['message'] ?? 'Refund processed.', 'refund_reference' => $res['refund_reference'] ?? null];
    }
}
