{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Mobile App Config & Deep Links')
@section('heading', 'Mobile App Starter Backend, Deep Links & Push Devices (Pillar CJ)')

@section('content')
<div class="space-y-6 text-xs">
    <div class="bg-[#0b1325] text-white rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase {{ $moduleEnabled ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300' }}">
                Module Flag: {{ $moduleEnabled ? 'ENABLED' : 'OFF BY DEFAULT' }}
            </span>
            <h2 class="text-lg font-black mt-1">📱 Native Mobile API, iOS Universal Links &amp; Android App Links</h2>
            <p class="text-slate-300 mt-0.5">Live endpoints: <code>/api/v1/mobile/config</code> · <code>/.well-known/apple-app-site-association</code> · <code>/.well-known/assetlinks.json</code></p>
        </div>
        <a href="{{ route('admin.part7.flags', ['pillar' => 'CJ']) }}" class="px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 font-bold">Manage Flag →</a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        @foreach($configs as $cfg)
            <form method="POST" action="{{ route('admin.part7.mobile.update', $cfg) }}" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
                @csrf @method('PUT')
                <div class="flex items-center justify-between border-b pb-2">
                    <h3 class="font-black text-sm uppercase">{{ $cfg->platform }} Config</h3>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $cfg->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">{{ $cfg->is_active ? 'ACTIVE' : 'INACTIVE' }}</span>
                </div>
                <div><label class="block font-bold mb-1">App Name</label><input type="text" name="app_name" value="{{ $cfg->app_name }}" required class="w-full border rounded-xl px-3 py-1.5"></div>
                <div><label class="block font-bold mb-1">Bundle / Package ID</label><input type="text" name="bundle_id" value="{{ $cfg->bundle_id }}" class="w-full border rounded-xl px-3 py-1.5 font-mono"></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="block font-bold mb-1">Latest Ver</label><input type="text" name="latest_version" value="{{ $cfg->latest_version }}" required class="w-full border rounded-xl px-3 py-1.5 font-mono"></div>
                    <div><label class="block font-bold mb-1">Min Ver</label><input type="text" name="min_supported_version" value="{{ $cfg->min_supported_version }}" required class="w-full border rounded-xl px-3 py-1.5 font-mono"></div>
                </div>
                <div><label class="block font-bold mb-1">Deep Link Scheme</label><input type="text" name="deep_link_scheme" value="{{ $cfg->deep_link_scheme }}" required class="w-full border rounded-xl px-3 py-1.5 font-mono"></div>
                <div><label class="block font-bold mb-1">Store URL</label><input type="text" name="store_url" value="{{ $cfg->store_url }}" class="w-full border rounded-xl px-3 py-1.5"></div>
                @if($cfg->platform === 'ios')
                    <div><label class="block font-bold mb-1">Apple Team ID</label><input type="text" name="apple_team_id" value="{{ $cfg->apple_team_id }}" class="w-full border rounded-xl px-3 py-1.5 font-mono"></div>
                @elseif($cfg->platform === 'android')
                    <div><label class="block font-bold mb-1">Android SHA-256 Cert</label><input type="text" name="android_sha256_cert" value="{{ $cfg->android_sha256_cert }}" class="w-full border rounded-xl px-3 py-1.5 font-mono text-[10px]"></div>
                @endif
                <div><label class="block font-bold mb-1">Offline Cache TTL (mins)</label><input type="number" name="offline_cache_ttl_minutes" value="{{ $cfg->offline_cache_ttl_minutes }}" required class="w-full border rounded-xl px-3 py-1.5"></div>
                <div><label class="block font-bold mb-1">Release Notes</label><input type="text" name="release_notes" value="{{ $cfg->release_notes }}" class="w-full border rounded-xl px-3 py-1.5"></div>
                <div class="flex items-center gap-4 pt-1">
                    <label class="inline-flex items-center gap-1.5 font-bold"><input type="checkbox" name="is_active" value="1" @checked($cfg->is_active)> Active</label>
                    <label class="inline-flex items-center gap-1.5 font-bold text-red-600"><input type="checkbox" name="force_update" value="1" @checked($cfg->force_update)> Force Update</label>
                </div>
                <button type="submit" class="w-full py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">Save {{ strtoupper($cfg->platform) }}</button>
            </form>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border p-5 shadow-sm overflow-x-auto">
        <h3 class="font-black text-sm mb-3">Registered Push Device Tokens ({{ $devices->count() }})</h3>
        <table class="w-full text-left">
            <thead class="bg-slate-50 border-b text-[10px] uppercase text-slate-500"><tr><th class="px-3 py-2">Platform</th><th class="px-3 py-2">Device ID</th><th class="px-3 py-2">User</th><th class="px-3 py-2">Version</th><th class="px-3 py-2">Last Active</th></tr></thead>
            <tbody class="divide-y">
                @forelse($devices as $d)
                    <tr><td class="px-3 py-2 uppercase font-bold">{{ $d->platform }}</td><td class="px-3 py-2 font-mono">{{ $d->device_id }}</td><td class="px-3 py-2">{{ $d->user?->email ?? 'Guest' }}</td><td class="px-3 py-2">{{ $d->app_version }}</td><td class="px-3 py-2">{{ $d->last_active_at?->diffForHumans() }}</td></tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-5 text-center text-slate-500">No mobile devices registered yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
