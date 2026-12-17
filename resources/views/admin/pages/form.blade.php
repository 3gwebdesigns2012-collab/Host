{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', $page->exists ? 'Edit Page: '.$page->title : 'Create CMS Page')
@section('heading', $page->exists ? 'Edit CMS Page — '.$page->title : 'Create New CMS Page')

@section('content')
@include('partials.tinymce')

<form method="POST" action="{{ $page->exists ? route('admin.pages.update', $page->id) : route('admin.pages.store') }}" class="space-y-6 text-sm" x-data="{
    metaTitle: @js(old('meta_title', $page->meta_title ?: $page->title)),
    metaDesc: @js(old('meta_description', $page->meta_description ?: ''))
}">
    @csrf
    @if($page->exists) @method('PUT') @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
            <h2 class="font-extrabold text-slate-900">Page Content <span class="text-xs font-normal text-emerald-700 ml-1">(TinyMCE Community Edition — Free GPL, No API Key)</span></h2>
            @if($page->exists)
                <a href="{{ url($page->route_path ?: '/page/'.$page->slug) }}" target="_blank" class="text-xs font-bold text-sky-600 hover:underline">Preview Live Page ↗</a>
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Page Title *</label>
                <input type="text" name="title" value="{{ old('title', $page->title) }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">URL Slug {{ $page->is_system ? '(Locked — System Route)' : '' }}</label>
                <input type="text" name="slug" value="{{ old('slug', $page->slug) }}" {{ $page->is_system ? 'readonly' : '' }} placeholder="auto-from-title" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 {{ $page->is_system ? 'bg-slate-100' : '' }}">
            </div>
            <div class="md:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Hero Subtitle</label>
                <input type="text" name="subtitle" value="{{ old('subtitle', $page->subtitle) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Hero Image Path / URL</label>
                <input type="text" name="hero_image" value="{{ old('hero_image', $page->hero_image) }}" placeholder="/images/remitova-og.jpg" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Sort Order</label>
                <input type="number" name="sort_order" value="{{ old('sort_order', $page->sort_order ?? 0) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Rich Page Content (HTML sanitized on save)</label>
            <textarea name="content" class="tinymce-editor w-full border border-slate-300 rounded-xl p-3" rows="12">{{ old('content', $page->content) }}</textarea>
        </div>

        <details class="rounded-xl border border-slate-200 bg-slate-50 p-4">
            <summary class="cursor-pointer text-xs font-extrabold text-slate-800">Structured page sections (JSON, optional)</summary>
            <p class="mt-2 text-[11px] leading-5 text-slate-600">For the Remitova homepage, this controls hero, feature, service, package, domain-search and call-to-action copy. Keep valid JSON; text and image paths are stored in the database and escaped when rendered.</p>
            <textarea name="sections_json" rows="18" spellcheck="false" class="mt-3 w-full rounded-lg border border-slate-300 bg-white p-3 font-mono text-[11px]">{{ old('sections_json', json_encode($page->sections ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) }}</textarea>
        </details>

        <div class="flex flex-wrap gap-5 pt-2 text-xs font-semibold">
            <label class="flex items-center gap-2"><input type="checkbox" name="is_published" value="1" {{ old('is_published', $page->is_published) ? 'checked' : '' }}> Published (visible live)</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="show_in_header" value="1" {{ old('show_in_header', $page->show_in_header) ? 'checked' : '' }}> Show in Header Menu</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="show_in_footer" value="1" {{ old('show_in_footer', $page->show_in_footer) ? 'checked' : '' }}> Show in Footer</label>
        </div>
    </div>

    <!-- SEO & OpenGraph Meta Box -->
    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 text-xs">
        <h2 class="text-sm font-extrabold text-slate-900">SEO Meta Tags &amp; Live Google Snippet Preview</h2>
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-1">
            <p class="text-[11px] text-emerald-700 font-mono">{{ url($page->route_path ?: '/page/'.($page->slug ?: 'new-page')) }}</p>
            <p class="text-base font-bold text-blue-700" x-text="metaTitle || 'Page Title | {{ e(\App\Support\BrandingConfig::site()['trade_name']) }}'"></p>
            <p class="text-xs text-slate-600" x-text="metaDesc || 'Add a compelling 120–160 character meta description to maximize Kenya search click-through rate.'"></p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Meta Title (<span x-text="(metaTitle || '').length"></span>/60 recommended)</label>
                <input type="text" name="meta_title" x-model="metaTitle" maxlength="191" class="w-full border border-slate-300 rounded-xl px-3.5 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Robots Directive</label>
                <select name="robots" class="w-full border border-slate-300 rounded-xl px-3.5 py-2">
                    @foreach(['index, follow', 'noindex, follow', 'noindex, nofollow'] as $r)
                        <option value="{{ $r }}" {{ old('robots', $page->robots ?: 'index, follow') === $r ? 'selected' : '' }}>{{ $r }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Meta Description (<span x-text="(metaDesc || '').length"></span>/160 recommended)</label>
                <textarea name="meta_description" x-model="metaDesc" rows="2" maxlength="320" class="w-full border border-slate-300 rounded-xl px-3.5 py-2"></textarea>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Meta Keywords (comma separated)</label>
                <input type="text" name="meta_keywords" value="{{ old('meta_keywords', $page->meta_keywords) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Canonical URL Override (optional)</label>
                <input type="url" name="canonical_url" value="{{ old('canonical_url', $page->canonical_url) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">OG Social Title</label>
                <input type="text" name="og_title" value="{{ old('og_title', $page->og_title) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">OG Social Image URL</label>
                <input type="text" name="og_image" value="{{ old('og_image', $page->og_image) }}" class="w-full border border-slate-300 rounded-xl px-3.5 py-2">
            </div>
        </div>
    </div>

    <div class="flex items-center justify-between">
        <a href="{{ route('admin.pages.index') }}" class="text-xs font-bold text-slate-600 hover:text-slate-900">← Back to CMS Pages</a>
        <button type="submit" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold px-8 py-3 rounded-xl shadow text-xs">Save Page &amp; SEO Meta →</button>
    </div>
</form>
@endsection
