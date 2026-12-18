@extends('layouts.app')
@section('title', 'Remitova — Digital Services & IT Solutions')
@section('content')
<main class="mx-auto max-w-6xl px-4 py-16">
    <section class="rounded-3xl bg-[#0b1325] px-6 py-12 text-white sm:px-10">
        <p class="text-xs font-black uppercase tracking-[.18em] text-emerald-300">Digital Services · Software · Cloud · Security · Managed IT</p>
        <h1 class="mt-4 max-w-3xl text-4xl font-black tracking-tight sm:text-5xl">Build what’s next with Remitova.</h1>
        <p class="mt-5 max-w-2xl text-sm leading-6 text-slate-300">Plan and deliver websites, software, hosting, cloud infrastructure, cybersecurity and digital operations with clear scope and practical support.</p>
        <div class="mt-7 flex flex-wrap gap-3"><a href="{{ url('/services') }}" class="rounded-xl bg-emerald-600 px-5 py-3 text-sm font-extrabold text-white">Explore services</a><a href="{{ url('/projects') }}" class="rounded-xl border border-white/20 px-5 py-3 text-sm font-extrabold text-white">Start a project brief</a></div>
    </section>
</main>
@endsection
