{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Sub-1-Second Performance Budgets')
@section('heading', 'Part 11 Performance Budgets & Real User Monitoring (RUM)')
@section('content')
<div class="space-y-6 text-xs">
    <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('admin.settings.performance-budgets') }}" class="flex items-center gap-2">
            <label class="font-extrabold">Tenant:</label>
            <select name="tenant_id" onchange="this.form.submit()" class="px-3 py-2 rounded-lg border border-slate-300 font-bold">
                @foreach($tenants as $t)
                    <option value="{{ $t->id }}" {{ $tid === (int) $t->id ? 'selected' : '' }}>{{ $t->name }} ({{ $t->country_code }})</option>
                @endforeach
            </select>
        </form>
        <span class="px-3 py-1.5 rounded-full bg-emerald-100 text-emerald-800 font-extrabold">RUM Samples: {{ number_format((int) ($rumStats->samples ?? 0)) }}</span>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-slate-500">Avg TTFB (target {{ $budget->target_ttfb_ms }}ms)</p><p class="text-2xl font-black text-slate-900">{{ $rumStats->avg_ttfb ?? '—' }} <span class="text-xs">ms</span></p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-slate-500">Avg FCP (target {{ $budget->target_fcp_ms }}ms)</p><p class="text-2xl font-black text-slate-900">{{ $rumStats->avg_fcp ?? '—' }} <span class="text-xs">ms</span></p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-slate-500">Avg LCP (target {{ $budget->target_lcp_ms }}ms)</p><p class="text-2xl font-black text-emerald-700">{{ $rumStats->avg_lcp ?? '—' }} <span class="text-xs">ms</span></p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-slate-500">Avg CLS (target {{ $budget->target_cls }})</p><p class="text-2xl font-black text-slate-900">{{ $rumStats->avg_cls ?? '—' }}</p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-4"><p class="text-slate-500">Avg INP (target {{ $budget->target_inp_ms }}ms)</p><p class="text-2xl font-black text-slate-900">{{ $rumStats->avg_inp ?? '—' }} <span class="text-xs">ms</span></p></div>
    </div>

    <form method="POST" action="{{ route('admin.settings.performance-budgets.save') }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-4">
        @csrf
        <input type="hidden" name="tenant_id" value="{{ $tid }}">
        <h2 class="text-base font-black text-slate-900">Editable Core Web Vitals &amp; Payload Budgets</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div><label class="font-bold block mb-1">Target TTFB (ms)</label><input type="number" name="target_ttfb_ms" value="{{ $budget->target_ttfb_ms }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Target FCP (ms)</label><input type="number" name="target_fcp_ms" value="{{ $budget->target_fcp_ms }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Target LCP (ms)</label><input type="number" name="target_lcp_ms" value="{{ $budget->target_lcp_ms }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Target CLS</label><input type="number" step="0.001" name="target_cls" value="{{ $budget->target_cls }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Target INP (ms)</label><input type="number" name="target_inp_ms" value="{{ $budget->target_inp_ms }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Target TBT (ms)</label><input type="number" name="target_tbt_ms" value="{{ $budget->target_tbt_ms }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Mobile Lighthouse</label><input type="number" name="target_mobile_lighthouse" value="{{ $budget->target_mobile_lighthouse }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Desktop Lighthouse</label><input type="number" name="target_desktop_lighthouse" value="{{ $budget->target_desktop_lighthouse }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max Total Page (KB)</label><input type="number" name="max_total_kb" value="{{ $budget->max_total_kb }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max HTML (KB)</label><input type="number" name="max_html_kb" value="{{ $budget->max_html_kb }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max CSS (KB)</label><input type="number" name="max_css_kb" value="{{ $budget->max_css_kb }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max JS (KB)</label><input type="number" name="max_js_kb" value="{{ $budget->max_js_kb }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max Hero Image (KB)</label><input type="number" name="max_hero_image_kb" value="{{ $budget->max_hero_image_kb }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max HTTP Requests</label><input type="number" name="max_requests" value="{{ $budget->max_requests }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max DB Queries</label><input type="number" name="max_db_queries" value="{{ $budget->max_db_queries }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Public Cache TTL (s)</label><input type="number" name="public_cache_ttl_seconds" value="{{ $budget->public_cache_ttl_seconds }}" class="w-full px-2.5 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">CDN Provider</label><select name="cdn_provider" class="w-full px-2.5 py-2 rounded-lg border border-slate-300">@foreach(['cloudflare','bunny','fastly','cloudfront','none'] as $cdn)<option value="{{ $cdn }}" {{ $budget->cdn_provider === $cdn ? 'selected' : '' }}>{{ ucfirst($cdn) }}</option>@endforeach</select></div>
        </div>
        <div class="flex flex-wrap gap-4 py-2 border-y border-slate-100">
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="enable_rum_collection" value="1" {{ $budget->enable_rum_collection ? 'checked' : '' }}> Collect RUM Telemetry</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="enable_lazy_images" value="1" {{ $budget->enable_lazy_images ? 'checked' : '' }}> Lazy-load Images</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="enable_early_hints" value="1" {{ $budget->enable_early_hints ? 'checked' : '' }}> HTTP 103 Early Hints</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="enable_speculation_rules" value="1" {{ $budget->enable_speculation_rules ? 'checked' : '' }}> Speculation Rules Prefetch</label>
        </div>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-extrabold">Save Performance Budgets</button>
    </form>
</div>
@endsection
