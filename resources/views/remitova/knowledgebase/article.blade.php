@extends('layouts.app')
@section('title', $article->title.' — Remitova Knowledge Base')
@section('meta_description', $article->summary ?: \Illuminate\Support\Str::limit(strip_tags($article->body), 155))
@section('content')
<div class="kad-full bg-slate-50 py-10">
    <div class="mx-auto max-w-4xl px-4 sm:px-6">
        <nav class="text-xs text-slate-500" aria-label="Breadcrumb"><a href="/" class="hover:text-emerald-800">Home</a><span class="mx-2">/</span><a href="{{ route('remitova.knowledge.index') }}" class="hover:text-emerald-800">Knowledge base</a><span class="mx-2">/</span><span>{{ $article->category }}</span></nav>
        <article class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-100 p-6 md:p-9">
                <div class="text-[10px] font-black uppercase tracking-[.18em] text-emerald-700">{{ $article->category }}</div>
                <h1 class="mt-2 text-3xl font-black text-slate-950">{{ $article->title }}</h1>
                @if($article->summary)<p class="mt-3 text-base leading-7 text-slate-600">{{ $article->summary }}</p>@endif
                <time class="mt-4 block text-[10px] text-slate-400" datetime="{{ $article->published_at }}">Reviewed {{ \Illuminate\Support\Carbon::parse($article->published_at)->format('d M Y') }}</time>
            </header>
            <div class="whitespace-pre-wrap break-words p-6 text-sm leading-7 text-slate-700 md:p-9">{{ $article->body }}</div>
        </article>
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4"><a href="{{ route('remitova.knowledge.index') }}" class="text-xs font-bold text-emerald-800">← All knowledge articles</a><a href="/support" class="rounded-lg bg-[#0b1325] px-4 py-2 text-xs font-bold text-white">Still need help? Contact support</a></div>
    </div>
</div>
@endsection
