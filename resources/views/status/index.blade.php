{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'System Status & Live Performance — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('content')
<div class="w-full px-4 md:px-8 lg:px-12 xl:px-16 py-12">
    <div class="max-w-4xl mx-auto space-y-6">
        <div class="p-6 sm:p-8 rounded-3xl {{ $report['overall'] === 'operational' ? 'bg-emerald-950 text-emerald-50 border border-emerald-700' : 'bg-amber-950 text-amber-50 border border-amber-700' }} flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-xs font-extrabold uppercase tracking-wider text-emerald-300">Remitova Platform Status</p>
                <h1 class="kad-h2 font-black mt-1">{{ $report['overall'] === 'operational' ? '● All Systems Operational' : '⚠ Partial Degradation' }}</h1>
                <p class="text-xs opacity-80 mt-1">Checked {{ $report['timestamp'] }} &bull; PHP {{ $report['php_version'] }} &bull; {{ $report['database_policy'] }} &bull; Zero Node.js Runtime</p>
            </div>
            <a href="/api/v1/health/deep" class="px-4 py-2.5 rounded-xl bg-white/15 hover:bg-white/25 text-xs font-bold">View Deep JSON →</a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-center">
            <div class="bg-white rounded-2xl border border-slate-200 p-5"><p class="text-2xl font-black text-slate-900">{{ number_format($report['metrics']['active_service_packages']) }}</p><p class="text-xs text-slate-500">Active Service Packages</p></div>
            <div class="bg-white rounded-2xl border border-slate-200 p-5"><p class="text-2xl font-black text-slate-900">{{ number_format($report['metrics']['invoices']) }}</p><p class="text-xs text-slate-500">Billing Invoices</p></div>
            <div class="bg-white rounded-2xl border border-slate-200 p-5"><p class="text-2xl font-black text-emerald-700">{{ $report['opcache'] ? 'ON' : 'STD' }}</p><p class="text-xs text-slate-500">PHP OPcache Accelerator</p></div>
        </div>

        <div class="bg-white rounded-3xl border border-slate-200 divide-y divide-slate-100 shadow-sm">
            @foreach($report['checks'] as $key => $c)
                <div class="p-4 sm:p-5 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-extrabold text-sm text-slate-900">{{ $c['label'] }}</p>
                        @if(!empty($c['version']))<p class="text-xs text-slate-500">Version: {{ $c['version'] }} ({{ $c['latency_ms'] ?? 0 }} ms)</p>@endif
                        @if(!empty($c['detail']))<p class="text-xs text-slate-500">{{ $c['detail'] }}</p>@endif
                    </div>
                    <span class="px-3 py-1 rounded-full text-xs font-extrabold uppercase {{ $c['status'] === 'operational' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">{{ $c['status'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
