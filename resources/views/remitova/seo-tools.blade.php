@extends('layouts.app')
@section('title', 'Free SEO tools — Remitova')
@section('meta_description', 'Free text-based SEO utilities for metadata, content checks, technical snippets and campaign links. Your supplied content is processed without crawling URLs.')
@section('content')
<div class="kad-full py-8 md:py-12">
    <div class="mx-auto max-w-7xl">
        <div class="mb-7 max-w-3xl">
            <div class="text-[10px] font-black uppercase tracking-[.18em] text-emerald-700">Remitova SEO toolkit</div>
            <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950">20 free SEO utilities</h1>
            <p class="mt-3 text-sm leading-6 text-slate-600">Run quick checks on text or HTML you provide. These tools do not crawl sites or claim proprietary authority/ranking metrics. Results are guidance, not a ranking guarantee.</p>
        </div>
        @if($errors->any())<div class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">{{ $errors->first() }}</div>@endif
        <div class="grid gap-5 lg:grid-cols-[minmax(280px,.7fr)_minmax(0,1.3fr)]">
            <aside class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-extrabold">Free tools</h2>
                <ol class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-1">
                    @foreach($tools as $key => $tool)
                        <li><a href="{{ route('remitova.seo-tools',['tool'=>$key]) }}" class="block rounded-lg border px-3 py-2 text-xs {{ $selected === $key ? 'border-emerald-400 bg-emerald-50 text-emerald-900' : 'border-slate-100 text-slate-700 hover:bg-slate-50' }}">{{ $loop->iteration }}. {{ $tool['label'] }}</a></li>
                    @endforeach
                </ol>
            </aside>
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-7">
                <h2 class="text-lg font-extrabold">{{ $tools[$selected]['label'] }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ $tools[$selected]['help'] }}</p>
                <form method="post" action="{{ route('remitova.seo-tools.run') }}" class="mt-5 grid gap-4 sm:grid-cols-2">@csrf
                    <input type="hidden" name="tool" value="{{ $selected }}">
                    <label class="text-xs font-bold">Title <span class="font-normal text-slate-400">(for title, snippet or UTM tools)</span><input name="title" value="{{ old('title',$input['title']??'') }}" maxlength="1000" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                    <label class="text-xs font-bold">Description <span class="font-normal text-slate-400">(description or campaign)</span><input name="description" value="{{ old('description',$input['description']??'') }}" maxlength="5000" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                    <label class="text-xs font-bold">Page URL <span class="font-normal text-slate-400">(absolute HTTP/HTTPS URL)</span><input name="page_url" value="{{ old('page_url',$input['page_url']??'') }}" maxlength="2048" placeholder="https://example.com/page" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                    <label class="text-xs font-bold">Keyword / UTM source<input name="keyword" value="{{ old('keyword',$input['keyword']??'') }}" maxlength="300" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-200 px-3 text-xs"></label>
                    <label class="text-xs font-bold sm:col-span-2">Content / paths / mappings<textarea name="content" rows="5" maxlength="50000" class="mt-1 block w-full rounded-lg border border-slate-200 p-3 text-xs tinymce-editor">{{ old('content',$input['content']??'') }}</textarea></label>
                    <label class="text-xs font-bold sm:col-span-2">HTML to inspect<textarea name="html" rows="7" maxlength="50000" class="mt-1 block w-full rounded-lg border border-slate-200 p-3 font-mono text-[11px]">{{ old('html',$input['html']??'') }}</textarea></label>
                    <label class="text-xs font-bold sm:col-span-2">URLs / language=URL lines<textarea name="urls" rows="4" maxlength="50000" class="mt-1 block w-full rounded-lg border border-slate-200 p-3 font-mono text-[11px]">{{ old('urls',$input['urls']??'') }}</textarea></label>
                    <div class="sm:col-span-2"><button class="min-h-11 rounded-lg bg-[#0b1325] px-5 text-xs font-bold text-white">Run {{ $tools[$selected]['label'] }} →</button></div>
                </form>
                @if($result)
                    <div class="mt-7 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                        <h3 class="font-extrabold">{{ $result['tool'] }}</h3>
                        <p class="mt-1 text-xs leading-5 text-slate-700">{{ $result['summary'] }}</p>
                        @if($result['rows'])<dl class="mt-4 grid gap-2 sm:grid-cols-2">@foreach($result['rows'] as $row)<div class="rounded-lg bg-white/80 p-3 text-xs"><dt class="font-bold text-slate-500">{{ $row['label'] }}</dt><dd class="mt-1 break-words text-slate-900">{{ $row['value'] }}</dd></div>@endforeach</dl>@endif
                        @if($result['output'] !== '')<pre class="mt-4 max-h-[30rem] overflow-auto whitespace-pre-wrap break-words rounded-lg bg-slate-950 p-4 text-xs leading-5 text-emerald-100">{{ $result['output'] }}</pre>@endif
                    </div>
                @endif
            </section>
        </div>
        <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs leading-5 text-slate-600">SEO audits, backlink monitoring, keyword data and campaign packages are separate paid services available through the Remitova client portal when configured. This free toolkit does not fabricate third-party search-volume or domain-authority metrics.</div>
    </div>
</div>
@endsection
