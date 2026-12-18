{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@php
    $brandSite = \App\Support\BrandingConfig::site();
    $safeBrand = \App\Support\SeoMetaResolver::safeBrandName($brandSite);
    $countryName = $brandSite['country_name'] ?? 'Kenya';
    $canonical = $post->canonical_url ?: (function_exists('tenant_url') ? tenant_url('/blog/'.$post->slug) : url('/blog/'.$post->slug));
    $ogImageUrl = $post->resolvedOgImageUrl();
    $ogImageSrc = $post->resolvedOgImagePath();
    $featuredSrc = $post->resolvedFeaturedImage();
    $heroAlt = $post->imageAlt("{$post->category} digital services article cover");
    $ogAlt = $post->imageAlt('Branded magazine summary & OpenGraph card');
    $authorName = $post->author?->name ?: "{$safeBrand} Editorial Desk";
    $shareUrl = urlencode($canonical);
    $shareText = urlencode($post->title.' — '.$safeBrand);
    $postTags = is_array($post->tags) ? array_values(array_filter($post->tags)) : [];
    $articleSchema = $post->toSchemaOrg($canonical);
    $breadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => function_exists('tenant_url') ? tenant_url('/') : url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog & Magazine', 'item' => route('blog')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $post->category ?: 'Guides', 'item' => route('blog.category', $post->category_slug ?: \Illuminate\Support\Str::slug($post->category ?: 'guides'))],
            ['@type' => 'ListItem', 'position' => 4, 'name' => $post->title, 'item' => $canonical],
        ],
    ];
@endphp

@section('title', $post->resolvedMetaTitle())
@section('meta_description', $post->resolvedMetaDescription())
@section('meta_keywords', $post->meta_keywords ?: implode(', ', $postTags))
@section('canonical', $canonical)
@section('og_type', 'article')
@section('og_title', $post->resolvedMetaTitle())
@section('og_description', $post->resolvedMetaDescription())
@section('og_image', $ogImageUrl)
@section('og_image_alt', $ogAlt)

@push('head')
<meta property="article:section" content="{{ $post->category }}">
@if($post->published_at)
<meta property="article:published_time" content="{{ $post->published_at->toIso8601String() }}">
@endif
<meta property="article:modified_time" content="{{ optional($post->updated_at ?? $post->published_at)->toIso8601String() }}">
@foreach($postTags as $tg)
<meta property="article:tag" content="{{ $tg }}">
@endforeach
<script type="application/ld+json">{!! json_encode($articleSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
<script type="application/ld+json">{!! json_encode($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
<style>
    .editorial-prose p { margin-bottom: 1.05rem; line-height: 1.82; color: #1e293b; font-size: 1.02rem; }
    .editorial-prose h2 { font-size: 1.4rem; font-weight: 900; color: #0b1325; margin-top: 1.75rem; margin-bottom: 0.7rem; padding-bottom: 0.35rem; border-bottom: 2px solid #f1f5f9; letter-spacing: -0.015em; clear: none; }
    .editorial-prose h3 { font-size: 1.12rem; font-weight: 800; color: #0b1325; margin-top: 1.35rem; margin-bottom: 0.5rem; }
    .editorial-prose ul, .editorial-prose ol { margin: 0.9rem 0 1.2rem 1.35rem; color: #334155; }
    .editorial-prose ul { list-style: disc; }
    .editorial-prose ol { list-style: decimal; }
    .editorial-prose li { margin-bottom: 0.45rem; line-height: 1.72; }
    .editorial-prose a { color: #dc2626; font-weight: 700; text-decoration: underline; text-underline-offset: 2px; }
    .editorial-prose a:hover { color: #991b1b; }
    .editorial-prose blockquote { border-left: 4px solid #dc2626; background: #f8fafc; padding: 0.95rem 1.15rem; border-radius: 0 0.75rem 0.75rem 0; margin: 1.2rem 0; color: #0b1325; font-size: 0.96rem; clear: both; }
    .editorial-prose table { width: 100%; border-collapse: collapse; margin: 1.25rem 0; font-size: 0.88rem; border: 1px solid #e2e8f0; border-radius: 0.75rem; overflow: hidden; clear: both; display: table; }
    .editorial-prose thead th { background: #0b1325; color: #ffffff; text-align: left; padding: 0.65rem 0.85rem; font-weight: 800; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.04em; }
    .editorial-prose tbody td { padding: 0.62rem 0.85rem; border-bottom: 1px solid #e2e8f0; color: #1e293b; vertical-align: top; }
    .editorial-prose tbody tr:nth-child(even) { background: #f8fafc; }
    .editorial-prose code { background: #f1f5f9; color: #0b1325; padding: 0.1rem 0.35rem; border-radius: 0.3rem; font-size: 0.88em; font-weight: 700; }
    .editorial-dropcap > p:first-of-type::first-letter { float: left; font-size: 3.1rem; line-height: 0.88; font-weight: 900; padding-right: 0.55rem; padding-top: 0.22rem; color: #dc2626; font-family: Georgia, 'Times New Roman', serif; }
</style>
@endpush

@section('content')
<div class="bg-[#0b1325] text-white border-b-4 border-[#dc2626]">
    <div class="max-w-7xl mx-auto px-4 md:px-8 py-3 flex flex-wrap items-center justify-between gap-2 text-[11px] font-bold">
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-slate-300">
            <a href="{{ route('home') }}" class="hover:text-white">Home</a>
            <span class="text-slate-500">/</span>
            <a href="{{ route('blog') }}" class="hover:text-white">{{ $safeBrand }} Magazine</a>
            <span class="text-slate-500">/</span>
            <a href="{{ route('blog.category', $post->category_slug ?: \Illuminate\Support\Str::slug($post->category ?: 'guides')) }}" class="text-amber-300 hover:underline">{{ $post->category }}</a>
        </nav>
        <span class="uppercase tracking-widest text-[10px] text-slate-300">Remitova Insights · {{ $post->published_at?->format('D, d M Y') ?? now()->format('D, d M Y') }}</span>
    </div>
</div>

<div class="max-w-7xl mx-auto px-4 md:px-8 py-8 md:py-10">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">

        {{-- Main Magazine Story Column --}}
        <article class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            {{-- Masthead Header --}}
            <header class="p-6 md:p-9 pb-5 border-b border-slate-100">
                <div class="flex flex-wrap items-center gap-2 mb-3">
                    <a href="{{ route('blog.category', $post->category_slug ?: \Illuminate\Support\Str::slug($post->category ?: 'guides')) }}" class="inline-flex items-center px-3 py-1 rounded-full bg-[#dc2626] text-white text-[10px] font-black uppercase tracking-wider hover:bg-[#b91c1c]">
                        {{ $post->category }}
                    </a>
                    @if($post->is_featured)
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold uppercase tracking-wider">★ Cover Story</span>
                    @endif
                    <span class="text-[11px] font-bold text-slate-500">{{ $post->reading_time }} min read · {{ number_format($post->word_count) }} words</span>
                </div>

                <h1 class="text-2xl sm:text-3xl md:text-4xl font-black text-[#0b1325] leading-[1.16] tracking-tight">
                    {{ $post->title }}
                </h1>

                @if($post->excerpt)
                    <p class="mt-3 text-base md:text-lg text-slate-600 leading-relaxed font-medium border-l-4 border-[#15803d] pl-4">
                        {{ $post->excerpt }}
                    </p>
                @endif

                {{-- Byline & Social Share Bar --}}
                <div class="mt-5 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-full bg-[#0b1325] text-white font-black text-sm flex items-center justify-center ring-2 ring-[#dc2626]/30">
                            {{ strtoupper(substr($authorName, 0, 1)) }}
                        </div>
                        <div class="text-xs">
                            <p class="font-extrabold text-[#0b1325]">{{ $authorName }}</p>
                            <p class="text-slate-500 font-semibold">
                                Published {{ $post->published_at?->format('F d, Y') ?? $post->created_at?->format('F d, Y') }}
                                · {{ number_format((int) ($post->views_count ?? 1)) }} views
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-bold">
                        <span class="text-slate-400 uppercase tracking-wider text-[10px] mr-1">Share:</span>
                        <a href="https://wa.me/?text={{ $shareText }}%20{{ $shareUrl }}" target="_blank" rel="noopener" class="px-2.5 py-1.5 rounded-lg bg-[#15803d] text-white hover:opacity-90">WhatsApp</a>
                        <a href="https://twitter.com/intent/tweet?text={{ $shareText }}&amp;url={{ $shareUrl }}" target="_blank" rel="noopener" class="px-2.5 py-1.5 rounded-lg bg-[#0b1325] text-white hover:opacity-90">X</a>
                        <a href="https://www.facebook.com/sharer/sharer.php?u={{ $shareUrl }}" target="_blank" rel="noopener" class="px-2.5 py-1.5 rounded-lg bg-blue-700 text-white hover:opacity-90">Facebook</a>
                        <a href="https://www.linkedin.com/sharing/share-offsite/?url={{ $shareUrl }}" target="_blank" rel="noopener" class="px-2.5 py-1.5 rounded-lg bg-sky-700 text-white hover:opacity-90">LinkedIn</a>
                        <button type="button" onclick="navigator.clipboard?.writeText('{{ $canonical }}'); this.textContent='Copied!'; setTimeout(()=>this.textContent='Copy Link', 2000);" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50">Copy Link</button>
                    </div>
                </div>
            </header>

            {{-- Full-Bleed Lead Magazine Photo --}}
            <figure class="bg-slate-900">
                <img src="{{ $featuredSrc }}" alt="{{ $heroAlt }}" fetchpriority="high" class="w-full aspect-[16/9] object-cover">
                <figcaption class="px-6 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 font-medium">
                    <span>{{ $post->title }} — featured editorial photo.</span>
                    <span class="font-bold text-[#0b1325]">Photo: {{ $safeBrand }}</span>
                </figcaption>
            </figure>

            {{-- Magazine Body with Left-Aligned Branded OpenGraph Feature Card --}}
            <div class="p-6 md:p-9 editorial-prose editorial-dropcap">
                @if($splitBody['before'] !== '')
                    {!! $splitBody['before'] !!}
                @endif

                {{-- Branded Per-Article OG Image Featured Left-Aligned Mid-Article (News / Magazine style) --}}
                <figure class="my-5 md:my-2 md:float-left md:w-[48%] md:mr-7 md:mb-5 rounded-xl overflow-hidden border border-slate-200 shadow-md bg-[#0b1325]">
                    <a href="{{ $ogImageSrc }}" target="_blank" rel="noopener" class="block group">
                        <img src="{{ $ogImageSrc }}" alt="{{ $ogAlt }}" loading="lazy" width="1200" height="630" class="w-full aspect-[1200/630] object-cover group-hover:scale-[1.02] transition duration-300">
                    </a>
                    <figcaption class="px-3.5 py-2.5 bg-slate-50 border-t border-slate-200 text-[11px] leading-snug text-slate-600">
                        <span class="inline-block w-2 h-2 rounded-full bg-[#dc2626] mr-1 align-middle"></span>
                        <strong class="text-[#0b1325]">{{ $safeBrand }} Briefing Card:</strong> {{ \Illuminate\Support\Str::limit($post->title, 82) }} · <em>{{ $post->category }}</em>
                    </figcaption>
                </figure>

                {!! $splitBody['after'] !!}

                <div class="clear-both"></div>

                {{-- Editorial Quick-Action Strip --}}
                <div class="mt-8 p-5 rounded-2xl bg-gradient-to-r from-[#0b1325] to-[#1a2744] text-white flex flex-wrap items-center justify-between gap-4 not-prose">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-widest text-amber-300">{{ $safeBrand }} Verified Tools</p>
                        <p class="text-base font-black mt-0.5 text-white">Ready to move your digital project forward?</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('remitova.section',['section'=>'services']) }}" class="px-4 py-2 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white text-xs font-extrabold !no-underline">Explore Services →</a>
                        <a href="{{ route('remitova.section', ['section' => 'projects']) }}" class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-extrabold border border-white/20 !no-underline">Start a Project Brief</a>
                    </div>
                </div>

                {{-- Topic Tags --}}
                @if($postTags !== [])
                    <div class="mt-6 pt-5 border-t border-slate-200 flex flex-wrap items-center gap-2">
                        <span class="text-[11px] font-black uppercase tracking-wider text-slate-500 mr-1">Topics:</span>
                        @foreach($postTags as $tg)
                            <a href="{{ route('blog', ['tag' => $tg]) }}" class="!no-underline px-3 py-1 rounded-full bg-slate-100 hover:bg-[#dc2626] hover:text-white text-slate-700 text-xs font-bold transition">
                                #{{ $tg }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Author Desk Footer Box --}}
            <footer class="px-6 md:px-9 py-6 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-start sm:items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-[#0b1325] text-white font-black text-lg flex items-center justify-center shrink-0">
                    {{ strtoupper(substr($authorName, 0, 1)) }}
                </div>
                <div class="text-xs leading-relaxed text-slate-600">
                    <p class="font-black text-sm text-[#0b1325]">Written by {{ $authorName }}</p>
                    <p class="mt-0.5">Published by the <strong>{{ $safeBrand }}</strong> Insights Desk — sharing practical guidance on software, hosting, cybersecurity, digital growth and reliable business operations.</p>
                </div>
            </footer>
        </article>

        {{-- Sticky Magazine Sidebar --}}
        <aside class="lg:col-span-4 space-y-6 lg:sticky lg:top-24">
            {{-- Search Articles --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                <h2 class="text-xs font-black uppercase tracking-wider text-[#0b1325] mb-3 border-l-4 border-[#dc2626] pl-2.5">Search Magazine</h2>
                <form method="GET" action="{{ route('blog') }}" class="flex gap-2">
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Cloud, cybersecurity, software, SEO..." class="w-full px-3.5 py-2 text-xs rounded-xl border border-slate-300 focus:border-[#dc2626] focus:outline-none">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0b1325] hover:bg-[#dc2626] text-white text-xs font-extrabold transition">Go</button>
                </form>
            </div>

            {{-- Latest Dispatches --}}
            @if(isset($latest) && $latest->isNotEmpty())
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <h2 class="text-xs font-black uppercase tracking-wider text-[#0b1325] mb-4 border-l-4 border-[#dc2626] pl-2.5">Latest Dispatches</h2>
                    <div class="space-y-3.5 divide-y divide-slate-100">
                        @foreach($latest as $item)
                            <a href="{{ route('blog.show', $item->slug) }}" class="flex gap-3 pt-3.5 first:pt-0 group">
                                <img src="{{ $item->resolvedFeaturedImage() }}" alt="{{ $item->imageAlt('Latest guide thumbnail') }}" loading="lazy" class="w-20 h-14 rounded-lg object-cover shrink-0 bg-slate-100">
                                <div class="min-w-0">
                                    <span class="text-[10px] font-extrabold uppercase text-[#dc2626]">{{ $item->category }}</span>
                                    <p class="text-xs font-extrabold text-[#0b1325] group-hover:text-[#dc2626] line-clamp-2 leading-snug">{{ $item->title }}</p>
                                    <span class="text-[10px] text-slate-400 font-semibold">{{ $item->reading_time }} min read</span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Editorial Sections / Categories --}}
            @if(isset($categoryCounts) && $categoryCounts->isNotEmpty())
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
                    <h2 class="text-xs font-black uppercase tracking-wider text-[#0b1325] mb-3 border-l-4 border-[#15803d] pl-2.5">Editorial Sections</h2>
                    <div class="space-y-1.5 text-xs">
                        @foreach($categoryCounts as $catName => $cnt)
                            <a href="{{ route('blog.category', \Illuminate\Support\Str::slug($catName)) }}" class="flex items-center justify-between px-3 py-2 rounded-xl {{ $catName === $post->category ? 'bg-[#0b1325] text-white font-extrabold' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 font-semibold' }} transition">
                                <span>{{ $catName }}</span>
                                <span class="text-[10px] px-2 py-0.5 rounded-full {{ $catName === $post->category ? 'bg-[#dc2626] text-white' : 'bg-white text-slate-500 border border-slate-200' }}">{{ number_format((int) $cnt) }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Remitova services card --}}
            <div class="bg-[#0b1325] text-white rounded-2xl p-6 shadow-sm border-t-4 border-[#15803d]">
                <span class="text-[10px] font-black uppercase tracking-widest text-emerald-300">Digital services &amp; operations</span>
                <h3 class="text-lg font-black mt-1 leading-snug">Build, secure and grow with Remitova</h3>
                <p class="text-xs text-slate-300 mt-2 leading-relaxed">Explore software development, hosting, domains, cybersecurity, SEO and managed support, with scope confirmed by our team.</p>
                <a href="{{ route('remitova.section',['section'=>'projects']) }}" class="mt-4 inline-flex items-center justify-center w-full py-2.5 rounded-xl bg-[#15803d] hover:bg-[#166534] text-white text-xs font-extrabold transition">Start a project brief →</a>
            </div>
        </aside>
    </div>

    {{-- Related Magazine Articles --}}
    @if($related->isNotEmpty())
        <section class="mt-12 pt-8 border-t-2 border-slate-200">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-xl md:text-2xl font-black text-[#0b1325] border-l-4 border-[#dc2626] pl-3">More from {{ $safeBrand }} Magazine</h2>
                <a href="{{ route('blog') }}" class="text-xs font-extrabold text-[#dc2626] hover:underline">All Articles →</a>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                @foreach($related as $rel)
                    <article class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden hover:shadow-md transition flex flex-col">
                        <a href="{{ route('blog.show', $rel->slug) }}" class="block">
                            <img src="{{ $rel->resolvedFeaturedImage() }}" alt="{{ $rel->imageAlt('Related guide photo') }}" loading="lazy" class="aspect-[16/9] w-full object-cover">
                        </a>
                        <div class="p-5 flex-grow flex flex-col justify-between">
                            <div>
                                <span class="text-[10px] font-black uppercase tracking-wider text-[#dc2626]">{{ $rel->category }}</span>
                                <h3 class="font-black text-base text-[#0b1325] mt-1 leading-snug">
                                    <a href="{{ route('blog.show', $rel->slug) }}" class="hover:text-[#dc2626]">{{ $rel->title }}</a>
                                </h3>
                                <p class="text-xs text-slate-600 mt-2 line-clamp-2">{{ $rel->excerpt }}</p>
                            </div>
                            <div class="mt-4 pt-3 border-t border-slate-100 flex justify-between text-[11px] text-slate-400 font-semibold">
                                <span>{{ $rel->published_at?->format('M d, Y') }}</span>
                                <span>{{ $rel->reading_time }} min read</span>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
