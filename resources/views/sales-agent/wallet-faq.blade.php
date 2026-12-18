{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Referral Partner Wallet & Payout FAQ — '.$brand['trade_name'])

@section('content')
<section class="max-w-4xl mx-auto px-4 py-12 space-y-5">
    <h1 class="text-3xl font-black text-[#0b1325]">Referral Partner Earnings &amp; Payout FAQ</h1>
    @php
        $srcCur = strtoupper((string) ($agentSettings?->currency ?: ($brand['currency_code'] ?? 'USD')));
        $resolvedVer = app(\App\Services\CareerFeeAndOnboardingService::class)->resolveVerificationFee(null, null);
        $hasVer = ($agentSettings !== null || $resolvedVer['source'] === 'job_application_settings')
            && (bool) $resolvedVer['required']
            && (float) $resolvedVer['amount'] > 0
            && ($agentSettings !== null || ! empty(\App\Models\JobApplicationSetting::forCurrentTenant(false)?->updated_by_admin_id));
        $verLabel = $hasVer
            ? \App\Models\Currency::formatConverted((float) $resolvedVer['amount'], (string) ($resolvedVer['currency'] ?: $srcCur), null, 2, true)
            : 'Free (no deposit required)';
        $hasMinW = $agentSettings !== null && (float) ($agentSettings->minimum_withdrawal_amount ?? 0) > 0;
        $minWLabel = $hasMinW
            ? \App\Models\Currency::formatConverted((float) $agentSettings->minimum_withdrawal_amount, $srcCur, null, 2, true)
            : 'No minimum configured';
    @endphp
    @foreach([
        [
            $hasVer ? 'What happens to my '.$verLabel.' verification fee?' : 'Is there a referral partner verification deposit?',
            $hasVer
                ? 'It is NOT lost! The full '.$verLabel.' refundable verification deposit is credited IMMEDIATELY into your platform wallet once payment succeeds.'
                : 'No verification deposit is currently required for the Remitova platform. Check your Referral Partner Portal for any updates.',
        ],
        ['What is the minimum withdrawal amount?', 'The current minimum withdrawal threshold configured for this country is '.$minWLabel.'. You can track your exact progress inside your Partner Wallet dashboard.'],
        ['When are payouts processed?', 'Payouts follow our '.ucfirst($agentSettings?->payout_cycle ?? 'weekly').' payout cycle (next scheduled day at '.($agentSettings?->payout_time ?? '09:00').' '.($agentSettings?->payout_timezone ?? 'Africa/Nairobi').').'],
        ['Can I spend my wallet balance before hitting the withdrawal minimum?', 'Yes! Whenever enabled, you can apply your wallet credit toward approved service promotions or package upgrades immediately.'],
        ['Can I download an official statement?', 'Yes — export your immutable transaction ledger as CSV or print a branded PDF statement anytime from the Wallet tab.'],
    ] as [$q, $a])
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <h2 class="font-black text-sm text-slate-900">{{ $q }}</h2>
            <p class="text-xs text-slate-600 mt-1.5">{{ $a }}</p>
        </div>
    @endforeach
</section>
@endsection
