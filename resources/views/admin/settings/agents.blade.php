{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Sales Agent Verification & Payout Settings — '.\App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">📅 Sales Agent Verification Gate &amp; Payout Cycles</h1>
            <p class="text-xs text-slate-500">Per-tenant refundable verification deposit, wallet credit-back, payout schedule, withdrawal limits, WHT &amp; VAT.</p>
        </div>
        <a href="{{ route('admin.settings.wallets') }}" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">💳 Manage Agent Wallets →</a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-slate-500 font-bold">Verified Agents</div><div class="text-2xl font-black text-emerald-700 mt-1">{{ $verifiedCount }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-slate-500 font-bold">Unverified / Pending Gate</div><div class="text-2xl font-black text-amber-700 mt-1">{{ $unverifiedCount }}</div></div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4"><div class="text-slate-500 font-bold">Next Scheduled Payout</div><div class="text-lg font-black text-[#dc2626] mt-1">{{ $nextPayout->format('D, d M Y H:i') }}</div><div class="text-[11px] text-slate-400">{{ $settings->payout_timezone }}</div></div>
    </div>

    @if($pendingApprovalAgents->isNotEmpty())
        <div class="bg-amber-50 border border-amber-300 rounded-2xl p-5 space-y-3 text-xs">
            <h2 class="font-black text-amber-950">⏳ Agents Paid Deposit — Awaiting Manual Approval ({{ $pendingApprovalAgents->count() }})</h2>
            @foreach($pendingApprovalAgents as $pa)
                <div class="flex items-center justify-between bg-white rounded-xl p-3 border border-amber-200">
                    <div>
                        <strong>{{ $pa->user?->name }}</strong> ({{ $pa->agent_code }}) · Paid {{ $pa->verification_fee_currency }} {{ number_format((float)$pa->verification_fee_amount, 2) }} on {{ $pa->verification_fee_paid_at?->format('d M Y H:i') }}
                    </div>
                    <form method="POST" action="{{ route('admin.settings.agents.approve-gate', $pa) }}">@csrf
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-emerald-600 text-white font-bold">✓ Approve &amp; Unlock</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('admin.settings.agents.save') }}" class="space-y-6">
        @csrf
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 shadow-sm">
            <h2 class="text-lg font-black text-slate-900">1. Refundable Verification Deposit Gate</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div><label class="block font-bold mb-1">Currency (ISO)</label><input type="text" name="currency" value="{{ $settings->currency }}" required class="w-full uppercase rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Verification Deposit Amount</label><input type="number" step="0.01" name="verification_fee_amount" value="{{ $settings->verification_fee_amount }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs">
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border"><input type="checkbox" name="verification_fee_required" value="1" {{ $settings->verification_fee_required ? 'checked' : '' }}><span class="font-bold">Require Verification Gate</span></label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border"><input type="checkbox" name="verification_fee_credit_to_wallet" value="1" {{ $settings->verification_fee_credit_to_wallet ? 'checked' : '' }}><span class="font-bold">Credit 100% Immediately to Wallet</span></label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border"><input type="checkbox" name="auto_approve_after_verification" value="1" {{ $settings->auto_approve_after_verification ? 'checked' : '' }}><span class="font-bold">Auto-Approve After Payment</span></label>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-2">Verification Gateways</label>
                @php
                    $vGws = (array) ($settings->verification_gateways_json ?? []);
                @endphp
                <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-2 text-[11px]">
                    @foreach($gatewaysCatalog as $gw)
                        <label class="flex items-center gap-1.5 p-2 rounded-lg border bg-white cursor-pointer">
                            <input type="checkbox" name="verification_gateways[]" value="{{ $gw['key'] }}" {{ in_array($gw['key'], $vGws, true) ? 'checked' : '' }}>
                            <span class="truncate">{{ $gw['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div>

                <p class="text-[11px] text-slate-500 mb-3">
                    Only payment methods marked <strong>Active</strong> in
                    @if(\Illuminate\Support\Facades\Route::has('admin.settings.payments'))
                        <a href="{{ route('admin.settings.payments') }}" class="text-[#dc2626] font-bold underline">Admin → Settings → Payment Gateways</a>
                    @else
                        Payment Gateways settings
                    @endif
                    are shown to agents during verification, wallet top-up, and withdrawals.
                </p>
                <label class="block text-xs font-bold mb-1">Deposit Explanation Copy (HTML)</label>
                <textarea name="verification_fee_description_html" rows="3" class="w-full rounded-xl border border-slate-300 p-3 text-xs tinymce-editor">{{ $settings->verification_fee_description_html }}</textarea>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 shadow-sm">
            <h2 class="text-lg font-black text-slate-900">2. Payout Cycle, Limits, Fees &amp; Taxes</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
                <div>
                    <label class="block font-bold mb-1">Payout Cycle</label>
                    <select name="payout_cycle" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        @foreach(['weekly'=>'Weekly','biweekly'=>'Bi-Weekly','monthly'=>'Monthly','custom'=>'Custom Every X Days'] as $k=>$l)
                            <option value="{{ $k }}" {{ $settings->payout_cycle === $k ? 'selected' : '' }}>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label class="block font-bold mb-1">Custom Days (if Custom)</label><input type="number" name="payout_cycle_custom_days" value="{{ $settings->payout_cycle_custom_days }}" min="1" max="180" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div>
                    <label class="block font-bold mb-1">Day of Week (Weekly/Biweekly)</label>
                    <select name="payout_day_of_week" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $di=>$dl)
                            <option value="{{ $di }}" {{ (int)$settings->payout_day_of_week === $di ? 'selected' : '' }}>{{ $dl }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label class="block font-bold mb-1">Day of Month (1–28)</label><input type="number" name="payout_day_of_month" value="{{ $settings->payout_day_of_month }}" min="1" max="28" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Payout Time (HH:MM)</label><input type="text" name="payout_time" value="{{ $settings->payout_time }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Timezone</label><input type="text" name="payout_timezone" value="{{ $settings->payout_timezone }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Min Withdrawal Amount</label><input type="number" step="0.01" name="minimum_withdrawal_amount" value="{{ $settings->minimum_withdrawal_amount }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Max Withdrawal Amount</label><input type="number" step="0.01" name="maximum_withdrawal_amount" value="{{ $settings->maximum_withdrawal_amount }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Daily Limit</label><input type="number" step="0.01" name="daily_withdrawal_limit" value="{{ $settings->daily_withdrawal_limit }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Monthly Limit</label><input type="number" step="0.01" name="monthly_withdrawal_limit" value="{{ $settings->monthly_withdrawal_limit }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Processing Business Days</label><input type="number" name="withdrawal_processing_days" value="{{ $settings->withdrawal_processing_days }}" min="0" max="30" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Fixed Withdrawal Fee</label><input type="number" step="0.01" name="withdrawal_fee_amount" value="{{ $settings->withdrawal_fee_amount }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Withdrawal Fee %</label><input type="number" step="0.01" name="withdrawal_fee_percentage" value="{{ $settings->withdrawal_fee_percentage }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Min Commission Before Withdraw</label><input type="number" step="0.01" name="min_commission_before_withdrawal" value="{{ $settings->min_commission_before_withdrawal }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Withholding Tax (WHT %)</label><input type="number" step="0.01" name="withholding_tax_percent" value="{{ $settings->withholding_tax_percent }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">VAT on Withdrawal Fee %</label><input type="number" step="0.01" name="vat_percent" value="{{ $settings->vat_percent }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
                <div><label class="block font-bold mb-1">Auto-Payout Threshold</label><input type="number" step="0.01" name="auto_payout_threshold" value="{{ $settings->auto_payout_threshold }}" class="w-full rounded-xl border border-slate-300 px-3 py-2"></div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5 text-xs">
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border"><input type="checkbox" name="require_kyc_for_withdrawal" value="1" {{ $settings->require_kyc_for_withdrawal ? 'checked' : '' }}><span>Require KYC</span></label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border"><input type="checkbox" name="require_2fa_for_withdrawal" value="1" {{ $settings->require_2fa_for_withdrawal ? 'checked' : '' }}><span>Require 2FA</span></label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 font-bold text-emerald-900"><input type="checkbox" name="auto_payout_enabled" value="1" {{ $settings->auto_payout_enabled ? 'checked' : '' }}><span>⚡ Auto-Payout</span></label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border"><input type="checkbox" name="wallet_spend_enabled" value="1" {{ $settings->wallet_spend_enabled ? 'checked' : '' }}><span>Allow Wallet Spend</span></label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border"><input type="checkbox" name="wallet_topup_enabled" value="1" {{ $settings->wallet_topup_enabled ? 'checked' : '' }}><span>Allow Top-Ups</span></label>
            </div>
            @php($autoPayoutReadiness = app(\App\Services\AgentPayoutDispatcherService::class)->readinessSummary())
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2 text-[11px]">
                @foreach($autoPayoutReadiness as $pr)
                    <div class="rounded-xl border px-3.5 py-2.5 {{ $pr['ready'] ? 'bg-emerald-50 border-emerald-200 text-emerald-950' : 'bg-amber-50 border-amber-200 text-amber-950' }}">
                        <div class="flex items-center justify-between gap-2 font-black">
                            <span>{{ $pr['label'] }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[9px] uppercase {{ $pr['ready'] ? 'bg-emerald-600 text-white' : 'bg-amber-200 text-amber-900' }}">{{ $pr['ready'] ? 'READY' : 'SETUP NEEDED' }}</span>
                        </div>
                        <p class="mt-1 opacity-90 leading-snug">{{ $pr['note'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        <button type="submit" class="px-6 py-3 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-black text-sm shadow">
            💾 Save Agent Verification &amp; Payout Settings
        </button>
    </form>
</div>
@endsection
