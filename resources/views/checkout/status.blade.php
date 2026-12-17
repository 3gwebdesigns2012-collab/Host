{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Payment Checkout Status — ' . $tx->reference)
@section('content')
@php
    $meta = (array) ($tx->metadata_json ?? []);
    $redirectUrl = $meta['redirect_url'] ?? null;
    $rawPaystackAuthUrl = (string) ($meta['authorization_url'] ?? ($redirectUrl ?? ''));
    $safePaystackFallbackUrl = \App\Services\Payments\PaystackGateway::isSafeCheckoutUrl($rawPaystackAuthUrl) ? $rawPaystackAuthUrl : null;
    $canPayOnSite = $tx->status === 'pending'
        && $tx->gateway === 'paystack'
        && (\App\Services\Payments\PaystackGateway::isValidAccessCode((string) ($meta['paystack_access_code'] ?? '')) || $safePaystackFallbackUrl !== null);
    $requiresOtp = ! empty($meta['requires_otp']) && $tx->status === 'pending' && $tx->gateway === 'paystack';
    $psChannel = strtolower((string) ($meta['paystack_channel'] ?? ''));
    $snapNet = strtolower((string) ($meta['snapcashpay_network'] ?? ($meta['snapcashpay_channel'] ?? '')));
    $channelLabel = match (true) {
        $psChannel === 'mpesa' => 'M-Pesa STK Prompt',
        $psChannel === 'airtel' => 'Airtel Money Prompt',
        $psChannel === 'card' => 'Debit / Credit Card',
        $tx->gateway === 'snapcashpay' && in_array($snapNet, ['airtel', 'airtel_ke'], true) => 'Airtel Money Prompt',
        $tx->gateway === 'snapcashpay' && in_array($snapNet, ['mpesa', 'mpesa_ke'], true) => 'M-Pesa STK Prompt',
        $tx->gateway === 'mpesa' => 'M-Pesa STK Push',
        default => null,
    };
    $networkReceipt = trim((string) ($meta['network_receipt'] ?? ''));
    $promptWindowSeconds = $tx->gateway === 'snapcashpay' ? 600 : 180;
    $isMobilePrompt = $tx->status === 'pending' && empty($redirectUrl) && (in_array($psChannel, ['mpesa', 'airtel'], true) || in_array($tx->gateway, ['mpesa', 'snapcashpay'], true));
    $shouldAutoPoll = $tx->status === 'pending' && ! $requiresOtp && ! $canPayOnSite;
    $pkgName = $meta['package_name'] ?? ($tx->purpose === 'remitova_invoice' ? 'Invoice payment' : ucwords(str_replace('_', ' ', (string) $tx->purpose)));
    $fullPrice = isset($meta['full_price_kes']) ? (float) $meta['full_price_kes'] : null;
    $creditKes = isset($meta['proration_credit_kes']) ? (float) $meta['proration_credit_kes'] : 0.0;
    $statusStyle = match ($tx->status) {
        'success' => ['bg' => 'bg-emerald-50 border-emerald-300 text-emerald-900', 'pill' => 'bg-emerald-600 text-white', 'label' => 'PAID & CONFIRMED ✓'],
        'failed' => ['bg' => 'bg-rose-50 border-rose-300 text-rose-900', 'pill' => 'bg-rose-600 text-white', 'label' => 'FAILED / DECLINED'],
        default => ['bg' => 'bg-amber-50 border-amber-300 text-amber-950', 'pill' => 'bg-amber-500 text-slate-950', 'label' => 'PENDING PAYMENT CONFIRMATION'],
    };
    $returnRoute = match ($tx->purpose) {
        'addon_domain' => url('/domains'),
        'professional_package' => url('/packages'),
        'remitova_invoice' => url('/invoices'),
        'isp_package' => url('/portal/isp'),
        'isp_reseller_plan' => url('/portal/isp'),
        'sales_agent_verification_fee' => $tx->status === 'success' ? route('sales-agent.onboarding') : route('sales-agent.verify'),
        'agent_wallet_topup' => route('sales-agent.wallet'),
        'job_application_fee' => auth()->check() ? route(auth()->user()->dashboardRouteName()) : route('careers'),
        default => url('/packages'),
    };
    $returnLabel = match ($tx->purpose) {
        'remitova_invoice' => 'View invoice and billing →',
        'isp_package' => 'Return to your ISP packages →',
        'isp_reseller_plan' => 'Open your ISP reseller workspace →',
        'sales_agent_verification_fee' => $tx->status === 'success' ? 'Update Profile & Start Working →' : '← Back to Verification Window',
        'agent_wallet_topup' => '← Back to My Wallet',
        'job_application_fee' => $tx->status === 'success' ? 'Continue to My Account →' : '← Back to Verification',
        default => '← Back to packages and services',
    };
@endphp

<section class="max-w-2xl mx-auto px-4 py-12"
         @if($shouldAutoPoll)
         x-data="{
            secondsLeft: {{ $promptWindowSeconds }},
            checking: false,
            note: 'Auto-checking payment status every 5 seconds…',
            init() {
                const tick = setInterval(() => {
                    if (this.secondsLeft <= 0) { clearInterval(tick); this.note = 'Prompt window expired. Click Verify Payment Status Now or retry payment.'; return; }
                    this.secondsLeft -= 1;
                }, 1000);
                const poll = setInterval(async () => {
                    if (this.secondsLeft <= 0) { clearInterval(poll); return; }
                    this.checking = true;
                    try {
                        const r = await fetch('{{ route('checkout.status.verify', $tx->reference) }}', {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        });
                        if (r.ok) {
                            const j = await r.json();
                            if (j.status === 'success' || j.status === 'failed') {
                                clearInterval(poll);
                                clearInterval(tick);
                                window.location.reload();
                                return;
                            }
                            if (j.message) { this.note = j.message; }
                        }
                    } catch (e) {}
                    this.checking = false;
                }, 5000);
            }
         }"
         @endif>
    <div class="bg-white rounded-3xl border border-slate-200 shadow-lg overflow-hidden">
        <div class="bg-[#0b1325] text-white px-6 py-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-[11px] uppercase tracking-wider text-slate-400 font-bold">Secure Payment Status</p>
                <h1 class="text-xl font-black mt-0.5">{{ $pkgName }}</h1>
            </div>
            <span class="px-3 py-1 rounded-full text-[11px] font-black uppercase {{ $statusStyle['pill'] }}">
                {{ $statusStyle['label'] }}
            </span>
        </div>

        <div class="p-6 space-y-5 text-sm">
            @foreach(['success' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'error' => 'bg-rose-50 border-rose-200 text-rose-800', 'info' => 'bg-sky-50 border-sky-200 text-sky-900'] as $k => $cls)
                @if(session($k))
                    <div class="rounded-xl border px-4 py-3 text-xs font-semibold {{ $cls }}">{{ session($k) }}</div>
                @endif
            @endforeach

            @if($errors->any())
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="rounded-2xl border p-4 text-xs space-y-2 {{ $statusStyle['bg'] }}">
                @if($tx->status === 'success')
                    <p class="font-extrabold text-sm">✓ Payment received and verified!</p>
                    @if($tx->purpose === 'sales_agent_verification_fee')
                        <p>🎉 Your Services Referral Partner account has been <strong>automatically verified &amp; unlocked</strong>, and <strong>{{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }}</strong> has been <strong>redeposited immediately into your platform wallet</strong>! You can now update your profile and start working.</p>
                    @elseif($tx->purpose === 'job_application_fee')
                        <p>✅ Your career application verification payment of <strong>{{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }}</strong> is confirmed and your account is verified.</p>
                    @elseif($tx->purpose === 'agent_wallet_topup')
                        <p>✅ <strong>{{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }}</strong> has been credited immediately to your Referral Partner wallet.</p>
                    @elseif($tx->purpose === 'isp_package')
                        <p>Your <strong>{{ $pkgName }}</strong> purchase is confirmed and access has been recorded in your Remitova ISP account. Your official receipt is available below.</p>
                    @elseif($tx->purpose === 'isp_reseller_plan')
                        <p>Your <strong>{{ $pkgName }}</strong> reseller subscription is paid. Your ISP workspace and owner access are being provisioned for this Remitova account; open the ISP tab to continue setting up your network.</p>
                    @else
                        @if($tx->purpose === 'remitova_invoice')
                            <p>Payment for invoice <strong>{{ $meta['invoice_number'] ?? $tx->reference }}</strong> is confirmed. Your invoice balance will update in the billing workspace.</p>
                        @else
                            <p>Your payment for <strong>{{ $pkgName }}</strong> is confirmed. You can download your official verifiable PDF receipt below.</p>
                        @endif
                    @endif
                    @if($networkReceipt !== '')
                        <p class="text-[11px] font-mono font-bold pt-0.5">Mobile Money Receipt: <span>{{ $networkReceipt }}</span></p>
                    @endif
                @elseif($tx->status === 'failed')
                    @php
                        $rawFailureNote = trim((string) ($meta['last_gateway_response'] ?? $meta['init_message'] ?? ''));
                        $safeFailureNote = ($rawFailureNote !== '' && ! preg_match('/\b(sandbox|test\s*mode|sk_test|pk_test)\b/i', $rawFailureNote))
                            ? $rawFailureNote
                            : ($tx->purpose === 'remitova_invoice' ? 'No charge was confirmed. Please retry the invoice payment or contact support.' : 'No charge was confirmed. Please retry or switch to another active payment method.');
                    @endphp
                    <p class="font-extrabold text-sm">✕ Payment was not completed</p>
                    <p>{{ $safeFailureNote }}</p>
                    @if($tx->gateway === 'paystack' && strtolower((string) ($meta['paystack_channel'] ?? 'card')) === 'card')
                        <p class="text-[11px] opacity-90 pt-0.5">Tip: If your bank’s 3D Secure verification popup flashed and closed, try <strong>Retry Card via Direct Bank 3DS</strong> below, ensure your card is enabled for online / 3D Secure payments with your bank, or switch to M-Pesa / Airtel Money.</p>
                    @endif
                @elseif($requiresOtp)
                    <p class="font-extrabold text-sm">🔐 Enter the OTP sent to {{ $tx->payer_phone ?: 'your phone' }}</p>
                    <p>{{ $meta['display_text'] ?? $meta['init_message'] ?? 'Enter the one-time verification code sent by your mobile money provider below.' }}</p>
                @elseif($isMobilePrompt)
                    <p class="font-extrabold text-sm">📱 Check your phone ({{ $tx->payer_phone ?: 'mobile money' }}) — enter your PIN</p>
                    <p>{{ $meta['init_message'] ?? 'A payment prompt has been sent to your phone. Approve it to complete your payment request.' }}</p>
                    <div class="flex flex-wrap items-center gap-2 pt-1 text-[11px] font-bold">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-200/80 text-amber-950">
                            <span class="w-2 h-2 rounded-full bg-amber-700 animate-pulse"></span>
                            Time remaining: <span class="font-mono" x-text="Math.floor(secondsLeft/60) + ':' + String(secondsLeft%60).padStart(2,'0')">3:00</span>
                        </span>
                        <span class="text-amber-900 font-normal" x-text="checking ? 'Checking with gateway…' : note">Auto-checking…</span>
                    </div>
                @else
                    <p class="font-extrabold text-sm">⏳ Awaiting payment confirmation</p>
                    <p>{{ $meta['init_message'] ?? 'Approve the payment prompt sent to your phone or finish checkout on the gateway page, then verify the payment status below.' }}</p>
                @endif
            </div>

            @if($requiresOtp)
                <form method="POST" action="{{ route('checkout.status.otp', $tx->reference) }}" class="rounded-2xl border-2 border-sky-300 bg-sky-50 p-4 space-y-3 text-xs">
                    @csrf
                    <label class="block font-extrabold text-slate-900">Mobile Money OTP Code *</label>
                    <div class="flex flex-wrap gap-2">
                        <input type="text" name="otp" required minlength="4" maxlength="12" inputmode="numeric" placeholder="Enter OTP e.g. 123456" class="flex-1 min-w-[160px] px-3.5 py-2.5 rounded-xl border border-slate-300 bg-white font-mono text-sm tracking-widest">
                        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold">Confirm OTP →</button>
                    </div>
                </form>
            @endif

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-slate-50 border border-slate-200 rounded-2xl p-4">
                <div>
                    <dt class="text-slate-500 font-semibold">Transaction Reference</dt>
                    <dd class="font-mono font-extrabold text-slate-900 mt-0.5">{{ $tx->reference }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500 font-semibold">Payment Gateway</dt>
                    <dd class="font-extrabold text-slate-900 mt-0.5">
                        {{ $gateway?->name ?? strtoupper((string) $tx->gateway) }}
                        @if($channelLabel)
                            <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-900">{{ $channelLabel }}</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-slate-500 font-semibold">Amount Due</dt>
                    <dd class="font-black text-base text-[#0b1325] mt-0.5">
                        {{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }}
                        @if($creditKes > 0 && $fullPrice)
                            <span class="block text-[10px] font-semibold text-emerald-700">(Full {{ $tx->currency }} {{ number_format($fullPrice, 2) }} − {{ $tx->currency }} {{ number_format($creditKes, 2) }} account credit)</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-slate-500 font-semibold">Phone / Gateway Ref</dt>
                    <dd class="font-mono text-slate-700 mt-0.5">{{ $tx->payer_phone ?: '—' }}@if($tx->gateway_reference && $tx->gateway_reference !== $tx->reference) <span class="block text-[10px] text-slate-500">{{ $tx->gateway_reference }}</span>@endif</dd>
                </div>
            </dl>

            <div class="flex flex-wrap items-center gap-3 pt-2">
                @if($canPayOnSite)
                    <a href="{{ route('checkout.pay', $tx->reference) }}" class="inline-flex items-center justify-center min-h-[44px] px-5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-xs shadow transition">
                        💳 Complete Card Payment On-Site →
                    </a>
                @elseif($tx->status === 'pending' && ! empty($redirectUrl))
                    <a href="{{ $redirectUrl }}" class="inline-flex items-center justify-center min-h-[44px] px-5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-xs shadow transition">
                        Proceed to {{ $gateway?->name ?? 'Payment' }} Checkout →
                    </a>
                @endif

                @if($tx->status === 'pending')
                    <form method="POST" action="{{ route('checkout.status.verify', $tx->reference) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center justify-center min-h-[44px] px-5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold text-xs shadow transition">
                            🔄 Verify Payment Status Now
                        </button>
                    </form>
                @endif

                @if($canPayOnSite && $safePaystackFallbackUrl)
                    <form method="POST" action="{{ route('checkout.pay.hosted', $tx->reference) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center justify-center min-h-[44px] px-3.5 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs transition">
                            Direct Bank 3DS Page ↗
                        </button>
                    </form>
                @elseif($tx->status === 'failed' && $tx->gateway === 'paystack' && in_array(strtolower((string) ($meta['paystack_channel'] ?? 'card')), ['card', ''], true))
                    <form method="POST" action="{{ route('checkout.pay.hosted', $tx->reference) }}">
                        @csrf
                        <input type="hidden" name="fresh" value="1">
                        <button type="submit" class="inline-flex items-center justify-center min-h-[44px] px-5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-xs shadow transition">
                            🔐 Retry Card via Direct Bank 3DS →
                        </button>
                    </form>
                @endif

                @if($tx->status === 'success')
                    <a href="{{ route('checkout.receipt.pdf', $tx->reference) }}" target="_blank" class="inline-flex items-center justify-center min-h-[44px] px-5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold text-xs shadow transition">
                        📄 Download Official PDF Receipt
                    </a>
                @endif

                @if($tx->status === 'success' && $tx->purpose === 'sales_agent_verification_fee')
                    <a href="{{ route('sales-agent.onboarding') }}" class="inline-flex items-center justify-center min-h-[44px] px-5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-xs shadow transition">
                        🚀 Update Profile &amp; Start Working →
                    </a>
                    <a href="{{ route('sales-agent.wallet') }}" class="inline-flex items-center justify-center min-h-[44px] px-4 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-bold text-xs transition">
                        💰 View Wallet ({{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }} Credited)
                    </a>
                @endif

                <a href="{{ $returnRoute }}" class="inline-flex items-center justify-center min-h-[44px] px-4 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs transition">
                    {{ $returnLabel }}
                </a>
            </div>
        </div>
    </div>
</section>
@endsection
