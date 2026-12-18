{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', ($moduleTitle ?? 'Module Temporarily Unavailable').' — ' . \App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<section class="w-full px-4 md:px-8 lg:px-12 xl:px-16 py-20">
    <div class="max-w-2xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-lg p-8 md:p-12 text-center space-y-5">
        <div class="w-16 h-16 mx-auto rounded-2xl bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center text-3xl">🚦</div>
        <h1 class="text-2xl md:text-3xl font-extrabold text-slate-900">{{ $moduleTitle ?? 'Module Temporarily Unavailable' }}</h1>
        <p class="text-sm md:text-base text-slate-600 leading-relaxed">{{ $reason ?? 'This feature is temporarily paused or in maintenance mode by the administrator.' }}</p>
        <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
            <a href="{{ $fallbackUrl ?? route('home') }}" class="inline-flex items-center justify-center min-h-[44px] px-6 rounded-xl bg-[#0b1325] text-white font-bold text-sm hover:bg-slate-800 transition">
                {{ $fallbackLabel ?? 'Return Home' }} →
            </a>
            <a href="{{ route('contact') }}" class="inline-flex items-center justify-center min-h-[44px] px-6 rounded-xl border border-slate-300 text-slate-700 font-bold text-sm hover:bg-slate-50 transition">
                Contact Sourcing Desk
            </a>
        </div>
    </div>
</section>
@endsection
