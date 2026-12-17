{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $brandSite = \App\Support\BrandingConfig::site();
    $countryName = $brandSite['country_name'] ?? '';
@endphp
@extends('layouts.app')
@section('title', 'Our Offices & Locations — ' . $brandSite['trade_name'])
@section('content')
<section class="bg-[#0b1325] text-white py-12 px-4 md:px-8">
    <div class="max-w-5xl mx-auto">
        <h1 class="text-3xl font-black">Our Offices in {{ $countryName }}</h1>
        <p class="text-sm text-slate-300 mt-1">Supporting organizations and technology teams across {{ $countryName }}.</p>
        <div class="flex flex-wrap gap-2 mt-5 text-xs font-bold">
            <a href="{{ route('contact') }}" class="px-3.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20">General</a>
            <a href="{{ route('contact.sales') }}" class="px-3.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20">Business Services</a>
            <a href="{{ route('contact.support') }}" class="px-3.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20">Technical Support</a>
            <a href="{{ route('contact.offices') }}" class="px-3.5 py-1.5 rounded-lg bg-[#dc2626]">Regional Offices</a>
        </div>
    </div>
</section>
<section class="max-w-5xl mx-auto px-4 md:px-8 py-12 grid grid-cols-1 md:grid-cols-2 gap-6 text-sm">
    @foreach($offices as $off)
        @php
            $offPhone = trim((string) ($off['phone'] ?? ''));
            $offPhoneTel = preg_replace('/[^\d\+]/', '', $offPhone) ?: '';
            $offWaDigits = preg_replace('/\D+/', '', (string) ($off['whatsapp'] ?? '')) ?: '';
            $offEmail = trim((string) ($off['email'] ?? ''));
            $offHours = trim((string) ($off['hours'] ?? ''));
            $offMaps = \App\Support\BrandingConfig::safeMapsUrl((string) ($off['maps_url'] ?? ''));
            if ($offMaps === '' && ! empty($off['lat']) && ! empty($off['lng'])) {
                $offMaps = 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($off['lat'].','.$off['lng']);
            }
        @endphp
        <div class="bg-white rounded-2xl border {{ ! empty($off['is_hq']) ? 'border-red-300 ring-1 ring-red-100' : 'border-slate-200' }} p-6 space-y-3 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-extrabold text-slate-900">📍 {{ $off['city'] ?? 'Office' }}</h2>
                @if(! empty($off['is_hq']))
                    <span class="px-2.5 py-0.5 rounded-full bg-red-100 text-red-700 text-[10px] font-black uppercase">Head Office</span>
                @elseif(! empty($off['label']))
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold uppercase">{{ $off['label'] }}</span>
                @endif
            </div>
            @if(! empty($off['address']))
                <p class="text-slate-600 leading-relaxed">{{ $off['address'] }}</p>
            @endif
            <div class="space-y-1 text-xs font-semibold text-slate-700 pt-1">
                @if($offPhone !== '')
                    <p>📞 <a href="tel:{{ $offPhoneTel }}" class="hover:text-[#dc2626] underline">{{ $offPhone }}</a></p>
                @endif
                @if($offEmail !== '')
                    <p>📧 <a href="mailto:{{ $offEmail }}" class="hover:text-[#dc2626] underline">{{ $offEmail }}</a></p>
                @endif
                @if($offHours !== '')
                    <p class="text-slate-500">🕒 {{ $offHours }}</p>
                @endif
            </div>
            @if($offMaps !== '' || $offWaDigits !== '')
                <div class="flex flex-wrap gap-2 pt-2">
                    @if($offMaps !== '')
                        <a href="{{ $offMaps }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-[#0b1325] hover:bg-slate-800 text-white text-xs font-bold">🗺️ Open in Maps →</a>
                    @endif
                    @if($offWaDigits !== '')
                        <a href="https://wa.me/{{ $offWaDigits }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">💬 WhatsApp Office</a>
                    @endif
                </div>
            @endif
        </div>
    @endforeach
</section>
@endsection
