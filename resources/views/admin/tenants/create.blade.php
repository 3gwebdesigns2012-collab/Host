{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', '13-Step Tenant Onboarding Wizard')
@section('content')
@php
    $countryPayload = $countries->mapWithKeys(fn ($c) => [$c->code => [
        'code' => $c->code,
        'name' => $c->name,
        'slug' => \Illuminate\Support\Str::slug($c->name),
        'flag' => $c->flag_emoji,
        'bloc' => $c->region_bloc,
        'currency_code' => $c->currency_code,
        'currency_name' => $c->currency_name,
        'currency_symbol' => $c->currency_symbol,
        'fx' => (float) $c->exchange_rate_to_usd,
        'timezone' => $c->timezone,
        'language' => $c->default_language,
        'languages' => array_values(array_map(fn ($l) => is_array($l) ? ($l['code'] ?? 'en') : (string) $l, (array) ($c->languages_json ?? ['en']))),
        'gateways' => (array) ($c->payment_gateways_json ?? ['paystack', 'stripe', 'bank_transfer']),
        'kyc' => ['National ID or Passport', 'Business registration certificate (if applicable)', 'Tax registration details (if applicable)'],
        'phone_code' => $c->phone_code,
        'colors' => (array) ($c->flag_colors_json ?? ['#0b1325', '#15803d', '#dc2626']),
        'domain' => $c->suggested_domain ?: ('digital.'.strtolower($c->code)),
        'law' => $c->data_protection_law,
        'authority' => $c->tax_authority_name,
        'rtl' => (bool) $c->is_rtl,
    ]])->all();

    $steps = [
        1 => 'Country',
        2 => 'Basic Info',
        3 => 'DNS Setup',
        4 => 'SSL',
        5 => 'Branding',
        6 => 'Currency',
        7 => 'Payments',
        8 => 'Languages',
        9 => 'KYC Rules',
        10 => 'Legal Pages',
        11 => 'Seed Data',
        12 => 'Review',
        13 => 'Launch',
    ];
@endphp

<div class="max-w-5xl mx-auto space-y-5 text-xs"
     x-data="{
        step: 1,
        countries: @js($countryPayload),
        form: {
            country_code: '{{ old('country_code', 'UG') }}',
            name: '{{ old('name', 'Uganda Digital Services') }}',
            slug: '{{ old('slug', 'uganda') }}',
            primary_domain: '{{ old('primary_domain', 'uganda-digital.ug') }}',
            additional_domains: '{{ old('additional_domains', '') }}',
            status: '{{ old('status', 'active') }}',
            subscription_plan: '{{ old('subscription_plan', 'default') }}',
            timezone: '{{ old('timezone', 'Africa/Kampala') }}',
            default_locale: '{{ old('default_locale', 'en') }}',
            default_currency: '{{ old('default_currency', 'UGX') }}',
            currency_name: '{{ old('currency_name', 'Ugandan Shilling') }}',
            currency_symbol: '{{ old('currency_symbol', 'UGX') }}',
            exchange_rate_to_usd: '{{ old('exchange_rate_to_usd', '3700') }}',
            brand_name: '{{ old('brand_name', 'Uganda Digital Services') }}',
            tagline: '{{ old('tagline', 'Digital services built for what’s next') }}',
            primary_color: '{{ old('primary_color', '#0b1325') }}',
            secondary_color: '{{ old('secondary_color', '#fcdc04') }}',
            accent_color: '{{ old('accent_color', '#d90000') }}',
            font_family: '{{ old('font_family', 'Plus Jakarta Sans') }}',
            support_email: '{{ old('support_email', 'support@uganda-digital.ug') }}',
            support_phone: '{{ old('support_phone', '+256 700 000 000') }}',
            whatsapp_number: '{{ old('whatsapp_number', '+256700000000') }}',
            sms_sender_id: '{{ old('sms_sender_id', 'UGDIGITAL') }}',
            ssl_mode: 'auto',
            mark_dns_verified: true,
            seed_sample_data: true,
            clone_from_tenant_id: '',
            admin_name: '',
            admin_email: '',
            kyc_docs: 'National ID (NIN)\nTIN\nURSB Certificate',
            gateways: ['mtn_momo', 'airtel_money', 'flutterwave', 'bank_transfer'],
            languages: ['en', 'sw', 'lg'],
            law: 'Data Protection and Privacy Act 2019',
            authority: 'Ministry of Works & Transport / URA'
        },
        pickCountry(code) {
            const c = this.countries[code];
            if (!c) return;
            this.form.country_code = c.code;
            this.form.name = c.name + ' Digital Services';
            this.form.slug = c.slug;
            this.form.primary_domain = c.domain;
            this.form.timezone = c.timezone;
            this.form.default_locale = c.language;
            this.form.default_currency = c.currency_code;
            this.form.currency_name = c.currency_name;
            this.form.currency_symbol = c.currency_symbol;
            this.form.exchange_rate_to_usd = c.fx;
            this.form.brand_name = c.name + ' Digital Services';
            this.form.tagline = 'Digital services built for what’s next';
            this.form.primary_color = c.colors[0] || '#0b1325';
            this.form.secondary_color = c.colors[1] || '#15803d';
            this.form.accent_color = c.colors[2] || '#dc2626';
            this.form.support_email = 'support@' + c.domain;
            this.form.support_phone = c.phone_code + ' 700 000 000';
            this.form.whatsapp_number = c.phone_code.replace(/\s+/g,'') + '700000000';
            this.form.sms_sender_id = (c.code + 'DIGITAL').slice(0, 11);
            this.form.kyc_docs = (c.kyc || []).join('\n');
            this.form.gateways = [...(c.gateways || [])];
            this.form.languages = [...(c.languages || ['en'])];
            this.form.law = c.law || '';
            this.form.authority = c.authority || '';
        }
     }">

    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <a href="{{ route('admin.tenants.index') }}" class="text-slate-500 hover:text-slate-900 font-bold">← Back to Global Tenants</a>
            <h1 class="text-2xl font-black text-slate-900 mt-1">🚀 13-Step Country Tenant Onboarding Wizard</h1>
        </div>
        <div class="px-3 py-1.5 rounded-full bg-[#0b1325] text-white font-black">Step <span x-text="step"></span> / 13</div>
    </div>

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-900 p-4 rounded-2xl">
            <div class="font-black mb-1">Please fix the following errors:</div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Step Pills --}}
    <div class="bg-white border border-slate-200 rounded-2xl p-3 flex flex-wrap gap-1.5">
        @foreach($steps as $num => $label)
            <button type="button" @click="step = {{ $num }}"
                    :class="step === {{ $num }} ? 'bg-[#dc2626] text-white shadow-sm' : (step > {{ $num }} ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-50 text-slate-600 border-slate-200')"
                    class="px-2.5 py-1.5 rounded-lg border font-extrabold text-[10px] transition">
                {{ $num }}. {{ $label }}
            </button>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.tenants.store') }}" class="bg-white border border-slate-200 rounded-3xl p-6 sm:p-8 shadow-sm space-y-6">
        @csrf

        {{-- STEP 1: Country Selection --}}
        <div x-show="step === 1" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 1: Select Target Country (22 African Markets Pre-Configured)</h2>
            <p class="text-slate-500">Selecting a country automatically populates currency, FX rate, flag colors, local payment gateways, languages, KYC ID rules, data protection law &amp; timezone.</p>
            <input type="hidden" name="country_code" :value="form.country_code">
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
                @foreach($countries as $c)
                    <button type="button" @click="pickCountry('{{ $c->code }}')"
                            :class="form.country_code === '{{ $c->code }}' ? 'border-[#dc2626] ring-2 ring-red-100 bg-red-50/40' : 'border-slate-200 hover:border-slate-400 bg-white'"
                            class="border rounded-2xl p-3 text-left transition">
                        <div class="flex items-center justify-between">
                            <span class="text-xl">{{ $c->flag_emoji }}</span>
                            <span class="text-[9px] font-black uppercase px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">{{ $c->region_bloc }}</span>
                        </div>
                        <div class="font-black text-slate-900 mt-1">{{ $c->name }}</div>
                        <div class="text-[10px] text-slate-500">{{ $c->currency_code }} · {{ $c->phone_code }}</div>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- STEP 2: Basic Info & Clone --}}
        <div x-show="step === 2" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 2: Workspace Details &amp; Primary Domain</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Workspace Name *</label>
                    <input type="text" name="name" x-model="form.name" required class="w-full border border-slate-300 rounded-xl px-3 py-2.5">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">URL Slug * (used for webhooks &amp; /slug fallback)</label>
                    <input type="text" name="slug" x-model="form.slug" required class="w-full border border-slate-300 rounded-xl px-3 py-2.5 font-mono">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Primary Domain * (no https://)</label>
                    <input type="text" name="primary_domain" x-model="form.primary_domain" required class="w-full border border-slate-300 rounded-xl px-3 py-2.5 font-mono">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Additional Alias Domains (comma-separated)</label>
                    <input type="text" name="additional_domains" x-model="form.additional_domains" placeholder="digital.example.ug, services.example.ug" class="w-full border border-slate-300 rounded-xl px-3 py-2.5 font-mono">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Initial Status</label>
                    <select name="status" x-model="form.status" class="w-full border border-slate-300 rounded-xl px-3 py-2.5">
                        <option value="active">Active (Live immediately)</option>
                        <option value="coming_soon">Coming Soon (Branded launch page)</option>
                        <option value="inactive">Inactive (Admin preview only)</option>
                        <option value="maintenance">Maintenance Mode</option>
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Subscription Plan</label>
                    <select name="subscription_plan" x-model="form.subscription_plan" class="w-full border border-slate-300 rounded-xl px-3 py-2.5">
                        <option value="default">Default Network Plan</option>
                        <option value="enterprise">Enterprise White-Label</option>
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Timezone</label>
                    <input type="text" name="timezone" x-model="form.timezone" class="w-full border border-slate-300 rounded-xl px-3 py-2.5">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Optional: Clone Settings/Flags From Existing Tenant</label>
                    <select name="clone_from_tenant_id" x-model="form.clone_from_tenant_id" class="w-full border border-slate-300 rounded-xl px-3 py-2.5">
                        <option value="">— Start fresh from country defaults —</option>
                        @foreach($existingTenants as $et)
                            <option value="{{ $et->id }}">{{ $et->name }} ({{ $et->country_code }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- STEP 3: Domain & DNS Verification --}}
        <div x-show="step === 3" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 3: Domain &amp; DNS Verification Instructions</h2>
            <div class="bg-slate-900 text-slate-100 rounded-2xl p-5 font-mono text-[11px] space-y-2">
                <div><span class="text-emerald-400">Record 1 (CNAME):</span> <span x-text="form.primary_domain"></span> → {{ \App\Support\SiteUrl::host() }}</div>
                <div><span class="text-emerald-400">Record 2 (Wildcard CNAME):</span> *.<span x-text="form.primary_domain"></span> → {{ \App\Support\SiteUrl::host() }} (for configured tenant subdomains)</div>
                <div><span class="text-sky-400">Record 3 (TXT):</span> _kad-verify.<span x-text="form.primary_domain"></span> → Auto-generated verification token after creation</div>
            </div>
            <label class="flex items-center gap-2 font-bold text-slate-700">
                <input type="checkbox" name="mark_dns_verified" value="1" x-model="form.mark_dns_verified" class="rounded">
                <span>Pre-verify domain now (recommended for Hostinger parked/addon domains you already control)</span>
            </label>
        </div>

        {{-- STEP 4: SSL Certificate --}}
        <div x-show="step === 4" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 4: SSL / HTTPS Configuration</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="border rounded-2xl p-4 cursor-pointer flex gap-3 items-start" :class="form.ssl_mode === 'auto' ? 'border-[#0b1325] bg-slate-50' : 'border-slate-200'">
                    <input type="radio" name="ssl_mode" value="auto" x-model="form.ssl_mode" class="mt-1">
                    <div>
                        <div class="font-black text-slate-900">Automatic SSL (Let's Encrypt / Hostinger / Cloudflare)</div>
                        <p class="text-slate-500 mt-1">Automatically generates 90-day HTTPS certificates once DNS points to Hostinger.</p>
                    </div>
                </label>
                <label class="border rounded-2xl p-4 cursor-pointer flex gap-3 items-start" :class="form.ssl_mode === 'manual' ? 'border-[#0b1325] bg-slate-50' : 'border-slate-200'">
                    <input type="radio" name="ssl_mode" value="manual" x-model="form.ssl_mode" class="mt-1">
                    <div>
                        <div class="font-black text-slate-900">Manual / Custom Certificate</div>
                        <p class="text-slate-500 mt-1">Install custom OV/EV TLS certificate inside your hosting panel and toggle issued later.</p>
                    </div>
                </label>
            </div>
        </div>

        {{-- STEP 5: Visual Branding & Flag Colors --}}
        <div x-show="step === 5" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 5: Visual Branding &amp; Contact Identity</h2>
            <div class="p-4 rounded-2xl border flex items-center justify-between text-white" :style="'background:' + form.primary_color">
                <div>
                    <div class="text-xl font-black" x-text="form.brand_name"></div>
                    <div class="text-[11px] opacity-80 italic" x-text="form.tagline"></div>
                </div>
                <span class="px-3 py-1.5 rounded-lg font-black text-xs" :style="'background:' + form.accent_color">Explore Services</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label class="font-bold block mb-1">Brand Trade Name</label><input type="text" name="brand_name" x-model="form.brand_name" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Tagline / Slogan</label><input type="text" name="tagline" x-model="form.tagline" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div class="grid grid-cols-3 gap-2">
                    <div><label class="font-bold block mb-1">Primary</label><input type="color" name="primary_color" x-model="form.primary_color" class="w-full h-10 rounded-lg border"></div>
                    <div><label class="font-bold block mb-1">Secondary</label><input type="color" name="secondary_color" x-model="form.secondary_color" class="w-full h-10 rounded-lg border"></div>
                    <div><label class="font-bold block mb-1">Accent</label><input type="color" name="accent_color" x-model="form.accent_color" class="w-full h-10 rounded-lg border"></div>
                </div>
                <div>
                    <label class="font-bold block mb-1">Font Family</label>
                    <select name="font_family" x-model="form.font_family" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        @foreach($fonts as $f)<option value="{{ $f['heading'] }}">{{ $f['label'] }}</option>@endforeach
                    </select>
                </div>
                <div><label class="font-bold block mb-1">Support Email</label><input type="email" name="support_email" x-model="form.support_email" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Support Phone</label><input type="text" name="support_phone" x-model="form.support_phone" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">WhatsApp Number</label><input type="text" name="whatsapp_number" x-model="form.whatsapp_number" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">SMS Sender ID (max 11 chars)</label><input type="text" name="sms_sender_id" x-model="form.sms_sender_id" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono uppercase"></div>
            </div>
            <p class="text-[11px] text-slate-500">✨ 10 custom SVG logo concepts, 20 AI brand names &amp; downloadable brand kit are automatically generated upon launch!</p>
        </div>

        {{-- STEP 6: Currency & FX --}}
        <div x-show="step === 6" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 6: USD Base Pricing &amp; Local Currency Display</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
                <div><label class="font-bold block mb-1">ISO Code</label><input type="text" name="default_currency" x-model="form.default_currency" class="w-full border border-slate-300 rounded-xl px-3 py-2 uppercase font-mono"></div>
                <div><label class="font-bold block mb-1">Currency Name</label><input type="text" name="currency_name" x-model="form.currency_name" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Symbol</label><input type="text" name="currency_symbol" x-model="form.currency_symbol" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">1 USD = X Local</label><input type="number" step="0.0001" name="exchange_rate_to_usd" x-model="form.exchange_rate_to_usd" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono"></div>
            </div>
            <p class="text-[11px] text-slate-500">Service catalog prices use USD as the base. Visitors see an appropriate local currency where conversion data is available.</p>
        </div>

        {{-- STEP 7: Payment Gateways --}}
        <div x-show="step === 7" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 7: Local Payment Gateways</h2>
            <p class="text-slate-500">Select gateways to scaffold (credentials are added &amp; AES-encrypted inside the tenant hub after creation).</p>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
                @foreach(['mpesa_stk' => 'M-Pesa STK Push', 'mtn_momo' => 'MTN MoMo', 'airtel_money' => 'Airtel Money', 'tigopesa' => 'Tigo Pesa', 'vodacom_mpesa' => 'Vodacom M-Pesa', 'halopesa' => 'HaloPesa', 'paystack' => 'Paystack', 'flutterwave' => 'Flutterwave', 'payfast' => 'PayFast (ZA)', 'ozow' => 'Ozow (ZA)', 'ecocash' => 'EcoCash (ZW)', 'orange_money' => 'Orange Money', 'telebirr' => 'Telebirr (ET)', 'chapa' => 'Chapa (ET)', 'fawry' => 'Fawry (EG)', 'cmi_maroc' => 'CMI Maroc (MA)', 'stripe' => 'Stripe Cards', 'bank_transfer' => 'Bank Transfer'] as $gSlug => $gLabel)
                    <label class="border border-slate-200 rounded-xl p-2.5 flex items-center gap-2 cursor-pointer hover:bg-slate-50">
                        <input type="checkbox" name="gateways[]" value="{{ $gSlug }}" x-model="form.gateways" class="rounded">
                        <span class="font-bold text-slate-800">{{ $gLabel }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- STEP 8: Languages --}}
        <div x-show="step === 8" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 8: Languages &amp; RTL Support</h2>
            <div>
                <label class="font-bold block mb-1">Default Locale Code</label>
                <input type="text" name="default_locale" x-model="form.default_locale" class="w-40 border border-slate-300 rounded-xl px-3 py-2 font-mono">
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
                @foreach(['en' => 'English', 'sw' => 'Kiswahili', 'fr' => 'Français', 'pt' => 'Português', 'ar' => 'العربية (RTL)', 'am' => 'አማርኛ (Amharic)', 'rw' => 'Kinyarwanda', 'lg' => 'Luganda', 'rn' => 'Kirundi', 'af' => 'Afrikaans', 'zu' => 'isiZulu', 'sn' => 'chiShona', 'ny' => 'Chichewa', 'ha' => 'Hausa', 'yo' => 'Yorùbá', 'tw' => 'Twi'] as $lCode => $lName)
                    <label class="border border-slate-200 rounded-xl p-2.5 flex items-center gap-2 cursor-pointer hover:bg-slate-50">
                        <input type="checkbox" name="languages[]" value="{{ $lCode }}" x-model="form.languages" class="rounded">
                        <span class="font-bold text-slate-800">{{ $lName }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- STEP 9: KYC Rules --}}
        <div x-show="step === 9" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 9: Business Verification &amp; Regional Requirements</h2>
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-700">
                <strong>Tax administration:</strong> <span x-text="form.authority || 'Applicable national authority'"></span>
            </div>
            <div>
                <label class="font-bold block mb-1">Accepted KYC Document Types (one per line)</label>
                <textarea name="kyc_docs" x-model="form.kyc_docs" rows="5" class="w-full border border-slate-300 rounded-xl p-3 font-mono"></textarea>
            </div>
        </div>

        {{-- STEP 10: Legal Pages --}}
        <div x-show="step === 10" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 10: Country-Specific Legal Pages</h2>
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 text-emerald-900">
                <strong>Applicable data-protection law:</strong> <span x-text="form.law || 'National Data Protection Law'"></span>. Leave blank to auto-generate localized Terms, Privacy &amp; Cookie policies.
            </div>
            <div><label class="font-bold block mb-1">Custom Terms of Service HTML (optional)</label><textarea name="legal_terms" rows="3" class="w-full border border-slate-300 rounded-xl p-3 tinymce-editor"></textarea></div>
            <div><label class="font-bold block mb-1">Custom Privacy Policy HTML (optional)</label><textarea name="legal_privacy" rows="3" class="w-full border border-slate-300 rounded-xl p-3 tinymce-editor"></textarea></div>
            <div><label class="font-bold block mb-1">Custom Cookie Policy HTML (optional)</label><textarea name="legal_cookies" rows="2" class="w-full border border-slate-300 rounded-xl p-3 tinymce-editor"></textarea></div>
        </div>

        {{-- STEP 11: Sample Data Seeding --}}
        <div x-show="step === 11" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 11: Per-Country Initial Data Seeding</h2>
            <label class="border border-slate-200 rounded-2xl p-4 flex items-start gap-3 cursor-pointer bg-slate-50">
                <input type="checkbox" name="seed_sample_data" value="1" x-model="form.seed_sample_data" class="mt-1 rounded">
                <div>
                    <div class="font-black text-slate-900">Seed regional service coverage</div>
                    <p class="text-slate-500 mt-1">Creates country-specific region and town reference data, then reports the published Remitova services and packages available to the tenant. It does not create demo customers, orders, listings or testimonials.</p>
                </div>
            </label>
        </div>

        {{-- STEP 12: Tenant Admin Account & Review --}}
        <div x-show="step === 12" class="space-y-4">
            <h2 class="text-lg font-black text-slate-900">Step 12: Optional Dedicated Country Admin &amp; Review</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label class="font-bold block mb-1">Country Admin Full Name (optional)</label><input type="text" name="admin_name" x-model="form.admin_name" placeholder="e.g. Sarah Nakato" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Country Admin Email (optional — auto-generates temp password)</label><input type="email" name="admin_email" x-model="form.admin_email" placeholder="admin@uganda-digital.ug" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
            </div>
            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 grid grid-cols-2 sm:grid-cols-3 gap-3 text-[11px]">
                <div><span class="text-slate-400 block">Country</span><strong x-text="form.country_code"></strong></div>
                <div><span class="text-slate-400 block">Name</span><strong x-text="form.name"></strong></div>
                <div><span class="text-slate-400 block">Primary Domain</span><strong class="font-mono" x-text="form.primary_domain"></strong></div>
                <div><span class="text-slate-400 block">Currency</span><strong x-text="form.default_currency + ' (1 USD = ' + form.exchange_rate_to_usd + ')'"></strong></div>
                <div><span class="text-slate-400 block">Gateways</span><strong x-text="form.gateways.length + ' selected'"></strong></div>
                <div><span class="text-slate-400 block">Languages</span><strong x-text="form.languages.join(', ')"></strong></div>
            </div>
        </div>

        {{-- STEP 13: Launch --}}
        <div x-show="step === 13" class="text-center py-6 space-y-4">
            <div class="text-5xl">🚀</div>
            <h2 class="text-2xl font-black text-slate-900">Ready to Launch <span x-text="form.brand_name"></span>!</h2>
            <p class="text-slate-600 max-w-lg mx-auto">Provisioning creates the tenant, primary domain + TXT token, branding &amp; 10 AI SVG logo concepts, currencies, payment gateways, languages, legal pages, feature flags, SEO defaults, and optional regional service-catalog setup in one atomic transaction.</p>
            <button type="submit" class="px-8 py-3.5 rounded-2xl bg-[#dc2626] hover:bg-red-700 text-white font-black text-sm shadow-lg">
                Provision &amp; Launch Tenant Now →
            </button>
        </div>

        {{-- Wizard Navigation Bar --}}
        <div class="pt-4 border-t border-slate-100 flex items-center justify-between">
            <button type="button" x-show="step > 1" @click="step--" class="px-4 py-2 rounded-xl border border-slate-300 font-bold text-slate-700 hover:bg-slate-50">← Previous</button>
            <span x-show="step === 1"></span>
            <div class="flex items-center gap-2">
                <button type="button" x-show="step < 13" @click="step++" class="px-5 py-2.5 rounded-xl bg-[#0b1325] text-white font-extrabold hover:bg-slate-800">Next Step →</button>
                <button type="submit" x-show="step < 13" class="px-4 py-2.5 rounded-xl bg-emerald-600 text-white font-extrabold hover:bg-emerald-700">Quick Launch</button>
            </div>
        </div>
    </form>
</div>
@endsection
