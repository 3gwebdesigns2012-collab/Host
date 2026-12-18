{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
{{-- Reusable selector rendering ONLY Admin-activated payment gateways from payment_gateways,
     plus interactive Paystack channel selector (M-Pesa STK, Airtel Money prompt, or On-Site Embedded Card). --}}
@php
    $gwManager = app(\App\Services\Payments\PaymentGatewayManager::class);
    $gwCurrency = strtoupper((string) ($currency ?? (function_exists('tenant_currency') ? tenant_currency() : config('kenya.base_currency', 'USD'))));
    $gwList = isset($gateways) ? collect($gateways) : $gwManager->activeGateways($gwCurrency);
    $fieldName = $name ?? 'gateway';
    $renderStyle = $style ?? 'select';
    $selectedSlug = old($fieldName, $selected ?? ($gwList->firstWhere('is_default', true)?->slug ?? $gwList->first()?->slug ?? ''));
    $selectedPaystackChannel = old('paystack_channel', $paystack_channel ?? 'mpesa');
    if (! in_array($selectedPaystackChannel, ['mpesa', 'airtel', 'card'], true)) {
        $selectedPaystackChannel = 'mpesa';
    }
    $selectedSnapChannel = old('snapcashpay_channel', $snapcashpay_channel ?? 'mpesa');
    if (! in_array($selectedSnapChannel, ['mpesa', 'airtel'], true)) {
        $selectedSnapChannel = 'mpesa';
    }
    $showPhone = (bool) ($show_phone ?? false);
    $phoneFieldName = $phone_name ?? 'phone';
    $defaultPhone = old($phoneFieldName, $phone_value ?? (auth()->user()?->phone ?? ''));
    $labelPrefix = $prefix ?? 'Pay with ';
    $fieldClass = $class ?? 'w-full px-3 py-2.5 rounded-xl border border-slate-300 text-xs font-semibold bg-white text-slate-800 focus:border-[#0b1325] focus:outline-none';
    $gridClass = $grid ?? 'grid sm:grid-cols-2 gap-3';
    $hasPaystack = $gwList->contains(fn ($g) => (string) $g->slug === 'paystack');
    $hasSnapCashPay = $gwList->contains(fn ($g) => (string) $g->slug === 'snapcashpay');
    $gwIcons = [
        'mpesa' => '📱',
        'snapcashpay' => '⚡',
        'intasend' => '💳',
        'paystack' => '🌐',
        'stripe' => '💳',
        'paypal' => '🅿️',
        'pesapal' => '💳',
        'flutterwave' => '🦋',
        'bank_transfer' => '🏦',
    ];
    $gwHints = [
        'mpesa' => 'Instant STK push / mobile money verification',
        'snapcashpay' => 'Instant M-Pesa & Airtel Money phone prompt',
        'intasend' => 'Visa, Mastercard & M-Pesa Express',
        'paystack' => 'M-Pesa prompt, Airtel Money prompt & Visa/Mastercard',
        'bank_transfer' => 'Verified EFT / RTGS settlement',
    ];
    $uid = 'gw-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
@endphp

@if($gwList->isEmpty())
    <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 font-semibold leading-relaxed">
        ⚠️ No payment method is currently activated by the administrator.
        @if(auth()->check() && auth()->user()?->isAdmin() && \Illuminate\Support\Facades\Route::has('admin.settings.payments'))
            <a href="{{ route('admin.settings.payments') }}" class="underline font-extrabold text-amber-950 ml-1">Activate a gateway →</a>
        @else
            Please contact support to complete this transaction.
        @endif
    </div>
@else
    <div class="space-y-2.5" x-data="{ gw: {{ \Illuminate\Support\Js::from((string) $selectedSlug) }}, psChannel: {{ \Illuminate\Support\Js::from((string) $selectedPaystackChannel) }}, snapChannel: {{ \Illuminate\Support\Js::from((string) $selectedSnapChannel) }} }">
        @if($renderStyle === 'radio')
            <div class="{{ $gridClass }}">
                @foreach($gwList as $gw)
                    @php
                        $slug = (string) $gw->slug;
                        $icon = $gwIcons[$slug] ?? '💳';
                        $hint = $gwHints[$slug] ?? 'Admin-verified payment channel';
                        $feePct = (float) ($gw->fee_percent ?? 0);
                        $isChecked = $selectedSlug === $slug;
                    @endphp
                    <label :class="gw === '{{ $slug }}' ? 'border-[#0b1325] bg-slate-50 ring-1 ring-[#0b1325]/20' : 'border-slate-200 hover:border-[#0b1325] bg-white'" class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition">
                        <input type="radio" name="{{ $fieldName }}" value="{{ $slug }}" x-model="gw" {{ $isChecked ? 'checked' : '' }} required class="mt-1 accent-[#dc2626]">
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-1.5 text-sm font-extrabold text-slate-900">
                                <span>{{ $icon }} {{ $gw->name }}</span>
                                @if($gw->is_default)
                                    <span class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800">Recommended</span>
                                @endif
                            </span>
                            <span class="text-xs text-slate-500 block mt-0.5">
                                {{ $hint }}@if($feePct > 0) &bull; +{{ rtrim(rtrim(number_format($feePct, 2), '0'), '.') }}% fee @endif
                            </span>
                        </span>
                    </label>
                @endforeach
            </div>
        @else
            <select name="{{ $fieldName }}" x-model="gw" required class="{{ $fieldClass }}">
                @foreach($gwList as $gw)
                    @php
                        $slug = (string) $gw->slug;
                        $feePct = (float) ($gw->fee_percent ?? 0);
                    @endphp
                    <option value="{{ $slug }}" @selected($selectedSlug === $slug)>
                        {{ $labelPrefix }}{{ $gw->name }}@if($feePct > 0) (+{{ rtrim(rtrim(number_format($feePct, 2), '0'), '.') }}% fee)@endif @if($gw->is_default) ★@endif
                    </option>
                @endforeach
            </select>
        @endif

        @if($hasPaystack)
            <div x-show="gw === 'paystack'" x-cloak class="rounded-xl border border-sky-200 bg-sky-50/70 p-2.5 space-y-2 text-left">
                <div class="text-[11px] font-extrabold text-slate-800">How would you like to pay via Paystack?</div>
                <input type="hidden" name="paystack_channel" :value="gw === 'paystack' ? psChannel : ''" :disabled="gw !== 'paystack'">
                <div class="grid grid-cols-3 gap-1.5 text-[11px] font-bold">
                    <button type="button"
                            @click="psChannel = 'mpesa'"
                            :class="psChannel === 'mpesa' ? 'bg-emerald-600 text-white border-emerald-700 shadow-sm' : 'bg-white text-slate-700 border-slate-300 hover:border-emerald-500'"
                            class="px-2 py-2 rounded-lg border text-center transition leading-tight">
                        <span class="block text-sm">📱</span>
                        <span>M-Pesa</span>
                    </button>
                    <button type="button"
                            @click="psChannel = 'airtel'"
                            :class="psChannel === 'airtel' ? 'bg-[#dc2626] text-white border-red-700 shadow-sm' : 'bg-white text-slate-700 border-slate-300 hover:border-red-500'"
                            class="px-2 py-2 rounded-lg border text-center transition leading-tight">
                        <span class="block text-sm">📲</span>
                        <span>Airtel Money</span>
                    </button>
                    <button type="button"
                            @click="psChannel = 'card'"
                            :class="psChannel === 'card' ? 'bg-[#0b1325] text-white border-slate-900 shadow-sm' : 'bg-white text-slate-700 border-slate-300 hover:border-slate-600'"
                            class="px-2 py-2 rounded-lg border text-center transition leading-tight">
                        <span class="block text-sm">💳</span>
                        <span>Card</span>
                    </button>
                </div>

                <p x-show="psChannel === 'mpesa'" class="text-[10px] text-emerald-900 leading-snug">
                    Enter your Safaricom M-Pesa number below — we will send an <strong>instant M-Pesa PIN prompt</strong> straight to your phone.
                </p>
                <p x-show="psChannel === 'airtel'" x-cloak class="text-[10px] text-red-900 leading-snug">
                    Enter your Airtel Kenya number below — we will send an <strong>instant Airtel Money PIN prompt</strong> to your phone.
                </p>
                <p x-show="psChannel === 'card'" x-cloak class="text-[10px] text-slate-700 leading-snug">
                    🔒 Pay securely <strong>right here on this site</strong> with Visa or Mastercard via our embedded PCI-DSS card form — no redirect away.
                </p>
            </div>
        @endif

        @if($hasSnapCashPay)
            <div x-show="gw === 'snapcashpay'" x-cloak class="rounded-xl border border-amber-200 bg-amber-50/70 p-2.5 space-y-2 text-left">
                <div class="text-[11px] font-extrabold text-slate-800">Choose your mobile money network (SnapCashPay):</div>
                <input type="hidden" name="snapcashpay_channel" :value="gw === 'snapcashpay' ? snapChannel : ''" :disabled="gw !== 'snapcashpay'">
                <div class="grid grid-cols-2 gap-2 text-[11px] font-bold">
                    <button type="button"
                            @click="snapChannel = 'mpesa'"
                            :class="snapChannel === 'mpesa' ? 'bg-emerald-600 text-white border-emerald-700 shadow-sm' : 'bg-white text-slate-700 border-slate-300 hover:border-emerald-500'"
                            class="px-2.5 py-2 rounded-lg border text-center transition leading-tight">
                        <span class="block text-sm">📱</span>
                        <span>M-Pesa</span>
                    </button>
                    <button type="button"
                            @click="snapChannel = 'airtel'"
                            :class="snapChannel === 'airtel' ? 'bg-[#dc2626] text-white border-red-700 shadow-sm' : 'bg-white text-slate-700 border-slate-300 hover:border-red-500'"
                            class="px-2.5 py-2 rounded-lg border text-center transition leading-tight">
                        <span class="block text-sm">📲</span>
                        <span>Airtel Money</span>
                    </button>
                </div>

                <p x-show="snapChannel === 'mpesa'" class="text-[10px] text-emerald-900 leading-snug">
                    Enter your Safaricom M-Pesa number below — we will send an <strong>instant M-Pesa PIN prompt</strong> straight to your phone.
                </p>
                <p x-show="snapChannel === 'airtel'" x-cloak class="text-[10px] text-red-900 leading-snug">
                    Enter your Airtel Kenya number below — we will send an <strong>instant Airtel Money PIN prompt</strong> straight to your phone.
                </p>
            </div>
        @endif

        @if($showPhone)
            <div x-show="!(gw === 'paystack' && psChannel === 'card')" class="text-left">
                <label for="{{ $uid }}-phone" class="block text-[10px] font-bold text-slate-600 mb-0.5"
                       x-text="(gw === 'paystack' && psChannel === 'mpesa') || (gw === 'snapcashpay' && snapChannel === 'mpesa') ? 'Safaricom M-Pesa Number *' : ((gw === 'paystack' && psChannel === 'airtel') || (gw === 'snapcashpay' && snapChannel === 'airtel') ? 'Airtel Money Phone Number *' : (gw === 'mpesa' ? 'Safaricom M-Pesa Number *' : 'Mobile Number (for STK / Mobile Money)'))">
                    Mobile Number
                </label>
                <input id="{{ $uid }}-phone"
                       type="tel"
                       name="{{ $phoneFieldName }}"
                       value="{{ $defaultPhone }}"
                       :required="gw === 'mpesa' || gw === 'snapcashpay' || (gw === 'paystack' && (psChannel === 'mpesa' || psChannel === 'airtel'))"
                       :placeholder="(gw === 'paystack' && psChannel === 'airtel') || (gw === 'snapcashpay' && snapChannel === 'airtel') ? 'e.g. 0733123456 or 0100123456' : 'e.g. 0712345678 or 0112345678'"
                       class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white text-slate-900 focus:border-[#0b1325] focus:outline-none">
            </div>
        @endif
    </div>
@endif
