{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', '155+ External Integrations Hub')
@section('heading', 'Advanced Integrations Hub — 155+ Connectors (Pillar CL)')

@section('content')
<div class="space-y-5 text-xs">
    <div class="grid grid-cols-3 gap-4">
        <div class="bg-white border rounded-2xl p-4"><span class="text-slate-500 font-bold">Total Seeded Connectors</span><p class="text-2xl font-black mt-1">{{ $stats['total'] }}</p></div>
        <div class="bg-white border rounded-2xl p-4"><span class="text-emerald-700 font-bold">Active (Admin-Enabled)</span><p class="text-2xl font-black text-emerald-700 mt-1">{{ $stats['active'] }}</p></div>
        <div class="bg-white border rounded-2xl p-4"><span class="text-sky-700 font-bold">With Encrypted Keys</span><p class="text-2xl font-black text-sky-700 mt-1">{{ $stats['configured'] }}</p></div>
    </div>

    <form method="GET" class="bg-white rounded-2xl border p-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
        <input type="text" name="q" value="{{ $q }}" placeholder="Search 155+ connectors..." class="border rounded-xl px-3 py-2">
        <select name="category" class="border rounded-xl px-3 py-2">
            <option value="">All Categories</option>
            @foreach($categories as $c)
                <option value="{{ $c->category }}" @selected($cat === $c->category)>{{ strtoupper(str_replace('_',' ',$c->category)) }} ({{ $c->total }})</option>
            @endforeach
        </select>
        <select name="region" class="border rounded-xl px-3 py-2">
            <option value="">All Regions</option>
            @foreach(['kenya','east_africa','africa','global'] as $rg)<option value="{{ $rg }}" @selected($region === $rg)>{{ strtoupper(str_replace('_',' ',$rg)) }}</option>@endforeach
        </select>
        <div class="flex gap-2">
            <button class="flex-1 rounded-xl bg-[#dc2626] text-white font-bold px-3 py-2">Filter</button>
            <a href="{{ route('admin.part7.integrations') }}" class="rounded-xl bg-slate-100 text-slate-700 font-bold px-3 py-2">Reset</a>
        </div>
    </form>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach($clients as $client)
            <form method="POST" action="{{ route('admin.part7.integrations.update', $client) }}" class="bg-white rounded-2xl border {{ $client->is_active ? 'border-emerald-300' : 'border-slate-200' }} p-4 shadow-sm space-y-2.5">
                @csrf @method('PUT')
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded bg-slate-100 text-slate-700">{{ str_replace('_',' ',$client->category) }} · {{ $client->region }}</span>
                        <h3 class="font-black text-sm text-slate-900 mt-1">{{ $client->name }}</h3>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $client->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                        {{ $client->is_active ? 'ACTIVE' : 'INACTIVE' }}
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="api_key" placeholder="{{ $client->hasCredentials() ? '•••••••• (key saved)' : 'API Key / Client ID' }}" class="border rounded-lg px-2.5 py-1.5 font-mono text-[11px]">
                    <input type="password" name="api_secret" placeholder="API Secret (encrypted)" class="border rounded-lg px-2.5 py-1.5 font-mono text-[11px]">
                    <input type="text" name="base_url" value="{{ $client->base_url }}" placeholder="Custom Base URL (optional)" class="border rounded-lg px-2.5 py-1.5 text-[11px]">
                    <input type="text" name="webhook_url" value="{{ $client->webhook_url }}" placeholder="Webhook URL (optional)" class="border rounded-lg px-2.5 py-1.5 text-[11px]">
                </div>
                <div class="flex items-center justify-between pt-1">
                    <div class="flex items-center gap-3">
                        <label class="inline-flex items-center gap-1 font-bold"><input type="checkbox" name="is_active" value="1" @checked($client->is_active)> Enable</label>
                        <label class="inline-flex items-center gap-1 text-slate-500"><input type="checkbox" name="is_sandbox" value="1" @checked($client->is_sandbox)> Sandbox</label>
                    </div>
                    <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-[#0b1325] text-white font-bold">Save</button>
                </div>
            </form>
        @endforeach
    </div>
    <div>{{ $clients->links() }}</div>
</div>
@endsection
