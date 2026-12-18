@extends('layouts.app')
@section('title','Sitemap — '.\App\Support\BrandingConfig::site()['trade_name'])
@section('content')
<section class="mx-auto max-w-7xl space-y-8 px-4 py-12 md:px-8">
    <header><h1 class="text-3xl font-black text-slate-900">{{ \App\Support\BrandingConfig::site()['trade_name'] }} sitemap</h1><p class="mt-2 text-sm text-slate-600">Browse published service categories, platform pages and editorial content. <a href="{{ route('sitemap') }}" class="font-bold text-emerald-800 underline">XML sitemap</a></p></header>
    <div class="grid gap-6 md:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5"><h2 class="font-extrabold">Services</h2><div class="mt-3 grid gap-2 text-sm">@forelse($serviceCategories as $category)<a href="/services/{{ $category->slug }}" class="text-slate-700 hover:text-emerald-800">{{ $category->name }}</a>@empty<p class="text-slate-500">Published service categories will appear here.</p>@endforelse</div></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5"><h2 class="font-extrabold">Platform pages</h2><div class="mt-3 grid gap-2 text-sm">@foreach($navigation as $item)<a href="{{ $item->resolvedUrl() }}" class="text-slate-700 hover:text-emerald-800">{{ $item->label }}</a>@endforeach</div><div class="mt-3 grid gap-2 border-t border-slate-100 pt-3 text-sm">@foreach($customPages as $page)<a href="/page/{{ $page->slug }}" class="text-slate-700 hover:text-emerald-800">{{ $page->title }}</a>@endforeach</div></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5"><h2 class="font-extrabold">Latest articles</h2><div class="mt-3 grid gap-2 text-sm">@forelse($recentPosts as $post)<a href="/blog/{{ $post->slug }}" class="text-slate-700 hover:text-emerald-800">{{ $post->title }}</a>@empty<p class="text-slate-500">No articles published yet.</p>@endforelse</div></div>
    </div>
</section>
@endsection
