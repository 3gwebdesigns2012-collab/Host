{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Careers & Digital Services Roles | '.config('app.name', \App\Support\BrandingConfig::site()['trade_name']))

@section('content')
<div class="bg-slate-50 min-h-[80vh]">
    {{-- Hero --}}
    <div class="bg-gradient-to-br from-[#0b1325] via-[#172554] to-[#0b1325] text-white py-14 px-4">
        <div class="kad-full max-w-6xl mx-auto text-center space-y-4">
            <span class="inline-flex items-center px-3 py-1 rounded-full bg-red-600/20 border border-red-400/40 text-red-200 text-[11px] font-black uppercase tracking-wider">{{ $copy['badge'] }}</span>
            <h1 class="text-3xl sm:text-5xl font-black tracking-tight max-w-3xl mx-auto">{{ $copy['title'] }}</h1>
            <p class="text-sm sm:text-base text-slate-200 max-w-2xl mx-auto">{{ $copy['subtitle'] }}</p>
            <div class="flex flex-wrap items-center justify-center gap-3 pt-2 text-xs font-black">
                @if($salesAgentJob)
                    <a href="{{ route('careers.show', $salesAgentJob->slug) }}" class="px-5 py-3 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white shadow-lg">💼 Apply as a Services Referral Partner →</a>
                @endif
                <a href="{{ route('careers.track') }}" class="px-5 py-3 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white">🔍 Track Application Status</a>
                <a href="{{ route('careers.fee-policy') }}" class="px-4 py-3 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-slate-100">📄 Hiring Policy (Applications Are Free)</a>
                <a href="{{ route('careers.feed') }}" class="px-4 py-3 rounded-xl bg-white/5 hover:bg-white/15 text-slate-200">📡 RSS Feed</a>
            </div>
        </div>
    </div>

    <div class="kad-full max-w-6xl mx-auto px-4 py-10 space-y-8">
        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs font-bold">✅ {{ session('success') }}</div>
        @endif

        {{-- Digital Services Referral Partner Callout --}}
        <div class="rounded-3xl bg-gradient-to-r from-emerald-900 via-[#064e3b] to-[#0b1325] text-white p-6 sm:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-6 shadow-md">
            <div class="space-y-2 max-w-2xl">
                <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-400/20 text-emerald-200 text-[10px] font-black uppercase">Digital Services Partner Program</div>
                <h2 class="text-xl sm:text-2xl font-black">{{ $copy['callout_title'] }}</h2>
                <p class="text-xs sm:text-sm text-emerald-100">{{ $copy['callout_body'] }}</p>
            </div>
            @if($salesAgentJob)
                <a href="{{ route('careers.show', $salesAgentJob->slug) }}" class="shrink-0 px-6 py-3.5 rounded-2xl bg-emerald-500 hover:bg-emerald-400 text-[#0b1325] font-black text-sm text-center">
                    Apply &amp; Get Instant Portal Access →
                </a>
            @endif
        </div>

        {{-- Search & Filter --}}
        <form method="GET" action="{{ route('careers') }}" class="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
            <input type="text" name="q" value="{{ $q }}" placeholder="Search role, keyword or county..." class="px-3.5 py-2.5 rounded-xl border border-slate-300 lg:col-span-2">
            <select name="department" class="px-3 py-2.5 rounded-xl border border-slate-300">
                <option value="">All Departments</option>
                @foreach($departments as $dept)
                    <option value="{{ $dept }}" @selected($department === $dept)>{{ $dept }}</option>
                @endforeach
            </select>
            <select name="type" class="px-3 py-2.5 rounded-xl border border-slate-300">
                <option value="">All Job Types</option>
                <option value="full_time" @selected($type === 'full_time')>Full-Time</option>
                <option value="commission" @selected($type === 'commission')>Commission-Based</option>
                <option value="contract" @selected($type === 'contract')>Contract</option>
                <option value="part_time" @selected($type === 'part_time')>Part-Time</option>
                <option value="internship" @selected($type === 'internship')>Internship</option>
            </select>
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-black">Search Roles</button>
        </form>

        {{-- Job Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            @forelse($jobs as $job)
                <div class="bg-white rounded-2xl border {{ $job->is_featured ? 'border-red-300 ring-1 ring-red-100' : 'border-slate-200' }} p-5 flex flex-col justify-between gap-4 hover:shadow-md transition">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-black uppercase">
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">{{ $job->department }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700">{{ $job->employment_type_label }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">{{ ucfirst($job->work_mode) }}</span>
                            @if($job->is_featured)<span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700">⭐ Featured</span>@endif
                            @if($job->auto_create_account)<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">⚡ Instant Account</span>@endif
                        </div>
                        <h3 class="text-lg font-black text-slate-900">
                            <a href="{{ route('careers.show', $job->slug) }}" class="hover:text-[#dc2626]">{{ $job->title }}</a>
                        </h3>
                        <p class="text-xs text-slate-600 line-clamp-2">{{ \Illuminate\Support\Str::limit(strip_tags((string) $job->description), 160) }}</p>
                    </div>
                    <div class="flex items-center justify-between pt-3 border-t border-slate-100 text-xs">
                        <div>
                            <div class="font-bold text-slate-800">📍 {{ $job->location }}</div>
                            <div class="text-[11px] text-emerald-700 font-extrabold">{{ $job->salary_display }}</div>
                        </div>
                        <a href="{{ route('careers.show', $job->slug) }}" class="px-4 py-2 rounded-xl bg-[#0b1325] hover:bg-[#dc2626] text-white font-black transition">
                            Apply Now →
                        </a>
                    </div>
                </div>
            @empty
                <div class="md:col-span-2 bg-white rounded-2xl border p-12 text-center text-slate-500 text-sm">
                    No open roles match your current search filter. Subscribe to job alerts below!
                </div>
            @endforelse
        </div>

        @if(method_exists($jobs, 'links'))
            <div>{{ $jobs->links() }}</div>
        @endif

        {{-- Job Alert Signup --}}
        <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h2 class="text-lg font-black text-slate-900">🔔 Get Instant Career Alerts</h2>
                <p class="text-xs text-slate-600">{{ $copy['culture'] }}</p>
            </div>
            <form method="POST" action="{{ route('careers.alerts') }}" class="flex flex-wrap gap-2">
                @csrf
                <input type="email" name="email" required placeholder="your.email@example.co.ke" class="px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs w-60">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#dc2626] text-white text-xs font-black">Subscribe</button>
            </form>
        </div>
    </div>
</div>
@endsection
