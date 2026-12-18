{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Track Your Job Application | '.config('app.name', \App\Support\BrandingConfig::site()['trade_name']))

@section('content')
<div class="bg-slate-50 py-14 min-h-[75vh] px-4">
    <div class="max-w-xl mx-auto space-y-6">
        <div class="text-center space-y-2">
            <h1 class="text-2xl sm:text-3xl font-black text-slate-900">🔍 Track Job Application Status</h1>
            <p class="text-xs text-slate-600">Enter your tracking code (e.g. <code>APP-2026-XXXX</code>) and email address used when applying.</p>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-50 border-2 border-emerald-300 text-emerald-950 text-xs font-bold">✅ {{ session('success') }}</div>
        @endif

        @if(session('warning'))
            <div class="p-4 rounded-2xl bg-amber-50 border border-amber-300 text-amber-950 text-xs font-semibold">⚠️ {{ session('warning') }}</div>
        @endif

        <form method="GET" action="{{ route('careers.track') }}" class="bg-white rounded-3xl border border-slate-200 p-6 space-y-3 text-xs shadow-sm">
            <div>
                <label class="block font-bold mb-1">Application Code *</label>
                <input type="text" name="code" value="{{ $code }}" required placeholder="APP-2026-0001" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 font-mono uppercase">
            </div>
            <div>
                <label class="block font-bold mb-1">Email Address *</label>
                <input type="email" name="email" value="{{ $email }}" required placeholder="you@example.co.ke" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300">
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-[#0b1325] text-white font-black text-sm">Check Status</button>
        </form>

        @if($application)
            <div class="bg-white rounded-3xl border border-slate-200 p-6 space-y-3 text-xs shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="font-mono font-black text-slate-700">{{ $application->application_code }}</span>
                    <span class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 font-black uppercase text-[11px]">{{ $application->status }}</span>
                </div>
                <h2 class="text-lg font-black text-slate-900">{{ $application->jobPosting?->title }}</h2>
                <div class="text-slate-600 space-y-1">
                    <div>Applicant: <strong>{{ $application->applicant_name }}</strong></div>
                    <div>Applied: <strong>{{ $application->applied_at?->format('d M Y, H:i') }}</strong></div>
                    @if($application->interview_at)
                        <div class="p-2.5 rounded-xl bg-blue-50 text-blue-900 font-bold mt-2">
                            📅 Interview Scheduled: {{ $application->interview_at->format('d M Y, H:i') }}
                            @if($application->interview_link) · <a href="{{ $application->interview_link }}" target="_blank" class="underline">Join Link</a>@endif
                        </div>
                    @endif
                    <div class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 mt-2">
                        ✅ Employment applications are free. No application or processing payment is required.
                    </div>
                    @if((float) $application->application_fee_amount > 0 || $application->application_fee_transaction_id || $application->fee_refunded_at)
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 flex flex-wrap items-center justify-between gap-2 mt-2">
                            <span>Historical application-fee record: <strong>{{ $application->application_fee_currency }} {{ number_format((float) $application->application_fee_amount, 2) }}</strong>@if($application->fee_refunded_at) · Refunded @endif</span>
                            <a href="{{ route('careers.receipt', ['code' => $application->application_code, 'email' => $application->applicant_email]) }}" class="font-black underline text-[#0b1325]">View historical record</a>
                        </div>
                    @endif
                    @if($application->offer_letter_html)
                        <div class="p-2.5 rounded-xl bg-purple-50 border border-purple-200 text-purple-900 font-bold mt-2">
                            🎉 Offer Letter Issued! <a href="{{ route('careers.offer.view', ['code' => $application->application_code, 'email' => $application->applicant_email]) }}" class="underline">Review &amp; E-Sign Offer →</a>
                        </div>
                    @endif
                    @if($application->user_id)
                        <div class="p-2.5 rounded-xl bg-emerald-50 text-emerald-900 font-bold mt-2">
                            ✅ Your portal account is ready! <a href="{{ route('login') }}" class="underline">Sign in here →</a>
                        </div>
                    @endif
                </div>
            </div>
        @elseif($searched)
            <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold text-center">
                No matching application found for that code and email address. Please verify both fields.
            </div>
        @endif

        <div class="text-center">
            <a href="{{ route('careers') }}" class="text-xs font-black text-[#dc2626] hover:underline">← Back to Careers</a>
        </div>
    </div>
</div>
@endsection
