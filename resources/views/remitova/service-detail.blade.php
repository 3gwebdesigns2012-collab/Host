@extends('layouts.app')
@section('title', ($service->seo_title ?: $service->name).' | Remitova')
@section('meta_description', $service->seo_description ?: ($service->summary ?: \Illuminate\Support\Str::limit(strip_tags($service->description ?? ''), 155)))
@section('canonical', $canonical)
@section('content')
@php
    $serviceSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Service',
        'name' => $service->name,
        'description' => $service->summary ?: \Illuminate\Support\Str::limit(strip_tags($service->description ?? ''), 300),
        'provider' => ['@type' => 'Organization', 'name' => \App\Support\BrandingConfig::site()['trade_name']],
        'areaServed' => $service->region_codes ?: ($tenant?->country_name ?? 'Worldwide'),
        'offers' => ['@type' => 'Offer', 'price' => (string) $service->starting_price, 'priceCurrency' => $service->currency, 'availability' => 'https://schema.org/InStock'],
    ];
@endphp
<script type="application/ld+json">@json($serviceSchema)</script>
<div class="kad-full bg-slate-50 py-8 md:py-12">
    <div class="mx-auto max-w-6xl px-4 md:px-8">
        <nav aria-label="Breadcrumb" class="mb-6 text-xs text-slate-500"><a class="hover:text-emerald-800" href="/">Home</a><span class="px-2">/</span><a class="hover:text-emerald-800" href="/services">Services</a><span class="px-2">/</span><a class="hover:text-emerald-800" href="/services/{{ $category->slug }}">{{ $category->name }}</a><span class="px-2">/</span><span class="font-semibold text-slate-800">{{ $service->name }}</span></nav>
        <div class="grid gap-7 lg:grid-cols-[minmax(0,1.4fr)_minmax(300px,.6fr)]">
            <main class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:p-10">
                <div class="text-[10px] font-black uppercase tracking-[.18em] text-emerald-700">{{ $category->name }} · {{ \Illuminate\Support\Str::headline($service->service_type) }}</div>
                <h1 class="mt-3 text-3xl font-black tracking-tight text-slate-950 md:text-4xl">{{ $service->name }}</h1>
                @if($service->summary)<p class="mt-4 max-w-3xl text-base leading-7 text-slate-600">{{ $service->summary }}</p>@endif
                @if($service->description)<div class="prose prose-slate mt-7 max-w-none">{!! \App\Support\HtmlSanitizer::clean($service->description) !!}</div>@endif
                @if(is_array($service->features) && count($service->features))
                    <section class="mt-8"><h2 class="text-lg font-extrabold">What’s included</h2><ul class="mt-4 grid gap-3 sm:grid-cols-2">@foreach($service->features as $feature)<li class="flex gap-3 rounded-xl bg-slate-50 p-3 text-sm text-slate-700"><span class="font-black text-emerald-700">✓</span><span>{{ $feature }}</span></li>@endforeach</ul></section>
                @endif
                @if(is_array($service->region_codes) && count($service->region_codes))<p class="mt-7 text-xs text-slate-500">Available in: {{ implode(', ',$service->region_codes) }}</p>@endif
            </main>
            <aside class="h-fit rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:p-7">
                <div class="text-xs font-bold text-slate-500">Indicative starting price</div>
                <div class="mt-2 text-3xl font-black text-slate-950">{{ tenant_money((float) $service->starting_price, $service->currency) }}</div>
                <p class="mt-2 text-xs leading-5 text-slate-500">Final scope, delivery, applicable tax and price are confirmed in your written order or proposal.</p>
                @auth
                    <form method="post" action="{{ route('remitova.order-create') }}" class="mt-6">@csrf<input type="hidden" name="service_id" value="{{ $service->id }}"><button class="min-h-12 w-full rounded-xl bg-[#0b1325] px-4 text-sm font-extrabold text-white hover:bg-emerald-800">Request this service</button></form>
                @else
                    <a href="{{ route('login') }}" class="mt-6 flex min-h-12 items-center justify-center rounded-xl bg-[#0b1325] px-4 text-sm font-extrabold text-white hover:bg-emerald-800">Sign in to request</a>
                @endauth
                <a href="/projects" class="mt-3 flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-xs font-bold text-slate-700 hover:bg-slate-50">Discuss a custom scope</a>
                <div class="mt-6 border-t border-slate-100 pt-5 text-xs text-slate-500"><div class="flex justify-between gap-3"><span>Delivery type</span><strong class="text-slate-700">{{ \Illuminate\Support\Str::headline($service->service_type) }}</strong></div><div class="mt-3 flex justify-between gap-3"><span>Service category</span><strong class="text-right text-slate-700">{{ $category->name }}</strong></div></div>
            </aside>
        </div>
        @if($relatedPackages->isNotEmpty())<section class="mt-10"><div class="mb-4 flex items-end justify-between gap-3"><div><h2 class="text-xl font-black">Related packages</h2><p class="mt-1 text-xs text-slate-500">Available packages in {{ $category->name }}.</p></div><a href="/packages" class="text-xs font-bold text-emerald-800">Browse all →</a></div><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">@foreach($relatedPackages as $package)<article class="rounded-2xl border border-slate-200 bg-white p-5"><h3 class="font-extrabold">{{ $package->name }}</h3><p class="mt-2 text-xs text-slate-500">{{ $package->description }}</p><div class="mt-4 font-black">{{ tenant_money((float) $package->price, $package->currency) }} <span class="text-xs font-medium text-slate-500">/ {{ str_replace('_',' ',$package->billing_cycle) }}</span></div></article>@endforeach</div></section>@endif
    </div>
</div>
@endsection
