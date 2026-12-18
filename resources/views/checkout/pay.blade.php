{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Secure Card Checkout — ' . $tx->reference)
@section('meta_robots', 'noindex, nofollow')
@section('content')
@php
    $meta = (array) ($tx->metadata_json ?? []);
    $brandSite = \App\Support\BrandingConfig::site();
    $brandName = (string) ($brandSite['trade_name'] ?? config('app.name', 'Remitova'));
    $siteHost = request()->getHost() ?: \App\Support\SiteUrl::host();
    $pkgName = (string) ($meta['package_name'] ?? ucwords(str_replace('_', ' ', (string) $tx->purpose)));
    $purposeLabel = match ((string) $tx->purpose) {
        'subscription' => 'Service Package',
        'addon_domain' => 'Domain & DNS Service',
        'professional_package' => 'Digital Services Partner Package',
        'featured_listing' => 'Service Promotion',
        'inspection' => 'Technical Service',
        default => ucwords(str_replace('_', ' ', (string) $tx->purpose)),
    };
    $fullPrice = isset($meta['full_price_kes']) ? (float) $meta['full_price_kes'] : null;
    $creditKes = isset($meta['proration_credit_kes']) ? (float) $meta['proration_credit_kes'] : 0.0;
    $feeAmount = (float) ($tx->fee_amount ?? 0);
    $psChannel = strtolower((string) ($meta['paystack_channel'] ?? 'card'));
    $channelBadge = $psChannel === 'card' ? 'Visa / Mastercard' : 'Card & Instant Checkout';
    $returnRoute = match ((string) $tx->purpose) {
        'addon_domain' => url('/domains'),
        'professional_package' => url('/packages'),
        'remitova_invoice' => url('/invoices'),
        default => url('/packages'),
    };
    $returnLabel = $tx->purpose === 'remitova_invoice' ? 'Back to invoice' : 'Back to packages and services';
    $callbackUrl = route('checkout.callback', ['gateway' => 'paystack', 'reference' => $tx->reference]);
    $verifyUrl = route('checkout.status.verify', $tx->reference);
    $statusUrl = route('checkout.status', $tx->reference);
    $hostedActionUrl = route('checkout.pay.hosted', $tx->reference);
    $resolvedCardMode = in_array((string) ($cardMode ?? 'embedded'), ['embedded', 'popup'], true)
        ? (string) $cardMode
        : 'embedded';
    $customerName = (string) ($tx->payer_name ?: ($tx->user?->name ?? 'Customer'));
    $customerEmail = (string) ($tx->payer_email ?: ($tx->user?->email ?? ''));
    $checkoutJsConfig = [
        'accessCode' => $accessCode,
        'hostedFallbackUrl' => $hostedFallbackUrl,
        'hostedActionUrl' => $hostedActionUrl,
        'cardMode' => $resolvedCardMode,
        'reference' => (string) $tx->reference,
        'callbackUrl' => $callbackUrl,
        'verifyUrl' => $verifyUrl,
        'statusUrl' => $statusUrl,
        'csrfToken' => csrf_token(),
        'inlineScriptUrl' => 'https://js.paystack.co/v2/inline.js',
    ];
@endphp

<style>
    /* Keep Paystack's translucent backdrop iframe mounted for InlineJS internal callbacks without dimming the site (embedded mode only) */
    body.kad-paystack-embedded iframe[id^="inline-background-"] {
        opacity: 0 !important;
        visibility: hidden !important;
        pointer-events: none !important;
        width: 0 !important;
        height: 0 !important;
        left: -9999px !important;
        top: -9999px !important;
    }

    /* Dock Paystack's official checkout iframe seamlessly inside the branded {{ \App\Support\BrandingConfig::site()['trade_name'] }} panel */
    #paystack-embed-slot iframe.kad-paystack-inline-frame {
        position: relative !important;
        inset: auto !important;
        left: auto !important;
        top: auto !important;
        width: 100% !important;
        height: 680px !important;
        min-height: 620px !important;
        max-width: 100% !important;
        overflow: auto !important;
        z-index: 10 !important;
        border: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        background: transparent !important;
        border-radius: 0.75rem !important;
        display: block;
    }

    /* Optional CSS-only Full View toggle (zero iframe reload — preserves typed card & 3DS inputs) */
    body.kad-paystack-expanded {
        overflow: hidden !important;
    }

    body.kad-paystack-expanded #paystack-embed-slot iframe.kad-paystack-inline-frame {
        position: fixed !important;
        left: 0 !important;
        top: 0 !important;
        width: 100vw !important;
        height: 100vh !important;
        height: 100dvh !important;
        min-height: 100vh !important;
        z-index: 99990 !important;
        border-radius: 0 !important;
        background: rgba(11, 19, 37, 0.78) !important;
    }

    @media (max-width: 640px) {
        #paystack-embed-slot iframe.kad-paystack-inline-frame {
            height: 700px !important;
            min-height: 640px !important;
            border-radius: 0.5rem !important;
        }
    }
</style>

<script>
    window.kadPaystackCardCheckout = function (cfg) {
        return {
            accessCode: cfg.accessCode || '',
            hostedFallbackUrl: cfg.hostedFallbackUrl || '',
            hostedActionUrl: cfg.hostedActionUrl || '',
            cardMode: cfg.cardMode === 'popup' ? 'popup' : 'embedded',
            reference: cfg.reference || '',
            callbackUrl: cfg.callbackUrl || '',
            verifyUrl: cfg.verifyUrl || '',
            statusUrl: cfg.statusUrl || '',
            csrfToken: cfg.csrfToken || '',
            inlineScriptUrl: cfg.inlineScriptUrl || 'https://js.paystack.co/v2/inline.js',
            state: cfg.cardMode === 'popup' ? 'prompt' : 'loading', // prompt | direct_recommended | loading | ready | cancelled | verifying | fallback
            isMobile: false,
            expanded: false,
            slowLoad: false,
            threeDsHint: false,
            threeDsError: false,
            threeDsNote: '',
            checkingStatus: false,
            lastVerifyCheckAt: 0,
            errorMessage: '',
            verifyNote: 'Authorizing and verifying your payment securely…',
            popup: null,
            mountGen: 0,
            slowTimer: null,
            loadTimer: null,
            lastAwayAt: 0,
            _onMessage: null,
            _onBlur: null,
            _onFocus: null,
            _onVisibility: null,

            detectMobileBrowser() {
                try {
                    const coarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
                    const narrow = window.matchMedia && window.matchMedia('(max-width: 768px)').matches;
                    const ua = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini|Mobile/i.test(navigator.userAgent || '');
                    return Boolean(coarse || ua || (narrow && ('ontouchstart' in window)));
                } catch (e) {
                    return false;
                }
            },

            sanitizeNote(raw, fallback) {
                const text = String(raw || '').trim();
                if (!text || text.length > 220 || /(_test_|sk_|pk_|secret_key)/i.test(text)) {
                    return fallback;
                }
                return text;
            },

            async checkServerStatus(manual) {
                if (!this.verifyUrl || this.state === 'verifying' || this.checkingStatus) return;
                const now = Date.now();
                if (!manual && (now - this.lastVerifyCheckAt) < 4000) return;
                this.lastVerifyCheckAt = now;
                this.checkingStatus = true;

                try {
                    const r = await fetch(this.verifyUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': this.csrfToken,
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    if (r.ok) {
                        const j = await r.json();
                        if (j.status === 'success') {
                            this.clearTimers();
                            this.toggleExpand(false);
                            this.threeDsHint = false;
                            this.threeDsError = false;
                            this.state = 'verifying';
                            this.verifyNote = 'Payment confirmed! Updating your receipt and service status…';
                            window.location.assign(this.callbackUrl || this.statusUrl);
                            return;
                        }
                        if (j.status === 'failed') {
                            this.threeDsHint = true;
                            this.threeDsError = true;
                            const fallback = 'Your card bank did not complete verification inside the embedded frame. Use Same-Tab Bank 3D Secure below to try again with a fresh session.';
                            this.threeDsNote = this.sanitizeNote(j.message, fallback);
                        } else if (manual) {
                            this.threeDsHint = true;
                            this.threeDsNote = this.sanitizeNote(
                                j.message,
                                'No confirmed charge yet. If the bank verification popup closed before showing the OTP box, tap Same-Tab Bank 3D Secure below.'
                            );
                        }
                    }
                } catch (e) {} finally {
                    this.checkingStatus = false;
                }
            },

            init() {
                this.isMobile = this.detectMobileBrowser();

                window.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' && this.expanded) {
                        this.toggleExpand(false);
                    }
                });

                // Listen for Paystack checkout & 3DS frame messages so any error/decline immediately
                // raises the Same-Tab Bank 3D Secure recovery box right above the card form.
                this._onMessage = (e) => {
                    if (e.origin !== 'https://checkout.paystack.com' && e.origin !== 'https://standard.paystack.co') return;
                    let payload = e.data;
                    if (typeof payload === 'string') {
                        try {
                            payload = JSON.parse(payload);
                        } catch (err) {
                            if (/(error|fail|decline)/i.test(payload)) {
                                this.threeDsHint = true;
                                this.threeDsError = true;
                            }
                            return;
                        }
                    }
                    if (!payload || typeof payload !== 'object') return;
                    const evt = String(payload.event || payload.type || '').toLowerCase();
                    const d = (payload.data && typeof payload.data === 'object') ? payload.data : {};
                    const st = String(d.status || payload.status || '').toLowerCase();
                    if (/(error|fail|decline|timeout|abort|reject)/i.test(evt) || st === 'failed' || d.type === 'error') {
                        const rawMsg = String(d.message || d.gateway_response || payload.message || '').trim();
                        this.threeDsHint = true;
                        this.threeDsError = true;
                        this.threeDsNote = this.sanitizeNote(
                            rawMsg,
                            'Card verification could not complete inside the embedded frame. Tap Same-Tab Bank 3D Secure below to authenticate directly with your bank (no popup window).'
                        );
                        setTimeout(() => this.checkServerStatus(false), 900);
                    }
                };
                window.addEventListener('message', this._onMessage);

                const markAway = () => {
                    if (this.state === 'ready') {
                        this.lastAwayAt = Date.now();
                    }
                };
                const markReturned = () => {
                    if (this.state !== 'ready' || this.lastAwayAt <= 0) return;
                    const elapsed = Date.now() - this.lastAwayAt;
                    this.lastAwayAt = 0;
                    if (elapsed >= 100 && elapsed <= 6000) {
                        this.threeDsHint = true;
                    }
                    if (elapsed >= 250) {
                        setTimeout(() => this.checkServerStatus(false), 1200);
                    }
                };

                this._onBlur = markAway;
                this._onFocus = markReturned;
                this._onVisibility = () => {
                    if (document.hidden) {
                        markAway();
                    } else {
                        markReturned();
                    }
                };
                window.addEventListener('blur', this._onBlur);
                window.addEventListener('focus', this._onFocus);
                document.addEventListener('visibilitychange', this._onVisibility);

                window.addEventListener('beforeunload', () => {
                    this.clearTimers();
                    document.body.classList.remove('kad-paystack-expanded', 'kad-paystack-embedded');
                });

                if (this.cardMode === 'popup') {
                    // Preload InlineJS silently so the customer's click opens Paystack synchronously with a fresh user gesture.
                    this.ensureInlineScript().catch(() => {});
                } else if (this.isMobile && this.hostedActionUrl) {
                    // Mobile browsers (Android Chrome, iOS Safari, Samsung Internet) frequently close or block
                    // cross-origin 3D Secure bank popups spawned inside iframes. Default mobile users to the
                    // first-party Same-Tab Bank OTP page while keeping a 1-tap toggle for the embedded form.
                    this.state = 'direct_recommended';
                    this.ensureInlineScript().catch(() => {});
                } else {
                    this.mountFrame(true);
                }
            },

            configureIframeForThreeDs(iframe) {
                if (!iframe) return;
                // Permit payment credentials, SMS WebOTP autofill, passkeys/biometrics, clipboard and fullscreen for bank 3DS frames.
                iframe.setAttribute('allow', 'payment *; otp-credentials *; publickey-credentials-get *; clipboard-read; clipboard-write; fullscreen *');
                iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
                iframe.setAttribute('allowpaymentrequest', 'true');
                iframe.setAttribute('title', 'Secure Visa and Mastercard Payment Form');
            },

            clearTimers() {
                if (this.slowTimer) {
                    clearTimeout(this.slowTimer);
                    this.slowTimer = null;
                }
                if (this.loadTimer) {
                    clearTimeout(this.loadTimer);
                    this.loadTimer = null;
                }
            },

            cleanupPopup() {
                if (this.popup) {
                    try {
                        if (this.popup.checkoutIframe && this.popup.checkoutIframe.parentNode) {
                            this.popup.checkoutIframe.parentNode.removeChild(this.popup.checkoutIframe);
                        }
                        if (this.popup.backgroundIframe && this.popup.backgroundIframe.parentNode) {
                            this.popup.backgroundIframe.parentNode.removeChild(this.popup.backgroundIframe);
                        }
                    } catch (e) {}
                    this.popup = null;
                }
                document.body.classList.remove('kad-paystack-embedded');
                const slot = this.$refs.embedSlot;
                if (slot) {
                    slot.innerHTML = '';
                }
            },

            ensureInlineScript() {
                if (typeof window.PaystackPop === 'function') {
                    return Promise.resolve(true);
                }
                return new Promise((resolve, reject) => {
                    const existing = document.querySelector('script[data-kad-paystack-inline="1"]');
                    if (existing) {
                        if (existing.dataset.loaded === '1' && typeof window.PaystackPop === 'function') {
                            resolve(true);
                            return;
                        }
                        if (existing.dataset.failed === '1') {
                            existing.remove();
                        } else {
                            existing.addEventListener('load', () => resolve(true), { once: true });
                            existing.addEventListener('error', () => reject(new Error('Blocked or unreachable')), { once: true });
                            return;
                        }
                    }
                    const s = document.createElement('script');
                    s.src = this.inlineScriptUrl;
                    s.async = true;
                    s.dataset.kadPaystackInline = '1';
                    s.addEventListener('load', () => {
                        s.dataset.loaded = '1';
                        if (typeof window.PaystackPop === 'function') {
                            resolve(true);
                        } else {
                            reject(new Error('Paystack InlineJS did not initialize.'));
                        }
                    }, { once: true });
                    s.addEventListener('error', () => {
                        s.dataset.failed = '1';
                        reject(new Error('Your browser or an ad-blocker prevented the secure Paystack card widget from loading.'));
                    }, { once: true });
                    document.head.appendChild(s);
                });
            },

            toggleExpand(forceVal) {
                const next = typeof forceVal === 'boolean' ? forceVal : !this.expanded;
                this.expanded = next;
                document.body.classList.toggle('kad-paystack-expanded', next);
            },

            async openNativeOverlay() {
                this.clearTimers();
                this.toggleExpand(false);
                const gen = ++this.mountGen;

                if (!this.accessCode) {
                    this.state = 'fallback';
                    this.errorMessage = 'Card session token was not returned by Paystack. Use the direct 3D Secure button below to finish payment.';
                    return;
                }

                this.state = 'loading';
                this.slowLoad = false;
                this.errorMessage = '';

                if (typeof window.PaystackPop !== 'function') {
                    try {
                        await this.ensureInlineScript();
                    } catch (err) {
                        if (gen !== this.mountGen) return;
                        this.state = 'fallback';
                        this.errorMessage = (err && err.message) ? String(err.message) : 'Could not load the secure card widget.';
                        return;
                    }
                }

                if (gen !== this.mountGen) return;

                this.cleanupPopup();
                try {
                    const instance = new window.PaystackPop();
                    this.configureIframeForThreeDs(instance.checkoutIframe);
                    this.popup = instance;
                    this.attachResumeTransaction(gen);
                } catch (err) {
                    this.state = 'fallback';
                    this.errorMessage = 'Unable to open the secure card overlay in this browser.';
                }
            },

            async mountFrame(forceFresh) {
                if (this.cardMode === 'popup') {
                    return this.openNativeOverlay();
                }

                this.clearTimers();
                this.toggleExpand(false);
                const gen = ++this.mountGen;

                if (!this.accessCode) {
                    this.state = 'fallback';
                    this.errorMessage = 'Embedded card session token was not returned by Paystack. Use the secure button below to finish payment.';
                    return;
                }

                this.state = 'loading';
                this.slowLoad = false;
                this.errorMessage = '';
                await this.$nextTick();

                try {
                    await this.ensureInlineScript();
                } catch (err) {
                    if (gen !== this.mountGen) return;
                    this.state = 'fallback';
                    this.errorMessage = (err && err.message) ? String(err.message) : 'Could not load the embedded card widget.';
                    return;
                }

                if (gen !== this.mountGen) return;

                if (forceFresh || !this.popup) {
                    this.cleanupPopup();
                    try {
                        const instance = new window.PaystackPop();
                        document.body.classList.add('kad-paystack-embedded');
                        const slot = this.$refs.embedSlot;
                        if (instance.checkoutIframe && slot) {
                            instance.checkoutIframe.classList.add('kad-paystack-inline-frame');
                            this.configureIframeForThreeDs(instance.checkoutIframe);
                            slot.innerHTML = '';
                            slot.appendChild(instance.checkoutIframe);
                        }
                        this.popup = instance;
                    } catch (err) {
                        this.state = 'fallback';
                        this.errorMessage = 'Unable to mount the embedded card frame in this browser.';
                        return;
                    }
                }

                this.attachResumeTransaction(gen);
            },

            attachResumeTransaction(gen) {
                this.slowTimer = setTimeout(() => {
                    if (gen === this.mountGen && this.state === 'loading') {
                        this.slowLoad = true;
                    }
                }, 6000);

                this.loadTimer = setTimeout(() => {
                    if (gen === this.mountGen && this.state === 'loading') {
                        this.slowLoad = true;
                        this.errorMessage = 'Still connecting to Paystack’s secure card vault. You may keep waiting on slower connections, click Reload, or use the direct bank 3DS button below.';
                    }
                }, 15000);

                try {
                    this.popup.resumeTransaction(this.accessCode, {
                        onLoad: () => {
                            if (gen !== this.mountGen) return;
                            this.clearTimers();
                            this.slowLoad = false;
                            this.errorMessage = '';
                            this.state = 'ready';
                        },
                        onSuccess: (res) => {
                            if (gen !== this.mountGen) return;
                            this.handleSuccess(res);
                        },
                        onCancel: () => {
                            if (gen !== this.mountGen || this.state === 'verifying') return;
                            this.clearTimers();
                            this.toggleExpand(false);
                            this.state = 'cancelled';
                        },
                        onError: (err) => {
                            if (gen !== this.mountGen || this.state === 'verifying') return;
                            this.clearTimers();
                            this.toggleExpand(false);
                            this.threeDsHint = true;
                            this.state = 'fallback';
                            this.errorMessage = (err && err.message)
                                ? String(err.message)
                                : 'Could not initialize the embedded card session. Please reload or continue via direct bank 3D Secure verification.';
                        },
                    });
                } catch (err) {
                    if (gen !== this.mountGen) return;
                    this.clearTimers();
                    this.state = 'fallback';
                    this.errorMessage = (err && err.message) ? String(err.message) : 'Failed to start embedded card checkout.';
                }
            },

            async handleSuccess(res) {
                this.clearTimers();
                this.toggleExpand(false);
                this.state = 'verifying';
                this.verifyNote = 'Payment authorized! Confirming your transaction securely…';

                // Always verify server-side — never activate solely on client callback.
                for (let attempt = 0; attempt < 2; attempt++) {
                    try {
                        const r = await fetch(this.verifyUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': this.csrfToken,
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });
                        if (r.ok) {
                            const j = await r.json();
                            if (j.status === 'success' || j.status === 'failed') {
                                break;
                            }
                        }
                    } catch (e) {}
                    if (attempt === 0) {
                        this.verifyNote = 'Finalizing confirmation with your card bank…';
                        await new Promise((resolve) => setTimeout(resolve, 1500));
                    }
                }

                window.location.assign(this.callbackUrl || this.statusUrl);
            },
        };
    };
</script>

<section class="max-w-6xl mx-auto px-4 sm:px-6 pt-6 pb-24 sm:pt-10 lg:pb-10"
         x-data="kadPaystackCardCheckout({{ \Illuminate\Support\Js::from($checkoutJsConfig) }})">

    {{-- Top Navigation / Domain Trust Strip --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5 text-xs">
        <a href="{{ $returnRoute }}"
           class="inline-flex items-center gap-1.5 font-bold text-slate-600 hover:text-[#0b1325] transition">
            <span>←</span>
            <span>{{ $returnLabel }}</span>
        </a>
        <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-900 font-semibold">
            <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
            <span>On-site checkout: <strong class="font-mono">{{ $siteHost }}</strong></span>
            <span class="hidden sm:inline text-emerald-700">&bull; PCI-DSS Level 1</span>
        </div>
    </div>

    {{-- Branded Navy Header Banner --}}
    <div class="bg-[#0b1325] text-white rounded-3xl shadow-lg overflow-hidden mb-6 border border-slate-800">
        <div class="kenya-gradient-border h-1.5 w-full"></div>
        <div class="px-6 py-5 sm:px-8 sm:py-6 flex flex-wrap items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[11px] uppercase tracking-wider text-slate-300 font-extrabold">🔒 {{ $brandName }} &bull; Secure Card Checkout</span>
                </div>
                <h1 class="text-xl sm:text-2xl font-black tracking-tight">{{ $pkgName }}</h1>
                <p class="text-xs text-slate-300">Complete your payment right here without leaving {{ $siteHost }}.</p>
            </div>
            <div class="text-left sm:text-right bg-white/5 border border-white/10 rounded-2xl px-4 py-3">
                <div class="text-[10px] uppercase tracking-wider text-slate-300 font-bold">Total Amount Due</div>
                <div class="text-2xl sm:text-3xl font-black text-white mt-0.5">
                    {{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }}
                </div>
                @if($creditKes > 0 && $fullPrice)
                    <div class="text-[10px] text-emerald-300 font-semibold mt-0.5">
                        Includes {{ $tx->currency }} {{ number_format($creditKes, 2) }} account credit
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Floating Exit Full View Button (only visible when expanded) --}}
    <button type="button"
            x-show="expanded"
            x-cloak
            @click="toggleExpand(false)"
            class="fixed top-3 right-3 z-[100000] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-white text-[#0b1325] border border-slate-300 shadow-xl text-xs font-extrabold hover:bg-slate-100 transition">
        <span>✕</span>
        <span>Back to Page View</span>
    </button>

    {{-- Flash Messages --}}
    @foreach(['success' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'error' => 'bg-rose-50 border-rose-200 text-rose-800', 'info' => 'bg-sky-50 border-sky-200 text-sky-900'] as $k => $cls)
        @if(session($k))
            <div class="mb-5 rounded-2xl border px-4 py-3 text-xs font-semibold {{ $cls }}">{{ session($k) }}</div>
        @endif
    @endforeach

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Left / Primary Column: Embedded Paystack Card Frame --}}
        <div class="lg:col-span-7 bg-white rounded-3xl border border-slate-200 shadow-md">
            {{-- Panel Toolbar --}}
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 rounded-t-3xl bg-slate-50/80">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-xl bg-[#0b1325] text-white text-sm">💳</span>
                    <div>
                        <h2 class="text-sm font-black text-[#0b1325] leading-tight">Enter Card Details</h2>
                        <div class="flex flex-wrap items-center gap-1.5 mt-0.5 text-[10px] font-bold">
                            <span class="px-1.5 py-0.5 rounded bg-blue-950 text-white tracking-wider">VISA</span>
                            <span class="px-1.5 py-0.5 rounded bg-red-600 text-white">Mastercard</span>
                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-900">3D Secure</span>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-bold">
                    <form method="POST" action="{{ $hostedActionUrl }}" class="inline">
                        @csrf
                        <input type="hidden" name="fresh" :value="threeDsHint || threeDsError ? '1' : '0'">
                        <button type="submit"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-red-200 bg-red-50 text-[#b91c1c] hover:bg-[#dc2626] hover:text-white hover:border-[#dc2626] transition"
                                title="Enter card &amp; bank 3D Secure verification code in the same tab (no flashing popup)">
                            <span>🔐</span>
                            <span>Same-Tab 3DS →</span>
                        </button>
                    </form>
                    <button type="button"
                            x-show="state === 'ready'"
                            x-cloak
                            @click="toggleExpand()"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 hover:border-[#0b1325] hover:text-[#0b1325] transition"
                            title="Expand for extra room during bank 3D Secure verification">
                        <span x-text="expanded ? '✕' : '⛶'">⛶</span>
                        <span x-text="expanded ? 'Exit Full View' : 'Full View'">Full View</span>
                    </button>
                    <button type="button"
                            x-show="state === 'ready' || state === 'loading'"
                            x-cloak
                            @click="mountFrame(true)"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 hover:border-[#0b1325] hover:text-[#0b1325] transition">
                        <span>↻</span>
                        <span>Reload</span>
                    </button>
                </div>
            </div>

            {{-- Embedded Frame Area (no transform/filter on ancestors so CSS Full View escapes cleanly) --}}
            <div class="relative p-2 sm:p-4 bg-gradient-to-b from-slate-50 to-white min-h-[540px] sm:min-h-[640px]">
                {{-- Always-visible compact Bank 3DS Same-Tab Strip right ABOVE the embedded card form (PC & desktop users never need to scroll 700px down) --}}
                <div x-show="cardMode === 'embedded' && state === 'ready' && !threeDsHint"
                     x-cloak
                     class="mb-3 rounded-xl border border-sky-200 bg-sky-50/90 px-3.5 py-2.5 text-[11px] text-sky-950 flex flex-wrap items-center justify-between gap-2 relative z-20">
                    <p class="leading-snug">
                        <strong>🔐 Does your card use a bank OTP / SMS code?</strong> If the bank popup flashes or shows an error, pay in the <strong>same tab (no popup)</strong>.
                    </p>
                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        <form method="POST" action="{{ $hostedActionUrl }}" class="inline">
                            @csrf
                            <input type="hidden" name="fresh" value="0">
                            <button type="submit"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold transition">
                                Same-Tab Bank 3DS →
                            </button>
                        </form>
                        <button type="button"
                                @click="openNativeOverlay()"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-sky-300 bg-white hover:bg-sky-100 text-sky-950 font-bold transition"
                                title="Open Paystack's official un-reparented full-screen sheet">
                            Overlay Mode
                        </button>
                    </div>
                </div>

                {{-- Reactive 3D Secure Bank Verification Recovery Banner right ABOVE the card form (auto-disappears once verified!) --}}
                <div x-show="threeDsHint && (state === 'ready' || state === 'cancelled' || state === 'direct_recommended')"
                     x-cloak
                     :class="threeDsError ? 'border-rose-400 bg-rose-50 text-rose-950' : 'border-amber-400 bg-amber-50 text-amber-950'"
                     class="mb-3 rounded-2xl border-2 px-4 py-3.5 text-xs space-y-2.5 shadow-sm relative z-20">
                    <div class="flex items-start justify-between gap-2">
                        <div class="space-y-1">
                            <p class="font-extrabold" x-text="threeDsError ? '⚠️ Bank verification could not finish inside the embedded frame' : '🔐 Bank verification popup flashed or closed before OTP?'"></p>
                            <p class="text-[11px] leading-relaxed opacity-95" x-text="threeDsNote || 'Your browser or bank blocked the cross-site 3D Secure popup inside the embedded frame. Use Same-Tab Bank 3D Secure below to enter your card and bank verification code directly in one tab — no popup window needed (returns straight back here once paid).'"></p>
                        </div>
                        <button type="button" @click="threeDsHint = false; threeDsError = false" class="font-bold text-sm leading-none px-1 opacity-75 hover:opacity-100" aria-label="Dismiss notice">✕</button>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 pt-0.5">
                        <form method="POST" action="{{ $hostedActionUrl }}" class="inline">
                            @csrf
                            <input type="hidden" name="fresh" value="1">
                            <button type="submit"
                                    class="inline-flex items-center justify-center min-h-[38px] px-4 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold shadow-sm transition">
                                Continue via Same-Tab Bank 3DS →
                            </button>
                        </form>
                        <button type="button"
                                @click="checkServerStatus(true)"
                                :disabled="checkingStatus"
                                class="inline-flex items-center justify-center min-h-[38px] px-3 rounded-xl border border-current/25 bg-white hover:bg-slate-50 text-slate-900 font-bold transition disabled:opacity-60">
                            <span x-text="checkingStatus ? 'Checking…' : '✓ I Approved — Verify Now'">✓ I Approved — Verify Now</span>
                        </button>
                        <button type="button"
                                x-show="cardMode === 'embedded' && state === 'ready'"
                                @click="openNativeOverlay()"
                                class="inline-flex items-center justify-center min-h-[38px] px-3 rounded-xl border border-current/25 bg-white hover:bg-slate-50 text-slate-900 font-bold transition">
                            Try Full-Screen Overlay
                        </button>
                        <a href="{{ $returnRoute }}"
                           class="inline-flex items-center justify-center min-h-[38px] px-3 rounded-xl border border-current/20 bg-white hover:bg-slate-50 text-slate-900 font-bold transition">
                            Pay with M-Pesa / Airtel
                        </a>
                    </div>
                </div>

                {{-- Mobile-First Same-Tab Bank 3D Secure Panel (eliminates flashing/blocked 3DS popups on Android Chrome, iOS Safari & WebViews) --}}
                <div x-show="state === 'direct_recommended'"
                     x-cloak
                     class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-9 text-center max-w-md mx-auto mt-4 sm:mt-8 space-y-5 shadow-sm">
                    <div class="w-14 h-14 mx-auto rounded-2xl bg-[#0b1325] text-white flex items-center justify-center text-2xl shadow">🔐</div>
                    <div class="space-y-2">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-900 text-[10px] font-extrabold uppercase tracking-wide">
                            ✓ Zero Popup Blocking &bull; Same-Tab Bank OTP
                        </span>
                        <h3 class="text-lg font-black text-[#0b1325]">Enter Card &amp; Bank Verification Code</h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Mobile browsers block bank 3D Secure popups inside embedded frames. Tap below to enter your card and your bank’s SMS / app verification code on Paystack’s official full-screen page in <strong>this exact tab</strong> — you will return right back to <strong>{{ $siteHost }}</strong> automatically once approved.
                        </p>
                    </div>
                    <div class="space-y-2.5">
                        <form method="POST" action="{{ $hostedActionUrl }}">
                            @csrf
                            <input type="hidden" name="fresh" value="0">
                            <button type="submit"
                                    class="w-full inline-flex items-center justify-center min-h-[50px] px-5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-sm shadow-md transition">
                                🔐 Pay {{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }} with Card →
                            </button>
                        </form>
                        <button type="button"
                                @click="mountFrame(true)"
                                class="w-full inline-flex items-center justify-center min-h-[42px] px-4 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs transition">
                            Or load embedded card form right here
                        </button>
                        <a href="{{ $returnRoute }}"
                           class="inline-block text-[11px] font-bold text-slate-500 hover:text-[#0b1325] underline pt-1">
                            Switch to M-Pesa / Airtel Money
                        </a>
                    </div>
                </div>

                {{-- Native Full-Screen Inline Overlay Prompt (only used when Admin selects 'popup' mode) --}}
                <div x-show="state === 'prompt'"
                     x-cloak
                     class="rounded-2xl border border-slate-200 bg-white p-7 sm:p-10 text-center max-w-md mx-auto mt-10 space-y-5 shadow-sm">
                    <div class="w-14 h-14 mx-auto rounded-2xl bg-[#0b1325] text-white flex items-center justify-center text-2xl shadow">💳</div>
                    <div class="space-y-1.5">
                        <h3 class="text-lg font-black text-[#0b1325]">Ready for Secure Card Payment</h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Tap below to open the encrypted Visa &amp; Mastercard sheet right on <strong>{{ $siteHost }}</strong> with full-screen room for your bank’s 3D Secure verification.
                        </p>
                    </div>
                    <div class="space-y-2.5">
                        <button type="button"
                                @click="openNativeOverlay()"
                                class="w-full inline-flex items-center justify-center min-h-[48px] px-5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-sm shadow transition">
                            Pay {{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }} with Card →
                        </button>
                        <form method="POST" action="{{ $hostedActionUrl }}">
                            @csrf
                            <button type="submit"
                                    class="w-full inline-flex items-center justify-center min-h-[42px] px-4 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs transition">
                                Or Open Direct Bank 3DS Page ↗
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Slow-load notice banner (non-blocking, keeps iframe loading underneath) --}}
                <div x-show="state === 'loading' && slowLoad"
                     x-cloak
                     class="mx-2 sm:mx-0 mb-3 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950 space-y-2 relative z-20">
                    <p class="font-bold" x-text="errorMessage || 'Taking a few extra seconds to connect to Paystack’s secure card vault…'"></p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button"
                                @click="mountFrame(true)"
                                class="px-3 py-1.5 rounded-lg bg-[#0b1325] text-white font-bold hover:bg-slate-800 transition">
                            ↻ Retry Embedded Form
                        </button>
                        @if($hostedFallbackUrl)
                            <form method="POST" action="{{ $hostedActionUrl }}" class="inline">
                                @csrf
                                <button type="submit"
                                        class="px-3 py-1.5 rounded-lg bg-[#dc2626] text-white font-bold hover:bg-red-700 transition">
                                    Open Direct Bank 3DS Page →
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                {{-- Loading Skeleton --}}
                <div x-show="state === 'loading'"
                     class="rounded-2xl border border-slate-200 bg-white p-6 sm:p-8 space-y-5 max-w-md mx-auto mt-6 shadow-sm relative z-20">
                    <div class="flex items-center gap-3">
                        <svg class="w-5 h-5 animate-spin text-[#dc2626] shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <div>
                            <p class="text-sm font-extrabold text-[#0b1325]">Loading secure card form…</p>
                            <p class="text-[11px] text-slate-500">Connecting to encrypted PCI-DSS card vault</p>
                        </div>
                    </div>
                    <div class="space-y-3 animate-pulse">
                        <div>
                            <div class="h-3 w-24 bg-slate-200 rounded mb-1.5"></div>
                            <div class="h-11 w-full bg-slate-100 border border-slate-200 rounded-xl"></div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <div class="h-3 w-20 bg-slate-200 rounded mb-1.5"></div>
                                <div class="h-11 w-full bg-slate-100 border border-slate-200 rounded-xl"></div>
                            </div>
                            <div>
                                <div class="h-3 w-14 bg-slate-200 rounded mb-1.5"></div>
                                <div class="h-11 w-full bg-slate-100 border border-slate-200 rounded-xl"></div>
                            </div>
                        </div>
                        <div class="h-12 w-full bg-slate-200 rounded-xl mt-2"></div>
                    </div>
                </div>

                {{-- Cancelled / Closed Inline Panel --}}
                <div x-show="state === 'cancelled'"
                     x-cloak
                     class="rounded-2xl border border-slate-200 bg-white p-8 text-center max-w-md mx-auto mt-10 space-y-4 shadow-sm">
                    <div class="w-12 h-12 mx-auto rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center text-2xl">💳</div>
                    <div class="space-y-1">
                        <h3 class="text-base font-black text-[#0b1325]">Card form closed</h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            No payment was confirmed yet for reference <strong class="font-mono">{{ $tx->reference }}</strong>. You can re-open the form right here, finish via Direct Bank 3D Secure verification, or switch to M-Pesa / Airtel Money.
                        </p>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-center gap-2.5 pt-1 text-xs">
                        <button type="button"
                                @click="mountFrame(true)"
                                class="inline-flex items-center justify-center min-h-[42px] px-5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold shadow transition">
                            Re-open Card Form
                        </button>
                        <form method="POST" action="{{ $hostedActionUrl }}" class="inline">
                            @csrf
                            <input type="hidden" name="fresh" value="1">
                            <button type="submit"
                                    class="w-full inline-flex items-center justify-center min-h-[42px] px-4 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold shadow transition">
                                Direct Bank 3DS Page →
                            </button>
                        </form>
                    </div>
                    <a href="{{ $returnRoute }}"
                       class="inline-block text-[11px] font-bold text-slate-600 hover:text-[#0b1325] underline pt-1">
                        Switch to M-Pesa / Airtel Money
                    </a>
                </div>

                {{-- Verifying Server-Side Panel --}}
                <div x-show="state === 'verifying'"
                     x-cloak
                     class="rounded-2xl border border-emerald-200 bg-emerald-50 p-8 text-center max-w-md mx-auto mt-10 space-y-4 shadow-sm">
                    <div class="w-12 h-12 mx-auto rounded-full bg-emerald-600 text-white flex items-center justify-center">
                        <svg class="w-6 h-6 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                    </div>
                    <div class="space-y-1">
                        <h3 class="text-base font-black text-emerald-950">Verifying Your Payment…</h3>
                        <p class="text-xs text-emerald-800 leading-relaxed" x-text="verifyNote"></p>
                    </div>
                    <p class="text-[11px] text-emerald-700 font-mono">Ref: {{ $tx->reference }}</p>
                </div>

                {{-- Ad-Blocker / Error Fallback Panel --}}
                <div x-show="state === 'fallback'"
                     x-cloak
                     class="rounded-2xl border border-rose-200 bg-rose-50/70 p-7 text-center max-w-md mx-auto mt-10 space-y-4 shadow-sm">
                    <div class="w-12 h-12 mx-auto rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center text-xl font-black">!</div>
                    <div class="space-y-1.5">
                        <h3 class="text-base font-black text-[#0b1325]">Embedded card widget unavailable</h3>
                        <p class="text-xs text-slate-700 leading-relaxed" x-text="errorMessage || 'A browser extension or privacy shield may be blocking the embedded Paystack card frame.'"></p>
                    </div>
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-center gap-2.5 pt-1 text-xs">
                        <form method="POST" action="{{ $hostedActionUrl }}" class="inline">
                            @csrf
                            <input type="hidden" name="fresh" value="1">
                            <button type="submit"
                                    class="w-full inline-flex items-center justify-center min-h-[44px] px-5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold shadow transition">
                                Pay via Direct Bank 3DS Page →
                            </button>
                        </form>
                        @if($accessCode)
                            <button type="button"
                                    @click="mountFrame(true)"
                                    class="inline-flex items-center justify-center min-h-[44px] px-4 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-bold transition">
                                ↻ Retry Embedded Form
                            </button>
                        @endif
                    </div>
                    <a href="{{ $returnRoute }}" class="inline-block text-[11px] font-bold text-slate-600 hover:text-[#0b1325] underline">
                        ← Choose M-Pesa or Airtel Money instead
                    </a>
                </div>

                {{-- Direct Mount Target for Paystack InlineJS v2 Secure Card Frame --}}
                <div id="paystack-embed-slot"
                     x-ref="embedSlot"
                     x-show="cardMode === 'embedded' && (state === 'loading' || state === 'ready')"
                     :class="state === 'loading' ? 'opacity-0 h-0 overflow-hidden pointer-events-none' : 'opacity-100'"
                     class="w-full transition-opacity duration-200"></div>
            </div>

            {{-- Always-available Bank 3DS Verification & PCI-DSS Footer Strip --}}
            <div class="px-5 py-3.5 border-t border-slate-200 bg-slate-50 rounded-b-3xl space-y-2 text-[11px] text-slate-600">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="flex items-center gap-1.5 leading-snug">
                        <span>🛡️</span>
                        <span><strong>Bank 3D Secure popup blocked or closing?</strong> Use direct full-page verification (returns here automatically).</span>
                    </p>
                    <form method="POST" action="{{ $hostedActionUrl }}" class="shrink-0">
                        @csrf
                        <input type="hidden" name="fresh" :value="threeDsHint ? '1' : '0'">
                        <button type="submit"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-300 bg-white font-extrabold text-[#0b1325] hover:border-[#dc2626] hover:text-[#dc2626] transition">
                            <span>Open Direct 3DS Page →</span>
                        </button>
                    </form>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-[10px] text-slate-500 pt-1.5 border-t border-slate-200/70">
                    <p class="flex items-center gap-1.5 leading-snug">
                        <span>🔐</span>
                        <span>Card details go straight to <strong>Paystack’s PCI-DSS Level 1 vault</strong> — {{ $brandName }} never sees or stores your card number or CVV.</span>
                    </p>
                    @if($hostedFallbackUrl)
                        <a href="{{ $hostedFallbackUrl }}"
                           class="shrink-0 font-semibold text-slate-600 hover:text-[#dc2626] underline">
                            Direct link ↗
                        </a>
                    @endif
                </div>
            </div>
        </div>

        {{-- Right Column: Order Summary, Next Steps & Verification --}}
        <aside class="lg:col-span-5 space-y-4">
            <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-5 sm:p-6 space-y-5">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500">Order Summary</p>
                        <h2 class="text-base font-black text-[#0b1325] mt-0.5">{{ $pkgName }}</h2>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold">
                        {{ $purposeLabel }}
                    </span>
                </div>

                <div class="space-y-2.5 text-xs">
                    @if($fullPrice && $creditKes > 0)
                        <div class="flex items-center justify-between text-slate-600">
                            <span>Full Package Price</span>
                            <span class="font-semibold">{{ $tx->currency }} {{ number_format($fullPrice, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between text-emerald-700">
                            <span>Proration Upgrade Credit</span>
                            <span class="font-bold">− {{ $tx->currency }} {{ number_format($creditKes, 2) }}</span>
                        </div>
                    @endif
                    <div class="flex items-center justify-between text-slate-600">
                        <span>Subtotal</span>
                        <span class="font-semibold">{{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }}</span>
                    </div>
                    @if($feeAmount > 0)
                        <div class="flex items-center justify-between text-slate-500 text-[11px]">
                            <span>Estimated Gateway Fee (info)</span>
                            <span>{{ $tx->currency }} {{ number_format($feeAmount, 2) }}</span>
                        </div>
                    @endif
                    <div class="pt-2.5 border-t border-slate-200 flex items-center justify-between text-sm font-black text-[#0b1325]">
                        <span>Amount Charged</span>
                        <span>{{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }}</span>
                    </div>
                </div>

                <dl class="space-y-2.5 text-xs bg-slate-50 border border-slate-200 rounded-2xl p-4">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500 font-semibold shrink-0">Reference</dt>
                        <dd class="font-mono font-extrabold text-slate-900 text-right break-all">{{ $tx->reference }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500 font-semibold shrink-0">Account</dt>
                        <dd class="text-slate-800 font-semibold text-right break-all">
                            {{ $customerName }}
                            @if($customerEmail !== '')
                                <span class="block text-[11px] text-slate-500 font-normal">{{ $customerEmail }}</span>
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500 font-semibold shrink-0">Method</dt>
                        <dd class="text-slate-800 font-bold text-right">
                            {{ $gateway?->name ?? 'Paystack' }} &bull; {{ $channelBadge }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500 font-semibold shrink-0">Status</dt>
                        <dd class="text-right">
                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-black uppercase">Awaiting Card Payment</span>
                        </dd>
                    </div>
                </dl>

                <div class="space-y-2 text-xs">
                    <p class="font-extrabold text-[#0b1325]">How it completes:</p>
                    <ol class="space-y-1.5 text-slate-600 list-decimal list-inside leading-relaxed">
                        <li>Enter your card number, expiry (MM/YY) and CVV inside the secure frame.</li>
                        <li>Approve your bank’s <strong>3D Secure</strong> SMS or app confirmation if requested.</li>
                        <li>Your payment status and receipt are updated automatically after confirmation.</li>
                    </ol>
                </div>

                <div class="pt-2 border-t border-slate-100 space-y-2.5">
                    <form method="POST" action="{{ $verifyUrl }}">
                        @csrf
                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 min-h-[42px] px-4 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold text-xs shadow-sm transition">
                            <span>🔄</span>
                            <span>Already Paid? Verify Payment Status Now</span>
                        </button>
                    </form>
                    <a href="{{ $statusUrl }}"
                       class="w-full inline-flex items-center justify-center min-h-[38px] px-4 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs transition">
                        View Transaction Status Page
                    </a>
                </div>
            </div>

            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs text-emerald-950 space-y-1.5">
                <p class="font-extrabold">📱 Prefer M-Pesa or Airtel Money?</p>
                <p class="text-emerald-900 leading-relaxed">
                    Go back and choose <strong>M-Pesa</strong> or <strong>Airtel Money</strong> under Paystack for an instant PIN prompt straight to your Kenyan phone.
                </p>
                <a href="{{ $returnRoute }}" class="inline-block font-extrabold text-emerald-800 hover:text-emerald-950 underline pt-0.5">
                    ← Switch payment method
                </a>
            </div>
        </aside>
    </div>
</section>
@endsection
