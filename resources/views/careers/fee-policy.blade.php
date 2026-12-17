{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Hiring Policy & Transparency — '.$brand['trade_name'])

@section('content')
<section class="max-w-4xl mx-auto px-4 py-12 space-y-6">
    <div class="bg-[#0b1325] text-white rounded-2xl p-8">
        <span class="text-xs font-black uppercase tracking-wider text-amber-300">Transparency Commitment</span>
        <h1 class="text-3xl font-black mt-1">Hiring Application Policy</h1>
        <p class="text-sm text-slate-300 mt-2">Applying for an employment role at {{ $brand['trade_name'] }} is always free. Any partner onboarding terms are disclosed separately before signup.</p>
    </div>

    @php
        $tenantBaseCurrency = strtoupper((string) ($brand['currency_code'] ?? 'USD'));
        $appFeeRequired = false;
        $appFeeSrcCur = strtoupper((string) ($settings?->application_fee_currency ?: $tenantBaseCurrency));
        $appFeeConv = $appFeeRequired
            ? \App\Models\Currency::convert((float) $settings->application_fee_amount, $appFeeSrcCur)
            : null;

        $resolvedAgent = app(\App\Services\CareerFeeAndOnboardingService::class)->resolveVerificationFee(null, null);
        $agentFeeRequired = $agentSettings !== null
            && (bool) $resolvedAgent['required']
            && (float) $resolvedAgent['amount'] > 0;
        $agentFeeSrcCur = strtoupper((string) ($resolvedAgent['currency'] ?: $tenantBaseCurrency));
        $agentFeeConv = $agentFeeRequired
            ? \App\Models\Currency::convert((float) $resolvedAgent['amount'], $agentFeeSrcCur)
            : null;
    @endphp
    <div class="rounded-2xl bg-sky-50 border border-sky-200 p-4 text-xs text-sky-950">
        <strong>Employment and partner programs are separate.</strong> No fee, deposit, purchase, or paid service is required to apply for an employment role. Any optional services referral-partner verification requirements are disclosed separately before partner signup and do not affect hiring.
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-3">
            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-900 text-xs font-black">Employment Applications</span>
            <div class="text-3xl font-black text-[#0b1325]">
                @if($appFeeConv)
                    {{ $appFeeConv['currency'] }} {{ number_format($appFeeConv['amount'], 2) }}
                    @if($appFeeConv['converted'] && $appFeeConv['currency'] !== $appFeeConv['source_currency'])
                        <span class="block text-xs font-semibold text-slate-500 mt-1">Billed in {{ $appFeeConv['source_currency'] }} {{ number_format($appFeeConv['source_amount'], 2) }}</span>
                    @endif
                @else
                    Free
                @endif
            </div>
            <p class="text-xs text-slate-600">There are no application, processing, screening, or interview fees. Never pay anyone to apply for a Remitova role.</p>
        </div>

        <div class="bg-white rounded-2xl border border-emerald-200 p-6 space-y-3">
            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-900 text-xs font-black">Services Referral Partner Verification Deposit</span>
            <div class="text-3xl font-black text-emerald-700">
                @if($agentFeeConv)
                    {{ $agentFeeConv['currency'] }} {{ number_format($agentFeeConv['amount'], 2) }}
                    @if($agentFeeConv['converted'] && $agentFeeConv['currency'] !== $agentFeeConv['source_currency'])
                        <span class="block text-xs font-semibold text-slate-500 mt-1">Billed in {{ $agentFeeConv['source_currency'] }} {{ number_format($agentFeeConv['source_amount'], 2) }}</span>
                    @endif
                @else
                    No deposit required
                @endif
            </div>
            <div class="text-xs text-slate-600 prose prose-sm max-w-none">
                {!! \App\Support\HtmlSanitizer::clean($agentSettings?->verification_fee_description_html ?: \App\Models\AgentPayoutSetting::DEFAULT_VERIFICATION_HTML) !!}
            </div>
            <p class="text-xs font-bold text-emerald-800">✓ 100% credited immediately to your platform wallet upon successful payment!</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 text-sm text-slate-700 space-y-3">
        <h2 class="text-lg font-black text-slate-900">Our hiring commitment</h2>
        <ul class="list-disc pl-5 space-y-1.5 text-xs">
            <li>Employment applications, screening, and interviews are free of charge.</li>
            <li>Candidate information is used only for recruitment and evaluated against role requirements.</li>
            <li>For independent Services Referral Partners, the verification deposit is <strong>immediately credited back in full to their platform wallet</strong> and can be applied toward platform services or withdrawn once minimum threshold is met.</li>
        </ul>
        <div class="pt-3 flex flex-wrap gap-3 text-xs font-bold">
            <a href="{{ route('careers') }}" class="px-4 py-2 rounded-xl bg-[#dc2626] text-white">Browse Open Roles →</a>
            <a href="{{ route('careers.fee-faq') }}" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-800">Read Hiring FAQ</a>
            <a href="{{ route('wallet.terms') }}" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-800">Wallet Terms</a>
        </div>
    </div>
</section>
@endsection
