{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Services Referral Partner Portal | '.config('app.name', \App\Support\BrandingConfig::site()['trade_name']))

@section('content')
<div class="bg-slate-50 py-8 min-h-[80vh]">
    <div class="kad-full max-w-7xl mx-auto px-4 space-y-6">
        @include('sales-agent._nav')

        @if($agent->profile_completion_percent < 100)
            <div class="p-4 rounded-2xl bg-amber-50 border border-amber-300 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                <div>
                    <strong class="font-black text-amber-950">Complete Your 5-Step Profile &amp; Payout Setup ({{ $agent->profile_completion_percent }}%)</strong>
                    <p class="text-amber-800">Add your preferred payout details and required tax information to receive scheduled {{ $settings->payout_day }} payouts.</p>
                </div>
                <a href="{{ route('sales-agent.onboarding') }}" class="px-4 py-2 rounded-xl bg-amber-600 text-white font-black shrink-0">Continue Onboarding →</a>
            </div>
        @endif

        {{-- KPI Grid --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="text-[10px] font-bold uppercase text-slate-500">Approved Payable Balance</div>
                <div class="text-2xl font-black text-emerald-700 mt-1">KES {{ number_format((float) $agent->commission_balance, 2) }}</div>
                <div class="text-[11px] text-slate-500">Next payout: {{ $settings->payout_day }} (min KES {{ number_format((float) $settings->payout_threshold_kes) }})</div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="text-[10px] font-bold uppercase text-slate-500">Pending Hold ({{ $settings->auto_approve_days }}d)</div>
                <div class="text-2xl font-black text-amber-600 mt-1">KES {{ number_format((float) $agent->pending_balance, 2) }}</div>
                <div class="text-[11px] text-slate-500">After {{ $settings->withholding_tax_percent }}% Kenya WHT</div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="text-[10px] font-bold uppercase text-slate-500">Lifetime Net Earnings</div>
                <div class="text-2xl font-black text-[#0b1325] mt-1">KES {{ number_format((float) $agent->lifetime_earnings, 2) }}</div>
                <div class="text-[11px] text-slate-500">Paid out: KES {{ number_format((float) $agent->paid_to_date, 2) }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="text-[10px] font-bold uppercase text-slate-500">Funnel (Clicks → Paid)</div>
                <div class="text-xl font-black text-slate-900 mt-1">{{ number_format($agent->total_clicks) }} → {{ $agent->total_signups }} → <span class="text-emerald-600">{{ $agent->total_conversions }}</span></div>
                <div class="text-[11px] text-slate-500">Rev generated: KES {{ number_format((float) $agent->total_revenue_generated) }}</div>
            </div>
        </div>

        {{-- Referral Link + 10% Coupon Toolkit --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <h2 class="text-sm font-black text-slate-900">🔗 Your Official {{ $settings->cookie_duration_days }}-Day Referral Link &amp; Promo Coupon</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Unique Referral URL</label>
                        <div class="flex gap-1.5">
                            <input id="sa-ref-url" type="text" readonly value="{{ $agent->referralUrl() }}" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-mono">
                            <button type="button" onclick="navigator.clipboard?.writeText(document.getElementById('sa-ref-url').value);this.textContent='Copied!';" class="px-3 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-black shrink-0">Copy</button>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Referral offer code</label>
                        <div class="flex gap-1.5">
                            <input id="sa-coupon" type="text" readonly value="{{ $agent->coupon?->code ?? $agent->referral_code }}" class="w-full px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-mono font-black text-emerald-900">
                            <button type="button" onclick="navigator.clipboard?.writeText(document.getElementById('sa-coupon').value);this.textContent='Copied!';" class="px-3 py-2 rounded-xl bg-emerald-600 text-white text-xs font-black shrink-0">Copy</button>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 text-xs">
                    <a href="https://wa.me/?text={{ urlencode('Explore Remitova digital services. Share this referral link and code '.($agent->coupon?->code ?? $agent->referral_code).' with your network: '.$agent->referralUrl()) }}" target="_blank" rel="noopener"
                       class="px-3.5 py-2 rounded-xl bg-green-600 text-white font-bold">Share on WhatsApp</a>
                    <a href="{{ route('sales-agent.banners') }}" class="px-3.5 py-2 rounded-xl bg-[#dc2626] text-white font-bold">🎨 Open 22-Size Banner Studio →</a>
                    <a href="{{ route('sales-agent.video-studio') }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold">🎬 Open AI Video &amp; Voice Studio (120 Templates) →</a>
                </div>
                {{-- Tier Progress --}}
                <div class="pt-2 border-t border-slate-100">
                    <div class="flex justify-between text-xs font-bold mb-1">
                        <span>Tier Progress: <strong class="uppercase">{{ $agent->tier }}</strong> → {{ $nextTier['name'] }}</span>
                        <span>{{ $agent->total_signups }} / {{ $nextTier['target'] }} signups ({{ $tierPct }}%)</span>
                    </div>
                    <div class="h-2.5 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-[#dc2626] to-amber-500" style="width:{{ $tierPct }}%"></div>
                    </div>
                </div>
            </div>

            {{-- Live Commission Calculator --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <h2 class="text-sm font-black text-slate-900">🧮 Monthly Earnings Calculator</h2>
                <div class="text-xs space-y-2">
                    <div>
                        <label class="block text-[11px] font-bold">Clients Referred / mo: <strong id="calc-clients-lbl">10</strong></label>
                        <input id="calc-clients" type="range" min="1" max="100" value="10" class="w-full accent-[#dc2626]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold">Average Service Order: <strong id="calc-pkg-lbl">5,000</strong></label>
                        <input id="calc-pkg" type="range" min="1000" max="50000" step="1000" value="5000" class="w-full accent-[#dc2626]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold">Commission Tier %</label>
                        <select id="calc-rate" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-300 text-xs font-bold">
                            <option value="15" @selected($agent->tier==='bronze')>Bronze (15%)</option>
                            <option value="18" @selected($agent->tier==='silver')>Silver (18%)</option>
                            <option value="22" @selected($agent->tier==='gold')>Gold (22%)</option>
                            <option value="25" @selected($agent->tier==='platinum')>Platinum (25%)</option>
                        </select>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-center">
                        <div class="text-[10px] uppercase font-bold text-emerald-700">Estimated Commission (after withholding)</div>
                        <div id="calc-net" class="text-xl font-black text-emerald-900">KES 9,500</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Leaderboard + Recent Earnings --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <h2 class="text-sm font-black text-slate-900 mb-3">🏆 Top 10 Private Leaderboard (Anonymized)</h2>
                <div class="divide-y divide-slate-100 text-xs">
                    @foreach($leaderboard as $lb)
                        <div class="py-2 flex items-center justify-between {{ $lb['is_me'] ? 'bg-amber-50 -mx-2 px-2 rounded-lg font-black' : '' }}">
                            <div>
                                <span class="inline-block w-6 font-black text-slate-400">#{{ $lb['rank'] }}</span>
                                <span class="font-bold">{{ $lb['label'] }}</span>
                                <span class="text-[10px] text-slate-400">· {{ $lb['county'] }}</span>
                            </div>
                            <div class="text-right">
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-[10px] uppercase font-bold mr-1">{{ $lb['tier'] }}</span>
                                <strong class="text-emerald-700">KES {{ number_format($lb['earnings']) }}</strong>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-5">
                <h2 class="text-sm font-black text-slate-900 mb-3">📜 Recent Commission Activity</h2>
                <div class="divide-y divide-slate-100 text-xs">
                    @forelse($recentEarnings as $e)
                        <div class="py-2 flex justify-between">
                            <div>
                                <div class="font-bold text-slate-900">{{ $e->event_key }}</div>
                                <div class="text-[10px] text-slate-500">{{ $e->notes }}</div>
                            </div>
                            <div class="text-right">
                                <div class="font-black text-emerald-700">+KES {{ number_format((float) $e->net_amount, 2) }}</div>
                                <div class="text-[10px] uppercase text-slate-400">{{ $e->status }}</div>
                            </div>
                        </div>
                    @empty
                        <p class="py-6 text-center text-slate-500">Share your referral link or coupon to record your first commission!</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var d = document.getElementById('calc-clients');
    var p = document.getElementById('calc-pkg');
    var r = document.getElementById('calc-rate');
    function updateCalc() {
        var dv = parseInt(d.value || '10', 10);
        var pv = parseInt(p.value || '5000', 10);
        var rv = parseFloat(r.value || '15');
        document.getElementById('calc-clients-lbl').textContent = dv;
        document.getElementById('calc-pkg-lbl').textContent = pv.toLocaleString();
        var gross = (dv * 250) + (dv * pv * (rv / 100));
        var net = Math.round(gross * 0.95);
        document.getElementById('calc-net').textContent = 'KES ' + net.toLocaleString();
    }
    if (d && p && r) {
        d.addEventListener('input', updateCalc);
        p.addEventListener('input', updateCalc);
        r.addEventListener('change', updateCalc);
        updateCalc();
    }
})();
</script>
@endsection
