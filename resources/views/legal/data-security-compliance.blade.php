{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Data Security, Privacy & Regulatory Compliance Guarantee')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-12 space-y-8">
    <div class="rounded-3xl bg-[#0b1325] text-white p-8 sm:p-10 space-y-3 border border-slate-800 shadow-xl">
        <span class="inline-block px-3 py-1 rounded-full bg-emerald-500/20 text-emerald-300 text-xs font-extrabold tracking-wide uppercase">🛡️ Verified Security &amp; Compliance Guarantee</span>
        <h1 class="text-3xl sm:text-4xl font-black">{{ $site['company_legal_name'] }} — Data Protection &amp; Security Commitment</h1>
        <p class="text-sm text-slate-300 max-w-3xl leading-relaxed">
            Account details, project briefs, service records and payment references are handled according to applicable data-protection requirements, including the <strong>Kenya Data Protection Act (No. 24 of 2019)</strong> where relevant. Access requests and privacy enquiries can be sent to the configured data protection contact.
        </p>
        <div class="flex flex-wrap gap-3 pt-2 text-xs text-slate-300">
            @if($site['registration_number'])<span class="px-3 py-1 rounded-lg bg-slate-800">Company Reg: <strong>{{ $site['registration_number'] }}</strong></span>@endif
            @if($site['kra_pin'])<span class="px-3 py-1 rounded-lg bg-slate-800">KRA PIN: <strong>{{ $site['kra_pin'] }}</strong></span>@endif
            @if($site['dpo_registration_no'])<span class="px-3 py-1 rounded-lg bg-slate-800">ODPC Reg: <strong>{{ $site['dpo_registration_no'] }}</strong></span>@endif
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-sm">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-2">
            <h2 class="text-lg font-extrabold text-slate-900">1. Kenya Data Protection Act (KDPA 2019)</h2>
            <p class="text-slate-600 leading-relaxed">We collect data needed to manage accounts, scope and deliver services, provide support, process payments, and protect the platform. Access to personal data is restricted to operational purposes and applicable legal requirements.</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-2">
            <h2 class="text-lg font-extrabold text-slate-900">2. GDPR &amp; International Individual Rights</h2>
            <p class="text-slate-600 leading-relaxed">Depending on applicable law, individuals may request access, correction, export, restriction or deletion of personal information, subject to legitimate service, security and statutory record-retention requirements.</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-2">
            <h2 class="text-lg font-extrabold text-slate-900">3. Anti-Hacking, SQLi, XSS &amp; Phishing Defense</h2>
            <p class="text-slate-600 leading-relaxed">All database queries use parameterized prepared statements (zero raw unescaped input). Our application-layer Web Application Firewall (WAF) continuously inspects traffic for SQL injection, XSS, header injection, open-redirect phishing, path traversal, and malicious uploads. PHP script execution inside upload directories is blocked at the web-server level.</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-2">
            <h2 class="text-lg font-extrabold text-slate-900">4. Cryptographic Security &amp; TOTP 2FA</h2>
            <p class="text-slate-600 leading-relaxed">Passwords are hashed with bcrypt and guarded against reuse of your last 5 passwords. Gateway secrets &amp; API credentials are stored AES-256 encrypted at rest. Every user can activate RFC 6238 Authenticator TOTP 2FA with 10 single-use backup codes.</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-2">
            <h2 class="text-lg font-extrabold text-slate-900">5. Scannable QR &amp; Barcode Document Authenticity</h2>
            <p class="text-slate-600 leading-relaxed">Where a document verification reference is provided, use the platform’s verification portal to confirm its origin before relying on it. Do not treat an unverified copy as proof of payment or service completion.</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-2">
            <h2 class="text-lg font-extrabold text-slate-900">6. Service &amp; Account Safety</h2>
            <p class="text-slate-600 leading-relaxed">{{ $site['service_safety_notice'] }}</p>
        </div>
    </div>

    <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-6 text-sm text-emerald-950 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="font-extrabold">Contact Our Data Protection Officer (DPO)</div>
            <div class="text-xs text-emerald-800 mt-1">
                @if($site['email_dpo']) Email: <strong>{{ $site['email_dpo'] }}</strong> @endif
                @if($site['phone_support']) · Phone: <strong>{{ $site['phone_support'] }}</strong> @endif
                @if($site['physical_address']) · {{ $site['physical_address'] }} @endif
            </div>
        </div>
        <a href="{{ route('documents.verify.index') }}" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">Verify a Document →</a>
    </div>
</div>
@endsection
