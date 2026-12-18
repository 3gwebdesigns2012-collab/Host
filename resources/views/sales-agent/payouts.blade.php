{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Payout History & Tax Receipts — Referral Partner Portal')

@section('content')
<div class="bg-slate-50 py-8 min-h-[80vh]">
    <div class="kad-full max-w-7xl mx-auto px-4 space-y-6">
        @include('sales-agent._nav')

        <div class="bg-white rounded-2xl border p-4 text-xs flex flex-wrap items-center justify-between gap-3">
            <div>
                <strong>Automatic {{ ucfirst($settings->payout_frequency) }} Payouts ({{ $settings->payout_day }}s):</strong>
                Approved balances ≥ <strong>KES {{ number_format((float) $settings->payout_threshold_kes) }}</strong> are sent to M-Pesa <strong class="font-mono">{{ $agent->mpesa_number ?: 'NOT SET' }}</strong>.
            </div>
            <div class="font-black text-emerald-700 text-sm">Current Payable: KES {{ number_format((float) $agent->commission_balance, 2) }}</div>
        </div>

        <div class="bg-white rounded-2xl border overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                    <tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Reference / Receipt</th><th class="px-4 py-3">Gateway / Destination</th><th class="px-4 py-3">Gross / WHT</th><th class="px-4 py-3">Net Sent</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Tax Receipt</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($payouts as $p)
                        <tr>
                            <td class="px-4 py-3">{{ ($p->paid_at ?? $p->created_at)?->format('d M Y, H:i') }}</td>
                            <td class="px-4 py-3 font-mono font-bold">
                                <div>{{ $p->reference }}</div>
                                @if($p->network_receipt)<div class="text-[10px] text-emerald-700">Receipt: {{ $p->network_receipt }}</div>@endif
                            </td>
                            <td class="px-4 py-3"><span class="uppercase font-black text-[10px]">{{ $p->gateway }}</span> · {{ $p->destination }}</td>
                            <td class="px-4 py-3">Gross {{ number_format((float) $p->gross_amount, 2) }} · WHT {{ number_format((float) $p->wht_amount, 2) }}</td>
                            <td class="px-4 py-3 font-black text-emerald-700">{{ $p->currency ?: 'KES' }} {{ number_format((float) $p->amount, 2) }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $p->status === 'success' ? 'bg-emerald-100 text-emerald-800' : ($p->status === 'processing' ? 'bg-sky-100 text-sky-800' : (in_array($p->status, ['failed', 'reversed'], true) ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800')) }}">{{ $p->status }}</span>
                                @if($p->wallet_refunded_at)<div class="text-[10px] text-emerald-700 font-bold">↩ Refunded</div>@endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                                @if($p->status === 'processing' && strtolower((string) $p->gateway) === 'snapcashpay')
                                    <form method="POST" action="{{ route('sales-agent.wallet.payout-sync', $p) }}" class="inline">@csrf
                                        <button type="submit" class="px-2 py-1 rounded-lg bg-sky-600 text-white text-[10px] font-bold">🔄 Sync</button>
                                    </form>
                                @endif
                                <a href="{{ route('sales-agent.payouts.receipt', $p) }}" target="_blank" class="px-2.5 py-1 rounded-lg bg-[#0b1325] text-white text-[10px] font-bold">Print WHT Receipt</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-6 py-10 text-center text-slate-500">No payouts processed yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4 border-t">{{ $payouts->links() }}</div>
        </div>
    </div>
</div>
@endsection
