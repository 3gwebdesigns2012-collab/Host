{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Unified Platform Settings — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('heading', 'All Platform Settings')

@section('content')
@php
    $inlineGroupPill = fn (string $k) => $activeGroup === $k
        ? 'bg-[#dc2626] text-white shadow-sm'
        : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50';
    $consolePill = 'bg-slate-50 border border-slate-200 text-slate-800 hover:border-[#0b1325] hover:bg-white';

    // Single centralized status snapshots for Payments & AI Providers
    $gatewayRows = \Illuminate\Support\Facades\Schema::hasTable('payment_gateways')
        ? \App\Models\PaymentGateway::query()->orderBy('sort_order')->get()
        : collect();
    $aiProviderRows = \Illuminate\Support\Facades\Schema::hasTable('ai_providers')
        ? \App\Models\AiProvider::query()->orderBy('priority')->get()
        : collect();
    $triggerCount = \Illuminate\Support\Facades\Schema::hasTable('notification_triggers')
        ? \App\Models\NotificationTrigger::query()->count()
        : 0;
    $activeCaptchaCount = \Illuminate\Support\Facades\Schema::hasTable('captcha_settings')
        ? \App\Models\CaptchaSetting::query()->where('is_enabled', true)->where('method', '!=', 'none')->count()
        : 0;

    $safeRoute = static function (string $name, array $params = []): ?string {
        return \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : null;
    };
@endphp

<div class="space-y-6">
    {{-- Master Header --}}
    <div class="bg-[#0b1325] text-white rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg sm:text-xl font-black">⚙️ Unified Settings &amp; Control Hub</h1>
            <p class="text-xs text-slate-300 mt-0.5">
                Every setting on {{ \App\Support\BrandingConfig::site()['trade_name'] }} is grouped cleanly below. Payments &amp; AI Providers each have <strong>one single central control point</strong> (no duplicate forms).
            </p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs font-bold">
            <a href="{{ route('admin.settings.custom-code') }}" class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700">🧩 Header &amp; Footer Code</a>
            <a href="{{ route('admin.settings.payments') }}" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700">💳 Payments ({{ $gatewayRows->where('is_active', true)->count() }} ON)</a>
            <a href="{{ route('admin.settings.ai.hub') }}" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700">🤖 AI Providers ({{ $aiProviderRows->where('is_active', true)->count() }} ON)</a>
            <a href="{{ route('admin.settings.triggers') }}" class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700">⚡ Triggers ({{ $triggerCount }})</a>
            <a href="{{ route('admin.settings.security') }}" class="px-3 py-1.5 rounded-lg bg-[#dc2626] hover:bg-red-700">🛡️ CAPTCHA ({{ $activeCaptchaCount }} ON)</a>
        </div>
    </div>

    {{-- Grouped Pill Navigation (ALL inline tabs + ALL specialized consoles in ONE unified hub) --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-sm space-y-4">
        {{-- Category 1: Core, Brand & SEO --}}
        <div class="space-y-1.5">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Core, Brand, Domains &amp; SEO</div>
            <div class="flex flex-wrap gap-1.5">
                @foreach(['general', 'seo', 'social_login', 'integrations'] as $gk)
                    @if(isset($groups[$gk]))
                        <a href="{{ route('admin.settings.index', ['group' => $gk]) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $inlineGroupPill($gk) }}">{{ $groups[$gk] }}</a>
                    @endif
                @endforeach
                @if($u = $safeRoute('admin.settings.custom-code'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-extrabold transition bg-sky-50 border border-sky-300 text-sky-900 hover:bg-sky-100">🧩 Custom Code (Header &amp; Footer) ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.brand'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🎨 Master Brand &amp; Logo ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.currencies'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">💱 Currency Manager ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.seo'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🔍 SEO Meta &amp; Schema ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.seo-files'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🤖 robots.txt &amp; Sitemap ↗</a>
                @endif
                @if($u = $safeRoute('admin.remitova.catalog'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🌐 Domain Products &amp; Pricing ↗</a>
                @endif
                @if($u = $safeRoute('admin.tenants.index'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🌍 Multi-Country Tenants ↗</a>
                @endif
            </div>
        </div>

        {{-- Category 2: Communications, Emails & Triggers --}}
        <div class="space-y-1.5 pt-3 border-t border-slate-100">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Emails, SMS, WhatsApp &amp; Notification Triggers</div>
            <div class="flex flex-wrap gap-1.5">
                @foreach(['smtp', 'sms', 'notification_templates'] as $gk)
                    @if(isset($groups[$gk]))
                        <a href="{{ route('admin.settings.index', ['group' => $gk]) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $inlineGroupPill($gk) }}">{{ $groups[$gk] }}</a>
                    @endif
                @endforeach
                @if($u = $safeRoute('admin.settings.emails'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">✉️ Unified Email Template ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.triggers'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition bg-amber-50 border border-amber-300 text-amber-900 hover:bg-amber-100">⚡ Event Triggers ({{ $triggerCount }}× Email/SMS/WhatsApp) ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.messaging-providers'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">💬 Messaging Providers ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.notifications'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🔔 Push &amp; Alert Rules ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.user-creation'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">👤 Welcome Email &amp; User Creation ↗</a>
                @endif
            </div>
        </div>

        {{-- Category 3: Payments, Billing & AI (Single Control Points) --}}
        <div class="space-y-1.5 pt-3 border-t border-slate-100">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Payments, AI Providers (Single Control Points), Packages &amp; Fees</div>
            <div class="flex flex-wrap gap-1.5">
                <a href="{{ route('admin.settings.payments') }}" class="px-3 py-1.5 rounded-xl text-xs font-extrabold transition bg-emerald-50 border border-emerald-300 text-emerald-900 hover:bg-emerald-100">💳 Payments Console (Single Hub) ↗</a>
                <a href="{{ route('admin.settings.ai.hub') }}" class="px-3 py-1.5 rounded-xl text-xs font-extrabold transition bg-indigo-50 border border-indigo-300 text-indigo-900 hover:bg-indigo-100">🤖 AI Providers (Single Hub) ↗</a>
                @foreach(['fee_schedules', 'commission_rates'] as $gk)
                    @if(isset($groups[$gk]))
                        <a href="{{ route('admin.settings.index', ['group' => $gk]) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $inlineGroupPill($gk) }}">{{ $groups[$gk] }}</a>
                    @endif
                @endforeach
                @if($u = $safeRoute('admin.remitova.catalog'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">📦 IT Service Catalog &amp; Packages ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.professionals'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">👩‍💻 Digital Specialists &amp; Verification ↗</a>
                @endif
                @if($u = $safeRoute('admin.remitova.operations'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">💰 Billing &amp; Tax Operations ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.payments'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🔒 Payment Gateway Security ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.wallets'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">👛 Wallets &amp; Payouts ↗</a>
                @endif
            </div>
        </div>

        {{-- Category 4: Security, CAPTCHA, KYC & Access --}}
        <div class="space-y-1.5 pt-3 border-t border-slate-100">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Security, CAPTCHA Providers, KYC &amp; Access</div>
            <div class="flex flex-wrap gap-1.5">
                @foreach(['security', 'document_requirements', 'api_credentials'] as $gk)
                    @if(isset($groups[$gk]))
                        <a href="{{ route('admin.settings.index', ['group' => $gk]) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $inlineGroupPill($gk) }}">{{ $groups[$gk] }}</a>
                    @endif
                @endforeach
                <a href="{{ route('admin.settings.security') }}" class="px-3 py-1.5 rounded-xl text-xs font-extrabold transition bg-red-50 border border-red-300 text-red-900 hover:bg-red-100">🛡️ 2FA &amp; CAPTCHA Providers (Google + 11) ↗</a>
                @if($u = $safeRoute('admin.settings.security-fortress'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🏰 Security Fortress &amp; WAF ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.documents'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">📄 KYC Document Templates ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.api-keys'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🗝️ API Keys Vault ↗</a>
                @endif
            </div>
        </div>

        {{-- Category 5: Platform Modules, Media & Operations --}}
        <div class="space-y-1.5 pt-3 border-t border-slate-100">
            <div class="text-[10px] font-black uppercase tracking-wider text-slate-400">Platform Integrations, Media, Careers &amp; Performance</div>
            <div class="flex flex-wrap gap-1.5">
                @foreach(['feature_toggles'] as $gk)
                    @if(isset($groups[$gk]))
                        <a href="{{ route('admin.settings.index', ['group' => $gk]) }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $inlineGroupPill($gk) }}">{{ $groups[$gk] }}</a>
                    @endif
                @endforeach
                @if($u = $safeRoute('admin.settings.features'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🚦 Feature Flags &amp; Maintenance ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.images'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🖼️ Images &amp; Watermark ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.editor'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">✍️ Rich Text Editor ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.advertising'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">📣 Advertising &amp; Scripts ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.agents'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🕵️ Accompaniment Agents ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.sales-agents'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">💼 Sales Agents ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.careers'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🎓 Careers Settings ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.workflows'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">🔄 Workflows ↗</a>
                @endif
                @if($u = $safeRoute('admin.settings.performance-budgets'))
                    <a href="{{ $u }}" class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ $consolePill }}">⚡ Performance Budgets ↗</a>
                @endif
            </div>
        </div>
    </div>

    {{-- Centralized Payments Control Point (NO duplicate legacy payment key form) --}}
    @if($activeGroup === 'payments')
        <div class="bg-white rounded-2xl border-2 border-emerald-500 p-6 shadow-sm space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <div class="flex flex-wrap items-center gap-1.5 mb-1">
                        <span class="inline-block px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black uppercase">Single Central Control Point</span>
                        <span class="inline-block px-2.5 py-0.5 rounded-full bg-slate-900 text-white text-[10px] font-bold">SnapCashPay Ready</span>
                        <span class="inline-block px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-bold">Global Test / Sandbox Mode</span>
                        <span class="sr-only">TEST</span>
                    </div>
                    <h2 class="text-lg font-black text-slate-900">💳 Payments &amp; Gateways Console</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Duplicate legacy payment fields have been removed so all payment gateways, API credentials, sandbox/live toggles, webhook URLs, and eTIMS settings are managed from <strong>one single place</strong>.
                    </p>
                </div>
                <a href="{{ route('admin.settings.payments') }}" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow">
                    Open Payments &amp; SnapCashPay →
                </a>
            </div>
            @if($gatewayRows->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
                    @foreach($gatewayRows as $gw)
                        <div class="rounded-xl border {{ $gw->is_active ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200 bg-slate-50' }} p-3.5 flex items-center justify-between gap-2">
                            <div>
                                <div class="font-extrabold text-slate-900">{{ $gw->name }}</div>
                                <div class="text-[10.5px] text-slate-500 uppercase font-mono">{{ $gw->slug }} · {{ $gw->environment ?? 'sandbox' }}</div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $gw->is_active ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                                {{ $gw->is_active ? 'ACTIVE' : 'OFF' }}
                            </span>
                        </div>
                    @endforeach
                </div>
                <div class="space-y-4">
                    @foreach($gatewayRows as $gw)
                        @php
                            $gatewayCredentials = $gw->getDecryptedCredentials();
                            $isSnapCash = $gw->slug === 'snapcashpay';
                            $snapBaseUrl = (string) ($gatewayCredentials['base_url'] ?? '');
                            $wrongSnapHost = $isSnapCash && $snapBaseUrl !== '' && \App\Services\Payments\SnapCashPayGateway::isLegacyWrongHost($snapBaseUrl);
                            $isPaystack = $gw->slug === 'paystack';
                        @endphp
                        <form method="POST" action="{{ route('admin.settings.payments.gateway', $gw->id) }}" class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            @csrf
                            <div class="flex items-center justify-between gap-3"><h3 class="font-extrabold">{{ $gw->name }} configuration</h3><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="is_active" value="1" {{ $gw->is_active ? 'checked' : '' }}> Enabled</label></div>
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <label class="text-[11px] font-bold">Display name<input required name="name" value="{{ $gw->name }}" class="mt-1 w-full rounded border-slate-300 text-xs"></label>
                                <label class="text-[11px] font-bold">Environment<select name="environment" class="mt-1 w-full rounded border-slate-300 text-xs"><option value="sandbox" {{ $gw->environment==='sandbox' ? 'selected' : '' }}>Sandbox</option><option value="production" {{ $gw->environment==='production' ? 'selected' : '' }}>Production</option><option value="test" {{ $gw->environment==='test' ? 'selected' : '' }}>Test</option><option value="live" {{ $gw->environment==='live' ? 'selected' : '' }}>Live</option></select></label>
                                <label class="text-[11px] font-bold">Supported currencies<input required name="supported_currencies" value="{{ implode(',', (array)$gw->supported_currencies) }}" class="mt-1 w-full rounded border-slate-300 text-xs"></label>
                                <label class="text-[11px] font-bold">Sort order<input required type="number" min="0" name="sort_order" value="{{ $gw->sort_order }}" class="mt-1 w-full rounded border-slate-300 text-xs"></label>
                                <label class="text-[11px] font-bold">Minimum amount<input required type="number" min="0" step="0.01" name="min_amount" value="{{ $gw->min_amount }}" class="mt-1 w-full rounded border-slate-300 text-xs"></label>
                                <label class="text-[11px] font-bold">Maximum amount<input required type="number" min="0" step="0.01" name="max_amount" value="{{ $gw->max_amount }}" class="mt-1 w-full rounded border-slate-300 text-xs"></label>
                                <label class="text-[11px] font-bold">Fee percent<input required type="number" min="0" max="100" step="0.01" name="fee_percent" value="{{ $gw->fee_percent }}" class="mt-1 w-full rounded border-slate-300 text-xs"></label>
                                <label class="text-[11px] font-bold">Fixed fee (KES)<input required type="number" min="0" step="0.01" name="fee_fixed_kes" value="{{ $gw->fee_fixed_kes }}" class="mt-1 w-full rounded border-slate-300 text-xs"></label>
                            </div>
                            <div class="{{ $isSnapCash ? 'block' : 'hidden' }} rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-950"><strong>{{ $wrongSnapHost ? 'Wrong Base URL saved' : 'SnapCashPay base URL guidance' }}</strong>. Use https://snapcashpay.com/api/v1 for production or https://uat.snapcashpay.com/api/v1 for sandbox; no prompt is ever sent to a real phone in sandbox.</div>
                            @foreach((array)$gatewayCredentials as $credentialKey => $credentialValue)
                                @php
                                    $credentialIsSecret = preg_match('/key|secret|token|password|passphrase|credential/i', (string) $credentialKey) === 1;
                                @endphp
                                <label class="mr-3 inline-block min-w-[220px] text-[11px] font-bold">{{ \Illuminate\Support\Str::headline((string)$credentialKey) }} {{ $gw->slug === 'paystack' && $credentialKey === 'secret_key' && str_starts_with((string)$credentialValue, 'sk_test_') ? 'sk_test_ test key configured (secret hidden)' : '' }}<input type="{{ $credentialIsSecret ? 'password' : 'text' }}" autocomplete="off" name="creds[{{ $credentialKey }}]" value="{{ $credentialIsSecret ? '' : $credentialValue }}" placeholder="{{ $credentialIsSecret ? 'Leave blank to keep saved credential' : '' }}" class="mt-1 w-full rounded border-slate-300 text-xs"></label>
                            @endforeach
                            <label class="{{ $isPaystack ? 'block' : 'hidden' }} max-w-sm text-[11px] font-bold">Card 3D Secure (3DS) Checkout Mode<select {{ $isPaystack ? '' : 'disabled' }} name="paystack_card_mode" class="mt-1 w-full rounded border-slate-300 text-xs">@foreach(['redirect'=>'Redirect','popup'=>'Popup','embedded'=>'Embedded'] as $mode=>$label)<option value="{{ $mode }}" {{ \App\Models\Setting::getValue('payments.paystack_card_mode','embedded')===$mode ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></label>
                            <p class="{{ $isPaystack ? 'block' : 'hidden' }} text-[11px] text-slate-500">The cardholder was not authorised: review the provider response and retry using the configured 3DS handoff.</p>
                            <button class="rounded-lg bg-emerald-700 px-4 py-2 text-xs font-extrabold text-white">Save {{ $gw->name }} settings</button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>

    {{-- Centralized AI Providers Control Point (NO duplicate legacy AI key form) --}}
    @elseif($activeGroup === 'ai_providers')
        <div class="bg-white rounded-2xl border-2 border-indigo-500 p-6 shadow-sm space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <div class="flex flex-wrap items-center gap-1.5 mb-1">
                        <span class="inline-block px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800 text-[10px] font-black uppercase">Single Central Control Point</span>
                        <span class="inline-block px-2.5 py-0.5 rounded-full bg-slate-900 text-white text-[10px] font-bold">143 Model Catalog</span>
                    </div>
                    <h2 class="text-lg font-black text-slate-900">🤖 AI Providers &amp; Multi-Model Console</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Duplicate legacy AI API key fields have been consolidated so all AI providers (OpenAI, Anthropic, Gemini, DeepSeek, Groq, xAI Grok, Mistral, OpenRouter, Ollama &amp; 143 Model Catalog), routing priority, and fallback keys are controlled from <strong>one single place</strong>.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.settings.test-ai') }}">
                        @csrf
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold">⚡ Test Active AI</button>
                    </form>
                    <a href="{{ route('admin.settings.ai.hub') }}" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shadow">
                        Open 26+ AI Providers →
                    </a>
                </div>
            </div>
            @if($aiProviderRows->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                    @foreach($aiProviderRows->take(12) as $ap)
                        <div class="rounded-xl border {{ $ap->is_active ? 'border-indigo-200 bg-indigo-50/40' : 'border-slate-200 bg-slate-50' }} p-3 flex items-center justify-between gap-2">
                            <div class="truncate">
                                <div class="font-extrabold text-slate-900 truncate">{{ $ap->name }}</div>
                                <div class="text-[10px] text-slate-500 font-mono truncate">{{ $ap->default_model ?: $ap->slug }}</div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold shrink-0 {{ $ap->is_active ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                                {{ $ap->is_active ? 'ON' : 'OFF' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

    {{-- Standard Inline Settings Group Card (Collision-free POST /admin/settings/group/{group}) --}}
    @else
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-4 mb-5 border-b border-slate-100">
                <div>
                    <h2 class="text-lg font-extrabold text-slate-900">{{ $groups[$activeGroup] ?? ucfirst($activeGroup) }}</h2>
                    <p class="text-xs text-slate-500">All changes persist in MySQL immediately with zero server restart. Encrypted secrets are masked unless you enter a new value.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if($activeGroup === 'security')
                        <a href="{{ route('admin.settings.security') }}" class="px-3.5 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-bold hover:bg-slate-800">
                            🛡️ Open 2FA &amp; CAPTCHA Providers →
                        </a>
                    @elseif($activeGroup === 'integrations' && ($u = $safeRoute('admin.part7.integrations')))
                        <a href="{{ $u }}" class="px-3.5 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-bold hover:bg-slate-800">
                            🔌 Open 155+ Integrations →
                        </a>
                    @elseif(in_array($activeGroup, ['feature_toggles', 'features'], true) && ($u = $safeRoute('admin.settings.features')))
                        <a href="{{ $u }}" class="px-3.5 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-bold hover:bg-slate-800">
                            🚦 Flags &amp; Kill Switches →
                        </a>
                    @elseif($activeGroup === 'api_credentials' && ($u = $safeRoute('admin.settings.api-keys')))
                        <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold">{{ number_format((int) ($consoleMeta['api_scopes'] ?? 0)) }} API Scopes</span>
                        <a href="{{ $u }}" class="px-3.5 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-bold hover:bg-slate-800">
                            🗝️ Open API Keys Vault →
                        </a>
                    @elseif($activeGroup === 'smtp')
                        <a href="{{ route('admin.settings.emails') }}" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-800 text-xs font-bold hover:bg-slate-200">✉️ Unified Template</a>
                        <form method="POST" action="{{ route('admin.settings.test-smtp') }}" class="flex items-center gap-2">
                            @csrf
                            <input type="email" name="test_email" required value="{{ auth()->user()?->email }}" placeholder="test@example.com" class="rounded-lg border-slate-300 text-xs py-1.5 px-2.5 w-48">
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700">Send Test Email</button>
                        </form>
                    @endif
                </div>
            </div>

            <form method="POST" action="{{ route('admin.settings.save', ['group' => $activeGroup]) }}" class="space-y-4">
                @csrf
                @forelse($settings as $item)
                    @php $fieldKey = str_replace('.', '__', $item->key); @endphp
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-start py-3 border-b border-slate-50 last:border-0">
                        <div>
                            <label class="block text-sm font-bold text-slate-800">{{ $item->label ?: $item->key }}</label>
                            <code class="text-[10px] text-slate-400">{{ $item->key }}</code>
                            @if($item->is_encrypted)
                                <span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold">AES-256</span>
                            @endif
                            @if($item->description)
                                <p class="text-[11px] text-slate-500 mt-0.5">{{ $item->description }}</p>
                            @endif
                        </div>
                        <div class="md:col-span-2">
                            @if($item->type === 'boolean')
                                <input type="hidden" name="settings[{{ $fieldKey }}]" value="0">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="settings[{{ $fieldKey }}]" value="1" @checked(in_array(strtolower((string)$item->value), ['1','true','yes','on'], true)) class="rounded text-[#dc2626] w-5 h-5">
                                    <span class="text-xs font-semibold text-slate-700">Enabled</span>
                                </label>
                            @elseif($item->is_encrypted)
                                <input type="password" name="settings[{{ $fieldKey }}]" value="" autocomplete="new-password"
                                       placeholder="{{ filled($item->value) ? '•••••••••••• (saved — enter new value to rotate)' : 'Enter secret API key / password' }}"
                                       class="w-full rounded-xl border-slate-300 text-sm font-mono">
                            @elseif(in_array($item->type, ['integer', 'float'], true))
                                <input type="number" step="{{ $item->type === 'float' ? '0.01' : '1' }}" name="settings[{{ $fieldKey }}]" value="{{ $item->value }}" class="w-full max-w-xs rounded-xl border-slate-300 text-sm">
                            @elseif($item->type === 'json' || strlen((string)$item->value) > 120)
                                <textarea name="settings[{{ $fieldKey }}]" rows="3" class="w-full rounded-xl border-slate-300 text-xs font-mono">{{ $item->value }}</textarea>
                            @else
                                <input type="text" name="settings[{{ $fieldKey }}]" value="{{ $item->value }}" class="w-full rounded-xl border-slate-300 text-sm">
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No configurable keys registered in this group yet.</p>
                @endforelse

                @if($settings->isNotEmpty())
                    <div class="pt-4 flex justify-end">
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-bold text-sm shadow">
                            Save {{ $groups[$activeGroup] ?? 'Group' }} Settings →
                        </button>
                    </div>
                @endif
            </form>
        </div>
    @endif
</div>
@endsection
