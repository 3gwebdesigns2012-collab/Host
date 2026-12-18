@extends('layouts.app')
@section('title', \App\Support\SeoMetaResolver::pageTitle($seo ?? null) ?? ('About Us | ' . \App\Support\BrandingConfig::site()['trade_name']))
@section('meta_description', \App\Support\SeoMetaResolver::pageDescription($seo ?? null) ?? '')
@section('content')
<div class="max-w-6xl mx-auto px-4 md:px-8 py-12 space-y-10">
    <section class="grid grid-cols-1 md:grid-cols-2 gap-8 items-center bg-white p-8 rounded-2xl border border-slate-200 shadow-sm">
        <div class="space-y-4">
            <span class="text-xs font-extrabold uppercase tracking-wider text-[#15803d]">About {{ \App\Support\BrandingConfig::site()['trade_name'] }}</span>
            <h1 class="text-3xl font-black text-[#0b1325]">Practical technology for ambitious teams</h1>
            <p class="text-sm text-slate-600 leading-relaxed">{{ \App\Support\BrandingConfig::site()['trade_name'] }} helps organizations plan, build and operate digital services. Explore software and web development, hosting and infrastructure, cloud and DevOps, security, automation, growth services and ongoing technical support.</p>
            <p class="text-sm text-slate-600 leading-relaxed">We start by understanding your goals, users and constraints, then help shape a clear scope and practical next steps. Service details, availability and pricing are confirmed with you before work begins.</p>
            <div class="flex flex-wrap gap-3 pt-2">
                <a href="/services" class="inline-flex items-center min-h-[44px] px-5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-sm">Explore services</a>
                <a href="/projects" class="inline-flex items-center min-h-[44px] px-5 rounded-xl border border-slate-300 text-slate-800 font-bold text-sm">Discuss a project</a>
            </div>
        </div>
        <img src="/images/remitova-og.jpg" alt="Remitova digital services" class="rounded-xl w-full object-cover shadow">
    </section>
    <section class="grid sm:grid-cols-3 gap-4">
        <article class="bg-white p-5 rounded-2xl border border-slate-200"><h2 class="font-extrabold text-slate-900">Build</h2><p class="text-sm text-slate-600 mt-2">Websites, applications, business software and integrations shaped around real needs.</p></article>
        <article class="bg-white p-5 rounded-2xl border border-slate-200"><h2 class="font-extrabold text-slate-900">Run</h2><p class="text-sm text-slate-600 mt-2">Hosting, cloud infrastructure, monitoring, security and maintenance for dependable operations.</p></article>
        <article class="bg-white p-5 rounded-2xl border border-slate-200"><h2 class="font-extrabold text-slate-900">Grow</h2><p class="text-sm text-slate-600 mt-2">SEO, digital campaigns, analytics and responsible automation to support your next stage.</p></article>
    </section>
</div>
@endsection
