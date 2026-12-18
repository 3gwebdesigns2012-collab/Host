<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\AgentPayoutSetting;
use App\Models\AgentWalletTransaction;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use App\Services\AgentWalletService;
use App\Services\CaptchaService;
use App\Services\CareerFeeAndOnboardingService;
use App\Services\SalesAgentService;
use App\Support\BrandingConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Part 64 — Sales Agent 8-Step Verification Gate Wizard & Wallet Management Portal.
 */
class SalesAgentWalletController extends Controller
{
    public function __construct(
        protected AgentWalletService $walletService,
        protected CareerFeeAndOnboardingService $feeService,
        protected SalesAgentService $salesAgentService
    ) {}

    protected function resolveAgent(Request $request): SalesAgentProfile
    {
        $user = $request->user();
        abort_unless($user && in_array($user->role, ['sales_agent', 'admin', 'super_admin'], true), 403, 'Private Sales Agent Portal only.');

        return $this->salesAgentService->provisionAgentProfile($user);
    }

    /**
     * GET /portal/sales-agent/verify — Post-login Sales Agent Verification & Wallet Deposit Gate.
     * Shows ONLY active payment gateways and strictly the exact admin-saved database fee.
     */
    public function showVerifyWizard(Request $request): View
    {
        $agent = $this->resolveAgent($request);
        $settings = AgentPayoutSetting::forCurrentTenant(true);
        $wallet = $this->walletService->getOrCreateWallet($agent);
        $resolvedFee = $this->feeService->resolveVerificationFee($agent, $request->user());
        $gwManager = app(\App\Services\Payments\PaymentGatewayManager::class);
        $activeGateways = $gwManager->activeGateways($resolvedFee['currency']);
        $gateways = $this->feeService->enabledGateways(null, null, $resolvedFee['currency']);
        $pendingTx = \App\Models\Transaction::query()
            ->where('user_id', $request->user()->id)
            ->where('purpose', 'sales_agent_verification_fee')
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        return view('sales-agent.verify', [
            'agent' => $agent,
            'settings' => $settings,
            'resolvedFee' => $resolvedFee,
            'wallet' => $wallet,
            'gateways' => $gateways,
            'activeGateways' => $activeGateways,
            'hasConfiguredGateways' => $gwManager->hasConfiguredGateways(),
            'pendingTx' => $pendingTx,
            'brand' => BrandingConfig::site(),
        ]);
    }

    /**
     * POST /portal/sales-agent/verify — Pay exact admin-configured verification fee via an active gateway.
     * On confirmed payment, system auto-verifies account, redeposits 100% into wallet immediately,
     * and unlocks profile editing & full workspace!
     */
    public function submitVerifyWizard(Request $request): RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        $user = $request->user();
        $resolvedFee = $this->feeService->resolveVerificationFee($agent, $user);

        $cap = app(CaptchaService::class)->verify($request, 'agent_verify');
        if (! $cap['passed']) {
            return back()->withInput()->withErrors(['captcha' => $cap['message']]);
        }

        // Save any optional profile/KYC details entered alongside verification
        $optionalUpdates = [];
        foreach (['mpesa_number', 'mpesa_name', 'address', 'kra_pin', 'marketing_experience'] as $field) {
            if ($request->filled($field)) {
                $val = trim((string) $request->input($field));
                $optionalUpdates[$field] = in_array($field, ['mpesa_name', 'address', 'marketing_experience'], true) ? strip_tags($val) : $val;
            }
        }
        $optionalUpdates['terms_accepted_at'] = $agent->terms_accepted_at ?? now();

        $dirRel = 'private/agent-kyc/'.$agent->id;
        $dirAbs = storage_path('app/'.$dirRel);
        foreach (['national_id_front' => 'national_id_front', 'national_id_back' => 'national_id_back', 'selfie' => 'selfie_path'] as $input => $col) {
            if ($request->hasFile($input)) {
                $request->validate([$input => 'file|mimes:jpg,jpeg,png,webp,pdf|max:8192']);
                File::ensureDirectoryExists($dirAbs);
                $f = $request->file($input);
                $fn = $input.'-'.date('YmdHis').'-'.Str::lower(Str::random(6)).'.'.strtolower($f->getClientOriginalExtension() ?: 'jpg');
                $f->move($dirAbs, $fn);
                $optionalUpdates[$col] = $dirRel.'/'.$fn;
            }
        }
        if ($optionalUpdates !== []) {
            $agent->update($optionalUpdates);
        }

        if ($agent->verification_fee_paid && $agent->isGateVerified()) {
            return redirect()->route('sales-agent.onboarding')
                ->with('success', 'Your account is already verified and unlocked! Update your profile below and start working.');
        }

        $exactAmount = round((float) $resolvedFee['amount'], 2);
        $currency = strtoupper((string) ($resolvedFee['currency'] ?: 'KES'));

        // If admin set fee to 0 or disabled verification fee (or 100% waived), auto-verify immediately!
        if (! $resolvedFee['required'] || $exactAmount <= 0) {
            $agent->update([
                'verification_fee_paid' => true,
                'verification_fee_amount' => 0.00,
                'verification_fee_currency' => $currency,
                'verification_fee_paid_at' => now(),
                'verification_gate_status' => 'verified',
                'verification_approved_at' => now(),
                'kyc_status' => 'approved',
                'status' => 'active',
            ]);
            return redirect()->route('sales-agent.onboarding')
                ->with('success', '✅ Account verified & unlocked (no fee required)! Update your profile below and start working.');
        }

        $gwManager = app(\App\Services\Payments\PaymentGatewayManager::class);
        $allowedSlugs = $gwManager->allowedFormSlugs($currency, ['mpesa', 'mpesa_stk', 'snapcashpay', 'intasend', 'paystack']);
        if ($allowedSlugs === []) {
            return back()->withInput()->withErrors([
                'payment_gateway' => 'No payment method is currently activated by the administrator. Please contact support.',
            ]);
        }

        $data = $request->validate([
            'payment_gateway' => ['required', 'string', \Illuminate\Validation\Rule::in($allowedSlugs)],
            'payer_phone' => 'required|string|max:40',
            'paystack_channel' => 'nullable|string|in:mpesa,airtel,card',
            'snapcashpay_channel' => 'nullable|string|in:mpesa,airtel',
            'gateway_reference' => 'nullable|string|max:120',
            'verification_acknowledged' => 'accepted',
        ]);

        $canonicalSlug = $gwManager->normalizeSlug((string) $data['payment_gateway']);
        $payerPhone = trim((string) $data['payer_phone']);

        if (empty($agent->mpesa_number)) {
            $agent->update(['mpesa_number' => $payerPhone, 'mpesa_name' => $agent->mpesa_name ?: $user->name]);
        }

        // Whenever `payment_gateways` table has rows (always in production), route strictly through
        // PaymentGatewayManager::initiate() with the EXACT admin-configured DB amount (e.g. 99.00)!
        if ($gwManager->hasConfiguredGateways()) {
            $snapChannel = $canonicalSlug === 'snapcashpay' ? strtolower((string) ($data['snapcashpay_channel'] ?? 'mpesa')) : '';
            if ($canonicalSlug === 'snapcashpay'
                && in_array($snapChannel, ['mpesa', 'airtel'], true)
                && ! \App\Services\Payments\SnapCashPayGateway::isValidKenyaMobile($payerPhone)) {
                return back()->withInput()->withErrors([
                    'payer_phone' => 'Please enter a valid Safaricom M-Pesa or Airtel Kenya phone number (e.g. 0712345678 or 254712345678).',
                ]);
            }

            try {
                $init = $gwManager->initiate(
                    $canonicalSlug,
                    $exactAmount,
                    $currency,
                    'sales_agent_verification_fee',
                    [
                        'phone' => $payerPhone,
                        'email' => $user->email,
                        'name' => $user->name,
                        'agent_id' => $agent->id,
                        'agent_code' => $agent->agent_code,
                        'credited_to_wallet' => (bool) $resolvedFee['credit_to_wallet'],
                        'fee_source' => $resolvedFee['source'],
                        'package_name' => 'Sales Agent Account Verification (100% Redeposited to Wallet)',
                        'paystack_channel' => $canonicalSlug === 'paystack' ? ($data['paystack_channel'] ?? 'mpesa') : '',
                        'snapcashpay_channel' => $snapChannel,
                    ],
                    $user->id
                );
            } catch (\Throwable $e) {
                return back()->withInput()->withErrors(['payment_gateway' => $e->getMessage()]);
            }

            /** @var \App\Models\Transaction $tx */
            $tx = $init['transaction'];
            $tx->update([
                'fee_type' => 'sales_agent_verification_fee',
                'fee_context_json' => [
                    'type' => 'sales_agent_verification_fee',
                    'refundable_deposit' => true,
                    'credit_to_wallet_immediately' => (bool) $resolvedFee['credit_to_wallet'],
                ],
            ]);

            $freshTx = $tx->fresh();
            if ($freshTx->status === 'success') {
                $amtFmt = $currency.' '.number_format($exactAmount, 2);

                return redirect()->route('sales-agent.onboarding')
                    ->with('success', "✅ Account verified & unlocked! Your {$amtFmt} verification fee has been redeposited immediately into your wallet (Ref: {$freshTx->reference}). Update your profile below and start working!");
            }

            if ($gwManager->supportsEmbeddedCheckout($freshTx)) {
                return redirect()->route('checkout.pay', $freshTx->reference);
            }

            return redirect()->route('checkout.status', $freshTx->reference)
                ->with(
                    $init['result']['success'] ? 'info' : 'error',
                    (string) ($init['result']['message'] ?? "Approve the {$currency} ".number_format($exactAmount, 2).' prompt on your phone. Your account will auto-verify and redeposit into your wallet immediately once confirmed.')
                );
        }

        // Isolated unit-test fallback ONLY when `payment_gateways` table is unseeded (0 rows)
        $res = $this->feeService->completeSalesAgentVerificationPayment(
            $agent->fresh(),
            $canonicalSlug,
            $payerPhone,
            $data['gateway_reference'] ?? null
        );

        $amtFmt = $res['currency'].' '.number_format((float) $res['amount'], 2);
        $msg = $res['auto_approved']
            ? "✅ Account verified & unlocked! Your refundable {$amtFmt} fee has been immediately redeposited into your wallet (Ref: {$res['transaction']->reference}). You can now update your profile and start working!"
            : "Verification deposit received! {$amtFmt} has been immediately credited to your wallet. Our team will finalize document review shortly.";

        return redirect()->route('sales-agent.onboarding')->with('success', $msg);
    }

    /**
     * GET /sales-agent/wallet — Wallet overview, ledger, payout cycle countdown, withdrawal form.
     */
    public function wallet(Request $request): View
    {
        $agent = $this->resolveAgent($request);
        $wallet = $this->walletService->getOrCreateWallet($agent);
        $settings = AgentPayoutSetting::forCurrentTenant(true);

        $typeFilter = trim((string) $request->query('type', ''));
        $txQuery = AgentWalletTransaction::query()->where('wallet_id', $wallet->id)->latest('id');
        if ($typeFilter !== '') {
            $txQuery->where('type', $typeFilter);
        }
        $transactions = $txQuery->paginate(20)->withQueryString();
        $payouts = SalesAgentPayout::withoutGlobalScopes()->where('agent_id', $agent->id)->latest('id')->limit(15)->get();

        $nextPayout = $settings->nextPayoutDate();
        $minWithdraw = (float) $settings->minimum_withdrawal_amount;
        $progressPct = $minWithdraw > 0 ? min(100, (int) round(((float) $wallet->balance / $minWithdraw) * 100)) : 100;

        return view('sales-agent.wallet', [
            'agent' => $agent,
            'wallet' => $wallet,
            'settings' => $settings,
            'transactions' => $transactions,
            'payouts' => $payouts,
            'nextPayout' => $nextPayout,
            'progressPct' => $progressPct,
            'typeFilter' => $typeFilter,
            'brand' => BrandingConfig::site(),
        ]);
    }

    /**
     * GET /portal/sales-agent/wallet/withdraw — Friendly redirect back to wallet form (supports route:cache).
     */
    public function redirectToWallet(): RedirectResponse
    {
        return redirect()->route('sales-agent.wallet');
    }

    /**
     * POST /sales-agent/wallet/withdraw — Submit withdrawal request checked against tenant payout rules.
     */
    public function requestWithdrawal(Request $request): RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        $wallet = $this->walletService->getOrCreateWallet($agent);
        $currency = $wallet->currency ?: 'KES';
        $allowed = app(\App\Services\Payments\PaymentGatewayManager::class)
            ->allowedFormSlugs($currency, ['mpesa', 'intasend', 'snapcashpay', 'airtel_money', 'mtn_momo', 'bank_transfer', 'paystack']);
        if ($allowed === []) {
            return redirect()->route('sales-agent.wallet')->withInput()->with('error', 'No payout method is currently activated by the administrator.');
        }

        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
            'channel' => ['required', 'string', \Illuminate\Validation\Rule::in($allowed)],
            'destination' => 'nullable|string|max:120',
            'payout_network' => 'nullable|string|in:mpesa,airtel,mtn',
            'recipient_type' => 'nullable|string|in:mobile,paybill,till',
            'paybill_number' => 'nullable|string|max:12',
            'account_number' => 'nullable|string|max:32',
            'till_number' => 'nullable|string|max:12',
        ]);

        try {
            $res = $this->walletService->requestWithdrawal(
                $agent,
                (float) $data['amount'],
                $data['channel'],
                $data['destination'] ?? null,
                [
                    'payout_network' => $data['payout_network'] ?? null,
                    'recipient_type' => $data['recipient_type'] ?? 'mobile',
                    'paybill_number' => $data['paybill_number'] ?? null,
                    'account_number' => $data['account_number'] ?? null,
                    'till_number' => $data['till_number'] ?? null,
                ]
            );
        } catch (\Throwable $e) {
            $traceId = 'WDR-ERR-'.strtoupper(Str::random(6));
            Log::error("Sales agent withdrawal failed [{$traceId}]: ".$e->getMessage(), [
                'trace_id' => $traceId,
                'agent_id' => $agent->id,
                'user_id' => $request->user()?->id,
                'channel' => $data['channel'] ?? null,
                'amount' => $data['amount'] ?? null,
                'recipient_type' => $data['recipient_type'] ?? 'mobile',
                'exception' => $e::class,
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            $userMsg = $request->user()?->isAdmin()
                ? "Withdrawal failed [{$traceId}]: ".Str::limit($e->getMessage(), 220).' (wallet balance unchanged; check storage/logs/laravel.log).'
                : "We could not complete your withdrawal right now (Ref: {$traceId}). Your wallet balance was not lost — please try again shortly or contact support with this reference.";

            return redirect()->route('sales-agent.wallet')->withInput()->with('error', $userMsg);
        }

        if (! $res['ok']) {
            return redirect()->route('sales-agent.wallet')->withInput()->with('error', $res['error']);
        }

        $b = $res['breakdown'];
        $cur = $wallet->currency ?: 'KES';
        $payout = $res['payout'];
        $dispatch = $res['dispatch'] ?? null;

        if (is_array($dispatch) && ($dispatch['status'] ?? '') === 'failed') {
            $refundNote = ! empty($dispatch['refunded'])
                ? " Your full {$cur} ".number_format($b['gross'], 2).' has been automatically refunded to your wallet.'
                : '';

            return redirect()->route('sales-agent.wallet')->withInput()->with(
                'error',
                "Automatic payout {$payout->reference} was declined: {$dispatch['message']}{$refundNote}"
            );
        }

        if (is_array($dispatch) && ($dispatch['status'] ?? '') === 'success') {
            $receipt = $payout->network_receipt ? " Receipt: {$payout->network_receipt}." : '';

            return redirect()->route('sales-agent.wallet')->with(
                'success',
                "⚡ Instant payout {$payout->reference} PAID! Net {$cur} ".number_format($b['net'], 2)
                ." sent to {$payout->destination} (WHT: {$cur} ".number_format($b['wht'], 2)
                .", Fee: {$cur} ".number_format($b['fee'], 2).").{$receipt}"
            );
        }

        if (is_array($dispatch) && ($dispatch['status'] ?? '') === 'processing') {
            $gwRef = $payout->gateway_reference ? " Gateway Ref: {$payout->gateway_reference}." : '';

            return redirect()->route('sales-agent.wallet')->with(
                'success',
                "⚡ Automatic payout {$payout->reference} dispatched! Net {$cur} ".number_format($b['net'], 2)
                ." is being sent to {$payout->destination} (WHT: {$cur} ".number_format($b['wht'], 2)
                .", Fee: {$cur} ".number_format($b['fee'], 2).").{$gwRef} You can refresh status below."
            );
        }

        if (is_array($dispatch) && ($dispatch['status'] ?? '') === 'pending' && ! empty($dispatch['message'])) {
            return redirect()->route('sales-agent.wallet')->with(
                'info',
                "Withdrawal request {$payout->reference} queued (Net: {$cur} ".number_format($b['net'], 2)."). {$dispatch['message']}"
            );
        }

        return redirect()->route('sales-agent.wallet')->with(
            'success',
            "Withdrawal request {$payout->reference} submitted! Gross: {$cur} ".number_format($b['gross'], 2)
            ." · WHT: {$cur} ".number_format($b['wht'], 2)
            ." · Fee: {$cur} ".number_format($b['fee'], 2)
            ." · Net Payout: {$cur} ".number_format($b['net'], 2).'.'
        );
    }

    /**
     * POST /portal/sales-agent/wallet/payouts/{payout}/sync — Agent refreshes live SnapCashPay payout status.
     */
    public function syncPayoutStatus(Request $request, SalesAgentPayout $payout): RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        if ((int) $payout->agent_id !== (int) $agent->id && ! $request->user()?->isAdmin()) {
            abort(403);
        }

        try {
            $res = app(\App\Services\AgentPayoutDispatcherService::class)->syncStatus($payout);

            return redirect()->route('sales-agent.wallet')->with($res['ok'] ? 'success' : 'info', $res['message']);
        } catch (\Throwable $e) {
            Log::error('Agent payout status sync failed: '.$e->getMessage(), ['payout_id' => $payout->id]);

            return redirect()->route('sales-agent.wallet')->with('error', 'Could not refresh payout status right now: '.Str::limit($e->getMessage(), 180));
        }
    }

    /**
     * POST /sales-agent/wallet/topup — Add voluntary funds to wallet.
     */
    public function topUp(Request $request): RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        $settings = AgentPayoutSetting::forCurrentTenant(true);
        if (! $settings->wallet_topup_enabled) {
            return back()->with('error', 'Wallet top-ups are currently disabled by administrator.');
        }

        $gwManager = app(\App\Services\Payments\PaymentGatewayManager::class);
        $currency = $settings->currency ?: 'KES';
        $allowed = $gwManager->allowedFormSlugs($currency, ['mpesa', 'mpesa_stk', 'snapcashpay', 'intasend', 'paystack']);
        if ($allowed === []) {
            return back()->with('error', 'No payment method is currently activated by the administrator.');
        }

        $data = $request->validate([
            'amount' => 'required|numeric|min:10|max:500000',
            'gateway' => ['required', 'string', \Illuminate\Validation\Rule::in($allowed)],
            'payer_phone' => 'nullable|string|max:40',
            'paystack_channel' => 'nullable|string|in:mpesa,airtel,card',
            'snapcashpay_channel' => 'nullable|string|in:mpesa,airtel',
            'reference' => 'nullable|string|max:80',
        ]);
        $canonicalSlug = $gwManager->normalizeSlug((string) $data['gateway']);
        $exactAmount = round((float) $data['amount'], 2);

        if ($gwManager->hasConfiguredGateways()) {
            $user = $request->user();
            try {
                $init = $gwManager->initiate(
                    $canonicalSlug,
                    $exactAmount,
                    $currency,
                    'agent_wallet_topup',
                    [
                        'phone' => trim((string) ($data['payer_phone'] ?: ($agent->mpesa_number ?: $user->phone))),
                        'email' => $user->email,
                        'name' => $user->name,
                        'agent_id' => $agent->id,
                        'package_name' => 'Sales Agent Wallet Top-Up',
                        'paystack_channel' => $canonicalSlug === 'paystack' ? ($data['paystack_channel'] ?? 'mpesa') : '',
                        'snapcashpay_channel' => $canonicalSlug === 'snapcashpay' ? ($data['snapcashpay_channel'] ?? 'mpesa') : '',
                    ],
                    $user->id
                );
            } catch (\Throwable $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
            $tx = $init['transaction']->fresh();
            if ($tx->status === 'success') {
                return back()->with('success', "Wallet topped up by {$currency} ".number_format($exactAmount, 2)." ({$tx->reference}).");
            }
            if ($gwManager->supportsEmbeddedCheckout($tx)) {
                return redirect()->route('checkout.pay', $tx->reference);
            }

            return redirect()->route('checkout.status', $tx->reference)
                ->with($init['result']['success'] ? 'info' : 'error', (string) ($init['result']['message'] ?? 'Complete payment to credit your wallet automatically.'));
        }

        $ref = ($data['reference'] ?? '') ?: ('TOP-'.strtoupper(Str::random(8)));

        $this->walletService->credit(
            $agent,
            $exactAmount,
            'topup',
            "Wallet top-up via {$canonicalSlug} ({$ref})",
            'topup',
            $ref,
            'user:'.$agent->user_id
        );

        return back()->with('success', "Wallet topped up by {$currency} ".number_format($exactAmount, 2)." ({$ref}).");
    }

    /**
     * POST /sales-agent/wallet/spend — Apply wallet credit to a reviewed service promotion or package credit.
     */
    public function spend(Request $request): RedirectResponse
    {
        $agent = $this->resolveAgent($request);
        $settings = AgentPayoutSetting::forCurrentTenant(true);
        if (! $settings->wallet_spend_enabled) {
            return back()->with('error', 'Spending wallet balance on platform services is disabled by administrator.');
        }

        $data = $request->validate([
            'amount' => 'required|numeric|min:1|max:500000',
            'service' => 'required|string|in:service_catalog_promotion,service_package_credit,specialist_profile_credit,referral_campaign,banner_promotion',
            'notes' => 'required|string|max:160',
        ]);

        try {
            $ref = 'SPD-'.strtoupper(Str::random(8));
            $label = ucwords(str_replace('_', ' ', $data['service']));
            $notesSuffix = ' — '.strip_tags(trim((string) $data['notes']));
            $this->walletService->debit(
                $agent,
                (float) $data['amount'],
                'spend',
                "Service spend request: {$label}{$notesSuffix}",
                $data['service'],
                $ref,
                'user:'.$agent->user_id
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Wallet debit recorded (Ref {$ref}). Your Remitova service-spend request is awaiting team review and fulfillment confirmation.");
    }

    /**
     * GET /sales-agent/wallet/statement — Printable PDF wallet statement.
     */
    public function statement(Request $request): View
    {
        $agent = $this->resolveAgent($request);
        $wallet = $this->walletService->getOrCreateWallet($agent);
        $transactions = AgentWalletTransaction::query()->where('wallet_id', $wallet->id)->latest('id')->limit(200)->get();

        return view('sales-agent.wallet-statement', [
            'agent' => $agent,
            'wallet' => $wallet,
            'transactions' => $transactions,
            'brand' => BrandingConfig::site(),
        ]);
    }

    /**
     * GET /sales-agent/wallet/export-csv — Download transaction ledger as CSV.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $agent = $this->resolveAgent($request);
        $wallet = $this->walletService->getOrCreateWallet($agent);
        $rows = AgentWalletTransaction::query()->where('wallet_id', $wallet->id)->latest('id')->get();

        return response()->streamDownload(function () use ($rows, $wallet) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Date', 'Type', 'Currency', 'Amount', 'Balance Before', 'Balance After', 'Reference', 'Description', 'Status']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->id,
                    $r->created_at?->format('Y-m-d H:i:s'),
                    $r->type,
                    $wallet->currency,
                    $r->amount,
                    $r->balance_before,
                    $r->balance_after,
                    trim(($r->reference_type ?? '').':'.($r->reference_id ?? ''), ':'),
                    $r->description,
                    $r->status,
                ]);
            }
            fclose($out);
        }, 'wallet-ledger-'.$agent->agent_code.'-'.date('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
