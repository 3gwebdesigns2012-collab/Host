@extends('layouts.portal', ['portalType' => 'account'])
@section('title', 'Client workspace — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('heading', 'Client workspace')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <section class="rounded-2xl bg-[#0b1325] p-6 text-white sm:p-8">
        <p class="text-xs font-bold uppercase tracking-[.18em] text-emerald-300">Remitova client portal</p>
        <h2 class="mt-2 text-2xl font-black">Welcome, {{ $user->name }}</h2>
        <p class="mt-2 max-w-2xl text-sm text-slate-300">Discover digital services, scope a project, manage hosting and domains, review billing, and contact your delivery team from one workspace.</p>
        <div class="mt-5 flex flex-wrap gap-3">
            <a href="{{ route('remitova.portal.services') }}" class="rounded-xl bg-emerald-500 px-4 py-2.5 text-sm font-bold text-slate-950">Explore services</a>
            <a href="{{ route('remitova.portal.projects') }}" class="rounded-xl border border-white/20 px-4 py-2.5 text-sm font-bold text-white">Start a project brief</a>
            <a href="{{ route('account.profile') }}" class="rounded-xl border border-white/20 px-4 py-2.5 text-sm font-bold text-white">Account settings</a>
        </div>
    </section>
    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach([
            ['Services', 'Browse development, cloud, growth and business systems.', 'remitova.portal.services'],
            ['Orders & delivery', 'Follow requested services and project delivery.', 'remitova.portal.orders'],
            ['Billing & invoices', 'Review account charges and payment records.', 'remitova.portal.billing'],
            ['Support desk', 'Get help from the Remitova team.', 'remitova.portal.support'],
        ] as [$title, $description, $routeName])
            <a href="{{ route($routeName) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-emerald-400">
                <h3 class="font-extrabold text-slate-900">{{ $title }} <span aria-hidden="true">→</span></h3>
                <p class="mt-2 text-sm text-slate-500">{{ $description }}</p>
            </a>
        @endforeach
    </section>
</div>
@endsection
