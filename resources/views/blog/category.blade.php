{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@php
    $brandSite = \App\Support\BrandingConfig::site();
    $safeBrand = \App\Support\SeoMetaResolver::safeBrandName($brandSite);
    $countryName = $brandSite['country_name'] ?? 'Kenya';
    $catMetaTitle = \App\Support\EditorialBlogMatrix::fitMetaTitle("{$activeCategory} | Digital Services & Technology", $safeBrand);
    $catMetaDesc = \App\Support\EditorialBlogMatrix::fitMetaDescription("Read Remitova insights on {$activeCategory}, software, hosting, security and digital operations.");
    $catOg = function_exists('tenant_url') ? tenant_url('/images/remitova-og.jpg') : url('/images/remitova-og.jpg');
@endphp

@section('title', $catMetaTitle)
@section('meta_description', $catMetaDesc)
@section('meta_keywords', strtolower("{$activeCategory}, software development, hosting, cybersecurity, digital operations, {$safeBrand}"))
@section('og_image', $catOg)
@section('og_image_alt', \App\Support\BrandingConfig::imageAlt("{$activeCategory} digital services guides", $countryName))

@section('content')
<div class="bg-[#0b1325] text-white border-b-4 border-[#dc2626] py-9">
    <div class="max-w-7xl mx-auto px-4 md:px-8">
        <a href="{{ route('blog') }}" class="text-xs text-amber-300 font-bold hover:underline">← All {{ $safeBrand }} Magazine Articles</a>
        <h1 class="text-3xl font-black mt-2">{{ $activeCategory }}</h1>
        <p class="text-sm text-slate-300 mt-1">{{ number_format($posts->total()) }} Remitova guides and articles in this topic.</p>
        <div class="mt-5 flex flex-wrap gap-2">
            <a href="{{ route('blog') }}" class="text-xs font-bold px-3 py-1 rounded-full bg-white/10 text-slate-200 hover:bg-white/20">All</a>
            @foreach($categories as $cat)
                <a href="{{ route('blog.category', \Illuminate\Support\Str::slug($cat)) }}" class="text-xs font-bold px-3 py-1 rounded-full {{ strtolower($cat) === strtolower($activeCategory) ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">{{ $cat }}</a>
            @endforeach
        </div>
    </div>
</div>

<div class="max-w-7xl mx-auto px-4 md:px-8 py-10">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        @forelse($posts as $post)
            <article class="bg-white rounded-2xl border border-slate-200 overflow-hidden hover:shadow-md transition flex flex-col group">
                <a href="{{ route('blog.show', $post->slug) }}" class="block overflow-hidden">
                    <img src="{{ $post->resolvedFeaturedImage() }}" alt="{{ $post->imageAlt() }}" loading="lazy" class="aspect-[16/9] w-full object-cover group-hover:scale-[1.03] transition duration-300">
                </a>
                <div class="p-5 flex-grow flex flex-col justify-between">
                    <div>
                        <span class="text-[10px] font-black uppercase text-[#dc2626]">{{ $post->category }}</span>
                        <h2 class="font-black text-base text-[#0b1325] mt-1 leading-snug">
                            <a href="{{ route('blog.show', $post->slug) }}" class="hover:text-[#dc2626]">{{ $post->title }}</a>
                        </h2>
                        <p class="text-xs text-slate-600 mt-2 line-clamp-3">{{ $post->excerpt }}</p>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100 flex justify-between text-[11px] text-slate-400 font-semibold">
                        <span>{{ $post->published_at?->format('M d, Y') }}</span>
                        <span>{{ $post->reading_time }} min read</span>
                    </div>
                </div>
            </article>
        @empty
            <div class="md:col-span-3 bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">
                No published articles in this section yet.
            </div>
        @endforelse
    </div>

    <div class="mt-8">{{ $posts->links() }}</div>
</div>
@endsection
