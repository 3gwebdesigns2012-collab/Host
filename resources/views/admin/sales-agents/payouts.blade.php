{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Mass M-Pesa Sales Agent Payouts — Admin')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">Mass M-Pesa Payouts Console</h1>
            <p class="text-xs text-slate-600">
                Schedule: <strong>{{ ucfirst($settings->payout_frequency) }} ({{ $settings->payout_day }})</strong> · Minimum threshold: <strong>KES {{ number_format($threshold) }}</strong> · Statutory KRA WHT: <strong>{{ $settings->withholding_tax_percent }}%</strong> · Fallback: <strong>{{ strtoupper($settings->payout_gateway_fallback) }}</strong>
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.sales-agents.payouts.export') }}" class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 text-xs font-bold">⬇ Export Payouts &amp; WHT CSV</a>
            <a href="{{ route('admin.sales-agents.index') }}" class="px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">← Sales Agents</a>
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-[10px] uppercase font-bold text-slate-500">Eligible Agents</div><div class="text-2xl font-black">{{ $summary['eligible_count'] }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-[10px] uppercase font-bold text-slate-500">Ready to Disburse (Net)</div><div class="text-2xl font-black text-emerald-700">KES {{ number_format($summary['eligible_total'], 2) }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-[10px] uppercase font-bold text-slate-500">Total Paid To Date</div><div class="text-2xl font-black text-[#0b1325]">KES {{ number_format($summary['paid_total'], 2) }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-[10px] uppercase font-bold text-slate-500">Total 5% WHT Retained</div><div class="text-2xl font-black text-amber-600">KES {{ number_format($summary['wht_total'], 2) }}</div></div>
    </div>

    @if(isset($payoutReadiness))
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[11px]">
            @foreach($payoutReadiness as $pr)
                <div class="rounded-2xl border px-4 py-3 {{ $pr['ready'] ? 'bg-emerald-50 border-emerald-200 text-emerald-950' : 'bg-amber-50 border-amber-200 text-amber-950' }}">
                    <div class="flex items-center justify-between gap-2 font-black">
                        <span>⚡ {{ $pr['label'] }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[9px] uppercase {{ $pr['ready'] ? 'bg-emerald-600 text-white' : 'bg-amber-200 text-amber-900' }}">{{ $pr['ready'] ? 'AUTO-PAYOUT READY' : 'SETUP REQUIRED' }}</span>
                    </div>
                    <p class="mt-1 opacity-90 leading-snug">{{ $pr['note'] }}</p>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Eligible Batch Execution --}}
    <form method="POST" action="{{ route('admin.sales-agents.payouts.execute') }}" class="bg-white rounded-2xl border border-slate-200 overflow-hidden"
          onsubmit="return confirm('Execute mass commission payout batch via the selected gateway now?');">
        @csrf
        <div class="p-4 bg-emerald-50 border-b border-emerald-200 flex flex-col lg:flex-row lg:items-end justify-between gap-3">
            <div>
                <h2 class="text-sm font-black text-emerald-950">🚀 Batch Preview — Eligible Agents (Balance ≥ KES {{ number_format($threshold) }})</h2>
                <p class="text-[11px] text-emerald-800">Select specific agents or leave all checked to disburse in one batch.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select name="gateway" class="px-3 py-2 rounded-xl border border-emerald-300 bg-white text-xs font-bold">
                    <option value="intasend" @selected($settings->payout_gateway_primary === 'intasend')>IntaSend Bulk M-Pesa</option>
                    <option value="snapcashpay" @selected($settings->payout_gateway_primary === 'snapcashpay')>SnapCashPay Bulk M-Pesa</option>
                    <option value="mpesa_b2c" @selected($settings->payout_gateway_primary === 'mpesa_b2c')>Safaricom Daraja B2C</option>
                    <option value="paystack" @selected($settings->payout_gateway_primary === 'paystack')>Paystack Transfers</option>
                    <option value="bank" @selected($settings->payout_gateway_primary === 'bank')>Bank EFT / PesaLink</option>
                </select>
                <input type="text" name="notes" placeholder="Batch memo (optional)" class="px-3 py-2 rounded-xl border border-emerald-300 bg-white text-xs w-44">
                <button type="submit" @disabled($eligibleAgents->isEmpty()) class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white text-xs font-black">
                    💸 Pay Eligible Batch
                </button>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                    <tr>
                        <th class="px-4 py-2.5 w-8"><input type="checkbox" checked id="toggle-all-payouts"></th>
                        <th class="px-4 py-2.5">Agent</th>
                        <th class="px-4 py-2.5">M-Pesa Destination</th>
                        <th class="px-4 py-2.5">KRA PIN</th>
                        <th class="px-4 py-2.5">KYC</th>
                        <th class="px-4 py-2.5 text-right">Net Payable (KES)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($eligibleAgents as $a)
                        <tr>
                            <td class="px-4 py-2.5"><input type="checkbox" name="agent_ids[]" value="{{ $a->id }}" checked class="payout-cb"></td>
                            <td class="px-4 py-2.5 font-black">{{ $a->user?->name }} <span class="font-mono text-slate-400">({{ $a->agent_code }})</span></td>
                            <td class="px-4 py-2.5 font-mono">{{ $a->mpesa_number ?: $a->user?->phone ?: 'MISSING' }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ $a->kra_pin ?: '—' }}</td>
                            <td class="px-4 py-2.5 uppercase text-[10px] font-bold">{{ $a->kyc_status }}</td>
                            <td class="px-4 py-2.5 text-right font-black text-emerald-700">KES {{ number_format((float) $a->commission_balance, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-8 text-center text-slate-500">No agents currently meet the KES {{ number_format($threshold) }} minimum threshold.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>

    {{-- History --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-200 font-black text-sm">📜 Payout Disbursement History</div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                    <tr>
                        <th class="px-4 py-3">Batch / Ref</th>
                        <th class="px-4 py-3">Agent</th>
                        <th class="px-4 py-3">Gateway / Phone</th>
                        <th class="px-4 py-3">Gross / WHT / Net</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Receipt / Retry</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($payouts as $p)
                        <tr>
                            <td class="px-4 py-2.5 font-mono text-[11px]">
                                <div class="font-bold">{{ $p->reference }}</div>
                                @if($p->network_receipt)
                                    <div class="text-[10px] text-emerald-700 font-bold">Receipt: {{ $p->network_receipt }}</div>
                                @elseif($p->gateway_reference)
                                    <div class="text-[10px] text-sky-700">GW: {{ $p->gateway_reference }}</div>
                                @endif
                                @if($p->batch_id)
                                    <div class="text-[10px] text-slate-400">{{ $p->batch_id }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 font-bold">{{ $p->agent?->user?->name }} <span class="text-slate-400">({{ $p->agent?->agent_code }})</span></td>
                            <td class="px-4 py-2.5">
                                <span class="uppercase font-black text-[10px]">{{ $p->gateway }}</span>
                                @if($p->auto_disbursed)<span class="ml-1 px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 text-[9px] font-black">AUTO</span>@endif
                                <div class="text-[10px] font-mono text-slate-500">{{ $p->destination }}</div>
                            </td>
                            <td class="px-4 py-2.5 text-[11px]">
                                Gross: {{ number_format((float) $p->gross_amount, 2) }} · WHT: {{ number_format((float) $p->wht_amount, 2) }}
                                <div class="font-black text-emerald-700">Net: {{ $p->currency ?: 'KES' }} {{ number_format((float) $p->amount, 2) }}</div>
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $p->status === 'success' ? 'bg-emerald-100 text-emerald-800' : ($p->status === 'processing' ? 'bg-sky-100 text-sky-800' : (in_array($p->status, ['failed', 'reversed'], true) ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800')) }}">{{ $p->status }}</span>
                                @if($p->wallet_refunded_at)
                                    <div class="text-[10px] text-emerald-700 font-bold mt-0.5">↩ Wallet refunded</div>
                                @endif
                                @if($p->failure_reason)
                                    <div class="text-[10px] text-red-600 mt-0.5 max-w-[200px] truncate" title="{{ $p->failure_reason }}">{{ $p->failure_reason }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-1">
                                <a href="{{ route('sales-agent.payouts.receipt', $p) }}" target="_blank" class="px-2 py-1 rounded bg-slate-100 font-bold text-[10px]">WHT Receipt</a>
                                @if(in_array($p->status, ['pending', 'queued'], true))
                                    @if($payoutReadiness['snapcashpay']['ready'] ?? false)
                                        <form method="POST" action="{{ route('admin.sales-agents.payouts.dispatch', $p) }}" class="inline">@csrf
                                            <input type="hidden" name="gateway" value="snapcashpay">
                                            <button class="px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-black text-[10px]">⚡ Send SnapCashPay</button>
                                        </form>
                                    @endif
                                    @if($payoutReadiness['mpesa']['ready'] ?? false)
                                        <form method="POST" action="{{ route('admin.sales-agents.payouts.dispatch', $p) }}" class="inline">@csrf
                                            <input type="hidden" name="gateway" value="mpesa_b2c">
                                            <button class="px-2 py-1 rounded bg-teal-700 hover:bg-teal-800 text-white font-black text-[10px]">⚡ Send M-Pesa B2C</button>
                                        </form>
                                    @endif
                                @elseif($p->status === 'processing' && strtolower((string) $p->gateway) === 'snapcashpay')
                                    <form method="POST" action="{{ route('admin.sales-agents.payouts.sync', $p) }}" class="inline">@csrf
                                        <button class="px-2 py-1 rounded bg-sky-600 text-white font-black text-[10px]">🔄 Check Status</button>
                                    </form>
                                @elseif($p->status === 'failed')
                                    <form method="POST" action="{{ route('admin.sales-agents.payouts.retry', $p) }}" class="inline">@csrf
                                        <button class="px-2 py-1 rounded bg-amber-100 text-amber-900 font-black text-[10px]">Retry Fallback</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-8 text-center text-slate-500">No payouts executed yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">{{ $payouts->links() }}</div>
    </div>
</div>
<script>
document.getElementById('toggle-all-payouts')?.addEventListener('change', function (e) {
    document.querySelectorAll('.payout-cb').forEach(function (cb) { cb.checked = e.target.checked; });
});
</script>
@endsection
