{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Security Fortress, WAF & Audit Chain')
@section('heading', 'Part 11 Security Fortress — Per-Tenant Policies, WAF & Immutable SHA-256 Audit Logs')
@section('content')
<div class="space-y-6 text-xs">
    <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('admin.settings.security-fortress') }}" class="flex items-center gap-2">
            <label class="font-extrabold">Tenant:</label>
            <select name="tenant_id" onchange="this.form.submit()" class="px-3 py-2 rounded-lg border border-slate-300 font-bold">
                @foreach($tenants as $t)
                    <option value="{{ $t->id }}" {{ $tid === (int) $t->id ? 'selected' : '' }}>{{ $t->name }} ({{ $t->country_code }})</option>
                @endforeach
            </select>
        </form>
        <div class="flex flex-wrap items-center gap-2">
            <span class="px-3 py-1.5 rounded-full font-black {{ $chainStatus['valid'] ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">
                {{ $chainStatus['valid'] ? '✓ SHA-256 Audit Chain INTACT ('.$chainStatus['checked'].' entries)' : '⚠ Chain Broken at #'.$chainStatus['broken_id'] }}
            </span>
            <a href="{{ route('admin.settings.security-fortress.export') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-bold">Export Audit CSV</a>
            <a href="{{ route('trust.center') }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-slate-100 font-bold">Public Trust Center ↗</a>
        </div>
    </div>

    <!-- Per-Tenant Security & Rate-Limit Policy -->
    <form method="POST" action="{{ route('admin.settings.security-fortress.policy') }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-4">
        @csrf
        <input type="hidden" name="tenant_id" value="{{ $tid }}">
        <h2 class="text-base font-black text-slate-900">Per-Tenant Hardening, Auth &amp; Rate-Limit Policy ({{ $compliance->primary_law_code ?? 'KDPA' }})</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div><label class="font-bold block mb-1">Password Hash Driver</label><select name="password_hash_driver" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"><option value="bcrypt" {{ $policy->password_hash_driver === 'bcrypt' ? 'selected' : '' }}>bcrypt</option><option value="argon2id" {{ $policy->password_hash_driver === 'argon2id' ? 'selected' : '' }}>argon2id</option></select></div>
            <div><label class="font-bold block mb-1">Bcrypt Cost (10–15)</label><input type="number" name="bcrypt_cost" value="{{ $policy->bcrypt_cost }}" min="10" max="15" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Session Lifetime (min)</label><input type="number" name="session_lifetime_minutes" value="{{ $policy->session_lifetime_minutes }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Cookie SameSite</label><select name="session_samesite" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"><option value="lax" {{ $policy->session_samesite === 'lax' ? 'selected' : '' }}>Lax</option><option value="strict" {{ $policy->session_samesite === 'strict' ? 'selected' : '' }}>Strict</option><option value="none" {{ $policy->session_samesite === 'none' ? 'selected' : '' }}>None</option></select></div>
            <div><label class="font-bold block mb-1">Login / min</label><input type="number" name="login_throttle_per_min" value="{{ $policy->login_throttle_per_min }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Register / min</label><input type="number" name="register_throttle_per_min" value="{{ $policy->register_throttle_per_min }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">OTP / min</label><input type="number" name="otp_throttle_per_min" value="{{ $policy->otp_throttle_per_min }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">API / min</label><input type="number" name="api_throttle_per_min" value="{{ $policy->api_throttle_per_min }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Search / min</label><input type="number" name="search_throttle_per_min" value="{{ $policy->search_throttle_per_min }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Payment / min</label><input type="number" name="payment_throttle_per_min" value="{{ $policy->payment_throttle_per_min }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max Sessions</label><input type="number" name="max_concurrent_sessions" value="{{ $policy->max_concurrent_sessions }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Lockout Max / Cooldown</label><div class="flex gap-1"><input type="number" name="lockout_max_attempts" value="{{ $policy->lockout_max_attempts }}" class="w-1/2 px-2 py-2 rounded-lg border border-slate-300"><input type="number" name="lockout_cooldown_minutes" value="{{ $policy->lockout_cooldown_minutes }}" class="w-1/2 px-2 py-2 rounded-lg border border-slate-300"></div></div>
            <div><label class="font-bold block mb-1">CSP Mode</label><select name="csp_mode" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"><option value="report_only" {{ $policy->csp_mode === 'report_only' ? 'selected' : '' }}>Report-Only</option><option value="enforce" {{ $policy->csp_mode === 'enforce' ? 'selected' : '' }}>Enforce</option><option value="off" {{ $policy->csp_mode === 'off' ? 'selected' : '' }}>Off</option></select></div>
            <div><label class="font-bold block mb-1">Audit Retention (yrs)</label><input type="number" name="audit_retention_years" value="{{ $policy->audit_retention_years }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div class="col-span-2"><label class="font-bold block mb-1">Security Contact Email</label><input type="email" name="security_contact_email" value="{{ $policy->security_contact_email }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div><label class="font-bold block mb-1">Admin IP Allowlist (CSV, empty = any)</label><input type="text" name="admin_ip_allowlist" value="{{ implode(',', (array) ($policy->admin_ip_allowlist_json ?? [])) }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300 font-mono"></div>
            <div><label class="font-bold block mb-1">Blocked Countries (ISO CSV)</label><input type="text" name="blocked_countries" value="{{ implode(',', (array) ($policy->blocked_countries_json ?? [])) }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300 font-mono"></div>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 py-2 border-y border-slate-100">
            @foreach([
                ['enforce_admin_2fa', 'Enforce Admin 2FA'],
                ['require_2fa_sensitive_actions', '2FA on Sensitive Actions'],
                ['waf_enabled', 'WAF Rules Active'],
                ['pii_column_encryption', 'PII AES-256 Encryption'],
                ['strip_image_exif', 'Strip Image EXIF'],
                ['sanitize_pdf_svg_uploads', 'Sanitize PDF/SVG'],
                ['escape_csv_formulas', 'Escape CSV Formulas'],
                ['ssrf_url_guard', 'SSRF URL Guard'],
                ['hsts_preload', 'HSTS Preload'],
                ['session_encrypt', 'Encrypted Sessions'],
                ['notify_new_device_login', 'New Device Email Alert'],
                ['kyc_strict_mode', 'Strict KYC Mode'],
            ] as [$k, $lbl])
                <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="{{ $k }}" value="1" {{ $policy->$k ? 'checked' : '' }}> {{ $lbl }}</label>
            @endforeach
        </div>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-extrabold">Save Security Policy</button>
    </form>

    <!-- WAF Custom Rules -->
    <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
        <h2 class="text-base font-black text-slate-900">🛡️ OWASP WAF Rules ({{ $wafRules->count() }})</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full text-[11px]">
                <thead class="bg-slate-100"><tr><th class="px-2.5 py-2 text-left">Code</th><th class="px-2.5 py-2 text-left">Name</th><th class="px-2.5 py-2 text-left">Category</th><th class="px-2.5 py-2 text-left">Action</th><th class="px-2.5 py-2 text-left">Severity</th><th class="px-2.5 py-2 text-left">Pattern</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($wafRules as $wr)
                        <tr>
                            <td class="px-2.5 py-1.5 font-mono font-bold">{{ $wr->code }}</td>
                            <td class="px-2.5 py-1.5">{{ $wr->name }}</td>
                            <td class="px-2.5 py-1.5 uppercase">{{ $wr->category }}</td>
                            <td class="px-2.5 py-1.5 font-bold">{{ $wr->action }}</td>
                            <td class="px-2.5 py-1.5">{{ $wr->severity }}</td>
                            <td class="px-2.5 py-1.5 font-mono text-slate-500 max-w-xs truncate">{{ $wr->pattern }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <form method="POST" action="{{ route('admin.settings.security-fortress.waf') }}" class="grid grid-cols-1 md:grid-cols-7 gap-2 pt-2 border-t border-slate-100">
            @csrf
            <input type="hidden" name="tenant_id" value="{{ $tid }}">
            <input type="text" name="code" required placeholder="WAF-CUST-01" class="px-2 py-1.5 rounded border border-slate-300 font-mono">
            <input type="text" name="name" required placeholder="Rule Name" class="px-2 py-1.5 rounded border border-slate-300">
            <select name="category" class="px-2 py-1.5 rounded border border-slate-300"><option value="custom">Custom</option><option value="sqli">SQLi</option><option value="xss">XSS</option><option value="bot">Bot</option><option value="lfi">LFI</option></select>
            <select name="target_field" class="px-2 py-1.5 rounded border border-slate-300"><option value="any">Any</option><option value="uri">URI</option><option value="query">Query</option><option value="user_agent">User-Agent</option></select>
            <input type="text" name="pattern" required placeholder="/badpattern/i" class="px-2 py-1.5 rounded border border-slate-300 font-mono">
            <select name="action" class="px-2 py-1.5 rounded border border-slate-300"><option value="block">Block</option><option value="challenge">Challenge</option><option value="log">Log</option></select>
            <input type="hidden" name="severity" value="high">
            <button type="submit" class="px-3 py-1.5 rounded bg-slate-900 text-white font-bold">+ Save Rule</button>
        </form>
    </div>

    <!-- Immutable SHA-256 Audit Logs -->
    <div class="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
        <div class="px-4 py-3 font-extrabold text-slate-900 border-b border-slate-100">🔐 Immutable Append-Only SHA-256 Security Audit Log (Latest 50)</div>
        <table class="min-w-full text-[11px]">
            <thead class="bg-slate-900 text-white"><tr><th class="px-3 py-2 text-left">#</th><th class="px-3 py-2 text-left">Event</th><th class="px-3 py-2 text-left">Severity</th><th class="px-3 py-2 text-left">Target</th><th class="px-3 py-2 text-left">IP</th><th class="px-3 py-2 text-left">Entry Hash (SHA-256)</th><th class="px-3 py-2 text-left">At</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($auditLogs as $log)
                    <tr>
                        <td class="px-3 py-1.5 font-mono">{{ $log->id }}</td>
                        <td class="px-3 py-1.5 font-bold">{{ $log->event }}</td>
                        <td class="px-3 py-1.5 uppercase">{{ $log->severity }}</td>
                        <td class="px-3 py-1.5 font-mono">{{ $log->target_type }}:{{ $log->target_id }}</td>
                        <td class="px-3 py-1.5 font-mono">{{ $log->ip_address }}</td>
                        <td class="px-3 py-1.5 font-mono text-[10px] text-emerald-700">{{ substr($log->entry_hash, 0, 20) }}…</td>
                        <td class="px-3 py-1.5 whitespace-nowrap">{{ optional($log->created_at)->format('M d H:i:s') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
