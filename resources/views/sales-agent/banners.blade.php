{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Marketing Banners & Creative Kit — Referral Partner Portal')

@section('content')
@php
    $siteBrand = \App\Support\BrandingConfig::site();
    $brandName = $siteBrand['trade_name'] ?: ($siteBrand['site_name'] ?: 'Remitova');
    $couponCode = strtoupper((string) ($agent->coupon?->code ?? $agent->referral_code));
    $agentCode = strtoupper((string) $agent->agent_code);
    $refUrl = $agent->referralUrl();
    $parsedHost = preg_replace('/^www\./i', '', strtolower((string) (parse_url($refUrl, PHP_URL_HOST) ?: 'remitova.co.ke'))) ?: 'remitova.co.ke';
    $siteOrigin = 'https://'.$parsedHost;
    $canCustomize = (bool) ($settings->agent_can_customize_banners ?? true);
@endphp
<div class="bg-slate-50 py-8 min-h-[80vh]">
    <div class="kad-full max-w-7xl mx-auto px-4 space-y-6">
        @include('sales-agent._nav')

        {{-- Branded Hero Strip Showing Exact Per-Account Data Embedded On Every Banner --}}
        <div class="bg-gradient-to-br from-[#0b1325] via-slate-900 to-[#172554] text-white rounded-3xl p-5 sm:p-6 shadow-lg border border-slate-800 space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-red-600 text-[10px] font-black uppercase tracking-wider">Official Partner Creative Kit</span>
                    <h1 class="text-xl sm:text-2xl font-black mt-2">Branded Digital Services Campaign Banners</h1>
                    <p class="text-xs text-slate-300 mt-1 max-w-2xl">
                        Every banner is automatically branded with the <strong>{{ $brandName }}</strong> logo, website URL, your unique <strong>Agent Code</strong>, and your <strong>Referral Code</strong>. Download HD PNG for WhatsApp Status, Instagram, Facebook, TikTok &amp; LinkedIn.
                    </p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs shrink-0">
                    <div class="bg-white/10 backdrop-blur border border-white/15 rounded-xl px-3.5 py-2.5">
                        <div class="text-[9px] uppercase font-bold text-slate-300 tracking-wider">Your Agent Code</div>
                        <div class="font-mono font-black text-base text-white mt-0.5">{{ $agentCode }}</div>
                    </div>
                    <div class="bg-red-600/90 border border-amber-300/80 rounded-xl px-3.5 py-2.5">
                        <div class="text-[9px] uppercase font-bold text-amber-100 tracking-wider">Referral Code</div>
                        <div class="font-mono font-black text-base text-white mt-0.5">{{ $couponCode }}</div>
                    </div>
                    <div class="bg-white/10 backdrop-blur border border-white/15 rounded-xl px-3.5 py-2.5">
                        <div class="text-[9px] uppercase font-bold text-slate-300 tracking-wider">Website &amp; URL</div>
                        <div class="font-bold text-[11px] text-emerald-300 truncate mt-1" title="{{ $refUrl }}">{{ $parsedHost }}</div>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-white/10 text-xs">
                <div class="flex flex-wrap items-center gap-1.5">
                    <a href="{{ route('sales-agent.banners') }}" class="px-3 py-1.5 rounded-xl font-bold transition {{ $platform === '' ? 'bg-white text-[#0b1325]' : 'bg-white/10 text-white hover:bg-white/20' }}">All ({{ $templates->count() }})</a>
                    @foreach($platforms as $pf)
                        <a href="{{ route('sales-agent.banners', ['platform' => $pf]) }}" class="px-3 py-1.5 rounded-xl font-bold capitalize transition {{ $platform === $pf ? 'bg-[#dc2626] text-white' : 'bg-white/10 text-white hover:bg-white/20' }}">{{ $pf }}</a>
                    @endforeach
                </div>
                <button type="button" onclick="kadCopyText({{ json_encode($refUrl) }}, this, 'Copied Link ✓')" class="px-3.5 py-1.5 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-black text-[11px]">
                    🔗 Copy My Tracking URL
                </button>
            </div>
        </div>

        @if($canCustomize)
            <details class="bg-white rounded-2xl border border-slate-200 p-4 text-xs">
                <summary class="cursor-pointer font-black text-slate-900 select-none flex items-center gap-2">
                    <span>✏️ Customize Banner Headline / Offer Text (Optional — updates live previews)</span>
                </summary>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Custom Headline</label>
                        <input type="text" id="kad-custom-hl" maxlength="100" placeholder="Leave blank for template default" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Custom Subheadline</label>
                        <input type="text" id="kad-custom-sub" maxlength="150" placeholder="Leave blank for template default" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Custom CTA Text</label>
                        <input type="text" id="kad-custom-cta" maxlength="70" placeholder="e.g. Explore services at {link}" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 mt-3">
                    <button type="button" id="kad-apply-custom" class="px-4 py-1.5 rounded-xl bg-[#0b1325] text-white font-black text-[11px]">Apply to Previews</button>
                    <button type="button" id="kad-reset-custom" class="px-3.5 py-1.5 rounded-xl bg-slate-100 text-slate-700 font-bold text-[11px]">Reset Defaults</button>
                </div>
            </details>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            @foreach($templates as $tpl)
                @php
                    // Use same-origin relative URLs so reverse-proxy scheme (http vs https) or www/apex host
                    // variations never trigger Mixed Content blocks in fetch() on Android/iOS browsers.
                    $svgUrl = route('sales-agent.banners.svg', $tpl, false);
                    $svgDlUrl = route('sales-agent.banners.svg', [$tpl, 'download' => 1], false);
                    $pngUrl = route('sales-agent.banners.png', $tpl, false);
                    $safeCode = preg_replace('/[^a-z0-9_-]+/', '', strtolower($couponCode)) ?: 'agent';
                    $safeSlug = preg_replace('/[^a-z0-9_-]+/', '-', strtolower((string) $tpl->slug)) ?: 'banner';
                    $baseFilename = trim($safeSlug, '-').'-'.$safeCode;
                    $rebrandCaption = function (string $raw) use ($brandName, $refUrl, $siteOrigin, $couponCode, $agentCode): string {
                        if (preg_match('/automotive|\\bcars?\\b|vehicles?|dealerships?|showrooms?|auctions?|spare parts|NTSA|KRA import|test drives?|trade-ins?|\\b\\d+%\\s*off\\b|discount/i', $raw)) {
                            return 'Explore software, hosting, cloud and digital support from '.$brandName.'.';
                        }

                        return strtr($raw, [
                            '{link}' => $refUrl,
                            '{url}' => $siteOrigin,
                            '{brand}' => $brandName,
                            '{coupon}' => $couponCode,
                            '{code}' => $agentCode,
                        ]);
                    };
                    $captionEn = $rebrandCaption((string) $tpl->suggested_caption);
                    $captionSw = $rebrandCaption((string) $tpl->suggested_caption_sw);
                    $safeHashtags = preg_match('/automotive|cars?|vehicles?|dealers?|dealerships?|auctions?|NTSA|KRAImport|KenyaAutoDeals|Kenya\s+Auto\s+Deals|Votara|Voitures/i', (string) $tpl->hashtags)
                        ? '#Remitova #DigitalServices #Technology'
                        : (string) $tpl->hashtags;
                    $fullCaptionEn = trim($captionEn."\n".$safeHashtags);
                    $isTall = ($tpl->height / max(1, $tpl->width)) > 1.25;
                @endphp
                <div class="kad-banner-card bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm hover:shadow-md transition flex flex-col">
                    <div class="bg-gradient-to-br from-slate-900 to-slate-800 p-3 flex items-center justify-center {{ $isTall ? 'h-80' : 'h-60' }} overflow-hidden relative">
                        <img src="{{ $svgUrl }}"
                             data-base-url="{{ $svgUrl }}"
                             data-no-watermark="1"
                             data-allow-download="1"
                             alt="{{ $tpl->name }} — {{ $brandName }} ({{ $agentCode }})"
                             loading="lazy"
                             decoding="async"
                             class="kad-banner-img kad-no-wm kad-allow-download max-h-full max-w-full object-contain rounded-lg shadow-xl border border-white/10">
                        <span class="absolute top-2.5 left-2.5 px-2 py-0.5 rounded-md bg-black/70 text-white text-[9px] font-black uppercase tracking-wider backdrop-blur">{{ $tpl->platform }} · {{ $tpl->size_key }}</span>
                    </div>
                    <div class="p-4 space-y-3 flex-1 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded-full bg-red-50 text-red-700 border border-red-100">{{ str_replace('_', ' ', $tpl->theme) }}</span>
                                <span class="text-[10px] font-mono text-slate-500">Agent: <strong class="text-slate-800">{{ $agentCode }}</strong> · Ref: <strong class="text-red-700">{{ $couponCode }}</strong></span>
                            </div>
                            <h3 class="font-black text-slate-900 mt-1.5 text-sm">{{ $tpl->name }}</h3>
                            <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">{{ $captionEn }}</p>
                        </div>

                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <div class="flex flex-wrap gap-2">
                                <button type="button"
                                        data-base-url="{{ $svgUrl }}"
                                        data-png-url="{{ $pngUrl }}"
                                        data-filename="{{ $baseFilename }}.png"
                                        data-jpg-filename="{{ $baseFilename }}.jpg"
                                        data-title="{{ $tpl->name }}"
                                        data-caption="{{ $fullCaptionEn }}"
                                        data-w="{{ $tpl->width }}"
                                        data-h="{{ $tpl->height }}"
                                        onclick="kadExportBannerPngFromBtn(this)"
                                        class="kad-banner-png-btn flex-1 text-center px-3 py-2 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] active:scale-[0.99] transition text-white text-xs font-black shadow-sm cursor-pointer">
                                    ⬇ Download HD PNG ({{ $tpl->size_key }})
                                </button>
                                <a href="{{ $svgDlUrl }}"
                                   data-base-dl="{{ $svgDlUrl }}"
                                   download="{{ $baseFilename }}.svg"
                                   class="kad-banner-svg-dl px-3 py-2 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white text-xs font-bold inline-flex items-center justify-center">
                                    SVG
                                </a>
                            </div>
                            <div class="flex flex-wrap gap-1.5 text-[11px]">
                                <button type="button" onclick="kadCopyText({{ json_encode($fullCaptionEn) }}, this, 'Copied EN ✓')" class="flex-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-slate-800">📋 Copy EN Caption</button>
                                @if($captionSw !== '')
                                    <button type="button" onclick="kadCopyText({{ json_encode(trim($captionSw."\n".$tpl->hashtags)) }}, this, 'Copied SW ✓')" class="flex-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 font-bold text-emerald-800">📋 Copy SW Caption</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- Hidden server-attachment form for guaranteed Android Chrome / iOS / WebView downloads --}}
<form id="kad-banner-dl-form" method="POST" enctype="multipart/form-data" style="display:none" aria-hidden="true">
    @csrf
    <input type="file" name="image" id="kad-banner-dl-file">
    <input type="hidden" name="image_base64" id="kad-banner-dl-b64" value="">
</form>

{{-- Floating download status & quick Direct Save / Share bar --}}
<div id="kad-banner-toast"
     role="status"
     aria-live="polite"
     class="fixed bottom-4 left-1/2 -translate-x-1/2 z-[9998] w-[calc(100%-1.5rem)] max-w-lg hidden">
    <div id="kad-banner-toast-box" class="bg-[#0b1325] text-white border border-slate-700 rounded-2xl shadow-2xl px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex items-center gap-2 min-w-0 flex-1">
            <span id="kad-banner-toast-icon" class="shrink-0 text-sm">✓</span>
            <span id="kad-banner-toast-msg" class="font-bold leading-snug break-words">Banner ready</span>
        </div>
        <div class="flex items-center gap-1.5 shrink-0">
            <button type="button" id="kad-banner-toast-direct" class="hidden px-2.5 py-1.5 rounded-lg bg-[#dc2626] hover:bg-[#b91c1c] text-white font-black text-[11px]">⬇ Direct Save</button>
            <button type="button" id="kad-banner-toast-open" class="hidden px-2.5 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-black text-[11px]">Save / Share</button>
            <button type="button" id="kad-banner-toast-close" aria-label="Dismiss notification" class="px-2 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-[11px]">✕</button>
        </div>
    </div>
</div>

{{-- Mobile-friendly HD Banner Ready modal (Direct Server Save, Native Share, Fast JPG, Long-Press Gallery Save) --}}
<div id="kad-banner-modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="kad-banner-modal-title"
     class="fixed inset-0 z-[9999] hidden bg-slate-950/80 backdrop-blur-sm p-3 sm:p-6 overflow-y-auto">
    <div class="min-h-full flex items-center justify-center">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 w-full max-w-md overflow-hidden">
            <div class="bg-[#0b1325] text-white px-4 py-3 flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <h2 id="kad-banner-modal-title" class="text-sm font-black truncate">HD Banner Ready</h2>
                    <p id="kad-banner-modal-meta" class="text-[11px] text-slate-300 truncate"></p>
                </div>
                <button type="button" id="kad-banner-modal-close" aria-label="Close" class="px-2.5 py-1 rounded-xl bg-white/10 hover:bg-white/20 text-xs font-bold shrink-0">✕ Close</button>
            </div>
            <div class="p-4 space-y-3">
                <div class="bg-slate-900 rounded-2xl p-2.5 flex items-center justify-center max-h-[48vh] overflow-hidden">
                    <img id="kad-banner-modal-img"
                         src=""
                         alt="Rendered HD Marketing Banner"
                         data-no-watermark="1"
                         data-allow-download="1"
                         class="kad-no-wm kad-allow-download max-h-[44vh] max-w-full object-contain rounded-xl shadow-lg">
                </div>
                <p class="text-[11px] text-slate-600 text-center leading-snug">
                    Tap a button below to save, or <strong>press &amp; hold the image</strong> above and choose <strong>Save / Download image</strong>.
                </p>
                <div class="grid grid-cols-1 gap-2">
                    <button type="button" id="kad-banner-modal-direct-png" class="w-full px-4 py-2.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white text-xs font-black shadow-sm">
                        ⬇ Save HD PNG to Device
                    </button>
                    <button type="button" id="kad-banner-modal-share" class="hidden w-full px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black shadow-sm">
                        📤 Share to WhatsApp / Photos
                    </button>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" id="kad-banner-modal-jpg" class="px-3 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold">
                            ⬇ Fast JPG (WhatsApp)
                        </button>
                        <a id="kad-banner-modal-blob-link"
                           href="#"
                           download="banner.png"
                           class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-900 text-[11px] font-bold text-center">
                            ⬇ Browser Link
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    var BLOB_REVOKE_MS = 120000;
    var activeExport = null;
    var toastTimer = null;

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        var hidden = document.querySelector('#kad-banner-dl-form input[name="_token"]');
        return hidden ? hidden.value : '';
    }

    function detectDevice() {
        var ua = navigator.userAgent || '';
        var isIOS = /iPad|iPhone|iPod/i.test(ua) || (navigator.platform === 'MacIntel' && (navigator.maxTouchPoints || 0) > 1);
        var isAndroid = /Android/i.test(ua);
        var isMobile = isIOS || isAndroid || /Mobile|Tablet/i.test(ua) || ((navigator.maxTouchPoints || 0) > 0 && window.innerWidth <= 1024);
        var isInAppWebView = /;\s*wv\)|FBAN|FBAV|Instagram|WhatsApp|BytedanceWebview|TikTok|Snapchat|Line\/|MicroMessenger/i.test(ua);
        return { isIOS: isIOS, isAndroid: isAndroid, isMobile: isMobile, isInAppWebView: isInAppWebView };
    }

    function formatBytes(bytes) {
        if (!bytes || bytes < 1024) return (bytes || 0) + ' B';
        if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function showBannerToast(msg, opts) {
        opts = opts || {};
        var wrap = document.getElementById('kad-banner-toast');
        var box = document.getElementById('kad-banner-toast-box');
        var icon = document.getElementById('kad-banner-toast-icon');
        var msgEl = document.getElementById('kad-banner-toast-msg');
        var directBtn = document.getElementById('kad-banner-toast-direct');
        var openBtn = document.getElementById('kad-banner-toast-open');
        if (!wrap || !msgEl || !box) return;

        var type = opts.type || 'success';
        box.style.borderColor = type === 'error' ? '#dc2626' : (type === 'warn' ? '#f59e0b' : '#10b981');
        icon.textContent = type === 'error' ? '⚠️' : (type === 'warn' ? 'ℹ️' : '✓');
        msgEl.textContent = msg;

        directBtn.classList.toggle('hidden', !opts.showDirect);
        openBtn.classList.toggle('hidden', !opts.showModal);
        wrap.classList.remove('hidden');

        clearTimeout(toastTimer);
        var ttl = opts.duration || (opts.showDirect || opts.showModal ? 12000 : 4500);
        toastTimer = setTimeout(function () {
            wrap.classList.add('hidden');
        }, ttl);
    }

    function hideBannerToast() {
        var wrap = document.getElementById('kad-banner-toast');
        if (wrap) wrap.classList.add('hidden');
        clearTimeout(toastTimer);
    }

    function revokeActiveExportLater(prev) {
        if (!prev) return;
        if (prev.blobUrl) {
            setTimeout(function () {
                try { URL.revokeObjectURL(prev.blobUrl); } catch (e) {}
            }, 15000);
        }
    }

    function setActiveExport(next) {
        if (activeExport && activeExport !== next) {
            revokeActiveExportLater(activeExport);
        }
        activeExport = next;
    }

    function canShareImageFile(blob, filename) {
        try {
            if (!navigator.share || typeof File === 'undefined') return false;
            var file = new File([blob], filename, { type: blob.type || 'image/png' });
            return !navigator.canShare || navigator.canShare({ files: [file] });
        } catch (e) {
            return false;
        }
    }

    function openBannerModal(exp) {
        var modal = document.getElementById('kad-banner-modal');
        if (!modal || !exp) return;

        var titleEl = document.getElementById('kad-banner-modal-title');
        var metaEl = document.getElementById('kad-banner-modal-meta');
        var imgEl = document.getElementById('kad-banner-modal-img');
        var shareBtn = document.getElementById('kad-banner-modal-share');
        var blobLink = document.getElementById('kad-banner-modal-blob-link');

        titleEl.textContent = exp.title || 'HD Banner Ready';
        metaEl.textContent = exp.width + '×' + exp.height + ' PNG · ' + formatBytes(exp.pngBlob.size) + ' · ' + exp.filename;
        imgEl.src = exp.blobUrl;
        imgEl.alt = exp.title || 'HD Marketing Banner';
        blobLink.href = exp.blobUrl;
        blobLink.setAttribute('download', exp.filename);

        if (canShareImageFile(exp.pngBlob, exp.filename)) {
            shareBtn.classList.remove('hidden');
        } else {
            shareBtn.classList.add('hidden');
        }

        modal.classList.remove('hidden');
    }

    function closeBannerModal() {
        var modal = document.getElementById('kad-banner-modal');
        if (modal) modal.classList.add('hidden');
    }

    function triggerBlobAnchorDownload(blobUrl, filename) {
        var a = document.createElement('a');
        a.href = blobUrl;
        a.download = filename;
        a.rel = 'noopener';
        a.style.display = 'none';
        document.body.appendChild(a);
        try {
            a.click();
        } finally {
            setTimeout(function () {
                if (a.parentNode) a.parentNode.removeChild(a);
            }, 500);
        }
    }

    function blobToBase64(blob) {
        return new Promise(function (resolve, reject) {
            var reader = new FileReader();
            reader.onloadend = function () {
                var res = typeof reader.result === 'string' ? reader.result : '';
                var idx = res.indexOf(',');
                resolve(idx >= 0 ? res.slice(idx + 1) : res);
            };
            reader.onerror = function () { reject(new Error('Failed to encode image.')); };
            reader.readAsDataURL(blob);
        });
    }

    function submitServerAttachmentDownload(postUrl, blob, filename) {
        var form = document.getElementById('kad-banner-dl-form');
        var fileInput = document.getElementById('kad-banner-dl-file');
        var b64Input = document.getElementById('kad-banner-dl-b64');
        if (!form || !postUrl || !blob) return Promise.resolve(false);

        var csrfInput = form.querySelector('input[name="_token"]');
        if (csrfInput && !csrfInput.value) csrfInput.value = getCsrfToken();

        form.action = postUrl;

        // Prefer binary multipart upload via DataTransfer (no 33% base64 overhead).
        try {
            if (typeof DataTransfer !== 'undefined' && typeof File !== 'undefined' && fileInput) {
                var dt = new DataTransfer();
                dt.items.add(new File([blob], filename, { type: blob.type || 'image/png' }));
                fileInput.files = dt.files;
                if (fileInput.files && fileInput.files.length === 1) {
                    if (b64Input) b64Input.value = '';
                    form.submit();
                    return Promise.resolve(true);
                }
            }
        } catch (e) {
            // Fall through to base64 hidden input
        }

        return blobToBase64(blob).then(function (b64) {
            if (!b64 || !b64Input) return false;
            if (fileInput) {
                try { fileInput.value = ''; } catch (e) {}
            }
            b64Input.value = b64;
            form.submit();
            setTimeout(function () { b64Input.value = ''; }, 2000);
            return true;
        }).catch(function () {
            return false;
        });
    }

    function trackBannerDownload(postUrl) {
        if (!postUrl) return;
        try {
            var token = getCsrfToken();
            var fd = new FormData();
            fd.append('track_only', '1');
            if (token) fd.append('_token', token);
            fetch(postUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd,
                keepalive: true
            }).catch(function () {});
        } catch (e) {}
    }

    function utf8ToBase64(str) {
        var bytes;
        if (typeof TextEncoder !== 'undefined') {
            bytes = new TextEncoder().encode(str);
        } else {
            var bin = unescape(encodeURIComponent(str));
            return btoa(bin);
        }
        var chunks = [];
        var step = 0x8000;
        for (var i = 0; i < bytes.length; i += step) {
            chunks.push(String.fromCharCode.apply(null, bytes.subarray(i, i + step)));
        }
        return btoa(chunks.join(''));
    }

    function normalizeSvgMarkup(svgText, w, h) {
        var cleaned = String(svgText || '').trim();
        var svgStart = cleaned.indexOf('<svg');
        if (svgStart > 0) cleaned = cleaned.slice(svgStart);
        if (!cleaned.startsWith('<svg')) {
            throw new Error('Server did not return a valid SVG banner.');
        }
        return cleaned.replace(/<svg\b([^>]*)>/i, function (full, attrs) {
            var out = attrs;
            if (!/\bxmlns\s*=/i.test(out)) {
                out += ' xmlns="http://www.w3.org/2000/svg"';
            }
            if (!/\bwidth\s*=/i.test(out)) {
                out += ' width="' + w + '"';
            }
            if (!/\bheight\s*=/i.test(out)) {
                out += ' height="' + h + '"';
            }
            return '<svg' + out + '>';
        });
    }

    function dataUrlToBlob(dataUrl, fallbackMime) {
        var parts = String(dataUrl || '').split(',');
        if (parts.length !== 2) return null;
        var mimeMatch = parts[0].match(/:([^;]+);/);
        var mime = mimeMatch ? mimeMatch[1] : (fallbackMime || 'image/png');
        var binary = atob(parts[1]);
        var len = binary.length;
        var arr = new Uint8Array(len);
        for (var i = 0; i < len; i++) {
            arr[i] = binary.charCodeAt(i);
        }
        return new Blob([arr], { type: mime });
    }

    function canvasToBlobSafe(canvas, mime, quality) {
        return new Promise(function (resolve, reject) {
            try {
                if (typeof canvas.toBlob === 'function') {
                    canvas.toBlob(function (blob) {
                        if (blob && blob.size > 64) {
                            resolve(blob);
                            return;
                        }
                        try {
                            var fallback = dataUrlToBlob(canvas.toDataURL(mime, quality), mime);
                            if (fallback && fallback.size > 64) resolve(fallback);
                            else reject(new Error('Empty image output.'));
                        } catch (err) {
                            reject(err);
                        }
                    }, mime, quality);
                    return;
                }
                var blob = dataUrlToBlob(canvas.toDataURL(mime, quality), mime);
                if (blob && blob.size > 64) resolve(blob);
                else reject(new Error('Browser could not encode image.'));
            } catch (err) {
                reject(err);
            }
        });
    }

    function waitTwoFrames() {
        return new Promise(function (resolve) {
            if (typeof requestAnimationFrame !== 'function') {
                setTimeout(resolve, 40);
                return;
            }
            requestAnimationFrame(function () {
                requestAnimationFrame(resolve);
            });
        });
    }

    function drawImageOntoCanvas(imgEl, targetW, targetH, requireNonBlank) {
        var scales = [1, 0.75];
        var lastErr = null;
        for (var i = 0; i < scales.length; i++) {
            var w = Math.max(120, Math.round(targetW * scales[i]));
            var h = Math.max(60, Math.round(targetH * scales[i]));
            try {
                var canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                var ctx = canvas.getContext('2d', { alpha: false }) || canvas.getContext('2d');
                if (!ctx) throw new Error('2D canvas unavailable.');
                ctx.imageSmoothingEnabled = true;
                if ('imageSmoothingQuality' in ctx) ctx.imageSmoothingQuality = 'high';
                ctx.fillStyle = '#0b1325';
                ctx.fillRect(0, 0, w, h);
                ctx.drawImage(imgEl, 0, 0, w, h);

                // Verify canvas is untainted (SecurityError thrown immediately here if tainted).
                var p1 = ctx.getImageData(0, 0, 1, 1).data;
                if (requireNonBlank) {
                    var p2 = ctx.getImageData(Math.floor(w / 2), Math.floor(h / 2), 1, 1).data;
                    var p3 = ctx.getImageData(Math.max(0, w - 2), Math.max(0, h - 2), 1, 1).data;
                    var p4 = ctx.getImageData(Math.floor(w * 0.25), Math.floor(h * 0.8), 1, 1).data;
                    var isSolidBg = (
                        p1[0] === 11 && p1[1] === 19 && p1[2] === 37 &&
                        p2[0] === 11 && p2[1] === 19 && p2[2] === 37 &&
                        p3[0] === 11 && p3[1] === 19 && p3[2] === 37 &&
                        p4[0] === 11 && p4[1] === 19 && p4[2] === 37
                    );
                    if (isSolidBg) {
                        throw new Error('SVG image had not finished painting.');
                    }
                }
                return { canvas: canvas, width: w, height: h };
            } catch (err) {
                lastErr = err;
            }
        }
        throw lastErr || new Error('Could not draw banner to canvas.');
    }

    function loadImageSource(src) {
        return new Promise(function (resolve, reject) {
            var img = new Image();
            var settled = false;
            var timer = setTimeout(function () {
                if (!settled) {
                    settled = true;
                    reject(new Error('Timed out decoding banner SVG.'));
                }
            }, 20000);

            function done(ok, val) {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                if (ok) resolve(val);
                else reject(val);
            }

            img.onload = function () {
                var afterDecode = typeof img.decode === 'function'
                    ? img.decode().catch(function () {})
                    : Promise.resolve();
                afterDecode.then(waitTwoFrames).then(function () {
                    done(true, img);
                });
            };
            img.onerror = function () {
                done(false, new Error('Browser could not decode SVG image.'));
            };
            img.src = src;
        });
    }

    function toSameOriginRelativeUrl(rawUrl) {
        if (!rawUrl) return rawUrl;
        if (rawUrl.charAt(0) === '/') return rawUrl;
        try {
            var parsed = new URL(rawUrl, window.location.href);
            return parsed.pathname + parsed.search;
        } catch (e) {
            return rawUrl;
        }
    }

    function renderBannerToCanvas(svgUrl, w, h, previewImg) {
        var relUrl = toSameOriginRelativeUrl(svgUrl);

        // Tier 1: Synchronously draw the already-loaded same-origin preview <img> (0ms, preserves user gesture!).
        if (previewImg && previewImg.complete && previewImg.naturalWidth > 0) {
            var previewAttr = toSameOriginRelativeUrl(previewImg.getAttribute('src') || '');
            if (previewAttr === relUrl) {
                try {
                    return Promise.resolve(drawImageOntoCanvas(previewImg, w, h, true));
                } catch (e) {
                    // Fall through to fresh fetch + data-URI decode
                }
            }
        }

        // Tier 2: Fetch same-origin relative SVG, decode via UTF-8 Base64 data: URI (avoids blob: taint quirks).
        return fetch(relUrl, { credentials: 'same-origin', cache: 'no-cache' })
            .then(function (resp) {
                if (!resp.ok) {
                    throw new Error('Banner fetch returned HTTP ' + resp.status + '.');
                }
                return resp.text();
            })
            .then(function (rawText) {
                var svgText = normalizeSvgMarkup(rawText, w, h);
                var dataUri = 'data:image/svg+xml;base64,' + utf8ToBase64(svgText);

                return loadImageSource(dataUri)
                    .then(function (img) {
                        return drawImageOntoCanvas(img, w, h, false);
                    })
                    .catch(function () {
                        // Tier 3: Blob SVG URL decoder fallback
                        var svgBlob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
                        var svgBlobUrl = URL.createObjectURL(svgBlob);
                        return loadImageSource(svgBlobUrl)
                            .then(function (img) {
                                try {
                                    return drawImageOntoCanvas(img, w, h, false);
                                } finally {
                                    setTimeout(function () {
                                        try { URL.revokeObjectURL(svgBlobUrl); } catch (e) {}
                                    }, 2000);
                                }
                            })
                            .catch(function (err) {
                                try { URL.revokeObjectURL(svgBlobUrl); } catch (e) {}
                                throw err;
                            });
                    });
            });
    }

    function fallbackCopyText(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.cssText = 'position:fixed;left:-9999px;top:-9999px;opacity:0;';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        document.body.removeChild(ta);
        return ok;
    }

    function flashBtnLabel(btn, label, orig) {
        if (!btn) return;
        btn.textContent = label;
        setTimeout(function () {
            btn.textContent = orig;
        }, 1800);
    }

    window.kadCopyText = function (text, btn, doneLabel) {
        var orig = btn ? btn.textContent : '';
        var label = doneLabel || 'Copied ✓';
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(text).then(function () {
                flashBtnLabel(btn, label, orig);
            }).catch(function () {
                if (fallbackCopyText(text)) {
                    flashBtnLabel(btn, label, orig);
                } else {
                    showBannerToast('Could not copy automatically — please copy manually.', { type: 'warn' });
                }
            });
            return;
        }
        if (fallbackCopyText(text)) {
            flashBtnLabel(btn, label, orig);
        } else {
            showBannerToast('Could not copy automatically — please copy manually.', { type: 'warn' });
        }
    };

    window.kadCustomQuerySuffix = function () {
        var hlEl = document.getElementById('kad-custom-hl');
        var subEl = document.getElementById('kad-custom-sub');
        var ctaEl = document.getElementById('kad-custom-cta');
        var hl = hlEl ? String(hlEl.value || '').trim() : '';
        var sub = subEl ? String(subEl.value || '').trim() : '';
        var cta = ctaEl ? String(ctaEl.value || '').trim() : '';
        var params = new URLSearchParams();
        if (hl) params.set('headline', hl);
        if (sub) params.set('subheadline', sub);
        if (cta) params.set('cta', cta);
        return params.toString();
    };

    window.kadExportBannerPng = function (svgUrl, filename, w, h, btn, meta) {
        meta = meta || {};
        var width = Number(w) > 0 ? Number(w) : 1080;
        var height = Number(h) > 0 ? Number(h) : 1080;
        var safeName = filename || 'banner.png';
        var jpgName = meta.jpgFilename || safeName.replace(/\.png$/i, '.jpg');
        var pngEndpoint = toSameOriginRelativeUrl(meta.pngUrl || '');
        var suffix = meta.suffix || '';
        var previewImg = meta.previewImg || (btn && btn.closest('.kad-banner-card') ? btn.closest('.kad-banner-card').querySelector('.kad-banner-img') : null);
        var origText = btn ? (btn.dataset.origLabel || btn.textContent.trim()) : '';

        if (btn) {
            if (!btn.dataset.origLabel) btn.dataset.origLabel = origText;
            btn.disabled = true;
            btn.textContent = '⏳ Rendering HD PNG…';
        }

        function resetBtn(success) {
            if (!btn) return;
            btn.disabled = false;
            if (success) {
                btn.textContent = '✓ PNG Ready!';
                btn.classList.remove('bg-[#dc2626]', 'hover:bg-[#b91c1c]');
                btn.classList.add('bg-emerald-600', 'hover:bg-emerald-700');
                setTimeout(function () {
                    btn.textContent = btn.dataset.origLabel || origText;
                    btn.classList.remove('bg-emerald-600', 'hover:bg-emerald-700');
                    btn.classList.add('bg-[#dc2626]', 'hover:bg-[#b91c1c]');
                }, 2600);
            } else {
                btn.textContent = btn.dataset.origLabel || origText;
            }
        }

        renderBannerToCanvas(svgUrl, width, height, previewImg)
            .then(function (rendered) {
                return canvasToBlobSafe(rendered.canvas, 'image/png', 1.0).then(function (pngBlob) {
                    var blobUrl = URL.createObjectURL(pngBlob);
                    // Keep blob URL alive for 2 minutes so mobile DownloadManager never cuts off mid-transfer.
                    setTimeout(function () {
                        if (!activeExport || activeExport.blobUrl !== blobUrl) {
                            try { URL.revokeObjectURL(blobUrl); } catch (e) {}
                        }
                    }, BLOB_REVOKE_MS);

                    var exp = {
                        canvas: rendered.canvas,
                        pngBlob: pngBlob,
                        blobUrl: blobUrl,
                        filename: safeName,
                        jpgFilename: jpgName,
                        pngUrl: pngEndpoint,
                        title: meta.title || safeName,
                        caption: meta.caption || '',
                        width: rendered.width,
                        height: rendered.height
                    };
                    setActiveExport(exp);

                    var dev = detectDevice();
                    var sizeNote = rendered.width + '×' + rendered.height + ' · ' + formatBytes(pngBlob.size);

                    if (dev.isInAppWebView && pngEndpoint) {
                        // In-app WebViews (WhatsApp/IG/FB) drop blob: downloads — stream genuine HTTP attachment + open save sheet.
                        submitServerAttachmentDownload(pngEndpoint, pngBlob, safeName);
                        openBannerModal(exp);
                        showBannerToast('HD PNG ready (' + sizeNote + '). Use Direct Save or hold image to save.', {
                            type: 'success',
                            showDirect: true,
                            showModal: true
                        });
                    } else if (dev.isIOS) {
                        triggerBlobAnchorDownload(blobUrl, safeName);
                        trackBannerDownload(pngEndpoint);
                        openBannerModal(exp);
                        showBannerToast('HD PNG ready (' + sizeNote + '). Tap Save or Share to Photos.', {
                            type: 'success',
                            showDirect: !!pngEndpoint,
                            showModal: true
                        });
                    } else if (dev.isMobile) {
                        // Android Chrome / Samsung Internet: start instant blob download (0 upload) + offer one-tap Direct Server Save / Share.
                        triggerBlobAnchorDownload(blobUrl, safeName);
                        trackBannerDownload(pngEndpoint);
                        showBannerToast('Downloading HD PNG (' + sizeNote + '). Not saved?', {
                            type: 'success',
                            showDirect: !!pngEndpoint,
                            showModal: true,
                            duration: 14000
                        });
                    } else {
                        triggerBlobAnchorDownload(blobUrl, safeName);
                        trackBannerDownload(pngEndpoint);
                        showBannerToast('Downloaded ' + safeName + ' (' + sizeNote + ')', {
                            type: 'success',
                            showDirect: !!pngEndpoint,
                            showModal: true,
                            duration: 6000
                        });
                    }

                    resetBtn(true);
                });
            })
            .catch(function (err) {
                // Server-side native fallback (GET /banners/{id}/png returns PNG if Imagick/rsvg exists, else SVG attachment).
                if (pngEndpoint) {
                    var fallbackUrl = suffix ? (pngEndpoint + (pngEndpoint.includes('?') ? '&' : '?') + suffix) : pngEndpoint;
                    var a = document.createElement('a');
                    a.href = fallbackUrl;
                    a.rel = 'noopener';
                    a.style.display = 'none';
                    document.body.appendChild(a);
                    a.click();
                    setTimeout(function () { if (a.parentNode) a.parentNode.removeChild(a); }, 500);
                    showBannerToast('Browser canvas blocked — starting direct server download instead.', { type: 'warn', duration: 7000 });
                } else {
                    var detail = err && err.message ? err.message : 'Please use the SVG download button.';
                    showBannerToast('Could not export PNG: ' + detail, { type: 'error', duration: 8000 });
                }
                resetBtn(false);
            });
    };

    window.kadExportBannerPngFromBtn = function (btn) {
        if (!btn) return;
        var base = toSameOriginRelativeUrl(btn.dataset.baseUrl || '');
        var suffix = window.kadCustomQuerySuffix();
        var url = suffix ? (base + (base.includes('?') ? '&' : '?') + suffix) : base;
        var card = btn.closest('.kad-banner-card');
        window.kadExportBannerPng(url, btn.dataset.filename, Number(btn.dataset.w), Number(btn.dataset.h), btn, {
            pngUrl: btn.dataset.pngUrl || '',
            jpgFilename: btn.dataset.jpgFilename || '',
            title: btn.dataset.title || '',
            caption: btn.dataset.caption || '',
            suffix: suffix,
            previewImg: card ? card.querySelector('.kad-banner-img') : null
        });
    };

    // Wire up toast & modal controls
    var toastClose = document.getElementById('kad-banner-toast-close');
    var toastOpen = document.getElementById('kad-banner-toast-open');
    var toastDirect = document.getElementById('kad-banner-toast-direct');
    var modal = document.getElementById('kad-banner-modal');
    var modalClose = document.getElementById('kad-banner-modal-close');
    var modalDirectPng = document.getElementById('kad-banner-modal-direct-png');
    var modalShare = document.getElementById('kad-banner-modal-share');
    var modalJpg = document.getElementById('kad-banner-modal-jpg');

    if (toastClose) toastClose.addEventListener('click', hideBannerToast);
    if (toastOpen) toastOpen.addEventListener('click', function () {
        if (activeExport) openBannerModal(activeExport);
    });
    if (toastDirect) toastDirect.addEventListener('click', function () {
        if (!activeExport) return;
        if (activeExport.pngUrl) {
            showBannerToast('Sending ' + activeExport.filename + ' directly to your browser downloader…', { type: 'success', duration: 5000 });
            submitServerAttachmentDownload(activeExport.pngUrl, activeExport.pngBlob, activeExport.filename);
        } else {
            triggerBlobAnchorDownload(activeExport.blobUrl, activeExport.filename);
        }
    });
    if (modalClose) modalClose.addEventListener('click', closeBannerModal);
    if (modal) modal.addEventListener('click', function (e) {
        if (e.target === modal || e.target === modal.firstElementChild) closeBannerModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) closeBannerModal();
    });

    if (modalDirectPng) modalDirectPng.addEventListener('click', function () {
        if (!activeExport) return;
        var orig = modalDirectPng.textContent;
        modalDirectPng.disabled = true;
        modalDirectPng.textContent = '⏳ Starting device download…';
        var done = function () {
            setTimeout(function () {
                modalDirectPng.disabled = false;
                modalDirectPng.textContent = orig;
            }, 1200);
        };
        if (activeExport.pngUrl) {
            submitServerAttachmentDownload(activeExport.pngUrl, activeExport.pngBlob, activeExport.filename).then(function (ok) {
                if (!ok) triggerBlobAnchorDownload(activeExport.blobUrl, activeExport.filename);
                done();
            });
        } else {
            triggerBlobAnchorDownload(activeExport.blobUrl, activeExport.filename);
            done();
        }
    });

    if (modalShare) modalShare.addEventListener('click', function () {
        if (!activeExport || !navigator.share) return;
        try {
            var file = new File([activeExport.pngBlob], activeExport.filename, { type: 'image/png' });
            navigator.share({
                files: [file],
                title: activeExport.title,
                text: activeExport.caption
            }).catch(function () {});
        } catch (e) {
            showBannerToast('Share unavailable — tap Save HD PNG to Device instead.', { type: 'warn' });
        }
    });

    if (modalJpg) modalJpg.addEventListener('click', function () {
        if (!activeExport || !activeExport.canvas) return;
        var orig = modalJpg.textContent;
        modalJpg.disabled = true;
        modalJpg.textContent = '⏳ Saving JPG…';
        canvasToBlobSafe(activeExport.canvas, 'image/jpeg', 0.94).then(function (jpgBlob) {
            var dev = detectDevice();
            if ((dev.isMobile || dev.isInAppWebView) && activeExport.pngUrl) {
                return submitServerAttachmentDownload(activeExport.pngUrl, jpgBlob, activeExport.jpgFilename).then(function (ok) {
                    if (!ok) {
                        var u = URL.createObjectURL(jpgBlob);
                        triggerBlobAnchorDownload(u, activeExport.jpgFilename);
                        setTimeout(function () { try { URL.revokeObjectURL(u); } catch (e) {} }, BLOB_REVOKE_MS);
                    }
                    showBannerToast('Saving ' + activeExport.jpgFilename + ' (' + formatBytes(jpgBlob.size) + ')', { type: 'success' });
                });
            }
            var jpgUrl = URL.createObjectURL(jpgBlob);
            triggerBlobAnchorDownload(jpgUrl, activeExport.jpgFilename);
            trackBannerDownload(activeExport.pngUrl);
            setTimeout(function () { try { URL.revokeObjectURL(jpgUrl); } catch (e) {} }, BLOB_REVOKE_MS);
            showBannerToast('Downloaded ' + activeExport.jpgFilename + ' (' + formatBytes(jpgBlob.size) + ')', { type: 'success' });
        }).catch(function () {
            showBannerToast('Could not encode JPG — use Save HD PNG instead.', { type: 'error' });
        }).finally(function () {
            setTimeout(function () {
                modalJpg.disabled = false;
                modalJpg.textContent = orig;
            }, 900);
        });
    });

    // Live customization controls
    var applyBtn = document.getElementById('kad-apply-custom');
    var resetBtn = document.getElementById('kad-reset-custom');
    function refreshPreviews() {
        var suffix = window.kadCustomQuerySuffix();
        document.querySelectorAll('.kad-banner-img').forEach(function (img) {
            var base = toSameOriginRelativeUrl(img.dataset.baseUrl || '');
            img.src = suffix ? (base + (base.includes('?') ? '&' : '?') + suffix) : base;
        });
        document.querySelectorAll('.kad-banner-svg-dl').forEach(function (a) {
            var base = toSameOriginRelativeUrl(a.dataset.baseDl || '');
            a.href = suffix ? (base + (base.indexOf('?') >= 0 ? '&' : '?') + suffix) : base;
        });
    }
    if (applyBtn) applyBtn.addEventListener('click', refreshPreviews);
    if (resetBtn) resetBtn.addEventListener('click', function () {
        ['kad-custom-hl', 'kad-custom-sub', 'kad-custom-cta'].forEach(function (id) {
            var i = document.getElementById(id);
            if (i) i.value = '';
        });
        refreshPreviews();
    });
})();
</script>
@endsection
tion
