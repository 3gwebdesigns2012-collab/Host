{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Verify Your Account — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('meta_robots', 'noindex, nofollow')

@section('content')
@php
    $activeChannel = $latestCode?->primary_channel ?? ($phoneOtpEnabled ? 'sms' : 'email');
    $fallbackReason = $latestCode?->fallback_reason ?? null;
    $initialMsg = session('status') ?: session('success') ?: ($deliveryMessage ?? 'Enter the 6-digit verification code sent to your phone or email.');
@endphp
<section class="max-w-lg mx-auto px-4 py-14" x-data="{
    digits: ['', '', '', '', '', ''],
    submitting: false,
    resending: false,
    switching: false,
    channel: @js($activeChannel),
    error: @js($errors->first('code') ?: ''),
    status: @js($initialMsg),
    cooldown: 0,
    get code() { return this.digits.join(''); },
    init() {
        this.$nextTick(() => { if (this.$refs.d0) this.$refs.d0.focus(); });
    },
    onInput(idx, e) {
        const val = (e.target.value || '').replace(/\D/g, '');
        if (val.length > 1) {
            this.fillFromString(val);
            return;
        }
        this.digits[idx] = val;
        if (val && idx < 5) {
            this.$refs['d' + (idx + 1)].focus();
        }
        if (this.code.length === 6) {
            this.submitOtp();
        }
    },
    onKeydown(idx, e) {
        if (e.key === 'Backspace' && !this.digits[idx] && idx > 0) {
            this.$refs['d' + (idx - 1)].focus();
        }
    },
    onPaste(e) {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text');
        this.fillFromString(text);
    },
    fillFromString(str) {
        const clean = (str || '').replace(/\D/g, '').slice(0, 6);
        for (let i = 0; i < 6; i++) this.digits[i] = clean[i] || '';
        const focusIdx = Math.min(clean.length, 5);
        if (this.$refs['d' + focusIdx]) this.$refs['d' + focusIdx].focus();
        if (clean.length === 6) this.submitOtp();
    },
    async submitOtp() {
        if (this.submitting || this.code.length !== 6) return;
        this.submitting = true;
        this.error = '';
        try {
            const res = await fetch('{{ route('verification.verify') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                },
                body: JSON.stringify({ code: this.code })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                this.status = data.message || 'Account verified! Redirecting to your dashboard...';
                window.location.href = data.redirect_url || '{{ route('dashboard') }}';
                return;
            }
            this.error = data.message || (data.errors && data.errors.code ? data.errors.code[0] : 'Invalid verification code. Please check your SMS or email and try again.');
            this.digits = ['', '', '', '', '', ''];
            this.$nextTick(() => this.$refs.d0.focus());
        } catch (err) {
            document.getElementById('otpHiddenInput').value = this.code;
            document.getElementById('otpFallbackForm').submit();
        } finally {
            this.submitting = false;
        }
    },
    async resendCode() {
        if (this.resending || this.cooldown > 0) return;
        this.resending = true;
        this.error = '';
        try {
            const res = await fetch('{{ route('verification.resend') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                },
                body: JSON.stringify({ channel: this.channel })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                if (data.channel) this.channel = data.channel;
                this.status = data.message || 'A fresh 6-digit code was sent!';
                this.cooldown = 45;
                const timer = setInterval(() => {
                    this.cooldown--;
                    if (this.cooldown <= 0) clearInterval(timer);
                }, 1000);
            } else {
                this.error = data.message || 'Unable to resend code right now.';
            }
        } catch (e) {
            this.error = 'Network error resending code.';
        } finally {
            this.resending = false;
        }
    },
    async switchTo(target) {
        if (this.switching) return;
        this.switching = true;
        this.error = '';
        try {
            const res = await fetch('{{ route('verification.switch') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                },
                body: JSON.stringify({ channel: target })
            });
            const data = await res.json();
            if (res.ok && data.success) {
                this.channel = data.channel || target;
                this.status = data.message;
            } else {
                this.error = data.message || 'Could not switch verification channel.';
            }
        } catch (e) {
            this.error = 'Network error switching verification channel.';
        } finally {
            this.switching = false;
        }
    }
}">
    <div class="bg-white rounded-2xl shadow-lg border border-slate-200 overflow-hidden">
        <div class="h-1.5 kenya-gradient-border"></div>
        <div class="p-6 sm:p-9 text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center text-2xl mb-4">🔐</div>
            <h1 class="text-2xl font-extrabold text-slate-900">Verify Your Account</h1>

            <div class="mt-2 inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-extrabold border"
                 :class="channel === 'sms' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-sky-50 text-sky-800 border-sky-200'">
                <span x-text="channel === 'sms' ? '📱 Active Channel: Phone SMS OTP (Priority)' : '📧 Active Channel: Email OTP'"></span>
            </div>

            @if(in_array($fallbackReason, ['insufficient_sms_balance', 'sms_balance_unavailable'], true))
                <div class="mt-3 bg-amber-50 border border-amber-200 text-amber-900 text-xs font-semibold px-3.5 py-2 rounded-xl">
                    SMS gateway balance is unavailable — automatically switched to <strong>Email OTP</strong>.
                </div>
            @endif

            <p class="text-sm text-slate-600 mt-3 leading-relaxed" x-text="status"></p>

            @php
                $rawEmail = (string) ($user->email ?? auth()->user()->email ?? '');
                [$emUser, $emDomain] = array_pad(explode('@', $rawEmail, 2), 2, '');
                $displayEmail = $maskedEmail ?? (substr($emUser, 0, 2).str_repeat('•', max(2, strlen($emUser) - 2)).($emDomain ? '@'.$emDomain : ''));
                $rawPhone = (string) ($user->phone ?? auth()->user()->phone ?? '');
                $displayPhone = $maskedPhone ?? ($rawPhone !== '' ? substr($rawPhone, 0, 4).'••••'.substr($rawPhone, -3) : '');
            @endphp
            <div class="mt-4 bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs text-slate-700 flex flex-col sm:flex-row items-center justify-center gap-2 sm:gap-4">
                @if($displayPhone && ($phoneOtpEnabled ?? true))
                    <span :class="channel === 'sms' ? 'text-emerald-700 font-bold' : ''">📱 {{ $displayPhone }}</span>
                @endif
                @if($displayPhone && ($phoneOtpEnabled ?? true) && ($emailOtpEnabled ?? true))
                    <span class="hidden sm:inline text-slate-300">|</span>
                @endif
                @if($emailOtpEnabled ?? true)
                    <span :class="channel === 'email' ? 'text-sky-700 font-bold' : ''">📧 {{ $displayEmail }}</span>
                @endif
            </div>

            <div x-show="error" x-cloak class="mt-4 bg-red-50 border border-red-200 text-red-800 text-xs font-bold px-3.5 py-2.5 rounded-xl" x-text="error"></div>

            <form id="otpFallbackForm" method="POST" action="{{ route('verification.verify', [], false) }}" @submit.prevent="submitOtp()" class="mt-6">
                @csrf
                <input type="hidden" name="code" id="otpHiddenInput" :value="code">
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-3">Enter 6-Digit Verification Code</label>
                <div class="flex items-center justify-center gap-2 sm:gap-3" @paste="onPaste($event)">
                    @for($i = 0; $i < 6; $i++)
                        <input
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            maxlength="6"
                            x-ref="d{{ $i }}"
                            :value="digits[{{ $i }}]"
                            @input="onInput({{ $i }}, $event)"
                            @keydown="onKeydown({{ $i }}, $event)"
                            aria-label="Digit {{ $i + 1 }}"
                            class="w-11 h-14 sm:w-12 sm:h-16 text-center text-2xl font-black text-slate-900 bg-slate-50 border-2 border-slate-300 rounded-xl focus:border-[#dc2626] focus:bg-white focus:outline-none transition"
                        >
                    @endfor
                </div>

                <button type="submit" :disabled="submitting || code.length !== 6"
                        class="mt-6 w-full min-h-[46px] bg-[#dc2626] hover:bg-[#b91c1c] disabled:opacity-50 text-white font-extrabold py-3.5 rounded-xl shadow transition text-sm">
                    <span x-text="submitting ? 'Verifying & opening dashboard...' : 'Verify Account & Continue →'"></span>
                </button>
            </form>

            <!-- Instant Channel Switcher (Phone SMS <-> Email OTP) -->
            @if(($emailOtpEnabled ?? true) || ($phoneOtpEnabled ?? true))
                <div class="mt-5 p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                    <p class="text-[11px] font-semibold text-slate-600" x-text="channel === 'sms' ? 'Didn\'t receive the SMS on your phone?' : 'Prefer verifying by phone SMS instead?'"></p>
                    <div class="flex flex-wrap items-center justify-center gap-2">
                        @if($emailOtpEnabled ?? true)
                            <button type="button" x-show="channel === 'sms'" @click="switchTo('email')" :disabled="switching"
                                    class="min-h-[40px] px-4 py-2 rounded-lg bg-[#0b1325] hover:bg-slate-800 text-white text-xs font-bold transition disabled:opacity-50">
                                <span x-text="switching ? 'Sending Email OTP...' : '📧 Switch to Email OTP'"></span>
                            </button>
                        @endif
                        @if(($phoneOtpEnabled ?? true) && $displayPhone)
                            <button type="button" x-show="channel === 'email'" x-cloak @click="switchTo('sms')" :disabled="switching"
                                    class="min-h-[40px] px-4 py-2 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold transition disabled:opacity-50">
                                <span x-text="switching ? 'Checking SMS balance...' : '📱 Switch to Phone SMS OTP'"></span>
                            </button>
                        @endif
                    </div>
                </div>
            @endif

            <div class="mt-5 pt-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
                <span class="text-slate-500">Valid for <strong>{{ \App\Models\Setting::getValue('security.otp_expiry_minutes', 15) }} min</strong>.</span>
                <button type="button" @click="resendCode()" :disabled="resending || cooldown > 0"
                        class="min-h-[36px] font-bold text-[#dc2626] hover:underline disabled:text-slate-400">
                    <span x-show="cooldown === 0" x-text="resending ? 'Sending...' : 'Resend 6-digit code'"></span>
                    <span x-show="cooldown > 0" x-cloak x-text="'Resend in ' + cooldown + 's'"></span>
                </button>
            </div>
        </div>
    </div>
</section>
@endsection
