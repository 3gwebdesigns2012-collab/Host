<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AgentPayoutSetting;
use App\Models\AgentWalletTransaction;
use App\Models\PaymentGateway;
use App\Models\PaymentWebhookLog;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use App\Services\Payments\MpesaDarajaGateway;
use App\Services\Payments\SnapCashPayGateway;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orchestrates automatic and admin-triggered B2C payouts for Sales Agent withdrawals
 * across SnapCashPay API v1 (`POST /payouts`) and Safaricom M-Pesa Daraja B2C v3
 * (`POST /mpesa/b2c/v3/paymentrequest`), including idempotent retries, async webhook
 * reconciliation, live status polling, and atomic wallet auto-refund on failure.
 */
class AgentPayoutDispatcherService
{
    /** @var array<string,bool>|null Cached column map for `sales_agent_payouts` */
    private static ?array $payoutColumns = null;

    private const DISBURSEMENT_COLUMNS = [
        'gateway_reference',
        'network_receipt',
        'idempotency_key',
        'payout_network',
        'recipient_type',
        'currency',
        'gateway_fee',
        'auto_disbursed',
        'wallet_refunded_at',
        'provider_payload_json',
    ];

    public function __construct(
        protected SnapCashPayGateway $snapCashPay,
        protected MpesaDarajaGateway $mpesaDaraja,
    ) {}

    /**
     * Clear the cached `sales_agent_payouts` column lookup (used in tests/after schema alters).
     */
    public static function resetSchemaCache(): void
    {
        self::$payoutColumns = null;
    }

    /**
     * Self-heal missing PR #41 disbursement columns on `sales_agent_payouts` when a live
     * Hostinger redeploy uploads new PHP files before `php artisan migrate --force` finishes.
     *
     * IMPORTANT: Always invoke OUTSIDE any active `DB::transaction()` (MySQL/MariaDB DDL
     * triggers an implicit commit).
     *
     * @return array<string,bool> Map of existing column names on `sales_agent_payouts`
     */
    public static function ensurePayoutSchema(): array
    {
        if (self::$payoutColumns !== null) {
            return self::$payoutColumns;
        }

        try {
            if (! Schema::hasTable('sales_agent_payouts')) {
                return [];
            }

            $existing = array_fill_keys(
                array_map('strtolower', Schema::getColumnListing('sales_agent_payouts')),
                true
            );

            $missing = array_values(array_filter(
                self::DISBURSEMENT_COLUMNS,
                static fn (string $col): bool => ! isset($existing[$col])
            ));

            if ($missing !== [] && DB::transactionLevel() === 0) {
                try {
                    Schema::table('sales_agent_payouts', function (Blueprint $table) use ($existing): void {
                        if (! isset($existing['gateway_reference'])) {
                            $table->string('gateway_reference', 120)->nullable()->index('idx_sapo_gw_ref');
                        }
                        if (! isset($existing['network_receipt'])) {
                            $table->string('network_receipt', 120)->nullable();
                        }
                        if (! isset($existing['idempotency_key'])) {
                            $table->string('idempotency_key', 100)->nullable()->index('idx_sapo_idem');
                        }
                        if (! isset($existing['payout_network'])) {
                            $table->string('payout_network', 24)->nullable();
                        }
                        if (! isset($existing['recipient_type'])) {
                            $table->string('recipient_type', 24)->default('mobile');
                        }
                        if (! isset($existing['currency'])) {
                            $table->string('currency', 8)->default('KES');
                        }
                        if (! isset($existing['gateway_fee'])) {
                            $table->decimal('gateway_fee', 10, 2)->default(0);
                        }
                        if (! isset($existing['auto_disbursed'])) {
                            $table->boolean('auto_disbursed')->default(false);
                        }
                        if (! isset($existing['wallet_refunded_at'])) {
                            $table->timestamp('wallet_refunded_at')->nullable();
                        }
                        if (! isset($existing['provider_payload_json'])) {
                            $table->json('provider_payload_json')->nullable();
                        }
                    });

                    $existing = array_fill_keys(
                        array_map('strtolower', Schema::getColumnListing('sales_agent_payouts')),
                        true
                    );

                    Log::info('Auto-added missing payout disbursement columns to sales_agent_payouts', [
                        'added' => $missing,
                    ]);
                } catch (Throwable $e) {
                    Log::warning('Could not auto-alter sales_agent_payouts; falling back to existing columns: '.$e->getMessage(), [
                        'missing' => $missing,
                    ]);
                }
            }

            return self::$payoutColumns = $existing;
        } catch (Throwable $e) {
            Log::warning('Unable to inspect sales_agent_payouts schema: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Filter an attribute array strictly to columns currently present on `sales_agent_payouts`,
     * preventing `SQLSTATE[42S22] Unknown column` 500 crashes even if ALTER privileges are absent.
     *
     * @param  array<string,mixed>  $attributes
     * @return array<string,mixed>
     */
    public static function filterPayoutColumns(array $attributes): array
    {
        $cols = self::ensurePayoutSchema();
        if ($cols === []) {
            return $attributes;
        }

        $filtered = [];
        foreach ($attributes as $k => $v) {
            if (isset($cols[strtolower((string) $k)])) {
                $filtered[$k] = $v;
            }
        }

        return $filtered;
    }

    /**
     * Guarantee a payout JSON audit payload contains strictly valid UTF-8 and bounded size
     * so Eloquent `json_encode` and MariaDB `CHECK (json_valid(...))` never throw 500 errors.
     *
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    private static function safeJsonPayload(array $payload): array
    {
        $flags = JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
        $encoded = json_encode($payload, $flags);
        if (! is_string($encoded)) {
            return ['notice' => 'Provider payload omitted (non-serializable).'];
        }
        if (strlen($encoded) > 32000) {
            return [
                'last_dispatch_at' => $payload['last_dispatch_at'] ?? now()->toIso8601String(),
                'last_gateway' => $payload['last_gateway'] ?? null,
                'last_error_code' => $payload['last_error_code'] ?? null,
                'truncated_preview' => mb_substr($encoded, 0, 2000, 'UTF-8'),
            ];
        }
        $decoded = json_decode($encoded, true);

        return is_array($decoded) ? $decoded : ['notice' => 'Provider payload omitted.'];
    }

    private static function reloadPayoutUnscoped(SalesAgentPayout $payout): SalesAgentPayout
    {
        return SalesAgentPayout::withoutGlobalScopes()->find($payout->id) ?? $payout;
    }

    private static function loadAgentUnscoped(SalesAgentPayout $payout): ?SalesAgentProfile
    {
        if (! $payout->agent_id) {
            return null;
        }

        return SalesAgentProfile::withoutGlobalScopes()->with('user')->find($payout->agent_id);
    }

    /**
     * Canonical gateway slug for payout routing.
     */
    public static function canonicalGateway(string $channel): string
    {
        $key = strtolower(trim($channel));

        return match ($key) {
            'snapcashpay', 'snappay', 'airtel_money', 'mtn_momo' => 'snapcashpay',
            'mpesa', 'mpesa_b2c', 'mpesa_stk', 'daraja', 'daraja_b2c' => 'mpesa',
            default => $key,
        };
    }

    /**
     * Return structured auto-payout readiness flags for Admin & Agent Wallet UIs.
     *
     * @return array<string,array{slug:string,label:string,active:bool,configured:bool,ready:bool,supports_paybill_till:bool,note:string}>
     */
    public function readinessSummary(): array
    {
        $scp = PaymentGateway::query()->where('slug', 'snapcashpay')->first();
        $scpActive = (bool) ($scp && $scp->is_active);
        $scpConfigured = (bool) ($scp && $this->snapCashPay->isPayoutConfigured($scp));
        $scpIsLive = $scp && str_starts_with(trim($scp->credential('api_key', '')), 'sk_live_');

        $mpesa = PaymentGateway::query()->where('slug', 'mpesa')->first();
        $mpesaActive = (bool) ($mpesa && $mpesa->is_active);
        $mpesaConfigured = (bool) ($mpesa && $this->mpesaDaraja->isB2cConfigured($mpesa));

        return [
            'snapcashpay' => [
                'slug' => 'snapcashpay',
                'label' => 'SnapCashPay Payouts (M-Pesa, Airtel, Paybill & Till)',
                'active' => $scpActive,
                'configured' => $scpConfigured,
                'ready' => $scpActive && $scpConfigured,
                'supports_paybill_till' => true,
                'note' => $scpActive && $scpConfigured
                    ? ($scpIsLive
                        ? 'Live API v1 ready (`POST /payouts`). Ensure Snap Pay enabled API payouts on your account & KES wallet is funded (max 2 KES mobile payouts/number/day).'
                        : 'Sandbox API v1 ready (`uat.snapcashpay.com/api/v1/payouts`). Phone endings 100=success, 101=failed.')
                    : 'Activate SnapCashPay and add your `sk_live_` / `sk_test_` API key under Admin → Payment Gateways.',
            ],
            'mpesa' => [
                'slug' => 'mpesa',
                'label' => 'Safaricom M-Pesa Daraja B2C v3',
                'active' => $mpesaActive,
                'configured' => $mpesaConfigured,
                'ready' => $mpesaActive && $mpesaConfigured,
                'supports_paybill_till' => false,
                'note' => $mpesaActive && $mpesaConfigured
                    ? 'Daraja B2C v3 configured (`POST /mpesa/b2c/v3/paymentrequest`). Callbacks use filter-safe URLs (`/api/v1/payouts/daraja-b2c/*`).'
                    : 'Requires B2C shortcode, API operator Initiator Name & RSA SecurityCredential (or Initiator Password + Safaricom Public Cert) in Admin → Payment Gateways.',
            ],
        ];
    }

    /**
     * Check whether a specific channel supports live automatic payouts right now.
     */
    public function canAutoDispatch(string $channel, ?float $grossAmount = null, ?AgentPayoutSetting $settings = null): bool
    {
        $settings ??= AgentPayoutSetting::forCurrentTenant(true);
        if (! $settings->auto_payout_enabled) {
            return false;
        }

        if ($grossAmount !== null && $settings->auto_payout_threshold !== null && (float) $settings->auto_payout_threshold > 0) {
            if ($grossAmount > (float) $settings->auto_payout_threshold) {
                return false;
            }
        }

        $canonical = self::canonicalGateway($channel);
        $gateway = PaymentGateway::query()->where('slug', $canonical)->where('is_active', true)->first();
        if (! $gateway) {
            return false;
        }

        if ($canonical === 'snapcashpay') {
            return $this->snapCashPay->isPayoutConfigured($gateway);
        }

        if ($canonical === 'mpesa') {
            return $this->mpesaDaraja->isB2cConfigured($gateway);
        }

        return false;
    }

    /**
     * Dispatch a SalesAgentPayout via SnapCashPay API v1 or Safaricom M-Pesa Daraja B2C v3.
     *
     * @param  array<string,mixed>  $options
     * @return array{dispatched:bool,status:string,message:string,refunded:bool,payout:SalesAgentPayout,gateway_reference:?string,error_code:?string}
     */
    public function dispatch(SalesAgentPayout $payout, ?string $preferredGateway = null, array $options = []): array
    {
        self::ensurePayoutSchema();
        $agent = self::loadAgentUnscoped($payout);
        if ($agent) {
            $payout->setRelation('agent', $agent);
        }

        if (in_array($payout->status, ['processing', 'success'], true)) {
            return [
                'dispatched' => false,
                'status' => (string) $payout->status,
                'message' => "Payout {$payout->reference} is already {$payout->status}.",
                'refunded' => false,
                'payout' => $payout,
                'gateway_reference' => $payout->gateway_reference,
                'error_code' => null,
            ];
        }

        $autoFlag = (bool) ($options['auto'] ?? false);
        $refundOnFailure = (bool) ($options['refund_on_failure'] ?? $this->isWalletWithdrawal($payout));
        $adminId = isset($options['admin_id']) ? (int) $options['admin_id'] : $payout->admin_id;
        $rawGateway = (string) ($preferredGateway ?: $payout->gateway ?: 'snapcashpay');
        $canonical = self::canonicalGateway($rawGateway);

        $gateway = PaymentGateway::query()->where('slug', $canonical)->first();
        if (! $gateway || ! $gateway->is_active) {
            return [
                'dispatched' => false,
                'status' => (string) $payout->status,
                'message' => 'Gateway '.strtoupper($canonical).' is not currently active. Payout remains queued for admin processing.',
                'refunded' => false,
                'payout' => $payout,
                'gateway_reference' => $payout->gateway_reference,
                'error_code' => 'gateway_inactive',
            ];
        }

        $idempotencyKey = $payout->idempotency_key ?: ('payout-'.preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $payout->reference));
        $idempotencyKey = substr((string) $idempotencyKey, 0, 64);
        if (! $payout->idempotency_key) {
            $idemUpdate = self::filterPayoutColumns(['idempotency_key' => $idempotencyKey]);
            if ($idemUpdate !== []) {
                $payout->forceFill($idemUpdate)->save();
            }
        }

        $recipientType = (string) ($options['recipient_type'] ?? $payout->recipient_type ?: 'mobile');
        $currency = strtoupper((string) ($options['currency'] ?? $payout->currency ?: 'KES'));
        $country = strtoupper((string) ($options['recipient_country'] ?? ($currency === 'UGX' ? 'UG' : 'KE')));
        $network = (string) ($options['payout_network'] ?? $payout->payout_network ?: ($rawGateway === 'airtel_money' ? 'airtel' : ($rawGateway === 'mtn_momo' ? 'mtn' : '')));
        $destination = trim((string) ($payout->destination ?: ($agent?->mpesa_number ?: $agent?->user?->phone ?: '')));
        $agentName = trim((string) ($agent?->user?->name ?: 'Sales Agent'));

        $paybillNumber = (string) ($options['paybill_number'] ?? '');
        $accountNumber = (string) ($options['account_number'] ?? '');
        $tillNumber = (string) ($options['till_number'] ?? '');
        if ($recipientType === 'paybill' && $paybillNumber === '' && str_contains($destination, '#')) {
            [$paybillNumber, $accountNumber] = array_pad(explode('#', $destination, 2), 2, '');
        } elseif ($recipientType === 'till' && $tillNumber === '') {
            $tillNumber = preg_replace('/\D+/', '', $destination) ?? '';
        }

        try {
            if ($canonical === 'snapcashpay') {
                if (! $this->snapCashPay->isPayoutConfigured($gateway)) {
                    return [
                        'dispatched' => false,
                        'status' => (string) $payout->status,
                        'message' => 'SnapCashPay API key is missing or Base URL is invalid. Payout queued for admin approval.',
                        'refunded' => false,
                        'payout' => $payout,
                        'gateway_reference' => null,
                        'error_code' => 'not_configured',
                    ];
                }

                $res = $this->snapCashPay->initiatePayout($gateway, [
                    'amount' => (float) $payout->amount,
                    'currency' => $currency,
                    'recipient_type' => $recipientType,
                    'recipient_phone' => $destination,
                    'recipient_name' => $agentName,
                    'recipient_country' => $country,
                    'network' => $network,
                    'paybill_number' => $paybillNumber,
                    'account_number' => $accountNumber,
                    'till_number' => $tillNumber,
                    'narration' => 'Agent withdrawal '.$payout->reference.' ('.$agent?->agent_code.')',
                    'client_reference' => $payout->reference,
                    'idempotency_key' => $idempotencyKey,
                    'purpose' => 'commission',
                    'relationship' => 'agent',
                ]);
            } elseif ($canonical === 'mpesa') {
                if (! $this->mpesaDaraja->isB2cConfigured($gateway)) {
                    return [
                        'dispatched' => false,
                        'status' => (string) $payout->status,
                        'message' => 'Safaricom M-Pesa Daraja B2C v3 credentials are not configured yet. Payout queued for admin approval.',
                        'refunded' => false,
                        'payout' => $payout,
                        'gateway_reference' => null,
                        'error_code' => 'b2c_not_configured',
                    ];
                }

                $res = $this->mpesaDaraja->initiateB2cPayout($gateway, [
                    'amount' => (float) $payout->amount,
                    'recipient_phone' => $destination,
                    'narration' => 'Agent payout '.$payout->reference,
                    'occasion' => (string) ($agent?->agent_code ?: 'Withdrawal'),
                    'client_reference' => $payout->reference,
                ]);
            } else {
                return [
                    'dispatched' => false,
                    'status' => (string) $payout->status,
                    'message' => 'Automatic API payout is supported via SnapCashPay and M-Pesa Daraja B2C v3. Payout queued for manual approval.',
                    'refunded' => false,
                    'payout' => $payout,
                    'gateway_reference' => null,
                    'error_code' => 'unsupported_auto_gateway',
                ];
            }
        } catch (Throwable $e) {
            Log::error('Unexpected exception during automatic payout dispatch', [
                'payout_id' => $payout->id,
                'reference' => $payout->reference,
                'gateway' => $canonical,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            $res = [
                'ok' => false,
                'status' => 'pending',
                'gateway_reference' => null,
                'network_receipt' => null,
                'fee' => 0.0,
                'message' => 'Automatic payout provider error: '.$e->getMessage().' Payout has been queued safely for admin review.',
                'error_code' => 'dispatch_exception',
                'retryable' => true,
                'raw' => ['exception' => $e::class, 'message' => $e->getMessage()],
            ];
        }

        $refunded = false;
        $status = (string) ($res['status'] ?? 'pending');
        $msg = trim((string) ($res['message'] ?? 'Payout queued for processing.'));
        $existingPayload = is_array($payout->provider_payload_json) ? $payout->provider_payload_json : [];
        $mergedPayload = self::safeJsonPayload(array_merge($existingPayload, [
            'last_dispatch_at' => now()->toIso8601String(),
            'last_gateway' => $canonical,
            'last_error_code' => $res['error_code'] ?? null,
            'dispatch_response' => is_array($res['raw'] ?? null) ? $res['raw'] : [],
        ]));

        $resolvedNet = $network !== ''
            ? $network
            : ($canonical === 'mpesa' ? 'mpesa' : SnapCashPayGateway::resolvePayoutNetwork($rawGateway, $destination, $country));
        $gwRefVal = ($res['gateway_reference'] ?? null) ?: $payout->gateway_reference;
        $receiptVal = ($res['network_receipt'] ?? null) ?: $payout->network_receipt;

        $updates = [
            'gateway' => mb_substr($canonical === 'mpesa' ? ($payout->gateway === 'mpesa_b2c' ? 'mpesa_b2c' : 'mpesa') : $canonical, 0, 32),
            'payout_network' => mb_substr($resolvedNet, 0, 24),
            'recipient_type' => mb_substr($recipientType, 0, 24),
            'currency' => mb_substr($currency, 0, 8),
            'gateway_reference' => $gwRefVal !== null && $gwRefVal !== '' ? mb_substr((string) $gwRefVal, 0, 120) : null,
            'network_receipt' => $receiptVal !== null && $receiptVal !== '' ? mb_substr((string) $receiptVal, 0, 120) : null,
            'gateway_fee' => ((float) ($res['fee'] ?? 0)) > 0 ? (float) $res['fee'] : (float) ($payout->gateway_fee ?? 0),
            'auto_disbursed' => (bool) ($autoFlag || $payout->auto_disbursed),
            'admin_id' => $adminId ?: $payout->admin_id,
            'provider_payload_json' => $mergedPayload,
        ];

        if ($status === 'success') {
            $updates['status'] = 'success';
            $updates['failure_reason'] = null;
            $updates['paid_at'] = now();
            $payout->forceFill(self::filterPayoutColumns($updates))->save();
            try {
                $gateway->update(['last_success_at' => now(), 'last_error_message' => null]);
            } catch (Throwable) {
            }
            $this->finalizeSuccessfulPayout($payout);
        } elseif ($status === 'processing') {
            $updates['status'] = 'processing';
            $updates['failure_reason'] = null;
            $payout->forceFill(self::filterPayoutColumns($updates))->save();
            try {
                $gateway->update(['last_success_at' => now(), 'last_error_message' => null]);
            } catch (Throwable) {
            }
        } elseif ($status === 'failed') {
            $updates['status'] = 'failed';
            $updates['failure_reason'] = Str::limit($msg, 290);
            $payout->forceFill(self::filterPayoutColumns($updates))->save();
            try {
                $gateway->update([
                    'last_error_at' => now(),
                    'last_error_message' => Str::limit('Payout '.$payout->reference.': '.$msg, 240),
                ]);
            } catch (Throwable) {
            }

            if ($refundOnFailure) {
                $refunded = $this->refundWalletOnce($payout, $msg);
            }
        } else {
            // Kept queued/pending (e.g., payouts_disabled 403 or temporary 5xx/timeout)
            $updates['status'] = 'pending';
            $updates['failure_reason'] = Str::limit($msg, 290);
            $payout->forceFill(self::filterPayoutColumns($updates))->save();
            try {
                $gateway->update([
                    'last_error_at' => now(),
                    'last_error_message' => Str::limit('Payout '.$payout->reference.' queued: '.$msg, 240),
                ]);
            } catch (Throwable) {
            }
        }

        return [
            'dispatched' => in_array($status, ['processing', 'success'], true),
            'status' => $status,
            'message' => $msg,
            'refunded' => $refunded,
            'payout' => self::reloadPayoutUnscoped($payout),
            'gateway_reference' => $res['gateway_reference'] ?? null,
            'error_code' => $res['error_code'] ?? null,
        ];
    }

    /**
     * Reconcile an incoming SnapCashPay `payout.*` or Daraja B2C callback payload.
     *
     * @param  array<string,mixed>  $parsed
     * @return array{ok:bool,matched:bool,status:int,message:string,payout_ref:?string,refunded?:bool}
     */
    public function handleWebhookResult(string $gatewaySlug, array $parsed): array
    {
        $ref = trim((string) ($parsed['reference'] ?? ''));
        $gwRef = trim((string) ($parsed['gateway_reference'] ?? ''));

        if ($ref === '' && $gwRef === '') {
            return ['ok' => true, 'matched' => false, 'status' => 200, 'message' => 'Payout webhook missing reference', 'payout_ref' => null];
        }

        self::ensurePayoutSchema();
        $cols = self::$payoutColumns ?? [];
        $hasGwRefCol = $cols === [] || isset($cols['gateway_reference']);

        $payout = null;
        if ($ref !== '') {
            $payout = SalesAgentPayout::withoutGlobalScopes()
                ->where('reference', $ref)
                ->first();
        }
        if (! $payout && $gwRef !== '' && $hasGwRefCol) {
            $payout = SalesAgentPayout::withoutGlobalScopes()
                ->where('gateway_reference', $gwRef)
                ->first();
        }
        if (! $payout && $ref !== '' && $hasGwRefCol) {
            $payout = SalesAgentPayout::withoutGlobalScopes()
                ->where('gateway_reference', $ref)
                ->first();
        }

        if (! $payout) {
            return ['ok' => true, 'matched' => false, 'status' => 200, 'message' => 'Payout reference not matched', 'payout_ref' => null];
        }

        $event = strtolower((string) ($parsed['event'] ?? ''));
        $mapped = strtolower((string) ($parsed['status'] ?? 'pending'));
        $isReversal = $event === 'payout.reversed' || $mapped === 'refunded' || $mapped === 'reversed';
        $receipt = is_string($parsed['network_receipt'] ?? null) && $parsed['network_receipt'] !== ''
            ? mb_substr((string) $parsed['network_receipt'], 0, 120)
            : null;
        $reason = is_string($parsed['failure_reason'] ?? null) && $parsed['failure_reason'] !== ''
            ? (string) $parsed['failure_reason']
            : null;
        $gwRefClamped = $gwRef !== '' ? mb_substr($gwRef, 0, 120) : $payout->gateway_reference;

        $existingPayload = is_array($payout->provider_payload_json) ? $payout->provider_payload_json : [];
        $existingPayload['last_webhook_at'] = now()->toIso8601String();
        $existingPayload['last_webhook_event'] = $event ?: $gatewaySlug.'_callback';
        $existingPayload['webhook_payload'] = is_array($parsed['raw'] ?? null) ? $parsed['raw'] : [];
        $safePayload = self::safeJsonPayload($existingPayload);

        $refunded = false;

        if ($isReversal) {
            $payout->forceFill(self::filterPayoutColumns([
                'status' => 'reversed',
                'failure_reason' => Str::limit($reason ?: 'Payout reversed by network.', 290),
                'provider_payload_json' => $safePayload,
            ]))->save();
            if ($this->isWalletWithdrawal($payout)) {
                $refunded = $this->refundWalletOnce($payout, $reason ?: 'Payout reversed by payment network');
            }
        } elseif ($mapped === 'success') {
            $wasAlreadyPaid = $payout->status === 'success';
            $payout->forceFill(self::filterPayoutColumns([
                'status' => 'success',
                'gateway_reference' => $gwRefClamped,
                'network_receipt' => $receipt ?: $payout->network_receipt,
                'failure_reason' => null,
                'paid_at' => $payout->paid_at ?: now(),
                'provider_payload_json' => $safePayload,
            ]))->save();

            if (! $wasAlreadyPaid) {
                $this->finalizeSuccessfulPayout($payout);
            }
        } elseif ($mapped === 'failed' && $payout->status !== 'success') {
            $failMsg = $reason ?: 'Payout failed on payment network.';
            $payout->forceFill(self::filterPayoutColumns([
                'status' => 'failed',
                'gateway_reference' => $gwRefClamped,
                'failure_reason' => Str::limit($failMsg, 290),
                'provider_payload_json' => $safePayload,
            ]))->save();

            if ($this->isWalletWithdrawal($payout)) {
                $refunded = $this->refundWalletOnce($payout, $failMsg);
            }
        } else {
            $payout->forceFill(self::filterPayoutColumns([
                'gateway_reference' => $gwRefClamped,
                'status' => $payout->status === 'pending' ? 'processing' : $payout->status,
                'provider_payload_json' => $safePayload,
            ]))->save();
        }

        $reloaded = self::reloadPayoutUnscoped($payout);

        return [
            'ok' => true,
            'matched' => true,
            'status' => 200,
            'message' => 'Payout webhook processed ('.$reloaded->reference.' → '.$reloaded->status.')',
            'payout_ref' => $reloaded->reference,
            'refunded' => $refunded,
        ];
    }

    /**
     * Handle raw Daraja B2C Result / QueueTimeout callback directly and persist audit log.
     *
     * @return array<string,mixed>
     */
    public function handleDarajaB2cCallback(Request $request, bool $isTimeout = false): array
    {
        $parsed = $this->mpesaDaraja->parseB2cCallback($request, $isTimeout);

        $log = PaymentWebhookLog::query()->create([
            'gateway' => 'mpesa_b2c',
            'reference' => $parsed['reference'] ?: ($parsed['gateway_reference'] ?: null),
            'signature_valid' => (bool) $parsed['valid_signature'],
            'status' => $parsed['valid_signature'] ? 'received' : 'failed',
            'ip_address' => $request->ip(),
            'headers_json' => [
                'user-agent' => $request->userAgent(),
                'content-type' => $request->header('content-type'),
                'callback_type' => $isTimeout ? 'timeout' : 'result',
            ],
            'payload_raw' => Str::limit($request->getContent() ?: (json_encode($request->all()) ?: ''), 15000),
            'error_message' => $parsed['valid_signature'] ? null : 'Invalid Daraja B2C callback payload.',
        ]);

        if (! $parsed['valid_signature']) {
            return ['ResultCode' => 0, 'ResultDesc' => 'Ignored invalid callback', 'matched' => false];
        }

        $res = $this->handleWebhookResult('mpesa_b2c', $parsed);
        $log->update([
            'status' => $res['matched'] ? 'processed' : 'ignored',
            'reference' => $res['payout_ref'] ?: $log->reference,
            'error_message' => $res['matched'] ? null : 'Payout reference not matched',
        ]);

        if ($res['matched']) {
            PaymentGateway::query()->where('slug', 'mpesa')->update(['last_success_at' => now()]);
        }

        return [
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
            'ok' => true,
            'matched' => $res['matched'],
            'payout_ref' => $res['payout_ref'],
        ];
    }

    /**
     * Poll live status for a `processing` SnapCashPay payout (`GET /payouts/{reference}`).
     *
     * @return array{ok:bool,status:string,message:string,payout:SalesAgentPayout,refunded:bool}
     */
    public function syncStatus(SalesAgentPayout $payout): array
    {
        $canonical = self::canonicalGateway((string) $payout->gateway);
        if ($canonical !== 'snapcashpay') {
            return [
                'ok' => false,
                'status' => (string) $payout->status,
                'message' => 'Live status polling is supported for SnapCashPay payouts. M-Pesa Daraja B2C updates automatically via callback.',
                'payout' => $payout,
                'refunded' => false,
            ];
        }

        $gateway = PaymentGateway::query()->where('slug', 'snapcashpay')->first();
        if (! $gateway || ! $this->snapCashPay->isPayoutConfigured($gateway)) {
            return [
                'ok' => false,
                'status' => (string) $payout->status,
                'message' => 'SnapCashPay credentials are not configured.',
                'payout' => $payout,
                'refunded' => false,
            ];
        }

        $poll = $this->snapCashPay->queryPayoutStatus($gateway, (string) ($payout->gateway_reference ?? ''), (string) $payout->reference);
        if (! $poll['ok']) {
            return [
                'ok' => false,
                'status' => (string) $payout->status,
                'message' => (string) ($poll['failure_reason'] ?? 'Unable to query SnapCashPay payout status.'),
                'payout' => $payout,
                'refunded' => false,
            ];
        }

        $reconciled = $this->handleWebhookResult('snapcashpay', [
            'event' => $poll['status'] === 'refunded' ? 'payout.reversed' : 'payout.'.$poll['status'],
            'reference' => $payout->reference,
            'gateway_reference' => $poll['gateway_reference'] ?: $payout->gateway_reference,
            'status' => $poll['status'],
            'network_receipt' => $poll['network_receipt'],
            'failure_reason' => $poll['failure_reason'],
            'raw' => $poll['raw'],
        ]);

        $fresh = self::reloadPayoutUnscoped($payout);

        return [
            'ok' => true,
            'status' => (string) $fresh->status,
            'message' => "Payout {$fresh->reference} status: ".strtoupper((string) $fresh->status)
                .($fresh->network_receipt ? " (Receipt: {$fresh->network_receipt})" : '')
                .(! empty($reconciled['refunded']) ? ' — Gross amount automatically refunded to agent wallet.' : '.'),
            'payout' => $fresh,
            'refunded' => (bool) ($reconciled['refunded'] ?? false),
        ];
    }

    /**
     * Atomically refund a failed or reversed wallet withdrawal back into the agent's wallet (at most once).
     */
    public function refundWalletOnce(SalesAgentPayout $payout, string $reason): bool
    {
        self::ensurePayoutSchema();

        return (bool) DB::transaction(function () use ($payout, $reason): bool {
            $locked = SalesAgentPayout::withoutGlobalScopes()->lockForUpdate()->find($payout->id);
            if (! $locked || $locked->wallet_refunded_at !== null) {
                return false;
            }

            // Secondary idempotency guard against ledger row (protects even if wallet_refunded_at column is absent)
            $alreadyRefundedTx = AgentWalletTransaction::withoutGlobalScopes()
                ->where('reference_type', 'payout_refund')
                ->where('reference_id', (string) $locked->reference)
                ->exists();
            if ($alreadyRefundedTx) {
                return false;
            }

            $agent = self::loadAgentUnscoped($locked);
            if (! $agent) {
                return false;
            }

            $gross = round((float) ($locked->gross_amount > 0 ? $locked->gross_amount : $locked->amount), 2);
            if ($gross <= 0) {
                return false;
            }

            app(AgentWalletService::class)->credit(
                $agent,
                $gross,
                'refund',
                "Auto-refund for failed payout {$locked->reference}: ".Str::limit($reason, 180),
                'payout_refund',
                (string) $locked->reference,
                'system:auto_payout_refund'
            );

            $stamp = self::filterPayoutColumns(['wallet_refunded_at' => now()]);
            if ($stamp !== []) {
                $locked->forceFill($stamp)->save();
            }

            Log::info('Auto-refunded failed sales agent payout to wallet', [
                'payout_id' => $locked->id,
                'reference' => $locked->reference,
                'agent_id' => $agent->id,
                'gross_refunded' => $gross,
                'reason' => $reason,
            ]);

            return true;
        });
    }

    protected function isWalletWithdrawal(SalesAgentPayout $payout): bool
    {
        return str_starts_with((string) $payout->reference, 'WDR-') && empty($payout->batch_id);
    }

    protected function finalizeSuccessfulPayout(SalesAgentPayout $payout): void
    {
        $agent = self::loadAgentUnscoped($payout);
        if (! $agent) {
            return;
        }

        if ($this->isWalletWithdrawal($payout)) {
            $agent->forceFill([
                'paid_to_date' => round((float) $agent->paid_to_date + (float) $payout->amount, 2),
                'last_payout_at' => now(),
            ])->save();
        }

        if ($agent->user) {
            try {
                app(NotificationTriggerService::class)->fire('sales_agent_payout', $agent->user, [
                    'name' => $agent->user->name,
                    'amount' => ($payout->currency ?: 'KES').' '.number_format((float) $payout->amount, 2),
                    'wht_amount' => ($payout->currency ?: 'KES').' '.number_format((float) $payout->wht_amount, 2),
                    'gateway' => strtoupper((string) $payout->gateway),
                    'destination' => (string) $payout->destination,
                    'reference' => (string) ($payout->network_receipt ?: $payout->gateway_reference ?: $payout->reference),
                    'url' => url('/portal/sales-agent/payouts'),
                ]);
            } catch (Throwable) {
            }
        }
    }
}
