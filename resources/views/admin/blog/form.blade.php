{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', $post->exists ? 'Edit Article' : 'New Blog Article')
@section('heading', $post->exists ? 'Edit Blog Article' : 'Write New Blog Article (TinyMCE Free)')

@section('content')
@include('partials.tinymce')

<form method="POST" action="{{ $post->exists ? route('admin.blog.update', $post->id) : route('admin.blog.save') }}" enctype="multipart/form-data" class="space-y-6 text-xs">
    @csrf
    @if($post->exists) @method('PUT') @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Article Title *</label>
                <input type="text" name="title" value="{{ old('title', $post->title) }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">URL Slug</label>
                <input type="text" name="slug" value="{{ old('slug', $post->slug) }}" placeholder="auto-generated" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Category *</label>
                <input type="text" name="category" list="editorial-categories" value="{{ old('category', $post->category ?: 'Web Development') }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
                <datalist id="editorial-categories">
                    @foreach(\App\Support\EditorialBlogMatrix::PILLARS as $pName)
                        <option value="{{ $pName }}"></option>
                    @endforeach
                </datalist>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Tags (comma-separated)</label>
                <input type="text" name="tags" value="{{ old('tags', is_array($post->tags) ? implode(', ', $post->tags) : '') }}" placeholder="software, cloud, cybersecurity, digital services" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5">
            </div>

            {{-- Featured Photo Upload + URL --}}
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                <label class="block font-bold text-slate-700">Featured Hero Photo (URL or Upload)</label>
                @if($post->exists)
                    <img src="{{ $post->resolvedFeaturedImage() }}" alt="{{ $post->imageAlt('Featured photo preview') }}" class="w-full h-32 object-cover rounded-lg border border-slate-200">
                @endif
                <input type="text" name="featured_image" value="{{ old('featured_image', $post->featured_image ?: '/images/remitova-og.jpg') }}" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white">
                <input type="file" name="featured_image_file" accept=".jpg,.jpeg,.png,.webp" class="w-full border border-slate-300 rounded-xl px-2.5 py-1.5 bg-white text-[11px]">
            </div>

            {{-- Unique Branded Per-Blog OG Image Preview + Upload Override --}}
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                <label class="block font-bold text-slate-700">Branded OpenGraph Image (1200×630 — also shown mid-article left)</label>
                @if($post->exists)
                    <a href="{{ $post->resolvedOgImagePath() }}" target="_blank" class="block">
                        <img src="{{ $post->resolvedOgImagePath() }}" alt="{{ $post->imageAlt('OpenGraph card preview') }}" class="w-full h-32 object-cover rounded-lg border border-slate-200">
                    </a>
                @else
                    <p class="text-[11px] text-slate-500">Leave blank to auto-generate a unique, topic-matched, company-branded card at <code>/og/blog/{slug}.jpg</code>.</p>
                @endif
                <input type="text" name="og_image" value="{{ old('og_image', $post->og_image) }}" placeholder="Auto: /og/blog/{slug}.jpg" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white">
                <input type="file" name="og_image_file" accept=".jpg,.jpeg,.png,.webp" class="w-full border border-slate-300 rounded-xl px-2.5 py-1.5 bg-white text-[11px]">
                @if($post->exists)
                    <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600"><input type="checkbox" name="reset_og_image" value="1"> Reset to dynamic branded OG card</label>
                @endif
            </div>

            <div class="md:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Excerpt / Magazine Standfirst</label>
                <textarea name="excerpt" rows="2" class="w-full border border-slate-300 rounded-xl px-3.5 py-2">{{ old('excerpt', $post->excerpt) }}</textarea>
            </div>
        </div>

        <div>
            <label class="block font-bold text-slate-700 mb-1.5">Article Body (TinyMCE Community Edition — recommended ≥ 300 words)</label>
            <textarea name="content" class="tinymce-editor w-full border border-slate-300 rounded-xl" rows="14">{{ old('content', $post->content) }}</textarea>
        </div>

        <div class="flex flex-wrap items-center gap-5 font-semibold">
            <label class="flex items-center gap-2"><input type="checkbox" name="is_published" value="1" {{ old('is_published', $post->is_published) ? 'checked' : '' }}> Published</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $post->is_featured) ? 'checked' : '' }}> Featured Cover Story on Blog Home</label>
            <input type="hidden" name="autopost_social_present" value="1">
            <label class="flex items-center gap-2 text-sky-900">
                <input type="checkbox" name="autopost_social" value="1" {{ old('autopost_social', ! $post->exists ? true : false) ? 'checked' : '' }}>
                📣 Auto-post to connected social platforms
                @if(\Illuminate\Support\Facades\Route::has('admin.blog.social-autopost.index'))
                    <a href="{{ route('admin.blog.social-autopost.index') }}" target="_blank" class="text-[10px] font-bold text-sky-600 hover:underline">(Configure 28 ↗)</a>
                @endif
            </label>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-extrabold text-slate-900">Google SEO Metadata</h2>
            <span class="text-[11px] text-slate-500">Recommended: Title <strong>50–60 chars</strong> · Description <strong>140–158 chars</strong></span>
        </div>
        <div>
            <div class="flex justify-between mb-1">
                <label class="font-bold text-slate-700">Meta Title</label>
                <span id="blog-mt-count" class="text-[10px] font-bold text-slate-500">{{ mb_strlen((string) old('meta_title', $post->meta_title)) }}/60</span>
            </div>
            <input type="text" name="meta_title" maxlength="191" value="{{ old('meta_title', $post->meta_title) }}" oninput="document.getElementById('blog-mt-count').textContent=this.value.length+'/60'; document.getElementById('blog-mt-count').className='text-[10px] font-bold '+(this.value.length<=60?'text-emerald-700':'text-amber-700');" placeholder="Auto-trimmed to <= 60 chars with brand name" class="w-full border border-slate-300 rounded-xl px-3 py-2">
        </div>
        <div>
            <label class="block font-bold text-slate-700 mb-1">Canonical URL</label>
            <input type="url" name="canonical_url" value="{{ old('canonical_url', $post->canonical_url) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2">
        </div>
        <div class="md:col-span-2">
            <div class="flex justify-between mb-1">
                <label class="font-bold text-slate-700">Meta Description</label>
                <span id="blog-md-count" class="text-[10px] font-bold text-slate-500">{{ mb_strlen((string) old('meta_description', $post->meta_description)) }}/160</span>
            </div>
            <textarea name="meta_description" rows="2" maxlength="320" oninput="document.getElementById('blog-md-count').textContent=this.value.length+'/160'; document.getElementById('blog-md-count').className='text-[10px] font-bold '+(this.value.length<=160?'text-emerald-700':'text-amber-700');" placeholder="Auto-fitted to 140–158 chars for Google SERPs" class="w-full border border-slate-300 rounded-xl px-3 py-2">{{ old('meta_description', $post->meta_description) }}</textarea>
        </div>
        <div class="md:col-span-2">
            <label class="block font-bold text-slate-700 mb-1">Meta Keywords (comma-separated)</label>
            <input type="text" name="meta_keywords" value="{{ old('meta_keywords', $post->meta_keywords) }}" class="w-full border border-slate-300 rounded-xl px-3 py-2">
        </div>
    </div>

    <div class="flex justify-between items-center">
        <a href="{{ route('admin.blog.index') }}" class="font-bold text-slate-600">← Back to Articles</a>
        <button type="submit" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold px-8 py-3 rounded-xl shadow">Save Blog Article →</button>
    </div>
</form>
@endsection
