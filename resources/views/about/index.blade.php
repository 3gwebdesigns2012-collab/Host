@extends('partials.cms-page', [
    'page' => $page,
    'fallbackTitle' => 'About '.\App\Support\BrandingConfig::site()['trade_name'],
    'fallbackSubtitle' => 'A connected digital services, infrastructure and operations partner for organizations building what is next.',
    'subNav' => [['about', 'Overview'], ['about.story', 'Our Story'], ['about.team', 'Our Team'], ['about.mission', 'Mission & Vision']],
])
@section('extra_section')
    <div class="grid grid-cols-2 gap-4 mt-8 md:grid-cols-4">
        <div class="rounded-2xl border bg-white p-5 text-center"><p class="text-3xl font-black text-[#dc2626]">{{ number_format($stats['services'] ?? 0) }}</p><p class="mt-1 text-xs font-bold text-slate-500">Published services</p></div>
        <div class="rounded-2xl border bg-white p-5 text-center"><p class="text-3xl font-black text-slate-900">{{ number_format($stats['categories'] ?? 0) }}</p><p class="mt-1 text-xs font-bold text-slate-500">Service categories</p></div>
        <div class="rounded-2xl border bg-white p-5 text-center"><p class="text-3xl font-black text-emerald-700">{{ number_format($stats['regions'] ?? 0) }}</p><p class="mt-1 text-xs font-bold text-slate-500">Active regions</p></div>
        <div class="rounded-2xl border bg-white p-5 text-center"><p class="text-3xl font-black text-slate-900">{{ number_format($stats['clients'] ?? 0) }}</p><p class="mt-1 text-xs font-bold text-slate-500">Client accounts</p></div>
    </div>
@endsection
