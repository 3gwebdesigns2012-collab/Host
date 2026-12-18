{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Manage Tenant: '.$tenant->name)
@section('content')
@php
    $b = $tenant->branding;
    $tabs = [
        'overview' => '📊 Overview',
        'domains' => '🌐 Domains & SSL',
        'branding' => '🎨 Branding',
        'ai-branding' => '✨ AI Brand Studio',
        'currencies' => '💱 Currencies',
        'payments' => '💳 Gateways',
        'languages' => '🗣️ Languages',
        'seo' => '🔎 SEO & Flags',
        'legal' => '⚖️ Legal Pages',
        'seeding' => '🌱 Seed & Audit',
    ];
@endphp
<div class="space-y-5 text-xs">
    {{-- Header --}}
    <div class="bg-white rounded-3xl border border-slate-200 p-5 flex flex-wrap items-center justify-between gap-4" style="border-top: 5px solid {{ $b?->accent_color ?: '#dc2626' }};">
        <div class="flex items-center gap-3.5">
            <a href="/admin/tenants/switch?tenant={{ urlencode($tenant->slug) }}"
               class="w-12 h-12 rounded-2xl flex items-center justify-center text-2xl border hover:scale-105 hover:border-amber-400 transition"
               style="background: {{ $b?->primary_color ?: '#0b1325' }}14;"
               title="Open {{ $tenant->country_name }} Admin Dashboard">
                {{ \App\Services\TenantManager::flagEmojiFor($tenant->country_code, $tenant->country?->flag_emoji) }}
            </a>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('admin.tenants.index') }}" class="text-slate-400 hover:text-slate-700 font-bold">Tenants</a>
                    <span class="text-slate-300">/</span>
                    <h1 class="text-xl font-black text-slate-900">{{ $b?->brand_name ?: $tenant->name }}</h1>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $tenant->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ str_replace('_', ' ', $tenant->status) }}</span>
                    @if($tenant->is_primary)<span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-[#0b1325] text-white">Primary</span>@endif
                </div>
                <div class="text-slate-500 mt-0.5 font-mono text-[11px]">
                    https://{{ $tenant->primary_domain }} · {{ $tenant->country_name }} ({{ $tenant->country_code }}) · {{ $tenant->default_currency }} · {{ $tenant->timezone }}
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="/admin/tenants/switch">
                @csrf
                <input type="hidden" name="tenant" value="{{ $tenant->slug }}">
                <button class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-black">👁 Open Country Dashboard</button>
            </form>
            <a href="{{ route('admin.tenants.brand-guidelines', $tenant) }}" target="_blank" class="px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold hover:bg-slate-50">📘 Guidelines</a>
            <a href="{{ route('admin.tenants.brand-zip', $tenant) }}" class="px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold hover:bg-slate-50">⬇ Brand ZIP</a>
            <a href="{{ route('admin.tenants.export-json', $tenant) }}" class="px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold hover:bg-slate-50">📦 GDPR Export</a>
        </div>
    </div>

    @if(session('success'))<div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl font-bold">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-900 px-4 py-3 rounded-xl font-bold">{{ session('error') }}</div>@endif

    @if(session('tenant_admin_creds'))
        @php
            $cred = session('tenant_admin_creds');
        @endphp
        <div class="bg-indigo-50 border-2 border-indigo-300 rounded-2xl p-4 text-indigo-950">
            <div class="font-black text-sm">🔑 Dedicated Country Admin Account Created (Save One-Time Password Now)</div>
            <div class="font-mono mt-1">Email: <strong>{{ $cred['email'] }}</strong> · Temp Password: <strong>{{ $cred['password'] }}</strong> (forced password change on first login)</div>
        </div>
    @endif

    {{-- Tab Bar --}}
    <div class="bg-white border border-slate-200 rounded-2xl p-2 flex flex-wrap gap-1">
        @foreach($tabs as $tKey => $tLabel)
            <a href="{{ route('admin.tenants.show', [$tenant, 'tab' => $tKey]) }}"
               class="px-3 py-2 rounded-xl font-extrabold text-[11px] transition {{ $tab === $tKey ? 'bg-[#0b1325] text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                {{ $tLabel }}
            </a>
        @endforeach
    </div>

    {{-- TAB 1: OVERVIEW --}}
    @if($tab === 'overview')
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="bg-white border rounded-2xl p-4"><div class="text-[10px] font-bold text-slate-400 uppercase">Users / Organizations</div><div class="text-xl font-black mt-1">{{ $counts['users'] }} <span class="text-xs text-slate-400">({{ $counts['organizations'] }} orgs)</span></div></div>
            <div class="bg-white border rounded-2xl p-4"><div class="text-[10px] font-bold text-slate-400 uppercase">Service orders</div><div class="text-xl font-black mt-1">{{ $counts['active_orders'] }} / {{ $counts['orders'] }}</div></div>
            <div class="bg-white border rounded-2xl p-4"><div class="text-[10px] font-bold text-slate-400 uppercase">Local Revenue</div><div class="text-xl font-black mt-1">{{ $tenant->default_currency }} {{ number_format($counts['revenue'], 0) }}</div></div>
            <div class="bg-white border rounded-2xl p-4"><div class="text-[10px] font-bold text-slate-400 uppercase">Regions / Towns</div><div class="text-xl font-black mt-1">{{ $counts['regions'] }} / {{ $counts['towns'] }}</div></div>
            <div class="bg-white border rounded-2xl p-4"><div class="text-[10px] font-bold text-slate-400 uppercase">Blogs / Jobs</div><div class="text-xl font-black mt-1">{{ $counts['blogs'] }} / {{ $counts['jobs'] }}</div></div>
            <div class="bg-white border rounded-2xl p-4"><div class="text-[10px] font-bold text-slate-400 uppercase">Agents / Tickets</div><div class="text-xl font-black mt-1">{{ $counts['agents'] }} / {{ $counts['tickets'] }}</div></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <form method="POST" action="{{ route('admin.tenants.status', $tenant) }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                @csrf @method('PATCH')
                <h2 class="font-black text-sm">⚡ Tenant Status &amp; Plan Control</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold block mb-1">Status</label>
                        <select name="status" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                            @foreach(['active', 'inactive', 'coming_soon', 'maintenance', 'suspended'] as $st)
                                <option value="{{ $st }}" @selected($tenant->status === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold block mb-1">Plan</label>
                        <select name="subscription_plan" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                            <option value="default" @selected($tenant->subscription_plan === 'default')>Default</option>
                            <option value="enterprise" @selected($tenant->subscription_plan === 'enterprise')>Enterprise</option>
                        </select>
                    </div>
                </div>
                <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">Update Status</button>
            </form>

            <form method="POST" action="{{ route('admin.tenants.clone', $tenant) }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                @csrf
                <h2 class="font-black text-sm">🧬 Clone Tenant Settings &amp; Branding</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <input type="text" name="name" required placeholder="New Tenant Name" class="border border-slate-300 rounded-xl px-3 py-2">
                    <input type="text" name="slug" required placeholder="new-slug" class="border border-slate-300 rounded-xl px-3 py-2 font-mono">
                    <input type="text" name="primary_domain" required placeholder="newdomain.com" class="border border-slate-300 rounded-xl px-3 py-2 font-mono">
                    <select name="country_code" class="border border-slate-300 rounded-xl px-3 py-2">
                        @foreach($countries as $c)<option value="{{ $c->code }}" @selected($c->code === $tenant->country_code)>{{ $c->flag_emoji }} {{ $c->name }}</option>@endforeach
                    </select>
                </div>
                <button class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-extrabold">Clone Into New Tenant</button>
            </form>
        </div>

        @if(! $tenant->is_primary)
            <div class="bg-red-50 border border-red-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="font-black text-red-900">Danger Zone — Soft Delete Tenant (30-Day Recovery)</div>
                    <p class="text-red-700 text-[11px]">Deactivates domain routing immediately and moves the tenant to Trash where it can be restored anytime.</p>
                </div>
                <form method="POST" action="{{ route('admin.tenants.destroy', $tenant) }}" onsubmit="return confirm('Move {{ $tenant->name }} to Trash?');">
                    @csrf @method('DELETE')
                    <button class="px-4 py-2 rounded-xl bg-red-600 text-white font-black">Soft Delete Tenant</button>
                </form>
            </div>
        @endif
    @endif

    {{-- TAB 2: DOMAINS & SSL --}}
    @if($tab === 'domains')
        <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-4">
            <h2 class="font-black text-sm">🌐 Attached Domains &amp; DNS Verification</h2>
            <form method="POST" action="{{ route('admin.tenants.domains.store', $tenant) }}" class="flex flex-wrap gap-2">
                @csrf
                <input type="text" name="domain" required placeholder="e.g. services.{{ $tenant->primary_domain }}" class="border border-slate-300 rounded-xl px-3 py-2 flex-1 min-w-[220px] font-mono">
                <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">+ Add Domain</button>
            </form>

            <div class="space-y-3">
                @foreach($tenant->domains as $d)
                    <div class="border border-slate-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div class="font-mono font-black text-sm text-slate-900">
                                {{ $d->domain }}
                                @if($d->is_primary)<span class="px-2 py-0.5 rounded bg-[#0b1325] text-white text-[9px] uppercase ml-1">Primary</span>@endif
                            </div>
                            <div class="text-[11px] text-slate-500 mt-1 font-mono">
                                TXT Record: <strong>_kad-verify.{{ $d->domain }}</strong> → <code>{{ $d->verification_token }}</code>
                            </div>
                            <div class="text-[10px] mt-1 flex gap-3">
                                <span class="{{ $d->status === 'active' ? 'text-emerald-700 font-bold' : 'text-amber-600 font-bold' }}">DNS: {{ strtoupper($d->status) }}</span>
                                <span class="{{ $d->ssl_status === 'issued' ? 'text-emerald-700 font-bold' : 'text-amber-600 font-bold' }}">SSL: {{ strtoupper($d->ssl_status) }}</span>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-1.5 items-center">
                            <form method="POST" action="{{ route('admin.tenants.domains.verify', [$tenant, $d]) }}">@csrf<button class="px-3 py-1.5 rounded-lg border border-slate-300 font-bold hover:bg-slate-50">Check DNS</button></form>
                            <form method="POST" action="{{ route('admin.tenants.domains.verify', [$tenant, $d]) }}">@csrf<input type="hidden" name="force" value="1"><button class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold">Force Verify</button></form>
                            <form method="POST" action="{{ route('admin.tenants.domains.ssl', [$tenant, $d]) }}">@csrf @method('PATCH')
                                <input type="hidden" name="ssl_status" value="{{ $d->ssl_status === 'issued' ? 'pending' : 'issued' }}">
                                <button class="px-3 py-1.5 rounded-lg bg-sky-600 text-white font-bold">{{ $d->ssl_status === 'issued' ? 'Set SSL Pending' : 'Mark SSL Issued' }}</button>
                            </form>
                            @if(! $d->is_primary)
                                <form method="POST" action="{{ route('admin.tenants.domains.destroy', [$tenant, $d]) }}">@csrf @method('DELETE')<button class="px-2.5 py-1.5 rounded-lg bg-red-100 text-red-700 font-bold">Remove</button></form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- TAB 3: BRANDING --}}
    @if($tab === 'branding')
        @if($colorWarnings !== [])
            <div class="bg-amber-50 border border-amber-300 text-amber-900 rounded-2xl p-4">
                <div class="font-black">⚠️ Brand Similarity Notice</div>
                <p class="text-[11px] mt-0.5">Colors closely resemble: {{ collect($colorWarnings)->map(fn ($w) => $w['tenant'].' (distance '.$w['distance'].')')->implode(', ') }}.</p>
            </div>
        @endif
        @php
            $vMarket = \App\Support\RemitovaBrandCatalog::forCountry($tenant->country_code ?: $tenant->slug);
            $vLogos = \App\Support\RemitovaBrandCatalog::logoPaths((string) ($tenant->country_code ?: 'KE'));
            $tLightLogo = $b?->logo_path ?: $vLogos['light'];
            $tDarkLogo = $b?->logo_dark_path ?: $vLogos['dark'];
            $tFavicon = $b?->favicon_path ?: $vLogos['favicon'];
        @endphp
        <form method="POST" action="{{ route('admin.tenants.branding.save', $tenant) }}" enctype="multipart/form-data" class="bg-white border border-slate-200 rounded-2xl p-6 space-y-5">
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-black text-sm">🎨 White-Label Branding &amp; Legal Identity — {{ $tenant->primary_domain }}</h2>
                    @if($vMarket)
                        <p class="text-[11px] text-slate-500 mt-0.5">Recommended commercial ccTLD: <code class="font-bold text-slate-800">{{ $vMarket['domain'] }}</code> — {{ $vMarket['tld_note'] }}. Simply buy &amp; point DNS to <code>{{ \App\Support\RemitovaBrandCatalog::PRIMARY_DOMAIN }}</code>.</p>
                    @endif
                </div>
                <span class="px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-bold">Pre-branded Logo Ready</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div><label class="font-bold block mb-1">Brand Name *</label><input type="text" name="brand_name" value="{{ $b?->brand_name ?: $tenant->name }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Tagline</label><input type="text" name="tagline" value="{{ $b?->tagline ?: 'Innovate. Develop. Dominate.' }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div>
                    <label class="font-bold block mb-1">Font Family</label>
                    <select name="font_family" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        @foreach($fonts as $f)<option value="{{ $f['heading'] }}" @selected(($b?->font_family ?? 'Plus Jakarta Sans') === $f['heading'])>{{ $f['heading'] }}</option>@endforeach
                    </select>
                </div>
                <div><label class="font-bold block mb-1">Primary Color</label><input type="color" name="primary_color" value="{{ $b?->primary_color ?: '#0b1325' }}" class="w-full h-10 border rounded-lg"></div>
                <div><label class="font-bold block mb-1">Secondary Color</label><input type="color" name="secondary_color" value="{{ $b?->secondary_color ?: '#15803d' }}" class="w-full h-10 border rounded-lg"></div>
                <div><label class="font-bold block mb-1">Accent Color</label><input type="color" name="accent_color" value="{{ $b?->accent_color ?: '#dc2626' }}" class="w-full h-10 border rounded-lg"></div>
                <div class="md:col-span-3"><label class="font-bold block mb-1">Flag Strip CSS Gradient</label><input type="text" name="flag_gradient_css" value="{{ $b?->flag_gradient_css }}" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono text-[11px]"></div>
                <div>
                    <label class="font-bold block mb-1">Logo (Light BG)</label>
                    <div class="rounded-xl border border-slate-200 bg-white p-2 mb-1.5 flex items-center justify-center min-h-[52px]">
                        <img src="{{ $tLightLogo }}" alt="{{ $tenant->primary_domain }} light logo" class="h-10 w-auto max-w-full object-contain">
                    </div>
                    <input type="file" name="logo_file" class="w-full text-[11px]">
                </div>
                <div>
                    <label class="font-bold block mb-1">Logo (Dark BG)</label>
                    <div class="rounded-xl border border-slate-800 bg-[#0b1325] p-2 mb-1.5 flex items-center justify-center min-h-[52px]">
                        <img src="{{ $tDarkLogo }}" alt="{{ $tenant->primary_domain }} dark logo" class="h-10 w-auto max-w-full object-contain">
                    </div>
                    <input type="file" name="logo_dark_file" class="w-full text-[11px]">
                </div>
                <div>
                    <label class="font-bold block mb-1">Favicon / PWA Icon</label>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-2 mb-1.5 flex items-center gap-2.5 min-h-[52px]">
                        <img src="{{ $tFavicon }}" alt="{{ $tenant->primary_domain }} favicon" class="h-10 w-10 rounded-lg object-contain">
                        <span class="text-[10px] text-slate-500 font-mono truncate">{{ $tFavicon }}</span>
                    </div>
                    <input type="file" name="favicon_file" class="w-full text-[11px]">
                </div>
                <div><label class="font-bold block mb-1">Support Email</label><input type="email" name="support_email" value="{{ $b?->support_email }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Support Phone</label><input type="text" name="support_phone" value="{{ $b?->support_phone }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">WhatsApp</label><input type="text" name="whatsapp_number" value="{{ $b?->whatsapp_number }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Email Sender Name</label><input type="text" name="email_sender_name" value="{{ $b?->email_sender_name }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Email Sender Address</label><input type="email" name="email_sender_address" value="{{ $b?->email_sender_address }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">SMS Sender ID</label><input type="text" name="sms_sender_id" value="{{ $b?->sms_sender_id }}" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono"></div>
                <div>
                    <label class="font-bold block mb-1">Legal / Trading Company Name (Footer)</label>
                    <input type="text" name="legal_entity_name" value="{{ $b?->legal_entity_name ?: 'Remitova Technologies Limited' }}" placeholder="Remitova Technologies Limited" class="w-full border border-emerald-300 bg-emerald-50/30 rounded-xl px-3 py-2 font-semibold">
                </div>
                <div>
                    <label class="font-bold block mb-1">Company Registration No. (Footer)</label>
                    <input type="text" name="registration_number" value="{{ $b?->registration_number }}" placeholder="e.g. PVT-XXXXXXXX" class="w-full border border-emerald-300 bg-emerald-50/30 rounded-xl px-3 py-2 font-mono">
                </div>
                <div><label class="font-bold block mb-1">Tax PIN / TIN</label><input type="text" name="tax_pin" value="{{ $b?->tax_pin }}" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono"></div>
                <div class="md:col-span-2"><label class="font-bold block mb-1">Physical Address</label><input type="text" name="physical_address" value="{{ $b?->physical_address }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Postal Address</label><input type="text" name="postal_address" value="{{ $b?->postal_address }}" placeholder="P.O. Box ..." class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
            </div>
            @php
                $tenantOfficesRow = \App\Models\TenantSetting::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('group', 'contact')
                    ->where('key', 'offices_json')
                    ->first();
                $tenantOfficesArr = ($tenantOfficesRow && is_string($tenantOfficesRow->value))
                    ? (json_decode($tenantOfficesRow->value, true) ?: [])
                    : [];
                $tenantOfficesLines = collect($tenantOfficesArr)->map(function ($o) {
                    return implode(' | ', [
                        $o['city'] ?? '',
                        $o['address'] ?? '',
                        $o['phone'] ?? '',
                        $o['email'] ?? '',
                        $o['hours'] ?? '',
                        $o['maps_url'] ?? '',
                    ]);
                })->implode("\n");
            @endphp
            <div>
                <label class="font-bold block mb-1">Tenant Office Locations (optional — one office per line)</label>
                <p class="text-[11px] text-slate-500 mb-1">Format: <code>City / Name | Full Street Address | Phone | Email | Opening Hours | Google Maps URL</code></p>
                <textarea name="offices_lines" rows="4" placeholder="Kampala HQ | Plot 12 Kampala Road | +256... | info@example.ug | Mon–Sat 8am–6pm | https://maps.google.com/?q=..." class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono text-[11px]">{{ $tenantOfficesLines }}</textarea>
            </div>
            @if(! empty($b?->logo_svg_custom))
                <label class="flex items-center gap-2 text-red-700 font-bold"><input type="checkbox" name="clear_custom_svg" value="1"> Reset custom AI SVG logo back to dynamic wordmark</label>
            @endif
            <button class="px-6 py-2.5 rounded-xl bg-[#0b1325] text-white font-black">Save Branding (Snapshot History)</button>
        </form>

        @if(! empty($b?->version_history_json))
            <div class="bg-white border border-slate-200 rounded-2xl p-5">
                <h3 class="font-black text-sm mb-3">🕒 Branding Version History</h3>
                <div class="space-y-2">
                    @foreach($b->version_history_json as $idx => $snap)
                        <div class="border rounded-xl p-3 flex items-center justify-between">
                            <div>
                                <strong>{{ $snap['brand_name'] ?? '' }}</strong> — <span class="text-slate-500">{{ $snap['saved_at'] ?? '' }}</span>
                                <span class="inline-block w-3 h-3 rounded-full ml-2" style="background:{{ $snap['primary_color'] ?? '#000' }}"></span>
                                <span class="inline-block w-3 h-3 rounded-full" style="background:{{ $snap['accent_color'] ?? '#f00' }}"></span>
                            </div>
                            <form method="POST" action="{{ route('admin.tenants.branding.revert', [$tenant, $idx]) }}">@csrf<button class="px-3 py-1 rounded-lg border font-bold hover:bg-slate-50">Revert</button></form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif

    {{-- TAB 4: AI BRANDING STUDIO --}}
    @if($tab === 'ai-branding')
        <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-black text-base text-slate-900">✨ AI Brand Studio — {{ $tenant->country_name }}</h2>
                <p class="text-slate-500">Generates 20 localized brand names, 10 taglines, 5 flag-inspired color palettes, 10 vector SVG logo lockups &amp; full marketing launch kit.</p>
            </div>
            <form method="POST" action="{{ route('admin.tenants.ai-brand.generate', $tenant) }}" class="flex items-center gap-2">
                @csrf
                <select name="style" class="border border-slate-300 rounded-xl px-3 py-2">
                    @foreach(['modern', 'classic', 'bold', 'minimalist', 'luxury'] as $st)<option value="{{ $st }}">{{ ucfirst($st) }} Style</option>@endforeach
                </select>
                <button class="px-4 py-2.5 rounded-xl bg-[#dc2626] text-white font-black">⚡ Generate Full AI Kit</button>
            </form>
        </div>

        @if($aiLogos->isNotEmpty())
            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                <h3 class="font-black text-sm">10 AI Vector SVG Logo Concepts</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($aiLogos as $logo)
                        <div class="border {{ $logo->is_selected ? 'border-emerald-500 ring-2 ring-emerald-100' : 'border-slate-200' }} rounded-2xl p-4 flex flex-col justify-between gap-3">
                            <div class="bg-slate-50 rounded-xl p-3 flex items-center justify-center [&>svg]:max-w-full [&>svg]:h-14">{!! $logo->svg_preview !!}</div>
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-slate-700">{{ $logo->title }}</span>
                                <form method="POST" action="{{ route('admin.tenants.ai-brand.apply', $tenant) }}">
                                    @csrf
                                    <input type="hidden" name="logo_suggestion_id" value="{{ $logo->id }}">
                                    <button class="px-3 py-1 rounded-lg {{ $logo->is_selected ? 'bg-emerald-600 text-white' : 'bg-[#0b1325] text-white' }} font-bold text-[10px]">
                                        {{ $logo->is_selected ? '✓ Active' : 'Apply Logo' }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($aiPalettes !== [])
            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                <h3 class="font-black text-sm">5 Flag-Inspired Color Palettes</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    @foreach($aiPalettes as $pal)
                        <form method="POST" action="{{ route('admin.tenants.ai-brand.apply', $tenant) }}" class="border border-slate-200 rounded-2xl p-3 space-y-2">
                            @csrf
                            <input type="hidden" name="primary_color" value="{{ $pal['primary'] }}">
                            <input type="hidden" name="secondary_color" value="{{ $pal['secondary'] }}">
                            <input type="hidden" name="accent_color" value="{{ $pal['accent'] }}">
                            <div class="flex h-10 rounded-lg overflow-hidden">
                                <div class="flex-1" style="background:{{ $pal['primary'] }}"></div>
                                <div class="flex-1" style="background:{{ $pal['secondary'] }}"></div>
                                <div class="flex-1" style="background:{{ $pal['accent'] }}"></div>
                            </div>
                            <div class="font-black text-[11px]">{{ $pal['label'] }}</div>
                            <button class="w-full py-1.5 rounded-lg bg-slate-900 text-white font-bold text-[10px]">Apply Palette</button>
                        </form>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            @if($aiNames !== [])
                <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-2">
                    <h3 class="font-black text-sm">20 Localized Brand Name Ideas</h3>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($aiNames as $n)
                            <form method="POST" action="{{ route('admin.tenants.ai-brand.apply', $tenant) }}">
                                @csrf
                                <input type="hidden" name="brand_name" value="{{ $n['name'] ?? '' }}">
                                <button class="px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-[#dc2626] hover:bg-red-50 font-bold text-[11px]" title="Suggested: {{ $n['domain'] ?? '' }}">
                                    {{ $n['name'] ?? '' }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif
            @if($aiTaglines !== [])
                <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-2">
                    <h3 class="font-black text-sm">10 Tagline Ideas</h3>
                    <div class="space-y-1.5">
                        @foreach($aiTaglines as $tl)
                            <form method="POST" action="{{ route('admin.tenants.ai-brand.apply', $tenant) }}" class="flex items-center justify-between gap-2 border border-slate-100 rounded-xl px-3 py-2">
                                @csrf
                                <span class="text-slate-700 italic">"{{ $tl }}"</span>
                                <input type="hidden" name="tagline" value="{{ $tl }}">
                                <button class="text-[10px] font-black text-red-600 hover:underline shrink-0">Use</button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- TAB 5: CURRENCIES --}}
    @if($tab === 'currencies')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                <h2 class="font-black text-sm">💱 Active Currencies for {{ $tenant->name }}</h2>
                @foreach($tenant->currencies as $cur)
                    <div class="border rounded-xl p-3 flex items-center justify-between">
                        <div>
                            <div class="font-black">{{ $cur->currency_code }} ({{ $cur->symbol }}) — {{ $cur->currency_name }}
                                @if($cur->is_default)<span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] ml-1">DEFAULT</span>@endif
                            </div>
                            <div class="text-[11px] text-slate-500 font-mono">1 USD = {{ rtrim(rtrim(number_format((float) $cur->exchange_rate_to_usd, 4), '0'), '.') }} {{ $cur->currency_code }} · source: {{ $cur->exchange_rate_source }}</div>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $cur->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $cur->is_active ? 'Active' : 'Off' }}</span>
                    </div>
                @endforeach
            </div>
            <form method="POST" action="{{ route('admin.tenants.currencies.save', $tenant) }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                @csrf
                <h2 class="font-black text-sm">Add / Update Currency &amp; Exchange Rate</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="font-bold block mb-1">ISO Code *</label><input type="text" name="currency_code" required placeholder="EUR" class="w-full border border-slate-300 rounded-xl px-3 py-2 uppercase font-mono"></div>
                    <div><label class="font-bold block mb-1">Symbol *</label><input type="text" name="symbol" required placeholder="€" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                    <div><label class="font-bold block mb-1">Name *</label><input type="text" name="currency_name" required placeholder="Euro" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                    <div><label class="font-bold block mb-1">1 USD = Rate *</label><input type="number" step="0.0001" name="exchange_rate_to_usd" required value="1" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono"></div>
                </div>
                <div class="flex flex-wrap gap-4">
                    <label class="flex items-center gap-1.5 font-bold"><input type="checkbox" name="is_default" value="1"> Make Default</label>
                    <label class="flex items-center gap-1.5 font-bold"><input type="checkbox" name="is_active" value="1" checked> Active</label>
                    <label class="flex items-center gap-1.5 font-bold"><input type="checkbox" name="is_rate_overridden" value="1"> Pin Manual Rate</label>
                </div>
                <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">Save Currency</button>
            </form>
        </div>
    @endif

    {{-- TAB 6: PAYMENT GATEWAYS --}}
    @if($tab === 'payments')
        <div class="space-y-4">
            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                <h2 class="font-black text-sm">💳 Tenant-Isolated Payment Gateways (AES-256 Encrypted Credentials)</h2>
                @foreach($tenant->paymentGateways as $gw)
                    @php
                        $masked = $gw->maskedCredentials();
                    @endphp
                    <form method="POST" action="{{ route('admin.tenants.gateways.save', $tenant) }}" class="border border-slate-200 rounded-2xl p-4 space-y-3">
                        @csrf
                        <input type="hidden" name="gateway_slug" value="{{ $gw->gateway_slug }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="font-black text-sm">{{ $gw->display_name }} <span class="font-mono text-[10px] text-slate-400">({{ $gw->gateway_slug }})</span>
                                    @if($gw->is_default)<span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] ml-1">DEFAULT</span>@endif
                                </div>
                                <div class="text-[10px] font-mono text-slate-500 mt-0.5">Webhook: {{ $gw->webhookUrl($tenant) }}</div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="is_active" value="1" @checked($gw->is_active)> Active</label>
                                <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="is_default" value="1" @checked($gw->is_default)> Default</label>
                                <label class="flex items-center gap-1 font-bold text-amber-700"><input type="checkbox" name="is_test_mode" value="1" @checked($gw->is_test_mode)> Test Mode</label>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-5 gap-2">
                            <input type="text" name="public_key" placeholder="{{ $masked['public_key'] ?? 'Public Key / Consumer Key' }}" class="border border-slate-300 rounded-lg px-2.5 py-1.5 font-mono text-[11px]">
                            <input type="password" name="secret_key" placeholder="{{ $masked['secret_key'] ?? 'Secret Key (encrypted)' }}" class="border border-slate-300 rounded-lg px-2.5 py-1.5 font-mono text-[11px]">
                            <input type="text" name="merchant_id" placeholder="{{ $masked['merchant_id'] ?? 'Merchant / Shortcode' }}" class="border border-slate-300 rounded-lg px-2.5 py-1.5 font-mono text-[11px]">
                            <input type="number" step="0.01" name="fee_percent" value="{{ $gw->fee_percent }}" placeholder="Fee %" class="border border-slate-300 rounded-lg px-2.5 py-1.5 font-mono text-[11px]">
                            <button class="px-3 py-1.5 rounded-lg bg-[#0b1325] text-white font-extrabold">Save Keys</button>
                        </div>
                    </form>
                @endforeach
            </div>
        </div>
    @endif

    {{-- TAB 7: LANGUAGES & TRANSLATIONS --}}
    @if($tab === 'languages')
        <div class="space-y-4">
            @foreach($tenant->languages as $lang)
                <form method="POST" action="{{ route('admin.tenants.languages.save', $tenant) }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                    @csrf
                    <input type="hidden" name="language_code" value="{{ $lang->language_code }}">
                    <input type="hidden" name="language_name" value="{{ $lang->language_name }}">
                    <input type="hidden" name="native_name" value="{{ $lang->native_name }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <strong class="text-sm">{{ $lang->language_name }} ({{ $lang->native_name }})</strong>
                            <span class="font-mono text-slate-400 ml-1">[{{ $lang->language_code }}]</span>
                            @if($lang->is_rtl)<span class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 text-[9px] font-black ml-1">RTL</span>@endif
                            @if($lang->is_default)<span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-black ml-1">DEFAULT</span>@endif
                            <span class="ml-2 text-[11px] font-bold text-slate-500">{{ $lang->translation_completion_percent }}% complete</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="is_rtl" value="1" @checked($lang->is_rtl)> RTL</label>
                            <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="is_default" value="1" @checked($lang->is_default)> Default</label>
                            <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="is_active" value="1" @checked($lang->is_active)> Active</label>
                            <a href="{{ route('admin.tenants.languages.xliff', [$tenant, $lang]) }}" class="px-2.5 py-1 rounded-lg border border-slate-300 font-bold text-[10px]">Export XLIFF</a>
                            <button class="px-3 py-1.5 rounded-lg bg-[#0b1325] text-white font-extrabold">Save</button>
                        </div>
                    </div>
                    <textarea name="translations_json" rows="4" class="w-full border border-slate-300 rounded-xl p-3 font-mono text-[11px]">{{ $lang->translations_json }}</textarea>
                </form>
            @endforeach

            <form method="POST" action="{{ route('admin.tenants.languages.save', $tenant) }}" class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap gap-2 items-end">
                @csrf
                <div><label class="font-bold block mb-1">Code</label><input type="text" name="language_code" required placeholder="fr" class="w-24 border border-slate-300 rounded-xl px-3 py-2 font-mono"></div>
                <div><label class="font-bold block mb-1">Name</label><input type="text" name="language_name" required placeholder="French" class="border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Native Name</label><input type="text" name="native_name" placeholder="Français" class="border border-slate-300 rounded-xl px-3 py-2"></div>
                <label class="flex items-center gap-1 font-bold pb-2"><input type="checkbox" name="is_rtl" value="1"> RTL</label>
                <input type="hidden" name="is_active" value="1">
                <button class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-extrabold">+ Add Language</button>
            </form>
        </div>
    @endif

    {{-- TAB 8: SEO, SETTINGS & FEATURE FLAGS --}}
    @if($tab === 'seo')
        @php
            $seoMap = $tenant->settings->where('group', 'seo')->pluck('value', 'key');
        @endphp
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <form method="POST" action="{{ route('admin.tenants.settings.save', $tenant) }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                @csrf
                <input type="hidden" name="group" value="seo">
                <h2 class="font-black text-sm">🔎 Per-Tenant SEO &amp; Verification Tokens</h2>
                <div class="text-[11px] bg-slate-50 border rounded-xl p-2.5 font-mono text-slate-600">
                    Canonical Base: https://{{ $tenant->primary_domain }}<br>
                    Sitemap: https://{{ $tenant->primary_domain }}/sitemap.xml · Robots: /robots.txt · Manifest: /manifest.json
                </div>
                <div><label class="font-bold block mb-1">Meta Title</label><input type="text" name="settings[meta_title]" value="{{ $seoMap['meta_title'] ?? '' }}" class="w-full border border-slate-300 rounded-xl px-3 py-2"></div>
                <div><label class="font-bold block mb-1">Meta Description</label><textarea name="settings[meta_description]" rows="2" class="w-full border border-slate-300 rounded-xl p-2.5">{{ $seoMap['meta_description'] ?? '' }}</textarea></div>
                <div><label class="font-bold block mb-1">Google Search Console Token</label><input type="text" name="settings[google_verification]" value="{{ $seoMap['google_verification'] ?? '' }}" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono"></div>
                <div><label class="font-bold block mb-1">GA4 Measurement ID</label><input type="text" name="settings[ga4_id]" value="{{ $seoMap['ga4_id'] ?? '' }}" placeholder="G-XXXXXXXXXX" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono"></div>
                <div><label class="font-bold block mb-1">Custom robots.txt Override (optional)</label><textarea name="settings[robots_txt]" rows="3" class="w-full border border-slate-300 rounded-xl p-2.5 font-mono text-[11px]">{{ $seoMap['robots_txt'] ?? '' }}</textarea></div>
                <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">Save SEO Settings</button>
            </form>

            <form method="POST" action="{{ route('admin.tenants.flags.save', $tenant) }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                @csrf
                <h2 class="font-black text-sm">🎛️ Per-Tenant Feature Flags &amp; Super-Admin Locks</h2>
                <div class="space-y-2">
                    @foreach($tenant->featureFlags as $fl)
                        <div class="border border-slate-100 rounded-xl px-3 py-2 flex items-center justify-between">
                            <div>
                                <div class="font-bold text-slate-900">{{ $fl->label }}</div>
                                <div class="text-[10px] font-mono text-slate-400">{{ $fl->flag_key }}</div>
                            </div>
                            <div class="flex items-center gap-3">
                                <label class="flex items-center gap-1 font-bold text-emerald-700"><input type="checkbox" name="enabled[]" value="{{ $fl->flag_key }}" @checked($fl->is_enabled)> On</label>
                                <label class="flex items-center gap-1 font-bold text-slate-500"><input type="checkbox" name="locked[]" value="{{ $fl->flag_key }}" @checked($fl->is_locked)> Lock</label>
                            </div>
                        </div>
                    @endforeach
                </div>
                <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">Save Feature Flags</button>
            </form>
        </div>
    @endif

    {{-- TAB 9: LEGAL PAGES --}}
    @if($tab === 'legal')
        <div class="space-y-4">
            @foreach($tenant->legalPages as $lp)
                <form method="POST" action="{{ route('admin.tenants.legal.save', $tenant) }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
                    @csrf
                    <input type="hidden" name="slug" value="{{ $lp->slug }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-black text-sm">{{ $lp->title }} <span class="font-mono text-[11px] text-slate-400">(/legal/{{ $lp->slug }})</span></div>
                        <button class="px-3.5 py-1.5 rounded-lg bg-[#0b1325] text-white font-extrabold">Save Policy</button>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <input type="text" name="title" value="{{ $lp->title }}" class="border border-slate-300 rounded-lg px-2.5 py-1.5">
                        <input type="text" name="law_reference" value="{{ $lp->law_reference }}" placeholder="Governing Law" class="border border-slate-300 rounded-lg px-2.5 py-1.5">
                        <input type="text" name="version" value="{{ $lp->version }}" placeholder="1.0" class="border border-slate-300 rounded-lg px-2.5 py-1.5 font-mono">
                    </div>
                    <textarea name="content_html" rows="3" class="w-full border border-slate-300 rounded-xl p-2.5 font-mono text-[11px] tinymce-editor">{{ $lp->content_html }}</textarea>
                </form>
            @endforeach
        </div>
    @endif

    {{-- TAB 10: SEEDING & AUDIT LOG --}}
    @if($tab === 'seeding')
        <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
            <h2 class="font-black text-sm">🌱 Per-Country Localized Content Seeder ({{ $tenant->country_name }})</h2>
            <p class="text-slate-500">Creates or refreshes country-specific regional locations and reports the currently published Remitova services and active packages. No demo clients, orders, project briefs, profiles, articles or testimonials are generated.</p>
            <div class="flex flex-wrap gap-3">
                <form method="POST" action="{{ route('admin.tenants.seed-content', $tenant) }}">
                    @csrf
                    <button class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black">Seed Quick Starter Pack</button>
                </form>
                <form method="POST" action="{{ route('admin.tenants.seed-content', $tenant) }}">
                    @csrf
                    <input type="hidden" name="full_volume" value="1">
                    <button class="px-4 py-2.5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-black">Seed Full Country Pack</button>
                </form>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-5">
            <h2 class="font-black text-sm mb-3">🧾 Tenant Audit Log ({{ $auditLogs->count() }})</h2>
            <div class="divide-y divide-slate-100">
                @forelse($auditLogs as $log)
                    <div class="py-2 flex flex-wrap justify-between gap-2 text-[11px]">
                        <div><strong>{{ $log->action }}</strong> · <span class="text-slate-500">{{ $log->category }}</span> @if($log->entity_key)<code class="bg-slate-100 px-1.5 py-0.5 rounded">{{ $log->entity_key }}</code>@endif</div>
                        <div class="text-slate-400">{{ $log->user?->name ?? 'System' }} · {{ optional($log->created_at)->diffForHumans() }}</div>
                    </div>
                @empty
                    <div class="text-slate-400 py-4 text-center">No audit events recorded yet.</div>
                @endforelse
            </div>
        </div>
    @endif
</div>
@endsection
