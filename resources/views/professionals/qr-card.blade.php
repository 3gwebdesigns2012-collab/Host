{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', $profile->full_name.' — Digital QR Business Card')

@section('content')
<div class="bg-slate-100 py-12 min-h-[75vh] flex items-center justify-center px-4">
    <div class="w-full max-w-md space-y-4">
        <div class="bg-[#0b1325] text-white rounded-3xl overflow-hidden shadow-2xl border border-slate-700">
            <div class="h-1.5 flex">
                <span class="flex-1 bg-black"></span>
                <span class="flex-1 bg-[#dc2626]"></span>
                <span class="flex-1 bg-[#15803d]"></span>
            </div>
            <div class="p-7 text-center space-y-4">
                <div class="text-[10px] font-black uppercase tracking-widest text-amber-300">{{ strtoupper(\App\Support\BrandingConfig::site()['trade_name']) }} · VERIFIED PROFESSIONAL</div>
                @if($profile->photo_path)
                    <img src="{{ $profile->photo_path }}" alt="{{ $profile->full_name }}" class="w-20 h-20 rounded-2xl object-cover mx-auto border-2 border-white kad-no-wm">
                @else
                    <div class="w-20 h-20 rounded-2xl bg-[#dc2626] mx-auto flex items-center justify-center font-black text-2xl">{{ strtoupper(substr($profile->full_name, 0, 2)) }}</div>
                @endif
                <div>
                    <h1 class="text-xl font-black">{{ $profile->full_name }}</h1>
                    <p class="text-xs text-slate-300 mt-0.5">{{ $profile->headline ?: $profile->portalType?->name }}</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">{{ $profile->organization_name }} · {{ $profile->county }}, {{ \App\Support\BrandingConfig::site()['country_name'] }}</p>
                </div>
                @if($badge)
                    <span class="inline-block px-3 py-1 rounded-full text-[11px] font-black" style="background:{{ $badge->color_hex }}">{{ $badge->icon }} {{ $badge->name }} · {{ number_format($profile->points) }} pts</span>
                @endif
                <div class="bg-white rounded-2xl p-4 inline-block mx-auto">
                    <img src="{{ $qrUri }}" alt="QR Code" class="w-44 h-44 mx-auto kad-no-wm">
                    <img src="{{ $barcodeUri }}" alt="Barcode" class="h-9 mx-auto mt-2 kad-no-wm">
                </div>
                <div class="text-xs text-slate-300 space-y-1">
                    @if($profile->phone)<div>📞 {{ $profile->phone }}</div>@endif
                    @if($profile->email)<div>✉️ {{ $profile->email }}</div>@endif
                </div>
            </div>
        </div>
        <div class="flex flex-wrap justify-center gap-2 text-xs no-print">
            <a href="{{ route('professionals.vcard', $profile->slug) }}" class="px-4 py-2.5 rounded-xl bg-emerald-600 text-white font-extrabold">📇 Download .vcf</a>
            <a href="{{ route('professionals.cv.pdf', $profile->slug) }}" target="_blank" class="px-4 py-2.5 rounded-xl bg-[#0b1325] text-white font-extrabold">📄 PDF CV</a>
            <button type="button" onclick="window.print()" class="px-4 py-2.5 rounded-xl bg-white border border-slate-300 font-bold text-slate-800">🖨️ Print Card</button>
            <a href="{{ route('professionals.show', $profile->slug) }}" class="px-4 py-2.5 rounded-xl bg-white border border-slate-300 font-bold text-slate-800">← Profile</a>
        </div>
    </div>
</div>
@endsection
