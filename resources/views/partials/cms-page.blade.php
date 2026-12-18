{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', ($page->meta_title ?? null) ?: (($fallbackTitle ?? \App\Support\BrandingConfig::site()['trade_name']).' | ' . \App\Support\BrandingConfig::site()['trade_name']))
@section('meta_description', ($page->meta_description ?? null) ?: ($fallbackSubtitle ?? 'Digital services, infrastructure and business operations from Remitova.'))
@section('meta_keywords', $page->meta_keywords ?? \App\Models\Setting::getValue('seo.default_keywords', 'digital services, hosting, domains, software development, Remitova'))
@section('meta_robots', $page->robots ?? 'index, follow')
@section('og_title', ($page->og_title ?? null) ?: (($page->meta_title ?? null) ?: ($page->title ?? '')))
@section('og_description', ($page->og_description ?? null) ?: (($page->meta_description ?? null) ?: ($page->subtitle ?? '')))
@if(!empty($page->og_image))
    @section('og_image', str_starts_with($page->og_image, 'http') ? $page->og_image : (function_exists('tenant_url') ? tenant_url($page->og_image) : url($page->og_image)))
    @section('og_image_alt', ($page->og_title ?? null) ?: ($page->title ?? ''))
@endif
@if(!empty($page->canonical_url))
    @section('canonical', $page->canonical_url)
@endif

@section('content')
<section class="bg-[#0b1325] text-white py-12 px-4 md:px-8 border-b border-slate-800">
    <div class="max-w-5xl mx-auto">
        <nav class="text-xs text-slate-400 mb-3 flex items-center gap-1.5" aria-label="Breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-white">Home</a>
            <span>/</span>
            <span class="text-amber-300">{{ $page->title ?? $fallbackTitle ?? 'Page' }}</span>
        </nav>
        <h1 class="text-3xl sm:text-4xl font-black tracking-tight">{{ $page->title ?? $fallbackTitle ?? \App\Support\BrandingConfig::site()['trade_name'] }}</h1>
        @if(($page->subtitle ?? $fallbackSubtitle ?? '') !== '')
            <p class="text-slate-300 text-sm sm:text-base mt-2 max-w-2xl">{{ $page->subtitle ?? $fallbackSubtitle }}</p>
        @endif
        @if(!empty($subNav))
            <div class="flex flex-wrap gap-2 mt-6">
                @foreach($subNav as [$r, $lbl])
                    <a href="{{ route($r) }}" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition {{ request()->routeIs($r) ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">{{ $lbl }}</a>
                @endforeach
            </div>
        @endif
    </div>
</section>

<section class="max-w-5xl mx-auto px-4 md:px-8 py-12">
    @if(!empty($page->content))
        <article class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-10 prose max-w-none text-slate-700 leading-relaxed space-y-4">
            {!! \App\Support\HtmlSanitizer::clean($page->content) !!}
        </article>
    @elseif(!empty($fallbackBody))
        <article class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-10 text-sm text-slate-700 leading-relaxed space-y-4">
            {!! \App\Support\HtmlSanitizer::clean($fallbackBody) !!}
        </article>
    @endif
    @yield('extra_section')
</section>
@endsection
