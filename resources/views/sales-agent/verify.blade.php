{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Verify Services Referral Partner Account — '.$brand['trade_name'])

@section('content')
@php
    $exactAmount = round((float) ($resolvedFee['amount'] ?? $settings->verification_fee_amount), 2);
    $baseCurrency = strtoupper((string) ($resolvedFee['currency'] ?? $settings->currency ?? 'USD'));
    $feeConv = \App\Models\Currency::convert($exactAmount, $baseCurrency);
    $isConverted = $feeConv['converted'] && $feeConv['currency'] !== $baseCurrency;
    $exactFormatted = $baseCurrency.' '.number_format($exactAmount, 2);
    $displayFormatted = $feeConv['currency'].' '.number_format((float) $feeConv['amount'], 2);
    $feeRequired = (bool) ($resolvedFee['required'] ?? true) && $exactAmount > 0;
    $activeGwList = isset($activeGateways) ? collect($activeGateways) : app(\App\Services\Payments\PaymentGatewayManager::class)->activeGateways($baseCurrency);
@endphp
<section class="max-w-3xl mx-auto px-4 py-8 space-y-6">
    @include('sales-agent._nav')

    @if(session('success'))
        <div class="rounded-2xl border border-emerald-300 bg-emerald-50 p-4 text-xs font-bold text-emerald-900">{{ session('success') }}</div>
    @endif
    @if(session('info'))
        <div class="rounded-2xl border border-sky-300 bg-sky-50 p-4 text-xs font-bold text-sky-950">{{ session('info') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-2xl border border-rose-300 bg-rose-50 p-4 text-xs font-bold text-rose-900">{{ session('error') }}</div>
    @endif

    @if($agent->isGateVerified())
        <div class="bg-emerald-50 border-2 border-emerald-400 rounded-2xl p-6 text-emerald-950 space-y-3">
            <h1 class="text-xl font-black">✅ Your Services Referral Partner Account Is Verified &amp; Unlocked!</h1>
            <p class="text-xs leading-relaxed">
                Verified on <strong>{{ $agent->verification_approved_at?->format('d M Y, H:i') ?? 'Active' }}</strong>.
                Your referral link, coupon code (<strong class="font-mono">{{ $agent->coupon?->code ?? $agent->referral_code }}</strong>),
                marketing banners, and wallet withdrawals are active. Update your profile anytime and start working!
            </p>
            <div class="pt-1 flex flex-wrap gap-2 text-xs font-bold">
                <a href="{{ route('sales-agent.onboarding') }}" class="px-4 py-2.5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white">✏️ Update My Profile →</a>
                <a href="{{ route('sales-agent.dashboard') }}" class="px-4 py-2.5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white">🚀 Go to Dashboard →</a>
                <a href="{{ route('sales-agent.wallet') }}" class="px-4 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white">💰 My Wallet ({{ $wallet->currency }} {{ number_format((float) $wallet->balance, 2) }})</a>
            </div>
        </div>
    @else
        @if(! empty($pendingTx))
            <div class="rounded-2xl border-2 border-amber-300 bg-amber-50 p-4 text-xs text-amber-950 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="font-black">⏳ Pending Verification Payment Found ({{ $pendingTx->reference }})</div>
                    <p class="mt-0.5">Amount: <strong>{{ $pendingTx->currency }} {{ number_format((float) $pendingTx->amount, 2) }}</strong> via <strong>{{ strtoupper($pendingTx->gateway) }}</strong>. Already approved on your phone? Click check status so your account auto-verifies without paying twice.</p>
                </div>
                <a href="{{ route('checkout.status', $pendingTx->reference) }}" class="shrink-0 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-extrabold">
                    Check Payment Status →
                </a>
            </div>
        @endif

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6" x-data="{ showOptionalProfile: false }">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-5">
                <div>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-black uppercase tracking-wider">🛡️ Step: Account Verification Window</span>
                    <h1 class="text-2xl font-black text-[#0b1325] mt-2">Verify Your Account to Start Working</h1>
                    <p class="text-xs text-slate-600 mt-1">Once payment is detected, your account <strong>auto-verifies immediately</strong>, <strong>100% is redeposited straight into your wallet</strong>, and you can update your profile &amp; begin working right away.</p>
                </div>
                <div class="px-4 py-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-right shrink-0">
                    <div class="text-[10px] font-black text-emerald-800 uppercase">100% Redeposited to Wallet</div>
                    @if($feeRequired)
                        <div class="text-2xl font-black text-emerald-700 mt-0.5">{{ $displayFormatted }}</div>
                        @if($isConverted)
                            <div class="text-[11px] font-bold text-slate-600">Exact charge: {{ $exactFormatted }}</div>
                        @endif
                    @else
                        <div class="text-xl font-black text-emerald-700 mt-0.5">Free (Waived)</div>
                    @endif
                </div>
            </div>

            @if($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-800 rounded-xl p-3.5 text-xs font-semibold space-y-1">
                    @foreach($errors->all() as $err)<div>• {{ $err }}</div>@endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('sales-agent.verify.submit') }}" enctype="multipart/form-data" class="space-y-5">
                @csrf

                <div class="p-4 rounded-xl bg-emerald-50/80 border border-emerald-200 text-xs text-emerald-950 prose prose-sm max-w-none">
                    {!! \App\Support\HtmlSanitizer::clean($settings->verification_fee_description_html ?: \App\Models\AgentPayoutSetting::DEFAULT_VERIFICATION_HTML) !!}
                </div>

                @if($feeRequired)
                    {{-- Active System Payment Gateways ONLY --}}
                    <div class="space-y-2.5">
                        <label class="block text-xs font-black uppercase tracking-wide text-slate-800">
                            Select Active Payment Method — Exact Amount: {{ $exactFormatted }} *
                        </label>
                        @if(! empty($hasConfiguredGateways))
                            @include('partials.active-payment-methods', [
                                'gateways' => $activeGwList,
                                'currency' => $baseCurrency,
                                'name' => 'payment_gateway',
                                'style' => 'radio',
                                'show_phone' => true,
                                'phone_name' => 'payer_phone',
                                'phone_value' => old('payer_phone', $agent->mpesa_number ?: auth()->user()?->phone),
                                'grid' => 'grid grid-cols-1 sm:grid-cols-2 gap-3',
                            ])
                        @elseif(! empty($gateways))
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                @foreach($gateways as $gi => $gw)
                                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-300 hover:border-emerald-600 cursor-pointer bg-white">
                                        <input type="radio" name="payment_gateway" value="{{ $gw['key'] }}" {{ old('payment_gateway', $gi === 0 ? $gw['key'] : '') === $gw['key'] ? 'checked' : '' }} required>
                                        <span class="text-xs font-bold text-slate-800">{{ $gw['label'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1">Payer Phone Number *</label>
                                <input type="text" name="payer_phone" value="{{ old('payer_phone', $agent->mpesa_number ?: auth()->user()?->phone) }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-sm">
                            </div>
                        @else
                            <div class="rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-950 font-semibold">
                                ⚠️ No payment method is currently activated by the administrator. Please contact support to complete verification.
                            </div>
                        @endif
                    </div>

                    {{-- Optional quick profile & KYC update (can also be completed right after verification) --}}
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                        <button type="button" @click="showOptionalProfile = !showOptionalProfile"
                                class="w-full flex items-center justify-between text-xs font-extrabold text-slate-700">
                            <span>Optional: Pre-fill Payout &amp; KYC Details Now (or update right after verifying)</span>
                            <span x-text="showOptionalProfile ? '▲ Hide' : '▼ Expand'">▼ Expand</span>
                        </button>
                        <div x-show="showOptionalProfile" x-cloak class="space-y-4 pt-2 border-t border-slate-200 text-xs">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">Mobile Money / Payout Phone</label>
                                    <input type="text" name="mpesa_number" value="{{ old('mpesa_number', $agent->mpesa_number ?: auth()->user()?->phone) }}" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">Registered Account Name</label>
                                    <input type="text" name="mpesa_name" value="{{ old('mpesa_name', $agent->mpesa_name ?: auth()->user()?->name) }}" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">City / Residential Address</label>
                                    <input type="text" name="address" value="{{ old('address', $agent->address ?: auth()->user()?->county) }}" class="w-full bg-white border border-slate-300 rounded-xl px-3 py-2">
                                </div>
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">Tax PIN / TIN (Optional)</label>
                                    <input type="text" name="kra_pin" value="{{ old('kra_pin', $agent->kra_pin) }}" class="w-full uppercase bg-white border border-slate-300 rounded-xl px-3 py-2">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">National ID / Passport Front</label>
                                    <input type="file" name="national_id_front" accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full text-[11px]">
                                </div>
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">National ID / Passport Back</label>
                                    <input type="file" name="national_id_back" accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full text-[11px]">
                                </div>
                                <div>
                                    <label class="block font-bold text-slate-700 mb-1">Selfie Photo</label>
                                    <input type="file" name="selfie" accept=".jpg,.jpeg,.png,.webp" class="w-full text-[11px]">
                                </div>
                            </div>
                        </div>
                    </div>

                    <label class="flex items-start gap-3 p-4 rounded-xl bg-amber-50 border border-amber-300 text-xs text-slate-800 cursor-pointer">
                        <input type="checkbox" name="verification_acknowledged" value="1" required class="mt-0.5 rounded text-emerald-600">
                        <span>
                            I agree to pay the exact verification fee of <strong>{{ $exactFormatted }}</strong>@if($isConverted) (≈ {{ $displayFormatted }})@endif,
                            which will <strong>auto-verify my account</strong> upon confirmation and be <strong>redeposited 100% into my platform wallet immediately</strong>, governed by the
                            <a href="{{ route('wallet.terms') }}" target="_blank" class="underline font-bold">Wallet Terms</a> &amp;
                            <a href="{{ route('careers.fee-policy') }}" target="_blank" class="underline font-bold">Hiring &amp; Partner Policy</a>.
                        </span>
                    </label>
                @endif

                @include('partials.captcha-widget', ['formKey' => 'agent_verify'])

                @if($feeRequired && (! empty($hasConfiguredGateways) ? $activeGwList->isEmpty() : empty($gateways)))
                    <button type="button" disabled class="w-full py-3.5 rounded-xl bg-slate-300 text-slate-600 font-black text-sm cursor-not-allowed">
                        No Active Payment Method Configured
                    </button>
                @elseif($feeRequired)
                    <button type="submit" class="w-full py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-sm shadow-lg transition">
                        🛡️ Pay {{ $exactFormatted }} &amp; Auto-Verify Account →
                    </button>
                @else
                    <button type="submit" class="w-full py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-sm shadow-lg transition">
                        ✅ Activate Verified Account &amp; Continue →
                    </button>
                @endif
            </form>
        </div>
    @endif
</section>
@endsection
