{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Agent Wallets & Ledger — '.\App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">💳 Sales Agent Wallets &amp; Immutable Ledger</h1>
            <p class="text-xs text-slate-500">Audit balances, adjust credits/debits with reason codes, freeze/unfreeze accounts, and reverse entries.</p>
        </div>
        <a href="{{ route('admin.settings.agents') }}" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">⚙️ Payout Cycle Settings</a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
        <div class="bg-[#0b1325] text-white rounded-2xl p-5"><div class="text-slate-300 font-bold">Total Active Liability</div><div class="text-2xl font-black text-emerald-300 mt-1">{{ $settings->currency }} {{ number_format($totalBalance, 2) }}</div></div>
        <div class="bg-white rounded-2xl border p-5"><div class="text-slate-500 font-bold">Lifetime Credited</div><div class="text-2xl font-black text-slate-900 mt-1">{{ $settings->currency }} {{ number_format($totalCredited, 2) }}</div></div>
        <div class="bg-white rounded-2xl border p-5"><div class="text-slate-500 font-bold">Lifetime Withdrawn</div><div class="text-2xl font-black text-slate-900 mt-1">{{ $settings->currency }} {{ number_format($totalWithdrawn, 2) }}</div></div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 overflow-x-auto">
        <form method="GET" class="flex gap-2 max-w-sm text-xs">
            <input type="text" name="q" value="{{ $q }}" placeholder="Search agent name, email, or code..." class="flex-1 rounded-xl border border-slate-300 px-3 py-2">
            <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-bold">Search</button>
        </form>

        <table class="w-full text-xs text-left">
            <thead class="text-slate-500 border-b">
                <tr><th class="py-2">Agent</th><th class="py-2">Status</th><th class="py-2 text-right">Balance</th><th class="py-2">Manual Adjust</th><th class="py-2 text-right">Freeze</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($wallets as $w)
                    <tr>
                        <td class="py-3">
                            <div class="font-bold text-slate-900">{{ $w->user?->name }}</div>
                            <div class="text-slate-500 font-mono text-[11px]">{{ $w->agent?->agent_code }} · {{ $w->user?->email }}</div>
                        </td>
                        <td class="py-3">
                            <span class="px-2 py-0.5 rounded-full font-bold uppercase text-[10px] {{ $w->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">{{ $w->status }}</span>
                        </td>
                        <td class="py-3 text-right font-mono font-black text-slate-900">{{ $w->currency }} {{ number_format((float)$w->balance, 2) }}</td>
                        <td class="py-3">
                            <form method="POST" action="{{ route('admin.settings.wallets.adjust', $w) }}" class="flex flex-wrap items-center gap-1.5">
                                @csrf
                                <select name="direction" class="border rounded-lg px-2 py-1 text-[11px]">
                                    <option value="credit">+ Credit</option>
                                    <option value="debit">- Debit</option>
                                </select>
                                <input type="number" step="0.01" name="amount" required placeholder="Amt" class="w-20 border rounded-lg px-2 py-1 text-[11px]">
                                <input type="text" name="reason" required placeholder="Reason" class="w-32 border rounded-lg px-2 py-1 text-[11px]">
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-[#0b1325] text-white font-bold text-[11px]">Apply</button>
                            </form>
                        </td>
                        <td class="py-3 text-right">
                            <form method="POST" action="{{ route('admin.settings.wallets.freeze', $w) }}">@csrf
                                <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-bold {{ $w->status === 'frozen' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">
                                    {{ $w->status === 'frozen' ? 'Unfreeze' : 'Freeze' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-slate-400">No agent wallets yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $wallets->links() }}
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 overflow-x-auto">
        <h2 class="text-sm font-black text-slate-900">Recent Wallet Ledger Entries</h2>
        <table class="w-full text-xs text-left">
            <thead class="text-slate-500 border-b"><tr><th class="py-2">Date</th><th class="py-2">Agent</th><th class="py-2">Type</th><th class="py-2">Description</th><th class="py-2 text-right">Amount</th><th class="py-2 text-right">Reversal</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($recentTxs as $rt)
                    <tr>
                        <td class="py-2 text-slate-500 whitespace-nowrap">{{ $rt->created_at?->format('d M H:i') }}</td>
                        <td class="py-2 font-semibold">{{ $rt->agent?->user?->name }}</td>
                        <td class="py-2">{{ $rt->type }}</td>
                        <td class="py-2 text-slate-600">{{ $rt->description }}</td>
                        <td class="py-2 text-right font-mono font-bold {{ (float)$rt->amount >= 0 ? 'text-emerald-700' : 'text-red-700' }}">{{ number_format((float)$rt->amount, 2) }}</td>
                        <td class="py-2 text-right">
                            @if($rt->type !== 'reversal')
                                <form method="POST" action="{{ route('admin.settings.wallets.tx.reverse', $rt) }}">@csrf
                                    <button type="submit" class="text-[11px] font-bold text-red-600 hover:underline">Reverse</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
