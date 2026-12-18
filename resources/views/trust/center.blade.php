{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $targetLcpMs = (int) ($budget?->target_lcp_ms ?? 1000);
    $retentionYears = (int) ($policy?->audit_retention_years ?? 7);
    $securityEmail = trim((string) ($policy?->security_contact_email ?: ($brand['email_primary'] ?? '')));
    $dpoEmail = trim((string) ($compliance?->dpo_email ?: ($brand['email_dpo'] ?? '')));
    $lcpPhrase = $targetLcpMs <= 1000
        ? "Sub-1-second LCP budget ({$targetLcpMs}ms target)"
        : "Fast performance budget ({$targetLcpMs}ms LCP target)";
@endphp
@extends('layouts.app')
@section('title', 'Trust, Security & Privacy Center — '.$brand['trade_name'])
@section('content')
<div class="max-w-5xl mx-auto py-10 px-4 space-y-6 text-sm">
    <div class="bg-[#0b1325] text-white rounded-3xl p-8">
        <span class="text-xs font-black uppercase tracking-wider text-emerald-400">🛡️ Trust &amp; Compliance Center</span>
        <h1 class="text-3xl font-black mt-2">{{ $brand['trade_name'] }} Security &amp; Privacy</h1>
        <p class="text-slate-300 mt-2 max-w-2xl">Client accounts, project files, service operations and regional domains are protected with layered security controls, encrypted credentials, audit logging and tenant isolation.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
        <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-1.5">
            <p class="text-xl">🔐</p>
            <h2 class="font-black text-base text-slate-900">Application &amp; Data Security</h2>
            <p class="text-slate-600">TLS/HTTPS enforced with HSTS, CSRF &amp; OWASP WAF rules, encrypted sessions &amp; API secrets, bcrypt password hashing, 2FA for privileged admins, and append-only SHA-256 hash-chained security logs ({{ $retentionYears }}-year retention).</p>
        </div>
        <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-1.5">
            <p class="text-xl">⚖️</p>
            <h2 class="font-black text-base text-slate-900">Regional Privacy Compliance</h2>
            <p class="text-slate-600">Aligned with <strong>{{ $compliance?->primary_law_name ?: 'Data Protection Act' }}</strong> ({{ $compliance?->primary_law_code ?: 'KDPA' }}), GDPR, and CCPA. Regulator: {{ $compliance?->regulator_name ?: 'National Data Protection Authority' }}. DSAR SLA: <strong>{{ (int) ($compliance?->dsar_sla_days ?? 30) }} days</strong>. Breach notification window: <strong>{{ (int) ($compliance?->breach_notify_hours ?? 72) }}h</strong>.</p>
        </div>
        <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-1.5">
            <p class="text-xl">⚡</p>
            <h2 class="font-black text-base text-slate-900">Performance &amp; Payment Safety</h2>
            <p class="text-slate-600">{{ $lcpPhrase }}, signed payment-webhook verification, service-availability monitoring and a responsible vulnerability disclosure process.</p>
        </div>
    </div>

    <div id="disclosure" class="bg-white border border-slate-200 rounded-2xl p-6 flex flex-wrap items-center justify-between gap-4 text-xs">
        <div class="space-y-1">
            <h3 class="font-black text-base text-slate-900">Data Subject Rights &amp; Responsible Disclosure</h3>
            @if($securityEmail !== '' || $dpoEmail !== '')
                <p class="text-slate-600">
                    @if($securityEmail !== '')
                        Security reports: <a href="mailto:{{ $securityEmail }}" class="font-bold text-slate-900 underline">{{ $securityEmail }}</a>
                    @endif
                    @if($securityEmail !== '' && $dpoEmail !== '') · @endif
                    @if($dpoEmail !== '')
                        DPO: <a href="mailto:{{ $dpoEmail }}" class="font-bold text-slate-900 underline">{{ $dpoEmail }}</a>
                    @endif
                </p>
            @else
                <p class="text-slate-600">Report potential security issues or exercise your data privacy rights through our official Support desk.</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @auth
                <a href="{{ route('account.compliance.dsar') }}" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold">Manage My Data / DSAR →</a>
            @else
                <a href="{{ route('login') }}" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold">Sign In for DSAR Portal →</a>
            @endauth
            <a href="{{ route('contact.support') }}" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 font-bold text-slate-800">Report Security Issue</a>
            @if(! empty($showSecurityTxtLink))
                <a href="/.well-known/security.txt" class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 font-bold text-slate-700">RFC 9116 security.txt</a>
            @endif
        </div>
    </div>
</div>
@endsection
