{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Referral Partner Settings & 16-Event Commission Matrix')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">Referral Partner Settings &amp; Commission Matrix</h1>
            <p class="text-xs text-slate-600">Every rule is 100% admin-editable: 16 commission events across Bronze/Silver/Gold/Platinum, 90-day attribution, fraud guards, 5% WHT &amp; M-Pesa payout gateways.</p>
        </div>
        <a href="{{ route('admin.sales-agents.index') }}" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">← Sales Agents</a>
    </div>

    {{-- 16-Event Commission Matrix --}}
    <form method="POST" action="{{ route('admin.settings.sales-agents.matrix') }}" class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        @csrf
        <div class="p-4 border-b border-slate-200 flex items-center justify-between">
            <div>
                <h2 class="text-base font-black text-slate-900">🧮 16-Event Commission Matrix (Bronze / Silver / Gold / Platinum)</h2>
                <p class="text-xs text-slate-500">Values are KES for Fixed events, or % of paid gross transaction for Percentage events.</p>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black">Save All Rates</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                    <tr>
                        <th class="px-3 py-2.5">Event</th>
                        <th class="px-3 py-2.5">Type</th>
                        <th class="px-3 py-2.5">🥉 Bronze</th>
                        <th class="px-3 py-2.5">🥈 Silver</th>
                        <th class="px-3 py-2.5">🥇 Gold</th>
                        <th class="px-3 py-2.5">💎 Platinum</th>
                        <th class="px-3 py-2.5 text-center">Active</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($matrix as $m)
                        <tr>
                            <td class="px-3 py-2">
                                <div class="font-black text-slate-900">{{ $m->label }}</div>
                                <div class="text-[10px] font-mono text-slate-400">{{ $m->event_key }}</div>
                            </td>
                            <td class="px-3 py-2">
                                <select name="matrix[{{ $m->id }}][commission_type]" class="px-2 py-1 rounded border border-slate-300 text-[11px]">
                                    <option value="fixed" @selected($m->commission_type === 'fixed')>Fixed (KES)</option>
                                    <option value="percentage" @selected($m->commission_type === 'percentage')>Percent (%)</option>
                                </select>
                            </td>
                            <td class="px-3 py-2"><input type="number" step="0.5" min="0" name="matrix[{{ $m->id }}][bronze_value]" value="{{ $m->bronze_value }}" class="w-20 px-2 py-1 rounded border border-slate-300 text-xs font-bold"></td>
                            <td class="px-3 py-2"><input type="number" step="0.5" min="0" name="matrix[{{ $m->id }}][silver_value]" value="{{ $m->silver_value }}" class="w-20 px-2 py-1 rounded border border-slate-300 text-xs font-bold"></td>
                            <td class="px-3 py-2"><input type="number" step="0.5" min="0" name="matrix[{{ $m->id }}][gold_value]" value="{{ $m->gold_value }}" class="w-20 px-2 py-1 rounded border border-slate-300 text-xs font-bold"></td>
                            <td class="px-3 py-2"><input type="number" step="0.5" min="0" name="matrix[{{ $m->id }}][platinum_value]" value="{{ $m->platinum_value }}" class="w-20 px-2 py-1 rounded border border-slate-300 text-xs font-bold"></td>
                            <td class="px-3 py-2 text-center"><input type="checkbox" name="matrix[{{ $m->id }}][is_active]" value="1" @checked($m->is_active)></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </form>

    {{-- Core Portal, Attribution, Tax & Payout Rules --}}
    <form method="POST" action="{{ route('admin.settings.sales-agents.save') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
        @csrf
        <h2 class="text-base font-black text-slate-900">⚙️ Attribution, Fraud Guard, WHT &amp; Payout Rules</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
            <div><label class="block text-[11px] font-bold mb-1">Default Coupon %</label><input type="number" step="0.5" name="default_coupon_percent" value="{{ $settings->default_coupon_percent }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Coupon Validity (Days)</label><input type="number" name="default_coupon_validity_days" value="{{ $settings->default_coupon_validity_days }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Cookie Window (Days)</label><input type="number" name="cookie_duration_days" value="{{ $settings->cookie_duration_days }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Attribution Model</label>
                <select name="attribution_model" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    <option value="last_click" @selected($settings->attribution_model === 'last_click')>Last Click</option>
                    <option value="first_click" @selected($settings->attribution_model === 'first_click')>First Click</option>
                </select>
            </div>
            <div><label class="block text-[11px] font-bold mb-1">Kenya WHT %</label><input type="number" step="0.5" name="withholding_tax_percent" value="{{ $settings->withholding_tax_percent }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">VAT % (Optional)</label><input type="number" step="0.5" name="vat_percent" value="{{ $settings->vat_percent }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Min Payout (KES)</label><input type="number" name="payout_threshold_kes" value="{{ $settings->payout_threshold_kes }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Auto-Approve Hold (Days)</label><input type="number" name="auto_approve_days" value="{{ $settings->auto_approve_days }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Payout Frequency</label>
                <select name="payout_frequency" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    @foreach(['weekly','biweekly','monthly'] as $f)<option value="{{ $f }}" @selected($settings->payout_frequency === $f)>{{ ucfirst($f) }}</option>@endforeach
                </select>
            </div>
            <div><label class="block text-[11px] font-bold mb-1">Payout Day</label><input type="text" name="payout_day" value="{{ $settings->payout_day }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Primary Payout Gateway</label>
                <select name="payout_gateway_primary" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    @foreach(['intasend','snapcashpay','mpesa_b2c','paystack','bank'] as $g)<option value="{{ $g }}" @selected($settings->payout_gateway_primary === $g)>{{ strtoupper($g) }}</option>@endforeach
                </select>
            </div>
            <div><label class="block text-[11px] font-bold mb-1">Fallback Gateway</label>
                <select name="payout_gateway_fallback" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    @foreach(['intasend','snapcashpay','mpesa_b2c','paystack','bank'] as $g)<option value="{{ $g }}" @selected($settings->payout_gateway_fallback === $g)>{{ strtoupper($g) }}</option>@endforeach
                </select>
            </div>
            <div><label class="block text-[11px] font-bold mb-1">Fee Bearer</label>
                <select name="fee_bearer" class="w-full px-3 py-2 rounded-xl border border-slate-300">
                    <option value="platform" @selected($settings->fee_bearer === 'platform')>Platform</option>
                    <option value="agent" @selected($settings->fee_bearer === 'agent')>Agent</option>
                </select>
            </div>
            <div><label class="block text-[11px] font-bold mb-1">Silver Min Signups</label><input type="number" name="silver_min_signups" value="{{ $settings->silver_min_signups }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Gold Min Signups</label><input type="number" name="gold_min_signups" value="{{ $settings->gold_min_signups }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[11px] font-bold mb-1">Platinum Min Signups</label><input type="number" name="platinum_min_signups" value="{{ $settings->platinum_min_signups }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <input type="hidden" name="silver_multiplier" value="{{ $settings->silver_multiplier }}">
            <input type="hidden" name="gold_multiplier" value="{{ $settings->gold_multiplier }}">
            <input type="hidden" name="platinum_multiplier" value="{{ $settings->platinum_multiplier }}">
            <div class="col-span-2"><label class="block text-[11px] font-bold mb-1">Support WhatsApp</label><input type="text" name="support_whatsapp" value="{{ $settings->support_whatsapp }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
            <div class="col-span-2"><label class="block text-[11px] font-bold mb-1">Support Email</label><input type="email" name="support_email" value="{{ $settings->support_email }}" class="w-full px-3 py-2 rounded-xl border border-slate-300"></div>
        </div>
        <div class="flex flex-wrap gap-4 text-xs font-semibold text-slate-700">
            <label><input type="checkbox" name="block_self_referral" value="1" @checked($settings->block_self_referral)> Block Self-Referral</label>
            <label><input type="checkbox" name="block_same_ip" value="1" @checked($settings->block_same_ip)> Flag Same-IP Signups (24h)</label>
            <label><input type="checkbox" name="require_kyc_for_referral" value="1" @checked($settings->require_kyc_for_referral)> Require KYC for Referrals</label>
            <label><input type="checkbox" name="require_kra_pin_for_payout" value="1" @checked($settings->require_kra_pin_for_payout)> Require KRA PIN for Payout</label>
            <label><input type="checkbox" name="agent_can_customize_banners" value="1" @checked($settings->agent_can_customize_banners)> Allow Banner Text Customization</label>
            <label><input type="checkbox" name="coupon_stackable" value="1" @checked($settings->coupon_stackable)> Stackable Coupons</label>
        </div>
        <button class="px-5 py-2.5 rounded-xl bg-[#0b1325] text-white text-xs font-black">Save Settings</button>
    </form>

    {{-- Add Marketing Banner Template --}}
    <form method="POST" action="{{ route('admin.settings.sales-agents.banners') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
        @csrf
        <h2 class="text-sm font-black text-slate-900">🎨 Add Marketing Banner Template ({{ $banners->count() }} Active Sizes)</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
            <input type="text" name="name" required placeholder="Template Name" class="px-3 py-2 rounded-xl border border-slate-300">
            <select name="platform" class="px-3 py-2 rounded-xl border border-slate-300">
                @foreach(['facebook','instagram','whatsapp','tiktok','twitter','linkedin','youtube','web','email','print'] as $pl)<option value="{{ $pl }}">{{ ucfirst($pl) }}</option>@endforeach
            </select>
            <select name="theme" class="px-3 py-2 rounded-xl border border-slate-300">
                @foreach(['digital_services','technology','digital_growth','business_technology','general'] as $th)<option value="{{ $th }}">{{ ucfirst(str_replace('_',' ',$th)) }}</option>@endforeach
            </select>
            <div class="flex gap-1.5">
                <input type="number" name="width" required value="1080" placeholder="W" class="w-1/2 px-2 py-2 rounded-xl border border-slate-300">
                <input type="number" name="height" required value="1080" placeholder="H" class="w-1/2 px-2 py-2 rounded-xl border border-slate-300">
            </div>
            <input type="text" name="headline" required placeholder="Headline" class="px-3 py-2 rounded-xl border border-slate-300 col-span-2">
            <input type="text" name="subheadline" placeholder="Subheadline" class="px-3 py-2 rounded-xl border border-slate-300">
            <input type="text" name="cta_text" required value="Explore Remitova digital services" class="px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <button class="px-4 py-2 rounded-xl bg-[#dc2626] text-white text-xs font-black">Add Banner Template</button>
    </form>
</div>
@endsection
