{{-- Services Referral Partner Portal Top Navigation Bar + Part 64 Verification Gate Banner --}}
@php
    $needsVerifyGate = $agent->requiresVerificationGate();
    $payoutCfg = \App\Models\AgentPayoutSetting::forCurrentTenant(false);
    $verFeeAmt = $payoutCfg ? number_format((float) $payoutCfg->verification_fee_amount, 2) : '100.00';
    $verCur = $payoutCfg?->currency ?: (function_exists('tenant_currency') ? tenant_currency() : 'KES');
    $agentWallet = $agent->wallet ?? app(\App\Services\AgentWalletService::class)->getOrCreateWallet($agent);
@endphp
<div class="bg-[#0b1325] text-white rounded-2xl p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 shadow-md">
    <div class="flex items-center gap-4">
        <a href="{{ route('home') }}" class="hidden sm:inline-flex shrink-0 pr-3 border-r border-slate-700/80">
            @include('partials.logo', ['variant' => 'dark', 'compact' => true])
        </a>
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded-full bg-emerald-500/20 border border-emerald-400/40 text-emerald-300 text-[10px] font-black uppercase">🔒 Services Referral Partner Portal</span>
                <span class="px-2 py-0.5 rounded-full bg-white/10 text-white text-[10px] font-mono font-bold">{{ $agent->agent_code }}</span>
                <span class="px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-300 text-[10px] font-black uppercase">{{ $agent->tier }} Tier</span>
                @if($agent->isGateVerified())
                    <span class="px-2 py-0.5 rounded-full bg-emerald-500 text-white text-[10px] font-black uppercase">✓ Verified Agent</span>
                @elseif($needsVerifyGate)
                    <span class="px-2 py-0.5 rounded-full bg-red-500 text-white text-[10px] font-black uppercase animate-pulse">⚠ Unverified</span>
                @endif
            </div>
            <div class="text-lg sm:text-xl font-black mt-1">{{ $agent->user?->name }}</div>
            <div class="text-[11px] text-slate-300">
                Wallet: <strong class="text-emerald-300 font-mono">{{ $agentWallet->currency }} {{ number_format((float) $agentWallet->balance, 2) }}</strong>
                @if(! $needsVerifyGate)
                    · Coupon: <strong class="text-amber-300 font-mono">{{ $agent->coupon?->code ?? $agent->referral_code }}</strong>
                @else
                    · <span class="text-amber-300">Complete verification to unlock your referral code &amp; commissions</span>
                @endif
            </div>
        </div>
    </div>
    <nav class="flex flex-wrap gap-1.5 text-xs font-extrabold">
        <a href="{{ route('sales-agent.dashboard') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.dashboard') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">📊 Overview</a>
        <a href="{{ route('sales-agent.verify') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.verify*') ? 'bg-amber-500 text-slate-950' : ($needsVerifyGate ? 'bg-amber-400 text-slate-950 ring-2 ring-amber-200' : 'bg-emerald-600/30 text-emerald-200 hover:bg-emerald-600/50') }}">
            🛡️ {{ $agent->isGateVerified() ? 'Verified' : 'Verify Account' }}
        </a>
        <a href="{{ route('sales-agent.wallet') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.wallet*') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">💳 Wallet</a>
        <a href="{{ route('sales-agent.onboarding') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.onboarding*') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">🪪 KYC ({{ $agent->profile_completion_percent }}%)</a>
        <a href="{{ route('sales-agent.referrals') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.referrals*') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">{{ $needsVerifyGate ? '🔒' : '👥' }} Referrals</a>
        <a href="{{ route('sales-agent.earnings') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.earnings*') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">{{ $needsVerifyGate ? '🔒' : '💰' }} Earnings</a>
        <a href="{{ route('sales-agent.payouts') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.payouts*') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">{{ $needsVerifyGate ? '🔒' : '📲' }} Payouts</a>
        <a href="{{ route('sales-agent.banners') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.banners*') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">{{ $needsVerifyGate ? '🔒' : '🎨' }} Banners</a>
        <a href="{{ route('sales-agent.messages') }}" class="px-3 py-1.5 rounded-xl {{ request()->routeIs('sales-agent.messages*') ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20' }}">💬 Messages</a>
    </nav>
</div>

@if($needsVerifyGate && ! request()->routeIs('sales-agent.verify*'))
    <div class="p-4 rounded-2xl bg-gradient-to-r from-amber-50 via-orange-50 to-red-50 border-2 border-amber-400 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-sm">
        <div class="text-xs sm:text-sm text-amber-950">
            <div class="font-black text-amber-900">⚠️ Your account is not yet verified.</div>
            <p class="mt-0.5 text-amber-900/90">
                Complete your identity verification and submit the refundable
                <strong>{{ $verCur }} {{ $verFeeAmt }}</strong> verification deposit (<strong>100% credited immediately to your platform wallet!</strong>)
                to unlock your referral links, coupon codes, marketing banners, and commission payouts.
            </p>
        </div>
        <a href="{{ route('sales-agent.verify') }}" class="shrink-0 inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-black text-xs shadow transition">
            Verify Account Now →
        </a>
    </div>
@endif

@if(session('success'))
    <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs font-bold">✅ {{ session('success') }}</div>
@endif
@if(session('info'))
    <div class="p-3.5 rounded-xl bg-sky-50 border border-sky-300 text-sky-950 text-xs font-bold">ℹ️ {{ session('info') }}</div>
@endif
@if(session('error'))
    <div class="p-3.5 rounded-xl bg-red-50 border border-red-300 text-red-900 text-xs font-bold">⚠️ {{ session('error') }}</div>
@endif
@if(session('warning'))
    <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-300 text-amber-900 text-xs font-bold">⚠️ {{ session('warning') }}</div>
@endif
@if($errors->any())
    <div class="p-3.5 rounded-xl bg-red-50 border border-red-300 text-red-900 text-xs font-semibold space-y-1">
        <div class="font-bold">⚠️ Please fix the following:</div>
        <ul class="list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif
