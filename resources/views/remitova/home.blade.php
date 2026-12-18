@extends('layouts.app')
@php
    $sections=$homeSections??[];
    $brand=\App\Support\BrandingConfig::site();
    $heroTitle=$sections['hero_title']??$cmsPage?->title??'';
    $heroHighlight=$sections['hero_highlight']??'';
    $heroDescription=$sections['hero_description']??$cmsPage?->subtitle??'';
    $activeTenant = app()->bound('tenant') ? app('tenant') : null;
    $isPrimaryTenant = ! $activeTenant || $activeTenant->is_primary;
    $resolvedHomeMeta = \App\Support\SeoMetaResolver::resolveHomeMeta(null, $activeTenant, null, $brand);
    $savedMetaDescription=trim((string) ($cmsPage?->meta_description ?? ''));
    $safeSavedMetaDescription=\App\Support\SeoMetaResolver::sanitizeText($savedMetaDescription, (string) ($brand['trade_name'] ?? ''));
    $homeMetaDescription=trim((string) ($resolvedHomeMeta['description'] ?? ''));
    if ($isPrimaryTenant && empty($resolvedHomeMeta['description_is_custom'])) {
        $homeMetaDescription = $safeSavedMetaDescription ?: ($homeMetaDescription ?: (trim((string) $heroDescription) ?: trim((string) ($brand['about_short'] ?? ''))));
    }
    $savedOgDescription=trim((string) ($cmsPage?->og_description ?? ''));
    $safeSavedOgDescription=\App\Support\SeoMetaResolver::sanitizeText($savedOgDescription, (string) ($brand['trade_name'] ?? ''));
    $homeOgDescription=trim((string) ($resolvedHomeMeta['og_description'] ?? ''));
    if ($isPrimaryTenant && empty($resolvedHomeMeta['description_is_custom'])) {
        $homeOgDescription = $safeSavedOgDescription ?: ($homeOgDescription ?: $homeMetaDescription);
    }
@endphp
@section('title',$cmsPage?->meta_title??'')
@section('meta_description',$homeMetaDescription)
@section('og_title',$cmsPage?->og_title??$cmsPage?->meta_title??'')
@section('og_description',$homeOgDescription)
@section('body_class','bg-slate-50 text-slate-900')
@push('head')
<script type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'Organization','name'=>$brand['trade_name']??'','slogan'=>$brand['tagline']??'','url'=>url('/'),'description'=>$homeMetaDescription],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
@section('content')
<div class="w-full">
    <section class="relative isolate overflow-hidden bg-[#0b1325] text-white min-h-[460px] md:min-h-[540px] flex items-center">
        @if($cmsPage)<div class="absolute inset-0 bg-cover bg-center opacity-20" style="background-image:url('{{ asset($cmsPage->resolvedHeroImage()) }}')" aria-hidden="true"></div>@endif
        <div class="absolute inset-0 opacity-50" aria-hidden="true" style="background:radial-gradient(circle at 72% 36%,#287259 0,transparent 30%),radial-gradient(circle at 91% 80%,#b42336 0,transparent 25%),linear-gradient(115deg,#0b1325,#132a49 58%,#163b3d)"></div>
        <div class="absolute right-[8%] top-[8%] hidden lg:block w-[440px] h-[440px] rounded-full border border-white/10 shadow-[0_0_0_44px_rgba(255,255,255,.025),0_0_0_90px_rgba(255,255,255,.02)]" aria-hidden="true"></div>
        <div class="relative z-10 w-full px-5 md:px-10 xl:px-16 py-16">
            <div class="max-w-3xl">
                <div class="inline-flex items-center gap-2 rounded-full border border-emerald-300/25 bg-white/10 px-3 py-1.5 text-[11px] font-bold text-emerald-100"><span class="h-2 w-2 rounded-full bg-[#baf365]"></span>{{ $sections['hero_brand_label']??'' }} · {{ $sections['hero_kicker']??'' }}</div>
                <h1 class="kad-h1 mt-5 max-w-3xl font-extrabold leading-[1.04] tracking-tight">{{ $heroTitle }}<br><span class="text-[#baf365]">{{ $heroHighlight }}</span></h1>
                <p class="kad-lead mt-5 max-w-2xl text-slate-200">{{ $heroDescription }}</p>
                <div class="mt-7 flex flex-wrap gap-3"><a href="{{ $sections['primary_cta_url']??'/services' }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-[#dc2626] px-6 text-sm font-extrabold text-white shadow-lg transition hover:bg-[#b91c1c]">{{ $sections['primary_cta_label']??'' }} <span aria-hidden="true">↗</span></a><a href="{{ $sections['secondary_cta_url']??'/projects' }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl border border-white/25 bg-white/10 px-6 text-sm font-bold text-white transition hover:bg-white/15">{{ $sections['secondary_cta_label']??'' }} <span aria-hidden="true">→</span></a></div>
                @if(!empty($sections['trust_points']))<div class="mt-7 flex flex-wrap gap-x-5 gap-y-2 text-xs font-semibold text-slate-200">@foreach($sections['trust_points'] as $point)<span>✓ {{ $point }}</span>@endforeach</div>@endif
            </div>
        </div>
        <div class="absolute bottom-0 left-0 h-1.5 w-full bg-gradient-to-r from-black via-white via-30% to-emerald-700" aria-hidden="true"></div>
    </section>

    <div class="kad-full relative z-10 -mt-1"><div class="mx-auto grid max-w-7xl grid-cols-2 gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xl md:grid-cols-4 md:p-5">
        <div class="p-2"><div class="text-2xl font-black text-slate-900">{{ number_format($serviceCount) }}</div><div class="mt-1 text-[11px] font-bold uppercase tracking-wide text-slate-500">{{ $sections['stat_services_label']??'' }}</div></div>
        <div class="p-2"><div class="text-2xl font-black text-slate-900">{{ $homeCategories->count() }}</div><div class="mt-1 text-[11px] font-bold uppercase tracking-wide text-slate-500">{{ $sections['stat_categories_label']??'' }}</div></div>
        <div class="p-2"><div class="text-2xl font-black text-slate-900">{{ $featuredPackages->count() }}</div><div class="mt-1 text-[11px] font-bold uppercase tracking-wide text-slate-500">{{ $sections['stat_packages_label']??'' }}</div></div>
        <div class="p-2"><div class="text-xl font-black text-slate-900">{{ $tenant?->country_name??'' }}</div><div class="mt-1 text-[11px] font-bold uppercase tracking-wide text-slate-500">{{ $sections['stat_region_label']??'' }}</div></div>
    </div></div>

    <section class="kad-full py-14 md:py-20"><div class="mx-auto max-w-7xl">
        <div class="max-w-2xl"><div class="text-xs font-black uppercase tracking-[.18em] text-emerald-700">{{ $sections['services_eyebrow']??'' }}</div><h2 class="kad-h2 mt-3 font-extrabold tracking-tight text-slate-950">{{ $sections['services_title']??'' }}</h2><p class="mt-3 text-sm leading-6 text-slate-600">{{ $sections['services_description']??'' }}</p></div>
        <div class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @forelse($homeCategories as $category)<a href="/services/{{ $category->slug }}" class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-1 hover:border-emerald-300 hover:shadow-lg"><div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-50 text-xl text-emerald-800">✦</div><h3 class="mt-4 text-base font-extrabold text-slate-900">{{ $category->name }}</h3><p class="mt-2 min-h-12 text-xs leading-5 text-slate-600">{{ $category->description }}</p><div class="mt-4 text-xs font-extrabold text-emerald-800">{{ $sections['category_action_label']??'' }} →</div></a>@empty<div class="rounded-xl border border-dashed border-slate-300 p-6 text-sm text-slate-500">{{ $sections['services_empty_state']??'' }}</div>@endforelse
        </div>
    </div></section>

    <section class="kad-full bg-white py-14 md:py-18"><div class="mx-auto max-w-7xl">
        <div class="flex flex-wrap items-end justify-between gap-3"><div><div class="text-xs font-black uppercase tracking-[.18em] text-emerald-700">{{ $sections['featured_eyebrow']??'' }}</div><h2 class="kad-h2 mt-3 font-extrabold tracking-tight text-slate-950">{{ $sections['featured_title']??'' }}</h2><p class="mt-2 text-sm text-slate-600">{{ $sections['featured_description']??'' }}</p></div><a href="/services" class="text-xs font-extrabold text-emerald-800">{{ $sections['featured_all_link_label']??'' }} →</a></div>
        <div class="mt-7 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">@forelse($featuredServices as $service)<article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><a href="/projects?service={{ $service->id }}" class="block"><img src="{{ asset($service->image_path?:'/images/remitova/service-default.svg') }}" alt="{{ $service->name }}" loading="lazy" class="h-44 w-full bg-slate-100 object-cover"><div class="p-4"><div class="text-[10px] font-bold uppercase tracking-wide text-emerald-700">{{ $service->category?->name }}</div><h3 class="mt-2 line-clamp-2 font-extrabold text-slate-900">{{ $service->name }}</h3><p class="mt-2 line-clamp-2 text-xs leading-5 text-slate-500">{{ $service->summary }}</p><div class="mt-4 flex items-center justify-between gap-2"><span class="text-xs font-extrabold">{{ $sections['service_price_prefix']??'' }} {{ tenant_money((float) $service->starting_price, $service->currency) }}</span><span class="text-xs font-black text-emerald-800">{{ $sections['service_action_label']??'' }} →</span></div></div></a></article>@empty<div class="col-span-full rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">{{ $sections['featured_empty_state']??'' }}</div>@endforelse</div>
    </div></section>

    <section class="kad-full py-14 md:py-18"><div class="mx-auto max-w-7xl">
        <div class="max-w-2xl"><div class="text-xs font-black uppercase tracking-[.18em] text-emerald-700">{{ $sections['packages_eyebrow']??'' }}</div><h2 class="kad-h2 mt-3 font-extrabold tracking-tight text-slate-950">{{ $sections['packages_title']??'' }}</h2><p class="mt-3 text-sm leading-6 text-slate-600">{{ $sections['packages_description']??'' }}</p></div>
        <div class="mt-7 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">@forelse($featuredPackages as $package)<article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><img src="{{ asset($package->image_path?:'/images/remitova/service-default.svg') }}" alt="{{ $package->name }}" loading="lazy" class="h-36 w-full bg-slate-100 object-cover"><div class="p-5"><div class="text-[10px] font-bold uppercase tracking-wide text-emerald-700">{{ $package->package_type }}</div><h3 class="mt-2 text-lg font-extrabold">{{ $package->name }}</h3><p class="mt-2 min-h-10 text-xs leading-5 text-slate-500">{{ $package->description }}</p><div class="mt-4 text-xl font-black">{{ tenant_money((float) $package->price, $package->currency) }} <span class="text-xs font-semibold text-slate-500">/ {{ str_replace('_',' ',$package->billing_cycle) }}</span></div>@if($package->features)<ul class="mt-4 space-y-2 text-xs text-slate-600">@foreach(array_slice($package->features,0,4) as $feature)<li>✓ {{ $feature }}</li>@endforeach</ul>@endif<form method="post" action="/orders" class="mt-5">@csrf<input type="hidden" name="package_id" value="{{ $package->id }}"><button class="min-h-10 w-full rounded-lg bg-[#0b1325] px-4 text-xs font-bold text-white">{{ $sections['package_request_label']??'' }}</button></form><p class="mt-2 text-[10px] text-slate-400">{{ $sections['package_signin_note']??'' }}</p></div></article>@empty<div class="col-span-full rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">{{ $sections['packages_empty_state']??'' }}</div>@endforelse</div>
    </div></section>

    <section id="domain-search" class="kad-full bg-[#0b1325] py-14 text-white md:py-18"><div class="mx-auto grid max-w-7xl gap-8 lg:grid-cols-[1fr_1fr] lg:items-center"><div><div class="text-xs font-black uppercase tracking-[.18em] text-[#baf365]">{{ $sections['domains_eyebrow']??'' }}</div><h2 class="mt-3 text-3xl font-extrabold tracking-tight">{{ $sections['domains_title']??'' }}</h2><p class="mt-3 max-w-xl text-sm leading-6 text-slate-300">{{ $sections['domains_description']??'' }}</p></div><div class="rounded-2xl border border-white/10 bg-white/5 p-5">
        <form method="post" action="/domains/search" class="flex flex-col gap-3 sm:flex-row">@csrf<label class="sr-only" for="domain-label">{{ $sections['domains_form_label']??'' }}</label><input id="domain-label" name="label" required maxlength="63" value="{{ old('label') }}" placeholder="{{ $sections['domains_search_placeholder']??'' }}" class="min-h-12 flex-1 rounded-lg border border-white/20 bg-white px-4 text-sm text-slate-900"><label class="sr-only" for="domain-tld">{{ $sections['domains_extension_label']??'' }}</label><select id="domain-tld" name="tld" class="min-h-12 rounded-lg border border-white/20 bg-white px-3 text-sm text-slate-900">@foreach(\App\Services\Remitova\DomainAvailabilityService::SUPPORTED_TLDS as $tld)<option value="{{ $tld }}" @selected(old('tld')===$tld)>.{{ $tld }}</option>@endforeach</select><button class="min-h-12 rounded-lg bg-[#dc2626] px-5 text-sm font-extrabold">{{ $sections['domains_search_label']??'' }}</button></form>
        @if($domainSearchResult)<div class="mt-4 rounded-xl border px-4 py-3 {{ $domainSearchResult['status']==='available'?'border-emerald-300/30 bg-emerald-300/10':'border-amber-300/30 bg-amber-300/10' }}"><div class="font-extrabold">{{ $domainSearchResult['domain'] }} · {{ ucfirst($domainSearchResult['status']) }}</div><p class="mt-1 text-xs text-slate-200">{{ $domainSearchResult['message'] }}</p>@if($domainSearchResult['status']==='available')<form method="post" action="/domains/request" class="mt-3">@csrf<input type="hidden" name="domain" value="{{ $domainSearchResult['domain'] }}"><button class="rounded-lg bg-white px-4 py-2 text-xs font-extrabold text-slate-900">{{ $sections['domains_request_label']??'' }}</button><p class="mt-2 text-[10px] text-slate-300">{{ $sections['domains_request_note']??'' }}</p></form>@endif</div>@endif
        <p class="mt-3 text-[10px] leading-4 text-slate-400">{{ $sections['domains_availability_note']??'' }}</p>
    </div></div></section>

    <section class="kad-full py-14 md:py-18"><div class="mx-auto max-w-7xl"><div class="max-w-2xl"><div class="text-xs font-black uppercase tracking-[.18em] text-emerald-700">{{ $sections['capabilities_eyebrow']??'' }}</div><h2 class="kad-h2 mt-3 font-extrabold tracking-tight text-slate-950">{{ $sections['capabilities_title']??'' }}</h2><p class="mt-3 text-sm leading-6 text-slate-600">{{ $sections['capabilities_description']??'' }}</p></div><div class="mt-7 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">@foreach($homeCategories as $category)<a href="/services/{{ $category->slug }}" class="rounded-xl border border-slate-200 bg-white p-5 transition hover:border-emerald-300 hover:shadow-md"><div class="text-2xl text-emerald-800">✦</div><h3 class="mt-3 font-extrabold">{{ $category->name }}</h3><p class="mt-2 text-xs leading-5 text-slate-500">{{ $category->description }}</p></a>@endforeach</div></div></section>

    <section class="kad-full pb-14"><div class="mx-auto flex max-w-7xl flex-col items-start justify-between gap-5 rounded-2xl border border-emerald-100 bg-emerald-50 p-6 md:flex-row md:items-center md:p-8"><div><h2 class="text-xl font-extrabold text-slate-950">{{ $sections['closing_title']??'' }}</h2><p class="mt-2 text-sm text-slate-600">{{ $sections['closing_description']??'' }}</p></div><a href="{{ $sections['closing_cta_url']??'/projects' }}" class="inline-flex min-h-[46px] items-center gap-2 rounded-xl bg-[#0b1325] px-5 text-sm font-bold text-white hover:bg-slate-800">{{ $sections['closing_cta_label']??'' }} <span>→</span></a></div></section>
</div>
@endsection
