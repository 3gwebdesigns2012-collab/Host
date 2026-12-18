{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Brand Identity, Footer, Socials & PWA')

@section('content')
@php
    $g = static fn (string $k, string $d = '') => (string) \App\Models\Setting::getValue($k, $d);
    $b = static fn (string $k, bool $d = false) => filter_var(\App\Models\Setting::getValue($k, $d ? '1' : '0'), FILTER_VALIDATE_BOOLEAN);
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900">🏢 Brand Identity, Contacts, 4×2 Footer &amp; Integrations</h1>
            <p class="text-sm text-slate-500">Zero hardcoded phone numbers or emails anywhere on the site. Everything displayed in headers, footers, WhatsApp widgets, emails &amp; PDFs comes from here.</p>
        </div>
        <div class="flex gap-2 text-xs font-bold">
            <a href="{{ route('admin.settings.triggers') }}" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800">⚡ Event Triggers</a>
            <a href="{{ route('admin.communications.bulk') }}" class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white">📣 Bulk Email/SMS</a>
            <a href="{{ route('admin.communications.email-tracking') }}" class="px-3 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white">👁 Email Opens</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.brand.save') }}" enctype="multipart/form-data" class="space-y-6">
        @csrf

        {{-- 1. Legal & Corporate Identity --}}
        @php
            $resolvedBrand = \App\Support\BrandingConfig::site();
            $curTrade = $g('brand.trade_name', $resolvedBrand['trade_name']);
            $curLegal = $g('brand.company_legal_name', $resolvedBrand['company_legal_name']);
            $curReg = $g('brand.registration_number', $resolvedBrand['registration_number']);
            $curLightLogo = $g('brand.logo_path', $resolvedBrand['logo_path']);
            $curDarkLogo = $g('brand.logo_dark_path', $resolvedBrand['logo_dark_path']);
            $curFavicon = $g('brand.favicon_path', $resolvedBrand['favicon_path']);
        @endphp
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-lg font-extrabold text-slate-900">1. Corporate &amp; Legal Identity <span class="text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full ml-1">Displayed in Website Footer</span></h2>
                    <p class="text-xs text-slate-500 mt-0.5">Set the website brand name (e.g. <code>Remitova</code>), trading/legal company name (e.g. <code>Remitova Technologies Limited</code>), and official company registration number. Both appear automatically in the site footer, emails, and PDF receipts.</p>
                </div>
                <a href="{{ route('admin.tenants.index') }}" class="text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 px-3 py-1.5 rounded-xl">🌍 Manage All 22 Country Tenants →</a>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Trade / Website Brand Name *</label>
                    <input type="text" name="brand__trade_name" value="{{ $curTrade }}" placeholder="e.g. Remitova" required class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Company Legal / Trading Name (Footer) *</label>
                    <input type="text" name="brand__company_legal_name" value="{{ $curLegal }}" placeholder="e.g. Remitova Technologies Limited" class="w-full rounded-xl border border-emerald-300 bg-emerald-50/30 px-3 py-2 font-semibold">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Brand Tagline / Slogan</label>
                    <input type="text" name="brand__tagline" value="{{ $g('brand.tagline', 'Innovate. Develop. Dominate.') }}" placeholder="Innovate. Develop. Dominate." class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Company Registration No. (Footer · BRS/CR12)</label>
                    <input type="text" name="brand__registration_number" value="{{ $curReg }}" placeholder="e.g. PVT-XXXXXXXX" class="w-full rounded-xl border border-emerald-300 bg-emerald-50/30 px-3 py-2 font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">KRA PIN</label>
                    <input type="text" name="brand__kra_pin" value="{{ $g('brand.kra_pin') }}" placeholder="e.g. P051234567X" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">VAT Number (Optional)</label>
                    <input type="text" name="brand__vat_number" value="{{ $g('brand.vat_number') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">ODPC / Data Controller Reg. No.</label>
                    <input type="text" name="brand__dpo_registration_no" value="{{ $g('brand.dpo_registration_no') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Year Founded</label>
                    <input type="text" name="brand__founded_year" value="{{ $g('brand.founded_year', '2024') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
            </div>
            <div class="rounded-xl bg-[#0b1325] text-slate-200 px-4 py-3 text-xs flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-0.5">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Live Footer Corporate Strip Preview</div>
                    <div>
                        Operated by <strong class="text-white">{{ $curLegal ?: 'Remitova Technologies Limited' }}</strong>
                        @if($curReg !== '')
                            <span class="text-slate-500 mx-1.5">·</span>Company Reg. No: <strong class="text-emerald-300 font-mono">{{ $curReg }}</strong>
                        @else
                            <span class="text-slate-500 mx-1.5">·</span><span class="text-amber-300 italic">Enter Company Registration No. above to display it here</span>
                        @endif
                    </div>
                </div>
                <div class="text-[11px] text-slate-400">© {{ date('Y') }} {{ $curLegal ?: 'Remitova Technologies Limited' }}. All rights reserved.</div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100 text-xs">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Logo — Light Background (Header / PDFs / Watermark)</label>
                    <input type="file" name="brand_logo" accept=".png,.jpg,.jpeg,.webp,.svg" class="w-full file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-slate-900 file:text-white file:font-bold">
                    <div class="mt-2 rounded-xl border border-slate-200 p-2.5 bg-white flex items-center justify-center min-h-[56px]">
                        @if($curLightLogo && ! \App\Support\RemitovaBrandCatalog::isBuiltInLogo($curLightLogo))
                            <img src="{{ $curLightLogo }}" alt="Current light logo" class="h-10 w-auto object-contain">
                        @else
                            @include('partials.logo', ['variant' => 'light'])
                        @endif
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Logo — Dark Background (Footer / Dark Sidebar)</label>
                    <input type="file" name="brand_logo_dark" accept=".png,.jpg,.jpeg,.webp,.svg" class="w-full file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-slate-900 file:text-white file:font-bold">
                    <div class="mt-2 rounded-xl border border-slate-800 p-2.5 bg-[#0b1325] flex items-center justify-center min-h-[56px]">
                        @if($curDarkLogo && ! \App\Support\RemitovaBrandCatalog::isBuiltInLogo($curDarkLogo))
                            <img src="{{ $curDarkLogo }}" alt="Current dark logo" class="h-10 w-auto object-contain">
                        @else
                            @include('partials.logo', ['variant' => 'dark'])
                        @endif
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Browser Favicon / PWA Icon (SVG/PNG/ICO)</label>
                    <input type="file" name="brand_favicon" accept=".png,.ico,.svg,.webp" class="w-full file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-slate-900 file:text-white file:font-bold">
                    <div class="mt-2 rounded-xl border border-slate-200 p-2.5 bg-slate-50 flex items-center gap-3 min-h-[56px]">
                        <img src="{{ $curFavicon ?: \App\Support\RemitovaBrandCatalog::PRIMARY_FAVICON_PATH }}" alt="Current favicon" class="h-10 w-10 rounded-lg object-contain">
                        <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-600 cursor-pointer">
                            <input type="checkbox" name="reset_default_logos" value="1" class="rounded border-slate-300">
                            Restore Remitova vector logos
                        </label>
                    </div>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Short About / Brand Bio (Footer Column 1 &amp; PDFs)</label>
                <textarea name="brand__about_short" rows="2" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">{{ $g('brand.about_short') }}</textarea>
            </div>
        </div>

        {{-- 2. Phones, Emails, Address & Bank/M-Pesa --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <h2 class="text-lg font-extrabold text-slate-900">2. Official Phone Numbers, Emails &amp; Locations</h2>
            <p class="text-xs text-slate-500">Leave any field blank to hide it instead of showing fake defaults.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Primary Phone</label>
                    <input type="text" name="brand__phone_primary" value="{{ $g('brand.phone_primary') }}" placeholder="+254 7XX XXX XXX" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Secondary Phone</label>
                    <input type="text" name="brand__phone_secondary" value="{{ $g('brand.phone_secondary') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Customer Support Phone</label>
                    <input type="text" name="brand__phone_support" value="{{ $g('brand.phone_support') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Official WhatsApp Number</label>
                    <input type="text" name="brand__whatsapp_number" value="{{ $g('brand.whatsapp_number') }}" placeholder="+254 7XX XXX XXX" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Primary Public Email</label>
                    <input type="email" name="brand__email_primary" value="{{ $g('brand.email_primary') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Support Email</label>
                    <input type="email" name="brand__email_support" value="{{ $g('brand.email_support') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Sales / Fleet Email</label>
                    <input type="email" name="brand__email_sales" value="{{ $g('brand.email_sales') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Admin Alert Email (receives email-open alerts)</label>
                    <input type="email" name="brand__admin_alert_email" value="{{ $g('brand.admin_alert_email') }}" class="w-full rounded-xl border border-emerald-400 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Data Protection Officer (DPO) Email</label>
                    <input type="email" name="brand__email_dpo" value="{{ $g('brand.email_dpo') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Head Office Physical Address</label>
                    <input type="text" name="brand__physical_address" value="{{ $g('brand.physical_address') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Postal Address</label>
                    <input type="text" name="brand__postal_address" value="{{ $g('brand.postal_address') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Working Hours</label>
                    <input type="text" name="brand__working_hours" value="{{ $g('brand.working_hours') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">County / City</label>
                    <input type="text" name="brand__county" value="{{ $g('brand.county', 'Nairobi') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div class="sm:col-span-2 lg:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Head Office Google Maps / Directions URL (optional)</label>
                    <input type="url" name="brand__maps_url" value="{{ $g('brand.maps_url') }}" placeholder="https://maps.google.com/?q=..." class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Official M-Pesa Paybill / Till</label>
                    <input type="text" name="brand__mpesa_paybill" value="{{ $g('brand.mpesa_paybill') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">M-Pesa Account Label</label>
                    <input type="text" name="brand__mpesa_account" value="{{ $g('brand.mpesa_account') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Bank Account Details (PDF Invoices)</label>
                    <input type="text" name="brand__bank_details" value="{{ $g('brand.bank_details') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
            </div>
        </div>

        {{-- 2B. Editable Business & Regional Office Locations (/contact & /contact/offices) --}}
        <script>
        window.__kadAdminOffices = {!! json_encode($offices ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
        window.kadOfficesEditor = function (initial) {
            return {
                rows: Array.isArray(initial) ? initial.map(function (r) {
                    return {
                        city: r.city || '',
                        label: r.label || '',
                        address: r.address || '',
                        phone: r.phone || '',
                        whatsapp: r.whatsapp || '',
                        email: r.email || '',
                        hours: r.hours || 'Mon–Sat: 8:00 AM – 6:00 PM',
                        maps_url: r.maps_url || '',
                        lat: r.lat || '',
                        lng: r.lng || '',
                        is_hq: Boolean(r.is_hq)
                    };
                }) : [],
                addOffice() {
                    this.rows.push({
                        city: '',
                        label: this.rows.length === 0 ? 'Head Office' : 'Regional Branch',
                        address: '',
                        phone: '',
                        whatsapp: '',
                        email: '',
                        hours: 'Mon–Sat: 8:00 AM – 6:00 PM',
                        maps_url: '',
                        lat: '',
                        lng: '',
                        is_hq: this.rows.length === 0
                    });
                },
                removeOffice(idx) {
                    this.rows.splice(idx, 1);
                }
            };
        };
        </script>
        <div x-data="window.kadOfficesEditor(window.__kadAdminOffices)" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <input type="hidden" name="offices_submitted" value="1">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-extrabold text-slate-900">📍 Business &amp; Regional Office Locations</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Shown on <a href="{{ route('contact') }}" target="_blank" class="underline font-semibold text-red-600">/contact</a> and <a href="{{ route('contact.offices') }}" target="_blank" class="underline font-semibold text-red-600">/contact/offices</a>. Leave empty to automatically show your Head Office Address above. Multi-country tenants can override offices under <strong>Admin → Tenants → Branding</strong>.</p>
                </div>
                <button type="button" @click="addOffice()" class="px-3.5 py-2 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white text-xs font-extrabold whitespace-nowrap">＋ Add Office Location</button>
            </div>

            <template x-if="rows.length === 0">
                <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-300 text-xs text-slate-600 flex flex-wrap items-center justify-between gap-3">
                    <span>No separate branch offices added yet — your site currently displays your primary <strong>Head Office Physical Address</strong> automatically.</span>
                    <button type="button" @click="addOffice()" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 font-bold hover:bg-slate-100">Add First Office</button>
                </div>
            </template>

            <div class="space-y-4">
                <template x-for="(off, idx) in rows" :key="idx">
                    <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-200">
                            <div class="flex items-center gap-3">
                                <span class="font-black text-slate-900" x-text="'Office #' + (idx + 1) + (off.city ? ' — ' + off.city : '')"></span>
                                <label class="inline-flex items-center gap-1.5 font-bold text-emerald-800 cursor-pointer">
                                    <input type="checkbox" :name="'offices[' + idx + '][is_hq]'" value="1" x-model="off.is_hq" class="rounded">
                                    <span>Primary Head Office (HQ)</span>
                                </label>
                            </div>
                            <button type="button" @click="removeOffice(idx)" class="text-red-600 hover:text-red-800 font-bold px-2 py-1 rounded-lg hover:bg-red-50">✕ Remove</button>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">City / Office Name *</label>
                                <input type="text" :name="'offices[' + idx + '][city]'" x-model="off.city" placeholder="e.g. Nairobi — Westlands" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Office Label / Type</label>
                                <input type="text" :name="'offices[' + idx + '][label]'" x-model="off.label" placeholder="e.g. Head Office / Port Desk" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-bold text-slate-600 mb-1">Full Street / Building Address *</label>
                                <input type="text" :name="'offices[' + idx + '][address]'" x-model="off.address" placeholder="e.g. Floor 3, Plaza Building, Main Road" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Phone Number</label>
                                <input type="text" :name="'offices[' + idx + '][phone]'" x-model="off.phone" placeholder="+254..." class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">WhatsApp Number</label>
                                <input type="text" :name="'offices[' + idx + '][whatsapp]'" x-model="off.whatsapp" placeholder="+254..." class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Office Email</label>
                                <input type="email" :name="'offices[' + idx + '][email]'" x-model="off.email" placeholder="branch@company.com" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Opening Hours</label>
                                <input type="text" :name="'offices[' + idx + '][hours]'" x-model="off.hours" placeholder="Mon–Sat: 8:00 AM – 6:00 PM" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block font-bold text-slate-600 mb-1">Google Maps Link (optional)</label>
                                <input type="url" :name="'offices[' + idx + '][maps_url]'" x-model="off.maps_url" placeholder="https://maps.google.com/?q=..." class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Latitude (optional)</label>
                                <input type="text" :name="'offices[' + idx + '][lat]'" x-model="off.lat" placeholder="-1.2648" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Longitude (optional)</label>
                                <input type="text" :name="'offices[' + idx + '][lng]'" x-model="off.lng" placeholder="36.8019" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono">
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- 3. Social Media Links (shown right above Footer Row 2) --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <h2 class="text-lg font-extrabold text-slate-900">3. Social Media Platforms (Displayed Above Final Footer Row)</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
                @foreach(['facebook' => 'Facebook', 'twitter' => 'X / Twitter', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'whatsapp_channel' => 'WhatsApp Channel', 'telegram' => 'Telegram'] as $sk => $sl)
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">{{ $sl }}</label>
                        <input type="text" name="social__{{ $sk }}" value="{{ $g('social.'.$sk) }}" placeholder="https://..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                @endforeach
            </div>
        </div>

        {{-- 4. Editable 4-Column x 2-Row Footer Content --}}
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <h2 class="text-lg font-extrabold text-slate-900">4. Editable 4-Column × 2-Row Footer Content</h2>
            <p class="text-xs text-slate-500">Custom links use one line per item: <code>Label | /path</code>. Leave link box blank to keep smart default links.</p>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
                <div class="space-y-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="font-extrabold text-slate-800">Column 1 (Brand &amp; Tip)</div>
                    <textarea name="footer__col1_note" rows="4" class="w-full rounded-lg border border-slate-300 p-2">{{ $g('footer.col1_note') }}</textarea>
                </div>
                <div class="space-y-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <input type="text" name="footer__col2_title" value="{{ $g('footer.col2_title', 'Services & Tools') }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 font-bold">
                    <textarea name="footer__col2_links" rows="4" placeholder="IT Services | /services&#10;Hosting | /hosting" class="w-full rounded-lg border border-slate-300 p-2 font-mono">{{ $g('footer.col2_links') }}</textarea>
                </div>
                <div class="space-y-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <input type="text" name="footer__col3_title" value="{{ $g('footer.col3_title', 'Platform & Support') }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 font-bold">
                    <textarea name="footer__col3_links" rows="4" placeholder="Digital Specialists | /professionals&#10;Support | /support" class="w-full rounded-lg border border-slate-300 p-2 font-mono">{{ $g('footer.col3_links') }}</textarea>
                </div>
                <div class="space-y-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <input type="text" name="footer__col4_title" value="{{ $g('footer.col4_title', 'Company & Contacts') }}" class="w-full rounded-lg border border-slate-300 px-2 py-1 font-bold">
                    <textarea name="footer__col4_links" rows="4" placeholder="Data Security | /data-security-compliance&#10;Verify Document | /verify-document" class="w-full rounded-lg border border-slate-300 p-2 font-mono">{{ $g('footer.col4_links') }}</textarea>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Footer Text — Second Row Content (Full-Width Admin Block)</label>
                <textarea name="footer__row2_text" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">{{ $g('footer.row2_text') }}</textarea>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Final Copyright Line (optional override)</label>
                <input type="text" name="footer__copyright" value="{{ $g('footer.copyright') }}" placeholder="Auto-generated using Legal Company Name if blank" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        {{-- 5. Anti-Fraud Public Contact Disclaimer & Email Tracking --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-3 text-sm">
                <h2 class="text-lg font-extrabold text-slate-900">5. Service Scope &amp; Payment Safety Notice</h2>
                <label class="flex items-center gap-2 text-xs font-semibold"><input type="checkbox" name="service_safety__show_notice" value="1" @checked($b('service_safety.show_notice', true))> Show the safety notice beside service and payment guidance</label>
                <textarea name="service_safety__notice_text" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">{{ $g('service_safety.notice_text') }}</textarea>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-3 text-sm">
                <h2 class="text-lg font-extrabold text-slate-900">6. Email Open Tracking</h2>
                <label class="flex items-center gap-2 text-xs font-semibold"><input type="checkbox" name="email_tracking__enabled" value="1" @checked($b('email_tracking.enabled', true))> Embed 1×1 open-tracking pixel in outbound customer emails</label>
                <label class="flex items-center gap-2 text-xs font-semibold"><input type="checkbox" name="email_tracking__notify_admin_on_open" value="1" @checked($b('email_tracking.notify_admin_on_open', true))> Email Admin Alert address on first open (IP, location, device, minutes elapsed)</label>
                <label class="flex items-center gap-2 text-xs font-semibold"><input type="checkbox" name="email_tracking__skip_admin_opens" value="1" @checked($b('email_tracking.skip_admin_opens', true))> Never track when an Admin opens an email or preview</label>
            </div>
        </div>

        {{-- 7. PWA / Web Push --}}
        <div class="grid grid-cols-1 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold text-slate-900">7. PWA Install Prompt &amp; Push Notifications</h2>
                    <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-bold">{{ $pushCount }} subscriber(s)</span>
                </div>
                <div class="flex flex-wrap gap-4 font-semibold">
                    <label class="flex items-center gap-2"><input type="checkbox" name="pwa__prompt_enabled" value="1" @checked($b('pwa.prompt_enabled', true))> Enable PWA Install / PC Bookmark Prompt</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="push__enabled" value="1" @checked($b('push.enabled', true))> Enable Push Permission Prompt</label>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Prompt Interval (Hours — default 24 = 1×/day)</label>
                        <input type="number" name="pwa__prompt_interval_hours" min="1" max="720" value="{{ $g('pwa.prompt_interval_hours', '24') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Push Mode</label>
                        <select name="push__mode" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="free_browser" @selected($g('push.mode', 'free_browser') === 'free_browser')>Free Built-In Browser Push / VAPID</option>
                            <option value="vapid" @selected($g('push.mode') === 'vapid')>Custom Self-Hosted VAPID Keys</option>
                            <option value="onesignal" @selected($g('push.mode') === 'onesignal')>OneSignal App ID</option>
                        </select>
                    </div>
                </div>
                <input type="text" name="push__vapid_public_key" value="{{ $g('push.vapid_public_key') }}" placeholder="Optional VAPID Public Key (free Web Push standard)" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                <input type="password" name="push__vapid_private_key" placeholder="{{ $g('push.vapid_private_key') ? 'VAPID Private Key saved' : 'Optional VAPID Private Key (encrypted)' }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                <input type="text" name="push__onesignal_app_id" value="{{ $g('push.onesignal_app_id') }}" placeholder="Optional OneSignal App ID" class="w-full rounded-xl border border-slate-300 px-3 py-2">
            </div>
        </div>

        <button type="submit" class="px-8 py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-extrabold text-sm shadow-lg">
            💾 Save All Brand, Footer &amp; Integration Settings
        </button>
    </form>
</div>
@endsection
