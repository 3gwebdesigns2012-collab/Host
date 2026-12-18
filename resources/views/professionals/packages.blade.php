@extends('layouts.app')
@section('title', 'Remitova Service Packages')
@section('content')
<section class="mx-auto max-w-4xl px-4 py-16 text-center">
    <p class="text-xs font-extrabold uppercase tracking-widest text-emerald-700">Remitova digital services</p>
    <h1 class="mt-3 text-3xl font-black text-slate-950">Professional profile subscriptions have been retired</h1>
    <p class="mx-auto mt-4 max-w-2xl text-sm leading-6 text-slate-600">Explore Remitova’s USD-base service packages for software, web, hosting, cloud, cybersecurity and managed IT. Regional display currency is applied where supported.</p>
    <a href="{{ url('/packages') }}" class="mt-7 inline-flex min-h-12 items-center rounded-xl bg-[#0b1325] px-6 text-sm font-extrabold text-white">View IT service packages →</a>
</section>
@endsection
