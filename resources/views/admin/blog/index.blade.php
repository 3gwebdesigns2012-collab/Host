{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Remitova Newsroom — IT Services')
@section('heading', 'Remitova Newsroom & IT Services Articles')

@section('content')
@if(session('warning'))
    <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-900">
        ⚠️ {{ session('warning') }}
    </div>
@endif
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="text-xs text-slate-600">
        <span class="font-black text-[#0b1325]">{{ number_format($totalPosts ?? $posts->total()) }}</span> articles in database
        (<span class="text-emerald-700 font-bold">{{ number_format($publishedPosts ?? $posts->total()) }} published</span>@if(($duplicateDrafts ?? 0) > 0), <span class="text-amber-700 font-bold">{{ number_format($duplicateDrafts) }} duplicate drafts blocked</span>@endif)
        · <span class="text-emerald-700 font-bold">🛡️ Auto Duplicate Guard Active</span>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if(\Illuminate\Support\Facades\Route::has('admin.blog.social-autopost.index'))
            <a href="{{ route('admin.blog.social-autopost.index') }}" class="px-3 py-2 rounded-xl border border-sky-300 bg-sky-50 text-xs font-extrabold text-sky-900 hover:bg-sky-100">📣 Social Autopost ({{ ($socialSummary['active'] ?? 0) }} ON{{ ($socialSummary['queued'] ?? 0) > 0 ? ' · '.$socialSummary['queued'].' queued' : '' }})</a>
        @endif
        <form method="POST" action="{{ route('admin.blog.deduplicate') }}" class="inline" onsubmit="return confirm('Scan blog posts for duplicate content and unpublish duplicate articles? Legacy content is preserved unless you edit it.')">
            @csrf
            <button type="submit" class="px-3 py-2 rounded-xl border border-amber-300 bg-amber-50 text-xs font-bold text-amber-900 hover:bg-amber-100">🛡️ Scan &amp; Clean Duplicates</button>
        </form>
        <a href="{{ route('sitemap.blog') }}" target="_blank" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50">sitemap-blog.xml ↗</a>
        <a href="{{ route('blog') }}" target="_blank" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50">Open Magazine ↗</a>
        <a href="{{ route('admin.blog.create') }}" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white text-xs font-bold px-4 py-2.5 rounded-xl">+ New Blog Article</a>
    </div>
</div>

{{-- Search & Filter --}}
<form method="GET" action="{{ route('admin.blog.index') }}" class="mb-4 flex flex-wrap gap-2 text-xs">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search title, category, keywords..." class="w-full sm:w-72 border border-slate-300 rounded-xl px-3.5 py-2 bg-white">
    <select name="category" class="border border-slate-300 rounded-xl px-3 py-2 bg-white">
        <option value="">All Categories</option>
        @foreach(($pillars ?? []) as $plabel)
            <option value="{{ $plabel }}" @selected(request('category') === $plabel)>{{ $plabel }}</option>
        @endforeach
    </select>
    <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 text-white font-bold">Filter</button>
    @if(request('q') || request('category'))
        <a href="{{ route('admin.blog.index') }}" class="px-3 py-2 rounded-xl border border-slate-300 bg-white font-bold text-slate-600">Reset</a>
    @endif
</form>

<div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
    <table class="w-full text-left text-xs">
        <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase text-[11px]">
            <tr>
                <th class="px-4 py-3">OG / Article</th>
                <th class="px-4 py-3">Category</th>
                <th class="px-4 py-3">SEO Lengths</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Views</th>
                <th class="px-4 py-3 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach($posts as $post)
                @php
                    $tLen = mb_strlen((string) ($post->meta_title ?: $post->title));
                    $dLen = mb_strlen((string) ($post->meta_description ?: $post->excerpt));
                @endphp
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-3 max-w-md">
                            <img src="{{ $post->resolvedFeaturedImage() }}" alt="{{ $post->imageAlt('Admin list thumbnail') }}" loading="lazy" class="w-14 h-9 rounded-lg object-cover shrink-0 border border-slate-200">
                            <div class="min-w-0">
                                <p class="font-bold text-slate-900 truncate">{{ $post->title }}</p>
                                <p class="text-[10px] text-slate-400 truncate">{{ $post->author->name ?? 'Editorial' }} · {{ $post->reading_time }} min · <a href="{{ $post->resolvedOgImagePath() }}" target="_blank" class="text-sky-600 hover:underline">OG card ↗</a></p>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $post->category }}</td>
                    <td class="px-4 py-3 whitespace-nowrap text-[10px] font-bold">
                        <span class="px-1.5 py-0.5 rounded {{ $tLen <= 60 ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">T: {{ $tLen }}/60</span>
                        <span class="px-1.5 py-0.5 rounded ml-1 {{ $dLen <= 160 ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">D: {{ $dLen }}/160</span>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($post->is_published)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700">Published</span>
                        @elseif(! empty($post->duplicate_of_id))
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700" title="Blocked by automated duplicate-content guard">Duplicate Draft (#{{ $post->duplicate_of_id }})</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">Draft</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">{{ number_format($post->views_count ?? 0) }}</td>
                    <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                        @if($post->is_published && empty($post->duplicate_of_id) && \Illuminate\Support\Facades\Route::has('admin.blog.social-autopost.queue-post'))
                            <form method="POST" action="{{ route('admin.blog.social-autopost.queue-post', $post->id) }}" class="inline">
                                @csrf
                                <button type="submit" title="Queue this article for all active social autopost platforms" class="text-sky-700 font-bold hover:underline">📣 Autopost</button>
                            </form>
                        @endif
                        <a href="{{ route('blog.show', $post->slug) }}" target="_blank" class="text-slate-500 hover:underline">View</a>
                        <a href="{{ route('admin.blog.edit', $post->id) }}" class="text-[#dc2626] font-bold hover:underline">Edit</a>
                        <form method="POST" action="{{ route('admin.blog.destroy', $post->id) }}" class="inline" onsubmit="return confirm('Delete this article?')">
                            @csrf @method('DELETE')
                            <button class="text-slate-400 hover:text-red-600">Delete</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="p-4 border-t border-slate-100">{{ $posts->links() }}</div>
</div>
@endsection
