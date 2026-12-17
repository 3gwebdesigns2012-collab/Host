{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Global SEO, OpenGraph & robots.txt')
@section('page_title', 'SEO, OpenGraph, Schema & robots.txt')

@section('content')
<div class="space-y-6 text-xs">
    <form method="POST" action="{{ route('admin.settings.seo.global') }}" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-black text-sm text-[#0b1325]">🔍 Global SEO, OpenGraph &amp; robots.txt Editor</h2>
            <div class="flex gap-3 font-bold">
                <a href="/sitemap.xml" target="_blank" class="text-emerald-700 hover:underline">sitemap.xml ↗</a>
                <a href="/sitemap-blog.xml" target="_blank" class="text-emerald-700 hover:underline">sitemap-blog.xml ↗</a>
                <a href="/robots.txt" target="_blank" class="text-sky-700 hover:underline">robots.txt ↗</a>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <div class="flex justify-between mb-1">
                    <label class="font-bold">Default Site Meta Title</label>
                    <span class="text-[10px] font-bold {{ mb_strlen((string) $global['default_title']) <= 60 ? 'text-emerald-700' : 'text-amber-700' }}" id="g-mt-cnt">{{ mb_strlen((string) $global['default_title']) }}/60</span>
                </div>
                <input type="text" name="default_title" maxlength="190" value="{{ $global['default_title'] }}" oninput="document.getElementById('g-mt-cnt').textContent=this.value.length+'/60'" class="w-full px-3 py-2 rounded-xl border">
            </div>
            <div>
                <div class="flex justify-between mb-1">
                    <label class="font-bold">Default Site Meta Description</label>
                    <span class="text-[10px] font-bold {{ mb_strlen((string) $global['default_description']) <= 160 ? 'text-emerald-700' : 'text-amber-700' }}" id="g-md-cnt">{{ mb_strlen((string) $global['default_description']) }}/160</span>
                </div>
                <textarea name="default_description" rows="2" maxlength="320" oninput="document.getElementById('g-md-cnt').textContent=this.value.length+'/160'" class="w-full px-3 py-2 rounded-xl border">{{ $global['default_description'] }}</textarea>
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div><label class="block font-bold mb-1">Title Suffix</label><input type="text" name="site_title_suffix" value="{{ $global['site_title_suffix'] }}" class="w-full px-3 py-2 rounded-xl border"></div>
            <div><label class="block font-bold mb-1">Twitter / X Handle</label><input type="text" name="twitter_handle" value="{{ $global['twitter_handle'] }}" class="w-full px-3 py-2 rounded-xl border"></div>
            <div><label class="block font-bold mb-1">Google Verification Code</label><input type="text" name="google_verification" value="{{ $global['google_verification'] }}" class="w-full px-3 py-2 rounded-xl border"></div>
            <div><label class="block font-bold mb-1">Crawl Delay (sec)</label><input type="number" name="crawl_delay" min="0" max="60" value="{{ $global['crawl_delay'] }}" class="w-full px-3 py-2 rounded-xl border"></div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-center p-4 rounded-xl bg-slate-50 border">
            <div class="space-y-2">
                <label class="block font-bold">Default OG Share Image (Upload to Replace)</label>
                @if(! empty($global['default_og_image']))
                    <a href="{{ $global['default_og_image'] }}" target="_blank" class="block overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                        <img src="{{ $global['default_og_image'] }}" alt="{{ \App\Support\BrandingConfig::imageAlt('Default Open Graph share image preview') }}" class="w-full h-28 object-cover object-top">
                    </a>
                @endif
                <input type="file" name="og_image_file" accept=".jpg,.jpeg,.png,.webp" class="w-full bg-white p-1.5 rounded-lg border">
                <span class="block text-[10px] text-slate-500">Current: <code>{{ $global['default_og_image'] }}</code> (recommended 2400×1260 / 1200×630)</span>
            </div>
            <label class="inline-flex items-center gap-2 font-bold"><input type="checkbox" name="schema_enabled" value="1" @checked($global['schema_enabled'])> Enable JSON-LD Schema Markup</label>
            <label class="inline-flex items-center gap-2 font-bold"><input type="checkbox" name="block_ai_scrapers" value="1" @checked($global['block_ai_scrapers'])> Block AI Scraper Bots</label>
        </div>
        <div>
            <label class="block font-bold mb-1">Dynamic <code>/robots.txt</code> Content</label>
            <textarea name="robots_txt" rows="7" class="w-full px-3 py-2 rounded-xl border font-mono text-[11px] bg-slate-50">{{ $global['robots_txt'] }}</textarea>
        </div>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#0b1325] text-white font-extrabold">Save Global SEO &amp; robots.txt</button>
    </form>

    {{-- Per-Page SEO & Branded OG Overrides --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3 bg-[#0b1325] text-white font-extrabold uppercase flex flex-wrap justify-between gap-2">
            <span>Per-Page Meta, Branded OG Images &amp; Schema Overrides ({{ $pages->count() }})</span>
            <span class="text-[10px] font-semibold text-emerald-300">Google Targets: Title ≤ 60 chars · Description 130–160 chars</span>
        </div>
        <div class="divide-y divide-slate-100">
            @foreach($pages as $pg)
                @php
                    $tl = mb_strlen((string) $pg->meta_title);
                    $dl = mb_strlen((string) $pg->meta_description);
                @endphp
                <form method="POST" action="{{ route('admin.settings.seo.page', $pg) }}" enctype="multipart/form-data" class="p-4 space-y-3">
                    @csrf
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-black text-slate-900">{{ $pg->label }} <code class="text-[10px] text-slate-500 ml-1">{{ $pg->key }}</code></span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $tl <= 60 ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">Title: {{ $tl }}/60</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $dl <= 160 ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">Desc: {{ $dl }}/160</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="text" name="robots" value="{{ $pg->robots }}" class="w-32 px-2 py-1 rounded border text-[11px]" title="Robots">
                            <input type="text" name="schema_type" value="{{ $pg->schema_type ?? 'WebPage' }}" class="w-32 px-2 py-1 rounded border text-[11px]" title="Schema Type">
                            <button type="submit" class="px-4 py-1.5 rounded-lg bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold">Save</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 items-start">
                        <div class="lg:col-span-3 space-y-1.5">
                            @if(! empty($pg->og_image))
                                <a href="{{ $pg->og_image }}" target="_blank" class="block rounded-xl overflow-hidden border border-slate-200 shadow-sm bg-slate-900">
                                    <img src="{{ $pg->og_image }}" alt="{{ \App\Support\BrandingConfig::imageAlt($pg->label.' Open Graph preview') }}" loading="lazy" class="w-full aspect-[1200/630] object-cover">
                                </a>
                            @endif
                            <input type="text" name="og_image" value="{{ $pg->og_image }}" placeholder="/images/remitova-og.jpg" class="w-full px-2.5 py-1 rounded-lg border text-[10px] font-mono bg-slate-50">
                            <input type="file" name="og_image_file" accept=".jpg,.jpeg,.png,.webp" class="w-full px-2 py-1 rounded-lg border bg-slate-50 text-[10px]" title="Upload replacement OG image">
                        </div>
                        <div class="lg:col-span-9 grid grid-cols-1 md:grid-cols-2 gap-2.5">
                            <input type="text" name="meta_title" required value="{{ $pg->meta_title }}" placeholder="Meta Title (50–60 chars)" class="px-3 py-1.5 rounded-lg border font-semibold">
                            <input type="text" name="meta_keywords" value="{{ $pg->meta_keywords }}" placeholder="Focus Keywords (comma-separated)" class="px-3 py-1.5 rounded-lg border">
                            <textarea name="meta_description" rows="2" required placeholder="Meta Description (140–158 chars)" class="md:col-span-2 px-3 py-1.5 rounded-lg border">{{ $pg->meta_description }}</textarea>
                            <input type="text" name="og_title" value="{{ $pg->og_title }}" placeholder="OG Title (optional)" class="px-3 py-1.5 rounded-lg border">
                            <input type="text" name="og_description" value="{{ $pg->og_description }}" placeholder="OG Description (defaults to Meta Description)" class="px-3 py-1.5 rounded-lg border">
                        </div>
                    </div>
                </form>
            @endforeach
        </div>
    </div>
</div>
@endsection
