{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Feature Flags & Maintenance Mode — Admin')
@section('heading', '🚦 Feature Flags & Per-Module Maintenance')

@section('content')
<div class="mb-5 bg-[#0b1325] text-white rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4 text-xs shadow-sm">
    <div>
        <div class="font-black text-amber-300 uppercase tracking-wider text-[11px]">⚡ Part 7 Global Feature Flags &amp; Emergency Kill Switches</div>
        <p class="text-slate-300 mt-1">Manage all 33+ granular database feature flags and 4 emergency circuit breakers (Payments, AI, Imports, Read-Only Mode).</p>
    </div>
    <a href="{{ route('admin.part7.flags') }}" class="px-4 py-2.5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold">Open Flags &amp; Kill Switches →</a>
</div>
<form method="POST" action="{{ route('admin.settings.features.save') }}" class="space-y-6">
    @csrf
    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
        <p class="text-xs text-slate-600">Disable any module cleanly without errors or downtime. Disabled or maintenance-mode modules display a friendly HTTP 200 notice with manual fallback links (never 500 or 403).</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
            @foreach($toggles as $item)
                @php($fk = str_replace('.', '__', $item->key))
                @php($on = filter_var($item->value, FILTER_VALIDATE_BOOLEAN))
                <label class="flex items-start justify-between gap-3 p-4 rounded-xl border cursor-pointer transition {{ str_starts_with($item->key, 'maintenance.') ? ($on ? 'bg-amber-50 border-amber-300' : 'bg-slate-50 border-slate-200') : ($on ? 'bg-emerald-50/70 border-emerald-200' : 'bg-red-50/50 border-red-200') }}">
                    <div>
                        <span class="text-xs font-extrabold text-slate-900 block">{{ $item->label ?? $item->key }}</span>
                        <span class="text-[11px] text-slate-600 block mt-0.5">{{ $item->description }}</span>
                        <code class="text-[10px] text-slate-400">{{ $item->key }}</code>
                    </div>
                    <input type="checkbox" name="settings[{{ $fk }}]" value="1" @checked($on) class="mt-1 w-5 h-5 accent-[#dc2626] shrink-0">
                </label>
            @endforeach
        </div>
    </div>
    <div class="flex justify-end">
        <button type="submit" class="min-h-[46px] px-7 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-sm shadow">Apply Feature Flags Immediately</button>
    </div>
</form>
@endsection
