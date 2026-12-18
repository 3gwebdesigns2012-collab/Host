{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Sales Agents Management (Private) — Admin')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black uppercase mb-1">🔒 Private Affiliate Network • No Public Profiles</div>
            <h1 class="text-2xl font-black text-slate-900">Sales Agents &amp; Commissions</h1>
            <p class="text-xs text-slate-600">Manage partner verification, referral tiers, service-package commissions, pending earnings and partner announcements.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.users.create-hub') }}" class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 text-xs font-extrabold text-slate-800">➕ Create Sales Agent</a>
            <a href="{{ route('admin.sales-agents.payouts') }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold">📲 Mass M-Pesa Payouts ({{ $kpis['eligible_for_payout'] }})</a>
            <a href="{{ route('admin.settings.sales-agents') }}" class="px-3.5 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-extrabold">🧮 Settings &amp; Commission Matrix</a>
        </div>
    </div>

    {{-- KPIs --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-bold text-slate-500 uppercase">Total / Active Agents</div>
            <div class="text-2xl font-black text-slate-900">{{ $kpis['total_agents'] }} <span class="text-sm text-emerald-600">/ {{ $kpis['active_agents'] }}</span></div>
            <div class="text-[11px] text-amber-600 font-bold">{{ $kpis['pending_kyc'] }} KYC pending review</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-bold text-slate-500 uppercase">Payable Balance (Approved)</div>
            <div class="text-2xl font-black text-emerald-700">KES {{ number_format($kpis['total_payable']) }}</div>
            <div class="text-[11px] text-slate-500">{{ $kpis['eligible_for_payout'] }} agent(s) ≥ KES {{ number_format((float) $settings->payout_threshold_kes) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-bold text-slate-500 uppercase">Pending Commissions</div>
            <div class="text-2xl font-black text-amber-600">KES {{ number_format($kpis['total_pending']) }}</div>
            <div class="text-[11px] text-slate-500">Auto-approves after {{ $settings->auto_approve_days }}d</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4">
            <div class="text-[10px] font-bold text-slate-500 uppercase">Total Revenue / Paid Out</div>
            <div class="text-xl font-black text-[#0b1325]">KES {{ number_format($kpis['total_revenue']) }}</div>
            <div class="text-[11px] text-slate-500">Disbursed: KES {{ number_format($kpis['total_paid']) }}</div>
        </div>
    </div>

    {{-- Filters --}}
    <form method="GET" class="bg-white rounded-2xl border border-slate-200 p-3.5 flex flex-wrap items-center gap-2">
        <input type="text" name="q" value="{{ $q }}" placeholder="Search code, coupon, M-Pesa, name or email..." class="px-3 py-2 rounded-xl border border-slate-300 text-xs w-64">
        <select name="tier" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <option value="">All Tiers</option>
            @foreach(['bronze','silver','gold','platinum'] as $t)<option value="{{ $t }}" @selected($tier === $t)>{{ ucfirst($t) }}</option>@endforeach
        </select>
        <select name="kyc" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <option value="">All KYC</option>
            @foreach(['incomplete','pending','approved','rejected'] as $k)<option value="{{ $k }}" @selected($kyc === $k)>{{ ucfirst($k) }}</option>@endforeach
        </select>
        <select name="status" class="px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <option value="">All Status</option>
            @foreach(['active','suspended','terminated'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach
        </select>
        <button class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">Filter</button>
    </form>

    {{-- Agents Table --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                <tr>
                    <th class="px-4 py-3">Agent</th>
                    <th class="px-4 py-3">Codes / Coupon</th>
                    <th class="px-4 py-3">Tier &amp; KYC</th>
                    <th class="px-4 py-3">Funnel</th>
                    <th class="px-4 py-3">Balance / Paid</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($agents as $a)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-black text-slate-900">{{ $a->user?->name ?? '—' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $a->user?->email }}</div>
                            <div class="text-[10px] text-slate-400">M-Pesa: {{ $a->mpesa_number ?: 'Not set' }} · {{ $a->user?->county ?: 'KE' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-mono font-black text-slate-800">{{ $a->agent_code }}</div>
                            <div class="text-[10px] text-emerald-700 font-bold">Coupon: {{ $a->coupon?->code ?? $a->referral_code }} ({{ number_format((float) ($a->coupon?->discount_value ?? 10)) }}%)</div>
                        </td>
                        <td class="px-4 py-3 space-y-1">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-slate-100 text-slate-800">{{ $a->tier }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $a->kyc_status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($a->kyc_status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600') }}">KYC: {{ $a->kyc_status }}</span>
                        </td>
                        <td class="px-4 py-3 text-[11px]">
                            <div><strong>{{ number_format($a->total_clicks) }}</strong> clicks · <strong>{{ $a->total_signups }}</strong> signups</div>
                            <div class="text-slate-500"><strong>{{ $a->total_conversions }}</strong> paid · KES {{ number_format((float) $a->total_revenue_generated) }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-black text-emerald-700">KES {{ number_format((float) $a->commission_balance, 2) }}</div>
                            <div class="text-[10px] text-amber-600">Pend: KES {{ number_format((float) $a->pending_balance, 2) }}</div>
                            <div class="text-[10px] text-slate-400">Paid: KES {{ number_format((float) $a->paid_to_date) }}</div>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                            <a href="{{ route('admin.sales-agents.show', $a) }}" class="px-2.5 py-1 rounded-lg bg-[#0b1325] text-white font-bold text-[11px]">Manage</a>
                            <a href="{{ route('sales-agent.dashboard', ['preview_agent' => $a->id]) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-bold text-[11px]">Preview Portal</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-6 py-10 text-center text-slate-500">No sales agents match your filters.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4 border-t border-slate-100">{{ $agents->links() }}</div>
    </div>

    {{-- Bottom Row: Pending Earnings + Broadcast --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-black text-slate-900">⏳ Pending Commission Queue</h2>
                <form method="POST" action="{{ route('admin.sales-agents.earnings.auto-approve') }}">@csrf
                    <button class="px-3 py-1 rounded-lg bg-emerald-600 text-white text-[11px] font-bold">Auto-Approve Mature</button>
                </form>
            </div>
            <div class="divide-y divide-slate-100 max-h-64 overflow-y-auto text-xs">
                @forelse($pendingEarnings as $e)
                    <div class="py-2 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-bold">{{ $e->agent?->user?->name }} <span class="text-slate-400">({{ $e->event_key }})</span></div>
                            <div class="text-[10px] text-slate-500">Gross KES {{ number_format((float) $e->commission_amount, 2) }} · WHT KES {{ number_format((float) $e->wht_amount, 2) }} · Net <strong class="text-emerald-700">KES {{ number_format((float) $e->net_amount, 2) }}</strong></div>
                        </div>
                        <form method="POST" action="{{ route('admin.sales-agents.earnings.approve', $e) }}">@csrf
                            <button class="px-2.5 py-1 rounded bg-emerald-100 text-emerald-800 font-black text-[10px]">Approve</button>
                        </form>
                    </div>
                @empty
                    <p class="py-4 text-slate-500 text-center">All commissions approved!</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            <h2 class="text-sm font-black text-slate-900">📣 Broadcast Announcement to All Sales Agents</h2>
            <form method="POST" action="{{ route('admin.sales-agents.broadcast') }}" class="space-y-2.5">
                @csrf
                <input type="text" name="subject" required placeholder="Subject (e.g. Friday Payout + Double Bonus Weekend!)" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                <textarea name="body" rows="3" required placeholder="Write update visible inside every agent's private Messages tab..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs tinymce-editor"></textarea>
                <button class="px-4 py-2 rounded-xl bg-[#dc2626] text-white text-xs font-black">Send Broadcast to All Agents</button>
            </form>
        </div>
    </div>
</div>
@endsection
