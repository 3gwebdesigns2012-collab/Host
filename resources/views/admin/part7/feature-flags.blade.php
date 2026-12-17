{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Feature Flags & Emergency Kill Switches')
@section('heading', 'Feature Flags & Emergency Kill Switches (Part 7)')

@section('content')
<div class="space-y-6 text-xs">
    <!-- Emergency Kill Switches -->
    <div class="bg-red-950 text-white rounded-2xl p-5 border border-red-800 space-y-3 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-black text-red-200">🚨 Emergency Kill Switches (Admin Always Bypasses)</h2>
                <p class="text-red-300/90 text-[11px]">Every toggle is persisted in DB, instant across web middleware, and audit-logged.</p>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($killSwitches as $ks)
                <div class="rounded-xl p-3.5 border {{ $ks->is_enabled ? 'bg-red-600 border-white' : 'bg-white/5 border-red-800' }} flex flex-col justify-between gap-2">
                    <div>
                        <p class="font-extrabold text-sm">{{ $ks->name }}</p>
                        <p class="text-[10px] text-red-100/80 mt-0.5">{{ $ks->description }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.part7.flags.toggle', $ks) }}" onsubmit="return confirm('Toggle emergency switch {{ $ks->key }}?')">
                        @csrf
                        <button type="submit" class="w-full py-1.5 rounded-lg font-black text-[11px] {{ $ks->is_enabled ? 'bg-white text-red-700' : 'bg-red-600 hover:bg-red-500 text-white' }}">
                            {{ $ks->is_enabled ? 'ACTIVE — CLICK TO TURN OFF' : 'OFF — Activate Switch' }}
                        </button>
                    </form>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Pillar Filter + Add Custom Flag -->
    <div class="flex flex-wrap items-center gap-1.5 font-bold">
        <a href="{{ route('admin.part7.flags') }}" class="px-3 py-1.5 rounded-xl {{ $pillar === '' ? 'bg-[#0b1325] text-white' : 'bg-white border border-slate-200 text-slate-700' }}">All ({{ $flags->count() }})</a>
        @foreach($pillars as $p)
            <a href="{{ route('admin.part7.flags', ['pillar' => $p]) }}" class="px-3 py-1.5 rounded-xl {{ $pillar === $p ? 'bg-[#dc2626] text-white' : 'bg-white border border-slate-200 text-slate-700' }}">Pillar {{ $p }}</a>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-slate-50 border-b text-[10px] uppercase text-slate-500">
                <tr><th class="px-4 py-3">Pillar</th><th class="px-4 py-3">Flag Key</th><th class="px-4 py-3">Feature</th><th class="px-4 py-3">Rollout</th><th class="px-4 py-3">State</th><th class="px-4 py-3 text-right">Toggle</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($flags as $f)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded bg-slate-900 text-white font-black text-[10px]">{{ $f->pillar }}</span></td>
                        <td class="px-4 py-2.5 font-mono text-[11px]">{{ $f->key }}</td>
                        <td class="px-4 py-2.5">
                            <p class="font-extrabold text-slate-900">{{ $f->name }}</p>
                            <p class="text-[11px] text-slate-500">{{ $f->description }}</p>
                        </td>
                        <td class="px-4 py-2.5 font-bold">{{ $f->rollout_percent }}%</td>
                        <td class="px-4 py-2.5">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $f->is_enabled ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">{{ $f->is_enabled ? 'ENABLED' : 'OFF' }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <form method="POST" action="{{ route('admin.part7.flags.toggle', $f) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1 rounded-lg font-bold {{ $f->is_enabled ? 'bg-slate-200 text-slate-800' : 'bg-emerald-600 text-white' }}">
                                    {{ $f->is_enabled ? 'Disable' : 'Enable' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('admin.part7.flags.store') }}" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
        @csrf
        <input type="text" name="key" required placeholder="custom.flag_key" class="border rounded-xl px-3 py-2 font-mono">
        <select name="pillar" class="border rounded-xl px-3 py-2">
            @foreach(['CE','CF','CG','CH','CI','CJ','CK','CL','CM','CORE'] as $pl)<option value="{{ $pl }}">{{ $pl }}</option>@endforeach
        </select>
        <input type="text" name="name" required placeholder="Display name *" class="border rounded-xl px-3 py-2">
        <input type="text" name="description" placeholder="Short description" class="border rounded-xl px-3 py-2 lg:col-span-2">
        <button type="submit" class="rounded-xl bg-[#0b1325] text-white font-extrabold px-4 py-2">+ Add Flag</button>
    </form>
</div>
@endsection
