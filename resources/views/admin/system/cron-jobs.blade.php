{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Cron Jobs & Hosting Scheduler Code')
@section('heading', 'Cron Jobs — Copy Full Hosting Code')

@section('content')
<div class="space-y-6 text-xs" x-data="{ copiedKey: '' }">
    <div class="bg-[#0b1325] text-white rounded-2xl p-6 space-y-3 shadow-sm">
        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">Hostinger hPanel · cPanel · Plesk · Ubuntu VPS</span>
        <h2 class="text-xl sm:text-2xl font-black">⏱️ Complete Copyable Cron Jobs for Your Hosting</h2>
        <p class="text-slate-300">Auto-detected Project Path: <code class="bg-white/10 px-2 py-0.5 rounded">{{ $basePath }}</code> · PHP Binary: <code class="bg-white/10 px-2 py-0.5 rounded">{{ $phpBin }}</code></p>
        <p class="text-amber-300 font-semibold">Tip: On Hostinger / cPanel, adding just the single <strong>Master Laravel Scheduler</strong> cron runs every scheduled task automatically. Individual commands for invitation expiry, queue processing, draft cleanup and publishing workflows are also listed below.</p>
    </div>

    <!-- All-In-One Crontab Bundle -->
    @php
        $fullCrontab = collect($catalog)->map(fn ($j) => "# {$j['title']} ({$j['frequency']})\n{$j['command']}")->implode("\n\n");
    @endphp
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="font-black text-sm text-slate-900">📋 Complete Crontab Bundle (SSH `crontab -e`)</h3>
                <p class="text-slate-500 text-[11px]">Copy the single master block below or copy individual jobs further down.</p>
            </div>
            <button type="button"
                    onclick="navigator.clipboard.writeText(document.getElementById('kadFullCrontab').value)"
                    @click="copiedKey='all'; setTimeout(() => copiedKey='', 2500)"
                    class="px-4 py-2 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold">
                <span x-show="copiedKey !== 'all'">📋 Copy All Cron Code</span>
                <span x-show="copiedKey === 'all'" x-cloak class="text-emerald-300">✓ Copied!</span>
            </button>
        </div>
        <textarea id="kadFullCrontab" readonly rows="12" onclick="this.select()" class="w-full font-mono text-[11px] bg-slate-950 text-emerald-300 rounded-xl p-3.5 border border-slate-800">{{ $fullCrontab }}</textarea>
    </div>

    <!-- Secure Shared-Hosting HTTP Web Cron URL -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div class="flex-1 min-w-[260px] space-y-1.5">
            <h3 class="font-black text-sm text-slate-900">🌐 Tokenized HTTP Cron URL (for panels without PHP CLI)</h3>
            <p class="text-slate-500 text-[11px]">Keep this secret URL private. Ping it every 1–5 minutes via Hostinger Cron, cron-job.org, or UptimeRobot.</p>
            <input id="kadWebCronUrl" type="text" readonly value="{{ $webCronUrl }}" onclick="this.select()" class="w-full font-mono text-[11px] bg-slate-50 border border-slate-300 rounded-xl px-3 py-2 text-slate-900">
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button"
                    onclick="navigator.clipboard.writeText(document.getElementById('kadWebCronUrl').value)"
                    @click="copiedKey='weburl'; setTimeout(() => copiedKey='', 2500)"
                    class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">
                <span x-show="copiedKey !== 'weburl'">Copy URL</span>
                <span x-show="copiedKey === 'weburl'" x-cloak>✓ Copied!</span>
            </button>
            <form method="POST" action="{{ route('admin.cron.rotate-token') }}" onsubmit="return confirm('Rotate secret cron token? Old URLs will stop working.')">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 font-bold border border-amber-300">🔄 Rotate Token</button>
            </form>
        </div>
    </div>

    <!-- Individual Cron Job Cards -->
    <div class="space-y-4">
        @foreach($catalog as $job)
            @php
                $log = $logs->get($job['key']);
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-slate-900 text-white">{{ $job['category'] }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-amber-100 text-amber-900">{{ $job['schedule'] }} ({{ $job['frequency'] }})</span>
                            @if($log)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $log->last_status === 'success' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">
                                    {{ $log->last_status }} · {{ $log->last_run_at?->diffForHumans() }} ({{ $log->runs_count }} runs)
                                </span>
                            @else
                                <span class="text-[10px] text-slate-400 font-semibold">Not triggered yet</span>
                            @endif
                        </div>
                        <h3 class="text-sm font-black text-slate-900 mt-1.5">{{ $job['title'] }}</h3>
                        <p class="text-slate-600 text-[11px] mt-0.5">{{ $job['description'] }}</p>
                    </div>
                    @if($job['can_run'])
                        <form method="POST" action="{{ route('admin.cron.run') }}">
                            @csrf
                            <input type="hidden" name="job_key" value="{{ $job['key'] }}">
                            <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold shrink-0">▶ Run Now</button>
                        </form>
                    @endif
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                    <div class="bg-slate-950 rounded-xl p-3 text-slate-200 space-y-1.5">
                        <div class="flex justify-between items-center text-[10px] text-slate-400 font-bold uppercase">
                            <span>Full cPanel / Linux Crontab Line</span>
                            <button type="button"
                                    onclick="navigator.clipboard.writeText(document.getElementById('cron_full_{{ $job['key'] }}').textContent.trim())"
                                    @click="copiedKey='full_{{ $job['key'] }}'; setTimeout(() => copiedKey='', 2000)"
                                    class="text-emerald-400 hover:underline">
                                <span x-show="copiedKey !== 'full_{{ $job['key'] }}'">Copy</span>
                                <span x-show="copiedKey === 'full_{{ $job['key'] }}'" x-cloak>✓ Copied</span>
                            </button>
                        </div>
                        <pre id="cron_full_{{ $job['key'] }}" class="font-mono text-[11px] text-emerald-300 overflow-x-auto whitespace-pre-wrap break-all">{{ $job['command'] }}</pre>
                    </div>
                    <div class="bg-slate-900 rounded-xl p-3 text-slate-200 space-y-1.5">
                        <div class="flex justify-between items-center text-[10px] text-slate-400 font-bold uppercase">
                            <span>Hostinger hPanel Command (Schedule set via UI)</span>
                            <button type="button"
                                    onclick="navigator.clipboard.writeText(document.getElementById('cron_hp_{{ $job['key'] }}').textContent.trim())"
                                    @click="copiedKey='hp_{{ $job['key'] }}'; setTimeout(() => copiedKey='', 2000)"
                                    class="text-sky-400 hover:underline">
                                <span x-show="copiedKey !== 'hp_{{ $job['key'] }}'">Copy</span>
                                <span x-show="copiedKey === 'hp_{{ $job['key'] }}'" x-cloak>✓ Copied</span>
                            </button>
                        </div>
                        <pre id="cron_hp_{{ $job['key'] }}" class="font-mono text-[11px] text-sky-300 overflow-x-auto whitespace-pre-wrap break-all">{{ $job['hostinger'] }}</pre>
                    </div>
                </div>

                @if($log && $log->output_excerpt)
                    <div class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-[11px] font-mono text-slate-700">
                        <strong>Last output ({{ $log->duration_ms }}ms):</strong> {{ $log->output_excerpt }}
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endsection
