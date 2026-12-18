{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $showStats = false;
    $vStats = ['online' => 1, 'today' => 0, 'week' => 0, 'month' => 0, 'year' => 0, 'window_minutes' => 5];
    try {
        $showStats = (bool) \App\Models\Setting::getValue('visitor_stats.enabled', true)
            && (bool) \App\Models\Setting::getValue('visitor_stats.show_hero_bar', true);
        if ($showStats) {
            $vStats = app(\App\Services\VisitorStatsService::class)->summary();
        }
    } catch (\Throwable) {
        $showStats = false;
    }
@endphp
@if($showStats && !empty($vStats['enabled']))
<div id="kad-visitor-bar" class="w-full bg-[#070c18] border-y border-slate-800 text-slate-200 text-xs">
    <div class="kad-full py-2.5 flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex items-center gap-2 font-extrabold text-emerald-400">
            <span class="relative flex h-2.5 w-2.5">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
            </span>
            <span data-vs="online">{{ number_format($vStats['online']) }}</span>
            <span class="text-slate-300 font-semibold">online now ({{ $vStats['window_minutes'] }}m live)</span>
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-[11px] font-semibold text-slate-300">
            <span>Today: <strong class="text-white" data-vs="today">{{ number_format($vStats['today']) }}</strong></span>
            <span>This Week: <strong class="text-white" data-vs="week">{{ number_format($vStats['week']) }}</strong></span>
            <span>This Month: <strong class="text-white" data-vs="month">{{ number_format($vStats['month']) }}</strong></span>
            <span>This Year: <strong class="text-amber-300" data-vs="year">{{ number_format($vStats['year']) }}</strong></span>
        </div>
    </div>
</div>
@endif
