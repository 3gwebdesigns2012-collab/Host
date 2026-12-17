{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@php
    $brandSite = \App\Support\BrandingConfig::site();
    $safeBrand = \App\Support\SeoMetaResolver::safeBrandName($brandSite);
    $countryName = $brandSite['country_name'] ?? 'Kenya';
    $blogOgPath = ($seo?->og_image && trim($seo->og_image) !== '') ? $seo->og_image : '/images/remitova-og.jpg';
    $blogOgUrl = str_starts_with($blogOgPath, 'http') ? $blogOgPath : (function_exists('tenant_url') ? tenant_url($blogOgPath) : url($blogOgPath));
@endphp

@section('title', \App\Support\SeoMetaResolver::pageTitle($seo ?? null) ?? "Digital Services & Technology Insights | {$safeBrand}")
@section('meta_description', \App\Support\SeoMetaResolver::pageDescription($seo ?? null) ?? "Practical articles on software, hosting, cybersecurity, domains, SEO, AI and digital operations from {$safeBrand}.")
@section('meta_keywords', $seo?->meta_keywords ?: "software development, hosting, cybersecurity, domains, SEO, AI, digital operations, {$safeBrand}")
@section('og_image', $blogOgUrl)
@section('og_image_alt', \App\Support\BrandingConfig::imageAlt("{$safeBrand} Technology & Digital Services Insights", $countryName))

@section('content')
{{-- Newsroom / Magazine Masthead --}}
<section class="bg-[#0b1325] text-white border-b-4 border-[#dc2626]">
    <div class="max-w-7xl mx-auto px-4 md:px-8 py-9 md:py-11">
        <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
            <div>
                <div class="flex flex-wrap items-center gap-2 text-[10px] font-black uppercase tracking-widest text-amber-300 mb-2">
                    <span class="px-2.5 py-0.5 rounded bg-[#15803d] text-white">Remitova Insights</span>
                    <span>Software · Hosting · Security · Digital Growth</span>
                    @if(isset($totalPublished) && $totalPublished > 0)
                        <span class="text-emerald-300">· {{ number_format($totalPublished) }} Published Guides</span>
                    @endif
                </div>
                <h1 class="text-3xl sm:text-4xl font-black tracking-tight">{{ $safeBrand }} News &amp; Guides</h1>
                <p class="text-sm text-slate-300 mt-1.5 max-w-2xl">Practical guidance on building, hosting, securing and growing digital services—written for teams making technology work in the real world.</p>
            </div>
            <form method="GET" action="{{ route('blog') }}" class="w-full lg:w-96 flex gap-2">
                @if(request('category'))
                    <input type="hidden" name="category" value="{{ request('category') }}">
                @endif
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search software, cloud, security, SEO..." class="w-full px-4 py-2.5 rounded-xl text-xs text-slate-900 bg-white border-0 focus:ring-2 focus:ring-[#dc2626]">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white text-xs font-extrabold shrink-0">Search</button>
            </form>
        </div>

        {{-- Category Filter Bar --}}
        <div class="mt-6 flex flex-wrap gap-2">
            <a href="{{ route('blog') }}" class="text-xs font-bold px-3.5 py-1.5 rounded-full transition {{ !request('category') && !request('tag') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">
                All Sections
            </a>
            @foreach($categories as $cat)
                <a href="{{ route('blog', ['category' => $cat]) }}" class="text-xs font-bold px-3.5 py-1.5 rounded-full transition {{ request('category') === $cat ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">
                    {{ $cat }}
                    @if(isset($categoryCounts[$cat]))
                        <span class="opacity-75 text-[10px] ml-0.5">({{ number_format((int) $categoryCounts[$cat]) }})</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>
</section>

<div class="max-w-7xl mx-auto px-4 md:px-8 py-10">
    @if(request('q') || request('tag') || request('category'))
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-xs">
            <p class="font-semibold text-slate-700">
                Showing <strong>{{ number_format($posts->total()) }}</strong> article(s)
                @if(request('category')) in <strong>{{ request('category') }}</strong> @endif
                @if(request('tag')) tagged <strong>#{{ request('tag') }}</strong> @endif
                @if(request('q')) matching <strong>"{{ request('q') }}"</strong> @endif
            </p>
            <a href="{{ route('blog') }}" class="font-extrabold text-[#dc2626] hover:underline">Clear filters ×</a>
        </div>
    @endif

    {{-- Magazine Cover / Lead Story --}}
    @if(isset($featuredPost) && $featuredPost)
        <article class="mb-10 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden grid grid-cols-1 lg:grid-cols-12 group">
            <a href="{{ route('blog.show', $featuredPost->slug) }}" class="lg:col-span-7 block overflow-hidden bg-slate-900">
                <img src="{{ $featuredPost->resolvedFeaturedImage() }}" alt="{{ $featuredPost->imageAlt('Cover story featured image') }}" class="w-full h-full min-h-[260px] max-h-[420px] object-cover group-hover:scale-[1.02] transition duration-500">
            </a>
            <div class="lg:col-span-5 p-6 md:p-8 flex flex-col justify-between">
                <div>
                    <div class="flex items-center gap-2 text-[10px] font-black uppercase tracking-wider">
                        <span class="px-2.5 py-0.5 rounded-full bg-[#dc2626] text-white">★ Lead Story</span>
                        <span class="text-[#15803d]">{{ $featuredPost->category }}</span>
                    </div>
                    <h2 class="text-2xl md:text-3xl font-black text-[#0b1325] mt-3 leading-tight">
                        <a href="{{ route('blog.show', $featuredPost->slug) }}" class="hover:text-[#dc2626]">{{ $featuredPost->title }}</a>
                    </h2>
                    <p class="text-sm text-slate-600 mt-3 leading-relaxed">{{ $featuredPost->excerpt }}</p>
                </div>
                <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="text-slate-500 font-semibold">{{ $featuredPost->published_at?->format('M d, Y') }} · {{ $featuredPost->reading_time }} min read</span>
                    <a href="{{ route('blog.show', $featuredPost->slug) }}" class="font-black text-[#dc2626] hover:underline">Read Full Story →</a>
                </div>
            </div>
        </article>
    @endif

    {{-- 3-Column Magazine Grid --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($posts as $post)
            <article class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden hover:shadow-md transition flex flex-col group">
                <a href="{{ route('blog.show', $post->slug) }}" class="relative block overflow-hidden bg-slate-100">
                    <img src="{{ $post->resolvedFeaturedImage() }}" alt="{{ $post->imageAlt() }}" loading="lazy" class="aspect-[16/9] w-full object-cover group-hover:scale-[1.03] transition duration-300">
                    <span class="absolute top-3 left-3 px-2.5 py-0.5 rounded-full bg-[#0b1325]/85 text-white text-[10px] font-extrabold uppercase tracking-wider">
                        {{ $post->category }}
                    </span>
                </a>
                <div class="p-5 flex-grow flex flex-col justify-between">
                    <div>
                        <h2 class="font-black text-lg text-[#0b1325] leading-snug">
                            <a href="{{ route('blog.show', $post->slug) }}" class="hover:text-[#dc2626]">{{ $post->title }}</a>
                        </h2>
                        <p class="text-xs text-slate-600 mt-2 line-clamp-3 leading-relaxed">{{ $post->excerpt }}</p>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100 flex justify-between items-center text-[11px] text-slate-400 font-semibold">
                        <span>{{ $post->published_at?->format('M d, Y') }}</span>
                        <span>{{ $post->reading_time }} min read</span>
                    </div>
                </div>
            </article>
        @empty
            <div class="md:col-span-2 lg:col-span-3 bg-white rounded-2xl border border-slate-200 p-12 text-center">
                <p class="text-base font-black text-[#0b1325]">No articles matched your filter.</p>
                <p class="text-xs text-slate-500 mt-1">Try topics such as <em>cloud hosting</em>, <em>cybersecurity</em>, <em>software delivery</em>, <em>SEO</em>, or <em>automation</em>.</p>
                <a href="{{ route('blog') }}" class="mt-4 inline-block px-5 py-2 rounded-xl bg-[#dc2626] text-white text-xs font-extrabold">View All Articles</a>
            </div>
        @endforelse
    </div>

    <div class="mt-10">{{ $posts->links() }}</div>
</div>
@endsection
