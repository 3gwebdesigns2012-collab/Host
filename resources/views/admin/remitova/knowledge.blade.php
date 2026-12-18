@extends('layouts.app')
@section('title', 'Knowledge base articles — Remitova Admin')
@section('content')
<div class="kad-full bg-slate-50 py-8">
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><a href="{{ route('admin.remitova.operations') }}" class="text-xs font-bold text-emerald-800">← Remitova Operations</a><h1 class="mt-2 text-2xl font-black">Knowledge base articles</h1><p class="mt-1 text-xs text-slate-500">Draft and publish plain-text help content for this tenant. Only published articles appear publicly.</p></div>
            <a href="{{ route('remitova.knowledge.index') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-bold">Preview public help center</a>
        </div>
        @if(session('success'))<div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs font-semibold text-emerald-900">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-800"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <section class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-extrabold">Create article</h2>
            <form method="post" action="{{ route('admin.remitova.knowledge.store') }}" class="mt-4 grid gap-3 md:grid-cols-2">@csrf
                <label class="text-xs font-bold">Title<input name="title" required minlength="3" maxlength="180" value="{{ old('title') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs font-bold">URL slug (optional)<input name="slug" maxlength="190" value="{{ old('slug') }}" placeholder="generated-from-title" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs font-bold">Category<input name="category" required minlength="2" maxlength="80" value="{{ old('category','General') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs font-bold">Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="draft">Draft</option><option value="published">Publish now</option></select></label>
                <label class="text-xs font-bold md:col-span-2">Short summary<textarea name="summary" rows="2" maxlength="600" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('summary') }}</textarea></label>
                <label class="text-xs font-bold md:col-span-2">Article body (plain text; HTML is escaped)<textarea name="body" required minlength="10" maxlength="100000" rows="10" class="mt-1 w-full rounded-lg border-slate-300 font-mono text-xs">{{ old('body') }}</textarea></label>
                <div class="md:col-span-2"><button class="rounded-lg bg-[#0b1325] px-4 py-2.5 text-xs font-bold text-white">Save article</button></div>
            </form>
        </section>
        <section class="mt-5 space-y-3">
            @forelse($articles as $article)
                <details class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <summary class="cursor-pointer p-4 text-sm"><strong>{{ $article->title }}</strong><span class="ml-2 rounded-full {{ $article->status==='published'?'bg-emerald-50 text-emerald-800':'bg-amber-50 text-amber-800' }} px-2 py-1 text-[10px] font-bold">{{ \Illuminate\Support\Str::headline($article->status) }}</span><span class="float-right text-xs text-slate-500">{{ $article->category }} · /knowledgebase/{{ $article->slug }}</span></summary>
                    <div class="border-t border-slate-100 p-4">
                        <form method="post" action="{{ route('admin.remitova.knowledge.update',$article->id) }}" class="grid gap-3 md:grid-cols-2">@csrf @method('PATCH')
                            <label class="text-xs font-bold">Title<input name="title" required minlength="3" maxlength="180" value="{{ $article->title }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-xs font-bold">Slug<input name="slug" maxlength="190" value="{{ $article->slug }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-xs font-bold">Category<input name="category" required minlength="2" maxlength="80" value="{{ $article->category }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-xs font-bold">Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="draft" @selected($article->status==='draft')>Draft</option><option value="published" @selected($article->status==='published')>Published</option></select></label>
                            <label class="text-xs font-bold md:col-span-2">Summary<textarea name="summary" rows="2" maxlength="600" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ $article->summary }}</textarea></label>
                            <label class="text-xs font-bold md:col-span-2">Body<textarea name="body" required minlength="10" maxlength="100000" rows="10" class="mt-1 w-full rounded-lg border-slate-300 font-mono text-xs">{{ $article->body }}</textarea></label>
                            <div class="flex flex-wrap items-center gap-3 md:col-span-2"><button class="rounded-lg bg-emerald-700 px-4 py-2 text-xs font-bold text-white">Update article</button>@if($article->status==='published')<a href="{{ route('remitova.knowledge.article',$article->slug) }}" class="text-xs font-bold text-emerald-800">Preview →</a>@endif</div>
                        </form>
                        <form method="post" action="{{ route('admin.remitova.knowledge.delete',$article->id) }}" class="mt-3" onsubmit="return confirm('Delete this tenant knowledge article?')">@csrf @method('DELETE')<button class="text-xs font-bold text-red-700">Delete article</button></form>
                    </div>
                </details>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-xs text-slate-500">No tenant articles yet. Create a draft and publish it when reviewed.</div>
            @endforelse
            <div>{{ $articles->links() }}</div>
        </section>
    </div>
</div>
@endsection
