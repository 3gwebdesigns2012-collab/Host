{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Agent '.$agent->agent_code.' — Admin')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">{{ $agent->user?->name }} <span class="text-base font-mono text-slate-500">({{ $agent->agent_code }})</span></h1>
            <p class="text-xs text-slate-600">{{ $agent->user?->email }} · Referral/Coupon: <strong>{{ $agent->referral_code }}</strong> · KRA PIN: <strong>{{ $agent->kra_pin ?: 'Pending' }}</strong></p>
        </div>
        <a href="{{ route('admin.sales-agents.index') }}" class="px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">← All Sales Agents</a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- KYC Review --}}
        <form method="POST" action="{{ route('admin.sales-agents.kyc', $agent) }}" class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
            @csrf
            <h2 class="text-sm font-black">🪪 KYC Verification</h2>
            <div class="text-xs space-y-1 text-slate-600">
                <div>Status: <strong class="uppercase">{{ $agent->kyc_status }}</strong> ({{ $agent->profile_completion_percent }}% complete)</div>
                <div>M-Pesa: <strong>{{ $agent->mpesa_number ?: '—' }}</strong> ({{ $agent->mpesa_name ?: '—' }})</div>
                <div>ID Front: {{ $agent->national_id_front ? '✅ Uploaded' : '—' }} | Back: {{ $agent->national_id_back ? '✅ Uploaded' : '—' }} | Selfie: {{ $agent->selfie_path ? '✅' : '—' }}</div>
                <div>Certified: {{ $agent->training_certified_at ? '✅ '.$agent->training_certified_at->format('d M Y') : 'Pending quiz' }}</div>
            </div>
            <select name="kyc_status" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                @foreach(['pending','approved','rejected'] as $k)<option value="{{ $k }}" @selected($agent->kyc_status === $k)>{{ ucfirst($k) }}</option>@endforeach
            </select>
            <input type="text" name="kyc_rejection_reason" value="{{ $agent->kyc_rejection_reason }}" placeholder="Rejection reason (if rejecting)" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <button class="w-full py-2 rounded-xl bg-emerald-600 text-white text-xs font-black">Update KYC Status</button>
        </form>

        {{-- Tier & Status --}}
        <form method="POST" action="{{ route('admin.sales-agents.status', $agent) }}" class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
            @csrf
            <h2 class="text-sm font-black">⚙️ Account Status &amp; Tier</h2>
            <div>
                <label class="block text-[11px] font-bold mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    @foreach(['active','suspended','terminated'] as $s)<option value="{{ $s }}" @selected($agent->status === $s)>{{ ucfirst($s) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold mb-1">Commission Tier</label>
                <select name="tier" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    @foreach(['bronze','silver','gold','platinum'] as $t)<option value="{{ $t }}" @selected($agent->tier === $t)>{{ ucfirst($t) }}</option>@endforeach
                </select>
            </div>
            <button class="w-full py-2 rounded-xl bg-[#0b1325] text-white text-xs font-black">Save Status / Tier</button>
        </form>

        {{-- Manual Bonus --}}
        <form method="POST" action="{{ route('admin.sales-agents.bonus', $agent) }}" class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3">
            @csrf
            <h2 class="text-sm font-black">🎁 Issue Manual Bonus (KES)</h2>
            <p class="text-[11px] text-slate-500">Current Payable: <strong class="text-emerald-700">KES {{ number_format((float) $agent->commission_balance, 2) }}</strong> ({{ $settings->withholding_tax_percent }}% WHT auto-computed).</p>
            <input type="number" step="1" min="1" name="amount" required placeholder="Gross bonus KES (e.g. 2000)" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <input type="text" name="notes" required placeholder="Reason (e.g. Top service referral partner)" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <button class="w-full py-2 rounded-xl bg-[#dc2626] text-white text-xs font-black">Credit Bonus</button>
        </form>
    </div>

    {{-- Direct Message to Agent --}}
    <form method="POST" action="{{ route('admin.sales-agents.broadcast') }}" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-col sm:flex-row gap-2">
        @csrf
        <input type="hidden" name="agent_id" value="{{ $agent->id }}">
        <input type="text" name="subject" required placeholder="Direct message subject" class="px-3 py-2 rounded-xl border border-slate-300 text-xs sm:w-56">
        <input type="text" name="body" required placeholder="Message body..." class="px-3 py-2 rounded-xl border border-slate-300 text-xs flex-1">
        <button class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-black">Send DM</button>
    </form>

    {{-- Earnings & Referrals --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <h3 class="text-sm font-black mb-3">Recent Referrals ({{ $agent->referrals->count() }})</h3>
            <div class="divide-y divide-slate-100 text-xs max-h-64 overflow-y-auto">
                @forelse($agent->referrals as $r)
                    <div class="py-2 flex justify-between">
                        <div><strong>{{ $r->referredUser?->name }}</strong> <span class="text-slate-400">({{ $r->referredUser?->role }})</span><div class="text-[10px] text-slate-500">{{ $r->utm_source ?: 'direct' }} · {{ $r->signup_at?->format('d M Y') }}</div></div>
                        <span class="px-2 py-0.5 h-fit rounded-full bg-slate-100 text-[10px] font-bold uppercase">{{ $r->status }}</span>
                    </div>
                @empty
                    <p class="text-slate-500 py-4 text-center">No referrals yet.</p>
                @endforelse
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <h3 class="text-sm font-black mb-3">Earnings Ledger ({{ $agent->earnings->count() }})</h3>
            <div class="divide-y divide-slate-100 text-xs max-h-64 overflow-y-auto">
                @forelse($agent->earnings as $e)
                    <div class="py-2 flex justify-between">
                        <div><strong>{{ $e->event_key }}</strong><div class="text-[10px] text-slate-500">{{ $e->notes }}</div></div>
                        <div class="text-right"><strong class="text-emerald-700">KES {{ number_format((float) $e->net_amount, 2) }}</strong><div class="text-[10px] uppercase text-slate-400">{{ $e->status }}</div></div>
                    </div>
                @empty
                    <p class="text-slate-500 py-4 text-center">No earnings recorded yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
