{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'My Partner Wallet & Payouts — '.$brand['trade_name'])

@section('content')
<section class="max-w-6xl mx-auto px-4 py-8 space-y-6">
    @include('sales-agent._nav')

    {{-- Balance Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-gradient-to-br from-[#0b1325] to-slate-800 text-white rounded-2xl p-5 shadow">
            <div class="text-[11px] font-bold uppercase text-slate-300">Available Wallet Balance</div>
            <div class="text-3xl font-black mt-1 text-emerald-300">{{ $wallet->currency }} {{ number_format((float) $wallet->balance, 2) }}</div>
            <div class="text-[11px] text-slate-400 mt-1">Status: <strong class="uppercase text-white">{{ $wallet->status }}</strong></div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-[11px] font-bold uppercase text-slate-500">Lifetime Credited</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $wallet->currency }} {{ number_format((float) $wallet->lifetime_credited, 2) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Verification credit + commissions</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-[11px] font-bold uppercase text-slate-500">Lifetime Withdrawn</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $wallet->currency }} {{ number_format((float) $wallet->lifetime_withdrawn, 2) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">WHT rate: {{ number_format((float) $settings->withholding_tax_percent, 1) }}%</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <div class="text-[11px] font-bold uppercase text-slate-500">Next Payout Cycle</div>
            <div class="text-lg font-black text-[#dc2626] mt-1">{{ $nextPayout->format('D, d M Y') }}</div>
            <div class="text-[11px] text-slate-500 mt-1">{{ ucfirst($settings->payout_cycle) }} · {{ $settings->payout_time }} ({{ $settings->payout_timezone }})</div>
        </div>
    </div>

    {{-- Progress toward Minimum Withdrawal --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
            <span>Progress to Minimum Withdrawal ({{ $settings->currency }} {{ number_format((float) $settings->minimum_withdrawal_amount, 2) }})</span>
            <span class="text-emerald-700">{{ $progressPct }}%</span>
        </div>
        <div class="w-full bg-slate-100 rounded-full h-3 overflow-hidden">
            <div class="h-3 rounded-full bg-gradient-to-r from-emerald-500 to-teal-600 transition-all" style="width: {{ $progressPct }}%"></div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
            <span>Processing time: {{ $settings->withdrawal_processing_days }} business day(s) · Fee: {{ $settings->currency }} {{ number_format((float) $settings->withdrawal_fee_amount, 2) }} + {{ $settings->withdrawal_fee_percentage }}%</span>
            <div class="flex gap-3 font-bold">
                <a href="{{ route('sales-agent.wallet.statement') }}" class="text-[#0b1325] hover:underline">🖨 PDF Statement</a>
                <a href="{{ route('sales-agent.wallet.export') }}" class="text-emerald-700 hover:underline">⬇ Export CSV</a>
                <a href="{{ route('wallet.faq') }}" class="text-slate-600 hover:underline">❓ Wallet FAQ</a>
            </div>
        </div>
    </div>

    {{-- Action Forms: Withdraw / Top-Up / Spend --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <form method="POST" action="{{ route('sales-agent.wallet.withdraw') }}" id="kad-withdraw-form" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 text-xs">
            @csrf
            @php
                $activeWalletGateways = app(\App\Services\Payments\PaymentGatewayManager::class)->activeGateways($wallet->currency ?: 'KES');
                $payoutReadiness = app(\App\Services\AgentPayoutDispatcherService::class)->readinessSummary();
                $anyAutoReady = $settings->auto_payout_enabled && (
                    ($payoutReadiness['snapcashpay']['ready'] ?? false)
                    || ($payoutReadiness['mpesa']['ready'] ?? false)
                );
            @endphp
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-black text-slate-900">📲 Request Withdrawal</h2>
                @if($anyAutoReady)
                    <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-black">⚡ Auto-Payout ON</span>
                @endif
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Amount ({{ $wallet->currency }})</label>
                <input type="number" step="0.01" id="kad-wd-amount" name="amount" min="{{ $settings->minimum_withdrawal_amount }}" value="{{ old('amount', $wallet->balance >= $settings->minimum_withdrawal_amount ? $wallet->balance : '') }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Payout Method (Active Only)</label>
                @if($activeWalletGateways->isNotEmpty())
                    <select name="channel" id="kad-wd-channel" required class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white font-semibold">
                        @foreach($activeWalletGateways as $agw)
                            @php($isAutoGw = $settings->auto_payout_enabled && (($payoutReadiness[$agw->slug]['ready'] ?? false) === true))
                            <option value="{{ $agw->slug }}" data-auto="{{ $isAutoGw ? '1' : '0' }}" @selected(old('channel') === $agw->slug)>
                                {{ $agw->name }}{{ $isAutoGw ? ' (⚡ Instant Auto-Payout)' : '' }}
                            </option>
                        @endforeach
                    </select>
                @else
                    <div class="rounded-xl border border-amber-300 bg-amber-50 p-2.5 text-[11px] text-amber-900 font-semibold">
                        ⚠️ No active payout gateway is configured yet. Please contact support.
                    </div>
                @endif
            </div>
            <div id="kad-wd-scp-opts" class="hidden space-y-2 rounded-xl bg-sky-50 border border-sky-200 p-2.5">
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-sky-900 mb-0.5">Destination Type</label>
                        <select name="recipient_type" id="kad-wd-rtype" class="w-full border border-sky-300 rounded-lg px-2 py-1.5 bg-white text-[11px] font-semibold">
                            <option value="mobile" @selected(old('recipient_type', 'mobile') === 'mobile')>Mobile Wallet</option>
                            @if(($wallet->currency ?: 'KES') === 'KES')
                                <option value="paybill" @selected(old('recipient_type') === 'paybill')>M-Pesa Paybill / Bank</option>
                                <option value="till" @selected(old('recipient_type') === 'till')>M-Pesa Till</option>
                            @endif
                        </select>
                    </div>
                    <div id="kad-wd-net-wrap">
                        <label class="block text-[10px] font-bold uppercase text-sky-900 mb-0.5">Network</label>
                        <select name="payout_network" class="w-full border border-sky-300 rounded-lg px-2 py-1.5 bg-white text-[11px] font-semibold">
                            <option value="mpesa" @selected(old('payout_network', 'mpesa') === 'mpesa')>M-Pesa</option>
                            <option value="airtel" @selected(old('payout_network') === 'airtel')>Airtel Money</option>
                            @if(($wallet->currency ?: 'KES') === 'UGX')
                                <option value="mtn" @selected(old('payout_network') === 'mtn')>MTN MoMo</option>
                            @endif
                        </select>
                    </div>
                </div>
                <div id="kad-wd-paybill-wrap" class="hidden grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-sky-900 mb-0.5">Paybill Number</label>
                        <input type="text" name="paybill_number" value="{{ old('paybill_number') }}" placeholder="e.g. 522522" class="w-full border border-sky-300 rounded-lg px-2 py-1.5 bg-white text-[11px] font-mono">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-sky-900 mb-0.5">Account Number</label>
                        <input type="text" name="account_number" value="{{ old('account_number') }}" placeholder="Account / Ref" class="w-full border border-sky-300 rounded-lg px-2 py-1.5 bg-white text-[11px] font-mono">
                    </div>
                </div>
                <div id="kad-wd-till-wrap" class="hidden">
                    <label class="block text-[10px] font-bold uppercase text-sky-900 mb-0.5">Till (Buy Goods) Number</label>
                    <input type="text" name="till_number" value="{{ old('till_number') }}" placeholder="5–7 digit Till" class="w-full border border-sky-300 rounded-lg px-2 py-1.5 bg-white text-[11px] font-mono">
                </div>
                <p class="text-[10px] text-sky-900/90 leading-snug">Failed network payouts are automatically refunded 100% back into your wallet. Note: max 2 KES mobile payouts per phone number per day.</p>
            </div>
            <div id="kad-wd-dest-wrap">
                <label class="block font-bold text-slate-700 mb-1">Destination Phone / Account</label>
                <input type="text" name="destination" value="{{ old('destination', $agent->mpesa_number ?: auth()->user()?->phone) }}" placeholder="e.g. 0712345678 or 254712345678" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono">
            </div>
            <div id="kad-wd-preview" class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2 text-[11px] text-slate-600 flex flex-wrap justify-between gap-1">
                <span>Est. WHT ({{ number_format((float)$settings->withholding_tax_percent, 1) }}%): <strong id="kad-wd-wht">0.00</strong></span>
                <span>Fee: <strong id="kad-wd-fee">0.00</strong></span>
                <span class="text-emerald-700 font-black">Net: {{ $wallet->currency }} <span id="kad-wd-net">0.00</span></span>
            </div>
            <button type="submit" {{ $activeWalletGateways->isEmpty() ? 'disabled' : '' }} class="w-full py-2.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] disabled:bg-slate-300 disabled:text-slate-600 text-white font-black">
                {{ $anyAutoReady ? '⚡ Withdraw Now →' : 'Request Withdrawal →' }}
            </button>
        </form>

        @if($settings->wallet_spend_enabled)
            <form method="POST" action="{{ route('sales-agent.wallet.spend') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 text-xs">
                @csrf
                <h2 class="text-sm font-black text-slate-900">🚀 Use Wallet Balance</h2>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Platform Service</label>
                    <select name="service" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        <option value="service_catalog_promotion">Service Catalog Promotion</option>
                        <option value="service_package_credit">Service Package Credit</option>
                        <option value="specialist_profile_credit">Specialist Profile Credit</option>
                        <option value="referral_campaign">Referral Campaign Credit</option>
                        <option value="banner_promotion">Digital Service Banner Promotion</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Amount ({{ $wallet->currency }})</label>
                    <input type="number" step="0.01" name="amount" min="1" max="{{ $wallet->balance }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Service / Package / Campaign Reference *</label>
                    <input type="text" name="notes" required maxlength="160" placeholder="Enter the related Remitova service reference" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                    <p class="mt-1 text-[10px] leading-4 text-slate-500">Your wallet is debited when submitted. The team reviews the request and confirms fulfillment using this reference.</p>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-black">Submit Service Spend Request</button>
            </form>
        @endif

        @if($settings->wallet_topup_enabled)
            <form method="POST" action="{{ route('sales-agent.wallet.topup') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 text-xs">
                @csrf
                <h2 class="text-sm font-black text-slate-900">➕ Top Up Wallet</h2>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Amount ({{ $wallet->currency }})</label>
                    <input type="number" step="0.01" name="amount" min="10" required class="w-full border border-slate-300 rounded-xl px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Active Payment Method</label>
                    @include('partials.active-payment-methods', [
                        'gateways' => $activeWalletGateways,
                        'currency' => $wallet->currency ?: 'KES',
                        'name' => 'gateway',
                        'style' => 'select',
                        'show_phone' => true,
                        'phone_name' => 'payer_phone',
                        'phone_value' => old('payer_phone', $agent->mpesa_number ?: auth()->user()?->phone),
                        'class' => 'w-full border border-slate-300 rounded-xl px-3 py-2 bg-white text-xs font-semibold',
                    ])
                </div>
                <button type="submit" {{ $activeWalletGateways->isEmpty() ? 'disabled' : '' }} class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:text-slate-600 text-white font-black">Add Funds</button>
            </form>
        @endif
    </div>

    {{-- Recent Withdrawals & Live Auto-Payout Status --}}
    @if($payouts->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-3 overflow-x-auto">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-black text-slate-900">💸 Recent Withdrawals &amp; Payout Status</h2>
                <a href="{{ route('sales-agent.payouts') }}" class="text-xs font-bold text-[#dc2626] hover:underline">View All &amp; WHT Receipts →</a>
            </div>
            <table class="w-full text-xs text-left">
                <thead class="text-slate-500 border-b border-slate-200 text-[10px] uppercase font-black">
                    <tr>
                        <th class="py-2 pr-3">Date</th>
                        <th class="py-2 pr-3">Reference / Receipt</th>
                        <th class="py-2 pr-3">Gateway &amp; Destination</th>
                        <th class="py-2 pr-3 text-right">Net Payout</th>
                        <th class="py-2 pr-3">Status</th>
                        <th class="py-2 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($payouts as $po)
                        <tr>
                            <td class="py-2.5 pr-3 whitespace-nowrap text-slate-500">{{ ($po->paid_at ?? $po->created_at)?->format('d M Y H:i') }}</td>
                            <td class="py-2.5 pr-3 font-mono text-[11px]">
                                <div class="font-bold text-slate-900">{{ $po->reference }}</div>
                                @if($po->network_receipt)
                                    <div class="text-[10px] text-emerald-700 font-bold">Receipt: {{ $po->network_receipt }}</div>
                                @elseif($po->gateway_reference)
                                    <div class="text-[10px] text-slate-400">GW: {{ $po->gateway_reference }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3">
                                <span class="uppercase font-black text-[10px] text-slate-700">{{ $po->gateway }}</span>
                                @if($po->auto_disbursed)
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-sky-100 text-sky-800 text-[9px] font-black">AUTO</span>
                                @endif
                                <div class="text-[11px] font-mono text-slate-500">{{ $po->destination }}</div>
                            </td>
                            <td class="py-2.5 pr-3 text-right font-mono font-black text-emerald-700">{{ $po->currency ?: $wallet->currency }} {{ number_format((float) $po->amount, 2) }}</td>
                            <td class="py-2.5 pr-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $po->status === 'success' ? 'bg-emerald-100 text-emerald-800' : ($po->status === 'processing' ? 'bg-sky-100 text-sky-800' : (in_array($po->status, ['failed', 'reversed'], true) ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800')) }}">{{ $po->status }}</span>
                                @if($po->wallet_refunded_at)
                                    <div class="text-[10px] text-emerald-700 font-bold mt-0.5">↩ Refunded to wallet</div>
                                @elseif($po->failure_reason && in_array($po->status, ['failed', 'reversed'], true))
                                    <div class="text-[10px] text-red-600 mt-0.5 max-w-[200px] truncate" title="{{ $po->failure_reason }}">{{ $po->failure_reason }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 text-right whitespace-nowrap space-x-1">
                                @if($po->status === 'processing' && strtolower((string) $po->gateway) === 'snapcashpay')
                                    <form method="POST" action="{{ route('sales-agent.wallet.payout-sync', $po) }}" class="inline">@csrf
                                        <button type="submit" class="px-2 py-1 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-[10px] font-bold">🔄 Refresh</button>
                                    </form>
                                @endif
                                <a href="{{ route('sales-agent.payouts.receipt', $po) }}" target="_blank" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 text-[10px] font-bold">Receipt</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Immutable Wallet Transaction History --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 overflow-x-auto">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-black text-slate-900">Wallet Ledger History</h2>
            <form method="GET" class="flex items-center gap-2 text-xs">
                <select name="type" onchange="this.form.submit()" class="border border-slate-300 rounded-lg px-2.5 py-1.5">
                    <option value="">All Types</option>
                    @foreach(['verification_credit','commission','withdrawal','spend','topup','adjustment','reversal','refund'] as $t)
                        <option value="{{ $t }}" {{ $typeFilter === $t ? 'selected' : '' }}>{{ ucwords(str_replace('_',' ',$t)) }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <table class="w-full text-xs text-left">
            <thead class="text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="py-2 pr-3">Date</th>
                    <th class="py-2 pr-3">Type</th>
                    <th class="py-2 pr-3">Description</th>
                    <th class="py-2 pr-3 text-right">Amount</th>
                    <th class="py-2 text-right">Balance After</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($transactions as $tx)
                    <tr>
                        <td class="py-2.5 pr-3 whitespace-nowrap text-slate-500">{{ $tx->created_at?->format('d M Y H:i') }}</td>
                        <td class="py-2.5 pr-3"><span class="px-2 py-0.5 rounded-full bg-slate-100 font-bold text-slate-700">{{ ucwords(str_replace('_',' ',$tx->type)) }}</span></td>
                        <td class="py-2.5 pr-3 text-slate-700">{{ $tx->description }}</td>
                        <td class="py-2.5 pr-3 text-right font-mono font-black {{ (float)$tx->amount >= 0 ? 'text-emerald-700' : 'text-red-700' }}">
                            {{ (float)$tx->amount >= 0 ? '+' : '' }}{{ number_format((float)$tx->amount, 2) }}
                        </td>
                        <td class="py-2.5 text-right font-mono font-bold text-slate-800">{{ $wallet->currency }} {{ number_format((float)$tx->balance_after, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-slate-400">No wallet transactions recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $transactions->links() }}
    </div>
</section>
<script>
(function () {
    const ch = document.getElementById('kad-wd-channel');
    const scpOpts = document.getElementById('kad-wd-scp-opts');
    const rtype = document.getElementById('kad-wd-rtype');
    const netWrap = document.getElementById('kad-wd-net-wrap');
    const pbWrap = document.getElementById('kad-wd-paybill-wrap');
    const tillWrap = document.getElementById('kad-wd-till-wrap');
    const destWrap = document.getElementById('kad-wd-dest-wrap');
    const amtInput = document.getElementById('kad-wd-amount');
    const fixedFee = {{ (float) $settings->withdrawal_fee_amount }};
    const pctFee = {{ (float) $settings->withdrawal_fee_percentage }};
    const whtPct = {{ (float) $settings->withholding_tax_percent }};
    const vatPct = {{ (float) $settings->vat_percent }};

    function syncFields() {
        if (!ch || !scpOpts) return;
        const isScp = ch.value === 'snapcashpay';
        scpOpts.classList.toggle('hidden', !isScp);
        const rt = isScp && rtype ? rtype.value : 'mobile';
        if (netWrap) netWrap.classList.toggle('hidden', rt !== 'mobile');
        if (pbWrap) pbWrap.classList.toggle('hidden', rt !== 'paybill');
        if (tillWrap) tillWrap.classList.toggle('hidden', rt !== 'till');
        if (destWrap) destWrap.classList.toggle('hidden', isScp && rt !== 'mobile');
    }

    function syncPreview() {
        if (!amtInput) return;
        const g = Math.max(0, parseFloat(amtInput.value || '0') || 0);
        const fee = fixedFee + (g * pctFee / 100);
        const wht = g * whtPct / 100;
        const vat = fee * vatPct / 100;
        const net = Math.max(0, g - fee - wht - vat);
        const wEl = document.getElementById('kad-wd-wht');
        const fEl = document.getElementById('kad-wd-fee');
        const nEl = document.getElementById('kad-wd-net');
        if (wEl) wEl.textContent = wht.toFixed(2);
        if (fEl) fEl.textContent = (fee + vat).toFixed(2);
        if (nEl) nEl.textContent = net.toFixed(2);
    }

    if (ch) ch.addEventListener('change', syncFields);
    if (rtype) rtype.addEventListener('change', syncFields);
    if (amtInput) amtInput.addEventListener('input', syncPreview);
    syncFields();
    syncPreview();
})();
</script>
@endsection
