{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', $profile->full_name.' — '.$profile->portalType?->name.' | ' . \App\Support\BrandingConfig::site()['trade_name'])

@section('content')
@php
    $shareUrl = urlencode($profile->publicUrl());
    $shareText = urlencode("Check out {$profile->full_name} ({$profile->headline}) — Verified on " . \App\Support\BrandingConfig::site()['trade_name']);
@endphp
<div class="bg-slate-50 py-10 min-h-[75vh]">
    <div class="kad-full max-w-5xl mx-auto space-y-6">
        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs font-bold">✅ {{ session('success') }}</div>
        @endif

        @if(! $profile->isPubliclyVisible())
            <div class="p-4 rounded-2xl bg-amber-50 border-2 border-amber-300 text-amber-950 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="text-xs">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-200 text-amber-950 font-black uppercase tracking-wider text-[10px] mr-1.5">🔒 PRIVATE PROFILE</span>
                    <strong class="font-black">Visible only to you (owner) and Admin.</strong>
                    This profile link is currently hidden from public directory searches, QR cards, vCard downloads &amp; PDF CVs because its package expired or is inactive (account NOT deleted or suspended).
                </div>
                <a href="{{ route('professionals.packages') }}" class="shrink-0 px-4 py-2 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white text-xs font-black">Renew to Make Public →</a>
            </div>
        @endif

        <div class="bg-white rounded-3xl border border-slate-200 overflow-hidden shadow-sm">
            <div class="h-32 sm:h-44 bg-gradient-to-r from-[#0b1325] via-[#1e3a8a] to-[#0b1325] relative">
                @if($profile->cover_path)<img src="{{ $profile->cover_path }}" alt="Cover" class="w-full h-full object-cover opacity-50">@endif
            </div>
            <div class="px-6 sm:px-8 pb-8 -mt-12 relative">
                <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                    <div class="flex items-end gap-4">
                        @if($profile->photo_path)
                            <img src="{{ $profile->photo_path }}" alt="{{ $profile->full_name }}" class="w-24 h-24 rounded-2xl object-cover border-4 border-white shadow-lg bg-white kad-no-wm">
                        @else
                            <div class="w-24 h-24 rounded-2xl bg-[#dc2626] text-white border-4 border-white shadow-lg flex items-center justify-center font-black text-3xl">{{ strtoupper(substr($profile->full_name, 0, 2)) }}</div>
                        @endif
                        <div>
                            <h1 class="text-2xl sm:text-3xl font-black text-slate-900">{{ $profile->full_name }}</h1>
                            <p class="text-sm font-semibold text-slate-600">
                                {{ $profile->headline ?: $profile->portalType?->name }}
                                @if($profile->organization_name) · <span class="text-slate-800 font-bold">{{ $profile->organization_name }}</span>@endif
                            </p>
                            <div class="flex flex-wrap gap-2 mt-2 text-[11px] font-extrabold">
                                <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-800">{{ $profile->portalType?->icon }} {{ $profile->portalType?->name }}</span>
                                @if($profile->kyc_status === 'verified')
                                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800">✓ KYC Verified</span>
                                @endif
                                @if($badge)
                                    <span class="px-2.5 py-0.5 rounded-full text-white" style="background:{{ $badge->color_hex }}">{{ $badge->icon }} {{ $badge->name }} ({{ number_format($profile->points) }} pts)</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900">⭐ {{ number_format($profile->points) }} Trust Pts</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-xs" x-data="{ docLang: 'en' }">
                        <div class="inline-flex rounded-xl overflow-hidden border border-slate-300 bg-white">
                            <select x-model="docLang" aria-label="Document Language" class="px-2.5 py-2 text-xs font-bold text-slate-800 bg-slate-50 border-r border-slate-300 outline-none">
                                <option value="en">EN</option>
                                <option value="sw">Kiswahili</option>
                            </select>
                            <a :href="'{{ route('professionals.cv.pdf', $profile->slug) }}?lang=' + docLang" target="_blank" class="px-3.5 py-2 bg-[#0b1325] text-white font-extrabold">📄 PDF CV</a>
                        </div>
                        <a href="{{ route('professionals.card', $profile->slug) }}" class="px-4 py-2.5 rounded-xl border border-slate-300 bg-white font-extrabold text-slate-800">🪪 QR Card</a>
                        <a href="{{ route('professionals.vcard', $profile->slug) }}" class="px-4 py-2.5 rounded-xl border border-slate-300 bg-white font-extrabold text-slate-800">📇 Save vCard</a>
                        @if(auth()->id() === $profile->user_id)
                            <a href="{{ route('professional.wizard') }}" class="px-4 py-2.5 rounded-xl bg-[#dc2626] text-white font-extrabold">✏️ Edit</a>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mt-8">
                    <div class="lg:col-span-2 space-y-6 text-sm">
                        @if($profile->summary)
                            <div>
                                <h2 class="text-xs font-black uppercase tracking-wider text-slate-500 mb-2">Professional Summary</h2>
                                <p class="text-slate-700 leading-relaxed whitespace-pre-line">{{ $profile->summary }}</p>
                            </div>
                        @endif

                        @if(!empty($profile->skills_json))
                            <div>
                                <h2 class="text-xs font-black uppercase tracking-wider text-slate-500 mb-2">Skills &amp; Specializations</h2>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($profile->skills_json as $sk)
                                        <span class="px-3 py-1 rounded-full bg-slate-100 text-slate-800 text-xs font-bold">{{ $sk }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if(!empty($profile->experience_json))
                            <div>
                                <h2 class="text-xs font-black uppercase tracking-wider text-slate-500 mb-2">Work Experience</h2>
                                <div class="space-y-3">
                                    @foreach($profile->experience_json as $exp)
                                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 text-xs">
                                            <div class="font-black text-slate-900">{{ $exp['role'] ?? '' }} — {{ $exp['company'] ?? '' }}</div>
                                            @if(!empty($exp['period']))<div class="text-slate-500">{{ $exp['period'] }}</div>@endif
                                            @if(!empty($exp['details']))<p class="mt-1 text-slate-700">{{ $exp['details'] }}</p>@endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if(!empty($profile->services_json))
                            <div>
                                <h2 class="text-xs font-black uppercase tracking-wider text-slate-500 mb-2">Services &amp; Indicative Rates</h2>
                                <div class="divide-y divide-slate-100 border border-slate-200 rounded-2xl overflow-hidden text-xs">
                                    @foreach($profile->services_json as $srv)
                                        @php($serviceName = is_array($srv) ? ($srv['service'] ?? '') : (string) $srv)
                                        <div class="px-4 py-3 flex items-center justify-between bg-white">
                                            <span class="font-bold text-slate-900">{{ $serviceName }} @if(is_array($srv) && !empty($srv['duration']))<span class="text-slate-400">({{ $srv['duration'] }})</span>@endif</span>
                                            <span class="font-black text-[#dc2626]">{{ is_array($srv) && !empty($srv['price_usd']) ? tenant_money((float) $srv['price_usd'], 'USD') : 'Request a quote' }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if(!empty($profile->portfolio_photos_json))
                            <div>
                                <h2 class="text-xs font-black uppercase tracking-wider text-slate-500 mb-2">Portfolio &amp; Past Work</h2>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                    @foreach($profile->portfolio_photos_json as $p)
                                        <div class="relative rounded-xl overflow-hidden border aspect-[4/3]">
                                            <img src="{{ $p }}" alt="Work sample" class="w-full h-full object-cover">
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- Sidebar: Contact, QR & Share --}}
                    <aside class="space-y-4 text-xs">
                        <div class="p-5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2.5">
                            <div class="font-black uppercase text-slate-700">Contact &amp; Location</div>
                            <div>📍 {{ $profile->town ? $profile->town.', ' : '' }}{{ $profile->county }}, {{ \App\Support\BrandingConfig::site()['country_name'] }}</div>
                            <div>🕒 {{ $profile->years_experience }} year(s) experience</div>
                            @if($profile->hourly_rate_usd)<div>💵 From {{ tenant_money((float) $profile->hourly_rate_usd, 'USD') }} / hr</div>@endif
                            @if($profile->phone)<a href="tel:{{ $profile->phone }}" class="block w-full text-center py-2.5 rounded-xl bg-[#0b1325] text-white font-extrabold mt-2">📞 Call {{ $profile->phone }}</a>@endif
                            @if($profile->whatsapp)<a href="https://wa.me/{{ preg_replace('/\D+/', '', $profile->whatsapp) }}" target="_blank" class="block w-full text-center py-2.5 rounded-xl bg-[#25D366] text-white font-extrabold">💬 WhatsApp</a>@endif
                        </div>

                        <div class="p-5 rounded-2xl bg-white border border-slate-200 text-center space-y-2">
                            <img src="{{ $qrUri }}" alt="Profile QR Code" class="w-36 h-36 mx-auto border rounded-xl p-1 kad-no-wm">
                            <div class="font-bold text-slate-700">Scan to View Verified Profile</div>
                            @if($nextTier)
                                <div class="text-[10px] text-slate-500">{{ number_format(max(0, $nextTier->min_points - $profile->points)) }} pts to {{ $nextTier->icon }} {{ $nextTier->name }}</div>
                            @endif
                        </div>

                        <div class="p-4 rounded-2xl bg-white border border-slate-200 space-y-2">
                            <div class="font-black uppercase text-slate-700">Share Profile</div>
                            <div class="grid grid-cols-2 gap-2">
                                <a href="https://wa.me/?text={{ $shareText }}%20{{ $shareUrl }}" target="_blank" class="py-2 rounded-lg bg-emerald-50 text-emerald-800 font-bold text-center">WhatsApp</a>
                                <a href="https://twitter.com/intent/tweet?text={{ $shareText }}&url={{ $shareUrl }}" target="_blank" class="py-2 rounded-lg bg-slate-100 text-slate-800 font-bold text-center">X / Twitter</a>
                                <a href="https://www.linkedin.com/sharing/share-offsite/?url={{ $shareUrl }}" target="_blank" class="py-2 rounded-lg bg-sky-50 text-sky-800 font-bold text-center">LinkedIn</a>
                                <button type="button" onclick="navigator.clipboard?.writeText('{{ $profile->publicUrl() }}'); this.textContent='Copied!';" class="py-2 rounded-lg bg-red-50 text-red-700 font-bold">Copy Link</button>
                            </div>
                        </div>
                    </aside>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
