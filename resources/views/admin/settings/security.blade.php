{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Security, 2FA, CAPTCHA & WAF')
@section('heading', 'Security, 2FA & CAPTCHA Providers')

@section('content')
@php
    $g = fn (string $k, $d = '') => \App\Models\Setting::getValue("security.{$k}", $d);
    $capSvc = app(\App\Services\CaptchaService::class);
    $externalProviders = \App\Services\CaptchaService::EXTERNAL_PROVIDERS;
    $enabledFormsCount = $captchas->where('is_enabled', true)->where('method', '!=', 'none')->count();
    $configuredProvidersCount = collect(array_keys($externalProviders))->filter(fn ($slug) => $capSvc->publicKey($slug) !== '' || $capSvc->hasSecretKey($slug))->count();
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('admin.settings.index') }}" class="inline-flex items-center gap-1 text-xs font-bold text-slate-500 hover:text-[#dc2626] mb-1">← Back to All Settings</a>
            <h1 class="text-xl font-black text-slate-900">🛡️ Security Policy, 2FA &amp; Universal CAPTCHA Center</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                All forms default to <strong>Disabled (None)</strong> — zero hardcoded math challenges. Activate <strong>Google reCAPTCHA</strong> or any of <strong>11 additional external CAPTCHA providers</strong> below.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs font-extrabold">
            <span class="px-3 py-1.5 rounded-full {{ $enabledFormsCount > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                {{ $enabledFormsCount }} / {{ $captchas->count() }} Forms Protected
            </span>
            <span class="px-3 py-1.5 rounded-full bg-blue-100 text-blue-800">
                {{ $configuredProvidersCount }} / {{ count($externalProviders) }} API Providers Keyed
            </span>
            <a href="{{ route('admin.settings.index', ['group' => 'security']) }}" class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 text-slate-700 hover:bg-slate-50">KDPA Settings</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.security.save') }}" class="space-y-6">
        @csrf

        {{-- 1. Password Policy & 2FA --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
                <h2 class="text-base font-extrabold text-slate-900">🔐 Password Policy</h2>
                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="font-semibold text-slate-700 block mb-1">Min Password Length</label>
                        <input type="number" min="6" max="64" name="password_min_length" value="{{ $g('password_min_length', 8) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="font-semibold text-slate-700 block mb-1">Password History (Block Reuse)</label>
                        <input type="number" min="0" max="24" name="password_history_count" value="{{ $g('password_history_count', 5) }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                </div>
                <div class="space-y-2 text-xs pt-2 border-t border-slate-100">
                    <label class="flex items-center gap-2"><input type="checkbox" name="password_require_upper" value="1" @checked($g('password_require_upper', '1') == '1')> Require at least one uppercase letter</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="password_require_number" value="1" @checked($g('password_require_number', '1') == '1')> Require at least one number</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="password_require_symbol" value="1" @checked($g('password_require_symbol', '0') == '1')> Require at least one special symbol</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="password_hibp_check" value="1" @checked($g('password_hibp_check', '0') == '1')> Check breached passwords (HIBP k-anonymity)</label>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
                <h2 class="text-base font-extrabold text-slate-900">📱 Two-Factor Auth (2FA) &amp; WAF</h2>
                <div class="space-y-2.5 text-xs">
                    <label class="flex items-center gap-2"><input type="checkbox" name="require_2fa_admin" value="1" @checked($g('require_2fa_admin', '0') == '1')> Enforce 2FA for all Admin accounts</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="require_2fa_organization" value="1" @checked($g('require_2fa_organization', $g('require_2fa_dealer', '0')) == '1')> Enforce 2FA for all organization accounts</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="2fa_allow_email_fallback" value="1" @checked($g('2fa_allow_email_fallback', '1') == '1')> Allow Email OTP fallback</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="2fa_allow_sms_fallback" value="1" @checked($g('2fa_allow_sms_fallback', '1') == '1')> Allow SMS OTP fallback</label>
                    <label class="flex items-center gap-2 pt-2 border-t border-slate-100 font-bold text-slate-800"><input type="checkbox" name="waf_enabled" value="1" @checked($g('waf_enabled', '1') == '1')> Web Application Firewall (WAF) Active</label>
                </div>
            </div>
        </div>

        {{-- 2. Per-Form CAPTCHA Matrix (All 22 Platform Forms) --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900">🤖 Per-Form CAPTCHA Matrix ({{ $captchas->count() }} Forms · {{ count($methods) }} Options)</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Covers sign-in, admin and support access, registration, password reset, contact enquiries, project briefs, service orders, billing and support requests. Everything starts <strong>OFF</strong> until enabled.
                    </p>
                </div>
                <button type="submit" name="disable_all_captcha" value="1"
                        class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-red-50 text-slate-700 hover:text-red-700 border border-slate-300 text-xs font-bold">
                    ✕ Disable on All Forms
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs">
                <span class="font-extrabold text-slate-700">⚡ Bulk Apply to All {{ $captchas->count() }} Forms:</span>
                <select name="bulk_captcha_method" class="rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white font-semibold max-w-xs">
                    <option value="">— Keep individual settings —</option>
                    @foreach($methods as $mk => $ml)
                        <option value="{{ $mk }}">{{ $ml }}</option>
                    @endforeach
                </select>
                <span class="text-slate-400">(select a provider &amp; click Save below)</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 text-slate-600 uppercase text-[10px]">
                        <tr>
                            <th class="px-3 py-2 text-left">Protected Form</th>
                            <th class="px-3 py-2 text-center">Active</th>
                            <th class="px-3 py-2 text-left">CAPTCHA Provider / Method</th>
                            <th class="px-3 py-2 text-center">Min Delay (s)</th>
                            <th class="px-3 py-2 text-center">v3 Score Threshold</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($captchas as $cf)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-3 py-2.5">
                                    <div class="font-bold text-slate-900">{{ $cf->label }}</div>
                                    <code class="text-[10px] text-slate-400">{{ $cf->form_key }}</code>
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    <input type="checkbox" name="forms[{{ $cf->id }}][is_enabled]" value="1"
                                           @checked($cf->is_enabled && $cf->method !== 'none') class="accent-emerald-600 w-4 h-4">
                                </td>
                                <td class="px-3 py-2.5">
                                    <select name="forms[{{ $cf->id }}][method]" class="rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white font-semibold w-full max-w-[290px]">
                                        @foreach($methods as $mk => $ml)
                                            <option value="{{ $mk }}" @selected($cf->method === $mk)>{{ $ml }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    <input type="number" min="1" max="30" name="forms[{{ $cf->id }}][min_submit_seconds]" value="{{ $cf->min_submit_seconds }}" class="w-16 text-center rounded-lg border border-slate-300 py-1">
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    <input type="number" step="0.05" min="0.1" max="0.95" name="forms[{{ $cf->id }}][v3_score_threshold]" value="{{ $cf->v3_score_threshold }}" class="w-16 text-center rounded-lg border border-slate-300 py-1">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- 3. External CAPTCHA Provider API Keys (Google reCAPTCHA + 11 Additional Providers — AES-256 Encrypted) --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <div>
                <h2 class="text-base font-extrabold text-slate-900">🔑 CAPTCHA Provider API Keys — Google reCAPTCHA + 11 Additional Providers</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Add API keys for whichever provider(s) you enable above. All secret keys are stored AES-256 encrypted in MySQL; leave a secret blank to keep the saved value.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 text-xs">
                @foreach($externalProviders as $slug => $meta)
                    @php
                        $siteVal = $capSvc->publicKey($slug);
                        $hasSec = $capSvc->hasSecretKey($slug);
                        $epVal = $capSvc->endpoint($slug);
                        $isReady = $siteVal !== '' && $hasSec;
                    @endphp
                    <div class="rounded-xl p-4 border {{ $isReady ? 'border-emerald-300 bg-emerald-50/30' : 'border-slate-200 bg-slate-50/70' }} space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="font-extrabold text-slate-900 leading-tight">{{ $meta['name'] }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 text-[10px] font-bold">{{ $meta['badge'] }}</span>
                                    @if($isReady)
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">✓ Configured</span>
                                    @elseif($siteVal !== '' || $hasSec)
                                        <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Partial</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full bg-white border border-slate-200 text-slate-400 text-[10px] font-semibold">Not keyed</span>
                                    @endif
                                </div>
                            </div>
                            <a href="{{ $meta['docs_url'] }}" target="_blank" rel="noopener noreferrer"
                               class="text-[10.5px] font-bold text-[#dc2626] hover:underline shrink-0">Get Keys ↗</a>
                        </div>

                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-0.5">{{ $meta['site_key_label'] }}</label>
                            <input type="text" name="providers[{{ $slug }}][site_key]" value="{{ $siteVal }}"
                                   placeholder="Paste {{ $meta['site_key_label'] }}"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-[11px]">
                        </div>

                        <div>
                            <label class="block text-[10.5px] font-bold text-slate-600 mb-0.5">
                                {{ $meta['secret_key_label'] }}
                                @if($hasSec)
                                    <span class="text-emerald-700 font-semibold">(Saved · encrypted)</span>
                                @endif
                            </label>
                            <input type="password" name="providers[{{ $slug }}][secret_key]" value="" autocomplete="new-password"
                                   placeholder="{{ $hasSec ? '•••••••• (leave blank to keep)' : 'Paste '.$meta['secret_key_label'] }}"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-[11px]">
                            @if($hasSec)
                                <label class="inline-flex items-center gap-1 mt-1 text-[10px] text-slate-500 cursor-pointer">
                                    <input type="checkbox" name="providers[{{ $slug }}][clear_secret]" value="1"> Clear saved secret
                                </label>
                            @endif
                        </div>

                        @if(!empty($meta['has_endpoint']))
                            <div>
                                <label class="block text-[10.5px] font-bold text-slate-600 mb-0.5">{{ $meta['endpoint_label'] ?? 'Endpoint URL' }}</label>
                                <input type="url" name="providers[{{ $slug }}][endpoint]" value="{{ $epVal }}"
                                       placeholder="https://..."
                                       class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-[11px]">
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="sticky bottom-3 z-20 flex justify-end">
            <button type="submit" class="px-6 py-3 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-sm shadow-lg">
                Save All Security &amp; CAPTCHA Settings →
            </button>
        </div>
    </form>

    {{-- 4. Blocked IPs & Recent WAF Events --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
            <h3 class="font-extrabold text-slate-900 text-sm">🚫 Blocked IPs ({{ $blockedIps->count() }})</h3>
            <form method="POST" action="{{ route('admin.settings.security.block-ip') }}" class="flex flex-wrap gap-2">
                @csrf
                <input type="text" name="ip_address" required placeholder="IP address" class="rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono w-36">
                <input type="text" name="reason" required placeholder="Reason" class="rounded-lg border border-slate-300 px-2.5 py-1.5 flex-1 min-w-[120px]">
                <input type="number" name="hours" placeholder="Hours" class="rounded-lg border border-slate-300 px-2 py-1.5 w-20">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-bold">Block</button>
            </form>
            <div class="divide-y divide-slate-100 max-h-56 overflow-y-auto">
                @forelse($blockedIps as $bi)
                    <div class="py-2 flex items-center justify-between gap-2">
                        <div>
                            <span class="font-mono font-bold text-slate-900">{{ $bi->ip_address }}</span>
                            <span class="text-slate-500 ml-1">{{ $bi->reason }}</span>
                        </div>
                        <form method="POST" action="{{ route('admin.settings.security.unblock-ip', $bi) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-[11px] font-bold text-red-600 hover:underline">Unblock</button>
                        </form>
                    </div>
                @empty
                    <p class="py-3 text-slate-400">No IPs blocked.</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
            <h3 class="font-extrabold text-slate-900 text-sm">🛡️ Recent WAF Blocks ({{ $wafLogs->count() }})</h3>
            <div class="divide-y divide-slate-100 max-h-64 overflow-y-auto">
                @forelse($wafLogs as $wl)
                    <div class="py-2 flex items-center justify-between gap-2">
                        <div class="truncate">
                            <span class="font-mono font-bold text-red-700">{{ $wl->rule_triggered ?? $wl->event_type ?? 'WAF' }}</span>
                            <span class="text-slate-500 ml-1">{{ $wl->ip_address }} · {{ \Illuminate\Support\Str::limit((string) ($wl->path ?? ''), 45) }}</span>
                        </div>
                        <span class="text-[10px] text-slate-400 shrink-0">{{ $wl->created_at?->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="py-3 text-slate-400">No WAF threats logged recently.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
