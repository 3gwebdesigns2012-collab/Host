{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Security, Risk Lists & Threat Scanner')
@section('content')
<div class="space-y-6 text-xs">
    <h1 class="text-2xl font-black text-slate-900">🛡️ Security, Risk Lists &amp; Threat Scanner</h1>
    @if(session('success'))<div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl font-bold">{{ session('success') }}</div>@endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <form method="GET" action="{{ route('admin.ops.fraud') }}" class="bg-white rounded-2xl border p-5 space-y-3">
            <h2 class="font-black text-sm">Client Message, Project Brief &amp; Domain Threat Scanner</h2>
            <textarea name="scan_text" rows="3" placeholder="Paste a project enquiry, support message, invoice link or domain claim to scan..." class="w-full border rounded-xl px-3 py-2">{{ request('scan_text') }}</textarea>
            <div class="grid grid-cols-2 gap-2">
                <input type="text" name="scan_phone" value="{{ request('scan_phone') }}" placeholder="Phone (optional)" class="border rounded-xl px-3 py-2">
                <input type="email" name="scan_email" value="{{ request('scan_email') }}" placeholder="Email (optional)" class="border rounded-xl px-3 py-2">
                <input type="text" name="scan_ip" value="{{ request('scan_ip') }}" placeholder="IP address (optional)" class="border rounded-xl px-3 py-2">
                <input type="text" name="scan_domain" value="{{ request('scan_domain') }}" placeholder="Domain (optional)" class="border rounded-xl px-3 py-2">
                <select name="scan_target" class="border rounded-xl px-3 py-2"><option value="all">All Security Rules</option><option value="message">Message &amp; Project Brief</option><option value="domain">Domain / Invoice Link</option></select>
            </div>
            <button class="px-5 py-2 rounded-xl bg-[#dc2626] text-white font-extrabold">Run Scam Scan →</button>
            @if($scanResult)
                <div class="p-3 rounded-xl border {{ $scanResult['risk_score'] >= 45 ? 'bg-red-50 border-red-300 text-red-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900' }}">
                    <div class="font-black uppercase">Verdict: {{ $scanResult['verdict'] }} · Risk Score: {{ $scanResult['risk_score'] }}/100</div>
                    @foreach($scanResult['matched_rules'] as $mr)<div class="text-[11px] mt-0.5">• Rule <code>{{ $mr['code'] }}</code> (+{{ $mr['weight'] }}): {{ $mr['name'] }} [{{ $mr['action'] }}]</div>@endforeach
                    @foreach($scanResult['risk_list_hits'] as $lh)<div class="text-[11px] mt-0.5">• List <strong>{{ strtoupper($lh['list_type']) }}</strong>: {{ $lh['entity'] }} ({{ $lh['reason'] }})</div>@endforeach
                </div>
            @endif
        </form>

        <form method="POST" action="{{ route('admin.ops.fraud.risk-list.store') }}" class="bg-white rounded-2xl border p-5 space-y-3">
            @csrf
            <h2 class="font-black text-sm">Add to Blacklist / Watchlist / Whitelist</h2>
            <div class="grid grid-cols-2 gap-2">
                <select name="list_type" class="border rounded-xl px-3 py-2"><option value="blacklist">Blacklist (Auto-Block)</option><option value="watchlist">Watchlist (Flag)</option><option value="whitelist">Whitelist (Trusted)</option></select>
                <select name="entity_type" class="border rounded-xl px-3 py-2"><option value="phone">Phone</option><option value="email">Email</option><option value="ip">IP address</option><option value="domain">Domain</option><option value="url">URL</option><option value="id_number">Identity reference</option></select>
            </div>
            <input type="text" name="entity_value" required placeholder="Value (e.g. suspicious.example or sender@example.com)" class="w-full border rounded-xl px-3 py-2">
            <input type="text" name="reason" placeholder="Reason / case reference" class="w-full border rounded-xl px-3 py-2">
            <button class="px-5 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">Save Entity</button>
        </form>
    </div>

    <div class="bg-white rounded-2xl border overflow-x-auto">
        <div class="p-4 border-b font-black text-sm">10 Anti-Fraud Rules</div>
        <table class="w-full">
            <thead class="bg-slate-50 border-b text-left text-[11px] uppercase text-slate-500"><tr><th class="p-3">Code</th><th class="p-3">Rule</th><th class="p-3">Weight</th><th class="p-3">Action</th><th class="p-3">Hits</th><th class="p-3 text-right">Status</th></tr></thead>
            <tbody class="divide-y">
                @foreach($rules as $r)
                    <tr>
                        <td class="p-3 font-mono font-bold">{{ $r->code }}</td>
                        <td class="p-3"><div class="font-bold">{{ $r->name }}</div><div class="text-[11px] text-slate-500">{{ $r->description }}</div></td>
                        <td class="p-3 font-black">{{ $r->risk_weight }}</td>
                        <td class="p-3 uppercase">{{ $r->action }}</td>
                        <td class="p-3">{{ $r->hits_count }}</td>
                        <td class="p-3 text-right"><form method="POST" action="{{ route('admin.ops.fraud.rules.toggle', $r) }}">@csrf<button class="px-2.5 py-1 rounded-lg font-bold {{ $r->is_active ? 'bg-emerald-600 text-white' : 'bg-slate-400 text-white' }}">{{ $r->is_active ? 'ON' : 'OFF' }}</button></form></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-2xl border p-4">
        <h2 class="font-black text-sm mb-2">Active Risk List Entries ({{ $riskList->total() }})</h2>
        @forelse($riskList as $rl)
            <div class="py-1.5 border-b last:border-0 flex justify-between"><span><strong class="uppercase">{{ $rl->list_type }}</strong> · {{ $rl->entity_type }}: <code>{{ $rl->entity_value }}</code></span><span class="text-slate-500">{{ $rl->reason }}</span></div>
        @empty
            <p class="text-slate-500">No risk list entries yet.</p>
        @endforelse
        <div class="mt-2">{{ $riskList->links() }}</div>
    </div>
</div>
@endsection
