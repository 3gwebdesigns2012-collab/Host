@extends('layouts.app')
@section('title', 'Knowledge base — Remitova')
@section('meta_description', 'Guides and answers for Remitova digital services, billing, hosting and domains.')
@section('content')
<div class="kad-full bg-slate-50 py-10">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <nav class="text-xs text-slate-500" aria-label="Breadcrumb"><a href="/" class="hover:text-emerald-800">Home</a><span class="mx-2">/</span><span>Knowledge base</span></nav>
        <header class="mt-5 rounded-2xl bg-[#0b1325] p-6 text-white md:p-9">
            <div class="text-[10px] font-black uppercase tracking-[.18em] text-emerald-300">Remitova help center</div>
            <h1 class="mt-2 text-3xl font-black">Knowledge base</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">Practical, reviewed guides for your services, account, hosting, domains and billing.</p>
            <form method="get" action="{{ route('remitova.knowledge.index') }}" class="mt-5 flex flex-col gap-2 sm:flex-row">
                <label class="sr-only" for="knowledge-search">Search articles</label>
                <input id="knowledge-search" name="q" value="{{ $search }}" maxlength="100" placeholder="Search the help center" class="min-h-11 flex-1 rounded-lg border-0 px-3 text-sm text-slate-900">
                <button class="min-h-11 rounded-lg bg-emerald-600 px-5 text-sm font-bold text-white">Search</button>
            </form>
        </header>
        @auth @if(auth()->user()->isAdmin())<div class="mt-4 text-right"><a href="{{ route('admin.remitova.knowledge.index') }}" class="text-xs font-bold text-emerald-800">Manage tenant articles →</a></div>@endif @endauth
        <div class="mt-6 grid gap-4 md:grid-cols-2">
            @forelse($articles as $article)
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="text-[10px] font-black uppercase tracking-wide text-emerald-700">{{ $article->category }}</div>
                    <h2 class="mt-2 text-lg font-extrabold"><a href="{{ route('remitova.knowledge.article', $article->slug) }}" class="hover:text-emerald-800">{{ $article->title }}</a></h2>
                    @if($article->summary)<p class="mt-2 text-sm leading-6 text-slate-600">{{ $article->summary }}</p>@endif
                    <div class="mt-4 flex items-center justify-between text-[10px] text-slate-400"><time datetime="{{ $article->published_at }}">{{ \Illuminate\Support\Carbon::parse($article->published_at)->format('d M Y') }}</time><a href="{{ route('remitova.knowledge.article', $article->slug) }}" class="font-bold text-emerald-800">Read guide →</a></div>
                </article>
            @empty
                <div class="col-span-full rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                    <h2 class="font-extrabold">{{ $search ? 'No matching articles found' : 'No published guides yet' }}</h2>
                    <p class="mt-2 text-sm text-slate-500">{{ $search ? 'Try a different keyword or contact our support team.' : 'Our team is preparing reviewed guides for this workspace.' }}</p>
                    <a href="/support" class="mt-4 inline-flex rounded-lg bg-[#0b1325] px-4 py-2 text-xs font-bold text-white">Contact support</a>
                </div>
            @endforelse
        </div>
        <div class="mt-5">{{ $articles->links() }}</div>
    </div>
</div>
@endsection
