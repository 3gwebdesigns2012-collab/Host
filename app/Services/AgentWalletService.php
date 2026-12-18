<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AgentPayoutSetting;
use App\Models\AgentWallet;
use App\Models\AgentWalletTransaction;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Part 64 — Sales Agent Wallet & Payout Validation Engine.
 * Atomic double-entry-style ledger (balance_before / balance_after) scoped per tenant.
 */
class AgentWalletService
{
    public function getOrCreateWallet(SalesAgentProfile $agent): AgentWallet
    {
        $existing = AgentWallet::withoutGlobalScopes()->where('agent_id', $agent->id)->first();
        if ($existing) {
            return $existing;
        }

        $settings = AgentPayoutSetting::forCurrentTenant(false);
        $currency = $settings?->currency ?: ($agent->verification_fee_currency ?: (function_exists('tenant_currency') ? tenant_currency() : 'KES'));

        return AgentWallet::withoutGlobalScopes()->create([
            'tenant_id' => $agent->tenant_id ?: (function_exists('current_tenant_id') ? current_tenant_id() : 1),
            'agent_id' => $agent->id,
            'user_id' => $agent->user_id,
            'balance' => 0.00,
            'currency' => $currency,
            'lifetime_credited' => 0.00,
            'lifetime_withdrawn' => 0.00,
            'status' => 'active',
        ]);
    }

    public function credit(
        SalesAgentProfile $agent,
        float $amount,
        string $type,
        string $description,
        ?string $referenceType = null,
        ?string $referenceId = null,
        string $createdBy = 'system'
    ): AgentWalletTransaction {
        $amt = round(max(0.01, $amount), 2);

        return DB::transaction(function () use ($agent, $amt, $type, $description, $referenceType, $referenceId, $createdBy) {
            $wallet = $this->getOrCreateWallet($agent);
            $wallet = AgentWallet::withoutGlobalScopes()->lockForUpdate()->findOrFail($wallet->id);

            $before = (float) $wallet->balance;
            $after = round($before + $amt, 2);

            $wallet->update([
                'balance' => $after,
                'lifetime_credited' => round((float) $wallet->lifetime_credited + $amt, 2),
            ]);

            return AgentWalletTransaction::withoutGlobalScopes()->create([
                'tenant_id' => $wallet->tenant_id,
                'wallet_id' => $wallet->id,
                'agent_id' => $agent->id,
                'type' => $type,
                'amount' => $amt,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => mb_substr($description, 0, 300),
                'status' => 'completed',
                'created_by' => $createdBy,
            ]);
        });
    }

    public function debit(
        SalesAgentProfile $agent,
        float $amount,
        string $type,
        string $description,
        ?string $referenceType = null,
        ?string $referenceId = null,
        string $createdBy = 'system',
        bool $countAsWithdrawal = false
    ): AgentWalletTransaction {
        $amt = round(max(0.01, $amount), 2);

        return DB::transaction(function () use ($agent, $amt, $type, $description, $referenceType, $referenceId, $createdBy, $countAsWithdrawal) {
            $wallet = $this->getOrCreateWallet($agent);
            $wallet = AgentWallet::withoutGlobalScopes()->lockForUpdate()->findOrFail($wallet->id);

            if ($wallet->status !== 'active') {
                throw new \RuntimeException('Wallet is currently '.$wallet->status.'. Please contact support.');
            }
            $before = (float) $wallet->balance;
            if ($before < $amt) {
                throw new \RuntimeException('Insufficient wallet balance.');
            }

            $after = round($before - $amt, 2);
            $wallet->update([
                'balance' => $after,
                'lifetime_withdrawn' => $countAsWithdrawal
                    ? round((float) $wallet->lifetime_withdrawn + $amt, 2)
                    : (float) $wallet->lifetime_withdrawn,
            ]);

            return AgentWalletTransaction::withoutGlobalScopes()->create([
                'tenant_id' => $wallet->tenant_id,
                'wallet_id' => $wallet->id,
                'agent_id' => $agent->id,
                'type' => $type,
                'amount' => -$amt,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => mb_substr($description, 0, 300),
                'status' => 'completed',
                'created_by' => $createdBy,
            ]);
        });
    }

    /**
     * Validate and create a withdrawal request against tenant AgentPayoutSetting,
     * and automatically disburse via SnapCashPay (`POST /payouts`) or Safaricom
     * M-Pesa Daraja B2C v3 when `auto_payout_enabled` is active and configured.
     *
     * @param  array<string,mixed>  $options
     * @return array{ok:bool,error?:string,payout?:SalesAgentPayout,tx?:AgentWalletTransaction,breakdown?:array<string,float>,dispatch?:?array<string,mixed>}
     */
    public function requestWithdrawal(SalesAgentProfile $agent, float $requestedAmount, string $channel = 'mpesa', ?string $destination = null, array $options = []): array
    {
        $settings = AgentPayoutSetting::forCurrentTenant(true);
        $wallet = $this->getOrCreateWallet($agent);
        $user = $agent->user;
        $cur = $settings->currency ?: $wallet->currency;

        if ($agent->requiresVerificationGate()) {
            return ['ok' => false, 'error' => 'Please verify your sales agent account before requesting withdrawals.'];
        }
        if ($wallet->status !== 'active') {
            return ['ok' => false, 'error' => 'Your wallet is currently '.$wallet->status.'. Contact support for assistance.'];
        }
        if ($settings->require_kyc_for_withdrawal && $agent->kyc_status !== 'approved' && $agent->verification_gate_status !== 'verified') {
            return ['ok' => false, 'error' => 'KYC document verification must be approved prior to withdrawal.'];
        }
        if ($settings->require_2fa_for_withdrawal && ! ($user?->two_factor_enabled)) {
            return ['ok' => false, 'error' => 'Please enable Two-Factor Authentication (2FA) in Account Security before withdrawing.'];
        }

        $min = (float) $settings->minimum_withdrawal_amount;
        if ($requestedAmount < $min) {
            return ['ok' => false, 'error' => "Minimum withdrawal amount is {$cur} ".number_format($min, 2).'.'];
        }
        if ($settings->maximum_withdrawal_amount && $requestedAmount > (float) $settings->maximum_withdrawal_amount) {
            return ['ok' => false, 'error' => "Maximum single withdrawal is {$cur} ".number_format((float) $settings->maximum_withdrawal_amount, 2).'.'];
        }
        if ($settings->min_commission_before_withdrawal && (float) $agent->lifetime_earnings < (float) $settings->min_commission_before_withdrawal) {
            return ['ok' => false, 'error' => "Earn at least {$cur} ".number_format((float) $settings->min_commission_before_withdrawal, 2).' in commissions before withdrawing.'];
        }
        if ((float) $wallet->balance < $requestedAmount) {
            return ['ok' => false, 'error' => "Insufficient wallet balance ({$cur} ".number_format((float) $wallet->balance, 2).' available).'];
        }

        // Daily & monthly limits
        if ($settings->daily_withdrawal_limit) {
            $todaySum = abs((float) AgentWalletTransaction::withoutGlobalScopes()
                ->where('wallet_id', $wallet->id)
                ->where('type', 'withdrawal')
                ->whereDate('created_at', today())
                ->sum('amount'));
            if ($todaySum + $requestedAmount > (float) $settings->daily_withdrawal_limit) {
                return ['ok' => false, 'error' => "Daily withdrawal limit ({$cur} ".number_format((float) $settings->daily_withdrawal_limit, 2).') exceeded.'];
            }
        }

        $fixedFee = (float) $settings->withdrawal_fee_amount;
        $pctFee = round($requestedAmount * ((float) $settings->withdrawal_fee_percentage / 100), 2);
        $totalFee = round($fixedFee + $pctFee, 2);
        $wht = round($requestedAmount * ((float) $settings->withholding_tax_percent / 100), 2);
        $vat = round($totalFee * ((float) $settings->vat_percent / 100), 2);
        $net = max(0, round($requestedAmount - $totalFee - $wht - $vat, 2));

        $ref = 'WDR-'.strtoupper(Str::random(8));

        $recipientType = strtolower(trim((string) ($options['recipient_type'] ?? 'mobile')));
        if (! in_array($recipientType, ['mobile', 'paybill', 'till'], true)) {
            $recipientType = 'mobile';
        }
        $payoutNetwork = trim((string) ($options['payout_network'] ?? ''));
        $paybillNumber = preg_replace('/\D+/', '', (string) ($options['paybill_number'] ?? '')) ?? '';
        $accountNumber = trim((string) ($options['account_number'] ?? ''));
        $tillNumber = preg_replace('/\D+/', '', (string) ($options['till_number'] ?? '')) ?? '';

        $resolvedDestination = trim((string) ($destination ?: ($agent->mpesa_number ?: $user?->phone ?: '')));
        if ($recipientType === 'paybill' && $paybillNumber !== '') {
            $resolvedDestination = $paybillNumber.'#'.$accountNumber;
        } elseif ($recipientType === 'till' && $tillNumber !== '') {
            $resolvedDestination = $tillNumber;
        }
        $resolvedDestination = mb_substr($resolvedDestination, 0, 120);

        // Self-heal missing disbursement columns OUTSIDE the DB transaction (MariaDB DDL commits implicitly)
        AgentPayoutDispatcherService::ensurePayoutSchema();

        $resolvedNetwork = $payoutNetwork !== ''
            ? $payoutNetwork
            : ($channel === 'airtel_money' ? 'airtel' : ($channel === 'mtn_momo' ? 'mtn' : 'mpesa'));

        $payoutAttrs = AgentPayoutDispatcherService::filterPayoutColumns([
            'tenant_id' => $wallet->tenant_id ?: (function_exists('current_tenant_id') ? current_tenant_id() : 1),
            'agent_id' => $agent->id,
            'reference' => $ref,
            'idempotency_key' => 'payout-'.$ref,
            'method' => $channel === 'bank_transfer' ? 'bank' : ($recipientType === 'mobile' ? 'mobile_money' : 'mpesa_'.$recipientType),
            'payout_network' => mb_substr($resolvedNetwork, 0, 24),
            'recipient_type' => mb_substr($recipientType, 0, 24),
            'gateway' => mb_substr($channel, 0, 32),
            'destination' => $resolvedDestination,
            'gross_amount' => $requestedAmount,
            'wht_amount' => $wht,
            'fee_amount' => $totalFee,
            'gateway_fee' => 0.00,
            'amount' => $net,
            'currency' => mb_substr(strtoupper((string) $cur), 0, 8),
            'status' => 'pending',
            'auto_disbursed' => false,
            'notes' => "Wallet withdrawal ({$cur}). Fee: {$totalFee}, VAT: {$vat}, Next cycle: ".$settings->nextPayoutDate()->format('Y-m-d'),
        ]);

        // Atomic transaction: if creating the payout row fails for ANY reason, the wallet debit rolls back!
        try {
            [$tx, $payout] = DB::transaction(function () use ($agent, $requestedAmount, $channel, $cur, $net, $totalFee, $wht, $ref, $payoutAttrs): array {
                $tx = $this->debit(
                    $agent,
                    $requestedAmount,
                    'withdrawal',
                    "Withdrawal request via {$channel} (Net: {$cur} ".number_format($net, 2).", Fee: {$totalFee}, WHT: {$wht})",
                    'withdrawal',
                    $ref,
                    'user:'.$agent->user_id,
                    true
                );

                $payout = SalesAgentPayout::withoutGlobalScopes()->create($payoutAttrs);

                return [$tx, $payout];
            });
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        // Automatic live payout via SnapCashPay API v1 (`POST /payouts`) or Safaricom Daraja B2C v3
        $dispatchResult = null;
        try {
            $dispatcher = app(AgentPayoutDispatcherService::class);
            if ($net > 0 && $dispatcher->canAutoDispatch($channel, $requestedAmount, $settings)) {
                $dispatchResult = $dispatcher->dispatch($payout, $channel, [
                    'auto' => true,
                    'refund_on_failure' => true,
                    'currency' => $cur,
                    'recipient_type' => $recipientType,
                    'payout_network' => $payoutNetwork,
                    'paybill_number' => $paybillNumber,
                    'account_number' => $accountNumber,
                    'till_number' => $tillNumber,
                ]);
                if (($dispatchResult['payout'] ?? null) instanceof SalesAgentPayout) {
                    $payout = $dispatchResult['payout'];
                }
            }
        } catch (\Throwable $e) {
            Log::error('Auto-payout dispatch threw after saving withdrawal request; leaving payout queued', [
                'payout_id' => $payout->id,
                'reference' => $payout->reference,
                'agent_id' => $agent->id,
                'channel' => $channel,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
            try {
                $payout->forceFill(AgentPayoutDispatcherService::filterPayoutColumns([
                    'status' => 'pending',
                    'failure_reason' => Str::limit('Auto-payout exception: '.$e->getMessage(), 290),
                ]))->save();
            } catch (\Throwable) {
            }
            $dispatchResult = [
                'dispatched' => false,
                'status' => 'pending',
                'message' => 'Instant payout could not reach '.strtoupper($channel).' right now ('.$e->getMessage().'). Your withdrawal is safely queued for admin approval.',
                'refunded' => false,
                'payout' => $payout,
                'gateway_reference' => $payout->gateway_reference,
                'error_code' => 'dispatch_exception',
            ];
        }

        return [
            'ok' => true,
            'payout' => $payout,
            'tx' => $tx,
            'breakdown' => [
                'gross' => $requestedAmount,
                'fee' => $totalFee,
                'wht' => $wht,
                'vat' => $vat,
                'net' => $net,
            ],
            'dispatch' => $dispatchResult,
        ];
    }

    public function reverseTransaction(AgentWalletTransaction $original, int $adminId, string $reason): AgentWalletTransaction
    {
        $agent = $original->agent;
        $amt = abs((float) $original->amount);
        if ((float) $original->amount >= 0) {
            return $this->debit($agent, $amt, 'reversal', "Reversal of #{$original->id}: {$reason}", 'wallet_tx', (string) $original->id, "admin:{$adminId}");
        }

        return $this->credit($agent, $amt, 'reversal', "Reversal of #{$original->id}: {$reason}", 'wallet_tx', (string) $original->id, "admin:{$adminId}");
    }
}
