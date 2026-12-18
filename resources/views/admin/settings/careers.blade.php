{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Careers & AI Sorting Settings — '.\App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">⚙️ Careers, Onboarding &amp; AI Sorting</h1>
            <p class="text-xs text-slate-500">100% database-driven per-tenant configuration — zero hardcoded values. Every change is audit-logged.</p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs font-bold">
            <a href="{{ route('admin.careers.applications') }}" class="px-3.5 py-2 rounded-xl bg-slate-900 text-white">📥 Applications Queue</a>
            <a href="{{ route('admin.careers.templates') }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 text-white">✉️ 100 Comm Templates</a>
        </div>
    </div>

    {{-- KPI Analytics Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-slate-500 font-bold">Total Applications</div><div class="text-2xl font-black text-slate-900 mt-1">{{ number_format($totalApps) }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-slate-500 font-bold">Fee-cleared (incl. free)</div><div class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($paidApps) }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-slate-500 font-bold">Historical fee revenue</div><div class="text-xl font-black text-[#0b1325] mt-1">{{ $settings->application_fee_currency }} {{ number_format($totalFeeRevenue, 2) }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-slate-500 font-bold">Historical refunds</div><div class="text-xl font-black text-amber-700 mt-1">{{ $settings->application_fee_currency }} {{ number_format($refundedSum, 2) }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-slate-500 font-bold">Avg AI Fit Score</div><div class="text-2xl font-black text-sky-700 mt-1">{{ $avgAiScore }}<span class="text-xs text-slate-400">/100</span></div></div>
    </div>

    <form method="POST" action="{{ route('admin.settings.careers.save') }}" class="space-y-6">
        @csrf
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5 shadow-sm">
            <h2 class="text-lg font-black text-slate-900">1. Hiring Workflow</h2>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-950">
                <strong>Employment applications are always free.</strong> Candidate application fees, processing charges, per-role overrides, and fee-payment gates have been retired. Referral-partner onboarding is configured separately under Agent Settings.
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                    <input type="checkbox" name="auto_create_account_on_application" value="1" {{ $settings->auto_create_account_on_application ? 'checked' : '' }}>
                    <span class="font-semibold">Auto-create applicant account on submit</span>
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                    <input type="checkbox" name="require_otp_on_first_login" value="1" {{ $settings->require_otp_on_first_login ? 'checked' : '' }}>
                    <span class="font-semibold">Require OTP on first login</span>
                </label>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Default application status</label>
                    <select name="application_status_default" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        @foreach(['pending','under_review','reviewed','shortlisted'] as $st)
                            <option value="{{ $st }}" {{ $settings->application_status_default === $st ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$st)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Legacy receipt prefix</label>
                    <input type="text" name="invoice_prefix" value="{{ $settings->invoice_prefix }}" maxlength="12" class="w-full uppercase rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Data retention (years)</label>
                    <input type="number" name="retention_years" value="{{ $settings->retention_years }}" min="1" max="20" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 shadow-sm">
            <h2 class="text-lg font-black text-slate-900">2. AI Resume Parsing &amp; Bias-Mitigated Application Sorting</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                    <input type="checkbox" name="ai_resume_parsing_enabled" value="1" {{ $settings->ai_resume_parsing_enabled ? 'checked' : '' }}>
                    <span class="font-bold">Enable AI Resume Parsing</span>
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                    <input type="checkbox" name="ai_redact_pii" value="1" {{ $settings->ai_redact_pii ? 'checked' : '' }}>
                    <span class="font-bold">Redact PII Before AI Call</span>
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200">
                    <input type="checkbox" name="ai_sort_enabled" value="1" {{ $settings->ai_sort_enabled ? 'checked' : '' }}>
                    <span class="font-bold">Enable Queued AI Sorting</span>
                </label>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 text-xs">
                <div><label class="block font-bold mb-1">Parser Model</label><input type="text" name="ai_resume_model" value="{{ $settings->ai_resume_model }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Sorter Model</label><input type="text" name="ai_sort_model" value="{{ $settings->ai_sort_model }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Shortlist Score (≥ Green)</label><input type="number" name="shortlist_threshold_score" value="{{ $settings->shortlist_threshold_score }}" min="10" max="100" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Maybe Score (≥ Yellow)</label><input type="number" name="maybe_threshold_score" value="{{ $settings->maybe_threshold_score }}" min="0" max="95" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">AI Sorting System Prompt (variables: <code>{job_title}</code>, <code>{company}</code>)</label>
                <textarea name="ai_sort_prompt" rows="3" class="w-full rounded-xl border border-slate-300 p-3 text-xs font-mono">{{ $settings->ai_sort_prompt }}</textarea>
            </div>
        </div>

        <button type="submit" class="px-6 py-3 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-black text-sm shadow">
            💾 Save Careers &amp; AI Settings
        </button>
    </form>


</div>
@endsection
