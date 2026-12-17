{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Referral Partner Wallet Terms & Conditions — '.$brand['trade_name'])

@section('content')
@php
    $srcCur = strtoupper((string) ($agentSettings?->currency ?: ($brand['currency_code'] ?? 'USD')));
    $resolvedVer = app(\App\Services\CareerFeeAndOnboardingService::class)->resolveVerificationFee(null, null);
    $hasVer = ($agentSettings !== null || $resolvedVer['source'] === 'job_application_settings')
        && (bool) $resolvedVer['required']
        && (float) $resolvedVer['amount'] > 0
        && ($agentSettings !== null || ! empty(\App\Models\JobApplicationSetting::forCurrentTenant(false)?->updated_by_admin_id));
    $verLabel = $hasVer
        ? \App\Models\Currency::formatConverted((float) $resolvedVer['amount'], (string) ($resolvedVer['currency'] ?: $srcCur), null, 2, true)
        : null;
    $hasMinW = $agentSettings !== null && (float) ($agentSettings->minimum_withdrawal_amount ?? 0) > 0;
    $minWLabel = $hasMinW
        ? \App\Models\Currency::formatConverted((float) $agentSettings->minimum_withdrawal_amount, $srcCur, null, 2, true)
        : 'the configured minimum threshold';
@endphp
<section class="max-w-4xl mx-auto px-4 py-12 space-y-5">
    <div class="bg-[#0b1325] text-white rounded-2xl p-7">
        <h1 class="text-3xl font-black">Referral Partner Wallet Terms &amp; Payout Policy</h1>
        <p class="text-xs text-slate-300 mt-1">{{ $brand['company_legal_name'] }} · Effective {{ date('Y') }}</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-6 text-xs text-slate-700 space-y-3 leading-relaxed">
        @if($verLabel)
            <p><strong>1. Refundable Verification Deposit:</strong> Upon verification payment of {{ $verLabel }}, 100% of the deposit is immediately credited to your internal platform wallet.</p>
        @else
            <p><strong>1. Refundable Verification Deposit:</strong> No verification deposit is currently required for the Remitova platform. Any future refundable verification deposit is 100% credited to your internal platform wallet.</p>
        @endif
        <p><strong>2. Permitted Uses:</strong> Wallet funds may be spent toward eligible Remitova service packages or approved partner tools, or withdrawn once your available balance meets the minimum withdrawal threshold of {{ $minWLabel }}.</p>
        <p><strong>3. Payout Schedule:</strong> Approved withdrawals are processed on the configured <strong>{{ ucfirst($agentSettings?->payout_cycle ?? 'weekly') }}</strong> cycle (allow up to {{ $agentSettings?->withdrawal_processing_days ?? 3 }} business days).</p>
        <p><strong>4. Statutory Withholding Tax (WHT):</strong> Applicable local withholding tax ({{ number_format((float) ($agentSettings?->withholding_tax_percent ?? 5), 1) }}%) is deducted automatically where required by law and accompanied by a downloadable receipt.</p>
        <p><strong>5. Account Integrity:</strong> Wallets are non-transferable and subject to anti-fraud review. Any suspicious or reversed referrals may result in ledger reversal or temporary freeze pending investigation.</p>
    </div>
</section>
@endsection
