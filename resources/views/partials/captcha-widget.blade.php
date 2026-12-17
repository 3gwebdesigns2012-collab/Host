{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
{{-- Multi-Provider CAPTCHA Widget supporting 11 methods. Usage: @include('partials.captcha-widget', ['formKey' => 'contact']) --}}
@php
    $fk = $formKey ?? 'contact';
    $svc = app(\App\Services\CaptchaService::class);
    $cap = $svc->forForm($fk);
    $active = $cap && $cap->is_enabled && $cap->method !== 'none';
@endphp

@if($active)
    {{-- Always emit silent honeypot trap + signed timestamp --}}
    <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
        <label for="kad_web_{{ $fk }}">Leave this field blank</label>
        <input type="text" id="kad_web_{{ $fk }}" name="kad_website_url" tabindex="-1" autocomplete="off" value="">
    </div>
    <input type="hidden" name="kad_form_ts" value="{{ $svc->generateTimestamp($fk) }}">

    @if($cap->method === 'math')
        @php
            $math = $svc->generateMathChallenge($fk);
        @endphp
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs font-bold text-slate-700 flex items-center gap-2">
                <span class="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-[#0b1325] text-white text-[11px]">🛡</span>
                <span>Human Check: <strong class="text-[#dc2626]">{{ $math['question'] }}</strong></span>
            </div>
            <input type="text" name="kad_math_answer" inputmode="numeric" required placeholder="Answer"
                   class="w-28 border border-slate-300 rounded-lg px-2.5 py-1.5 text-sm font-bold text-center bg-white focus:border-[#dc2626] outline-none">
        </div>

    @elseif($cap->method === 'image_svg')
        @php
            $img = $svc->generateImageChallenge($fk);
        @endphp
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-2.5" id="captcha-img-wrap-{{ $fk }}">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-700">🛡 Image Verification</span>
                <button type="button"
                        onclick="(async()=>{const r=await fetch('{{ route('captcha.refresh', $fk, false) }}');if(r.ok){const d=await r.json();document.getElementById('captcha-img-{{ $fk }}').src=d.svg_data_uri;}})()"
                        class="text-[11px] font-bold text-[#dc2626] hover:underline">↻ New Code</button>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <img id="captcha-img-{{ $fk }}" src="{{ $img['svg_data_uri'] }}" alt="Security code" class="h-12 w-44 rounded-lg border border-slate-300 bg-white select-none">
                <input type="text" name="kad_img_answer" maxlength="8" required autocomplete="off" placeholder="Enter 6 chars"
                       class="flex-1 min-w-[120px] uppercase tracking-widest border border-slate-300 rounded-lg px-3 py-2 text-sm font-extrabold text-center bg-white focus:border-[#dc2626] outline-none">
            </div>
        </div>

    @elseif($cap->method === 'slider')
        @php
            $sl = $svc->generateSliderChallenge($fk);
        @endphp
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-2" x-data="{ pos: 0, done: false }">
            <div class="flex items-center justify-between text-xs font-bold">
                <span class="text-slate-700" x-show="!done">🛡 Slide right to verify you are human</span>
                <span class="text-emerald-700" x-show="done" x-cloak>✓ Human verification complete</span>
                <span class="text-[11px] text-slate-500" x-text="pos + '%'"></span>
            </div>
            <input type="range" min="0" max="100" x-model.number="pos"
                   @input="if(pos >= 98){ pos = 100; done = true; } else { done = false; }"
                   class="w-full h-3 rounded-lg cursor-pointer accent-emerald-600">
            <input type="hidden" name="kad_slider_pos" :value="pos">
            <input type="hidden" name="kad_slider_token" :value="done ? '{{ $sl['token'] }}' : ''">
        </div>

    @elseif($cap->method === 'turnstile')
        @php
            $siteKey = $svc->publicKey('turnstile');
        @endphp
        @if($siteKey !== '')
            <div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-theme="light"></div>
            @once
                <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            @endonce
        @endif

    @elseif($cap->method === 'hcaptcha')
        @php
            $siteKey = $svc->publicKey('hcaptcha');
        @endphp
        @if($siteKey !== '')
            <div class="h-captcha" data-sitekey="{{ $siteKey }}"></div>
            @once
                <script src="https://js.hcaptcha.com/1/api.js" async defer></script>
            @endonce
        @endif

    @elseif($cap->method === 'recaptcha_v2')
        @php
            $siteKey = $svc->publicKey('recaptcha');
        @endphp
        @if($siteKey !== '')
            <div class="g-recaptcha" data-sitekey="{{ $siteKey }}"></div>
            @once
                <script src="https://www.google.com/recaptcha/api.js" async defer></script>
            @endonce
        @endif

    @elseif($cap->method === 'recaptcha_v2_invisible')
        @php $siteKey = $svc->publicKey('recaptcha'); @endphp
        @if($siteKey !== '')
            <div class="g-recaptcha" data-sitekey="{{ $siteKey }}" data-size="invisible"></div>
            @once <script src="https://www.google.com/recaptcha/api.js" async defer></script> @endonce
            <p class="text-[10px] text-slate-400">Protected by Google reCAPTCHA v2 Invisible.</p>
        @endif

    @elseif($cap->method === 'friendly_captcha')
        @php $siteKey = $svc->publicKey('friendly_captcha'); @endphp
        @if($siteKey !== '')
            <div class="frc-captcha" data-sitekey="{{ $siteKey }}"></div>
            @once <script type="module" src="https://cdn.jsdelivr.net/npm/friendly-challenge@0.9.14/widget.module.min.js" async defer></script> @endonce
        @endif

    @elseif($cap->method === 'altcha')
        @php $siteKey = $svc->publicKey('altcha'); @endphp
        @if($siteKey !== '')
            <altcha-widget challengeurl="{{ $siteKey }}"></altcha-widget>
            @once <script type="module" src="https://cdn.jsdelivr.net/npm/altcha/dist/altcha.min.js" async defer></script> @endonce
        @endif

    @elseif($cap->method === 'mtcaptcha')
        @php $siteKey = $svc->publicKey('mtcaptcha'); @endphp
        @if($siteKey !== '')
            <div class="mtcaptcha"></div>
            <script>window.mtcaptchaConfig = { sitekey: @json($siteKey) };</script>
            @once <script src="https://service.mtcaptcha.com/mtcv1/client/mtcaptcha.min.js" async defer></script> @endonce
        @endif

    @elseif($cap->method === 'geetest')
        @php $siteKey = $svc->publicKey('geetest'); $gUid = 'gt_'.preg_replace('/[^a-z0-9]/i', '', $fk).'_'.random_int(100, 999); @endphp
        @if($siteKey !== '')
            <div id="{{ $gUid }}" class="min-h-[44px]"></div>
            <input type="hidden" name="lot_number" id="{{ $gUid }}_lot">
            <input type="hidden" name="captcha_output" id="{{ $gUid }}_out">
            <input type="hidden" name="pass_token" id="{{ $gUid }}_pass">
            <input type="hidden" name="gen_time" id="{{ $gUid }}_time">
            @once <script src="https://static.geetest.com/v4/gt4.js" async defer></script> @endonce
            <script>
                window.addEventListener('load', function () {
                    if (typeof window.initGeetest4 !== 'function') return;
                    window.initGeetest4({ captchaId: @json($siteKey), product: 'float' }, function (c) {
                        c.appendTo('#{{ $gUid }}');
                        c.onSuccess(function () {
                            var r = c.getValidate() || {};
                            document.getElementById('{{ $gUid }}_lot').value = r.lot_number || '';
                            document.getElementById('{{ $gUid }}_out').value = r.captcha_output || '';
                            document.getElementById('{{ $gUid }}_pass').value = r.pass_token || '';
                            document.getElementById('{{ $gUid }}_time').value = r.gen_time || '';
                        });
                    });
                });
            </script>
        @endif

    @elseif($cap->method === 'arkose')
        @php $siteKey = $svc->publicKey('arkose'); @endphp
        @if($siteKey !== '')
            <input type="hidden" name="fc-token" value="">
            <script src="https://client-api.arkoselabs.com/v2/{{ urlencode($siteKey) }}/api.js" async defer></script>
        @endif

    @elseif($cap->method === 'datadome')
        @php $siteKey = $svc->publicKey('datadome'); @endphp
        @if($siteKey !== '')
            <input type="hidden" name="datadome-captcha-token" value="">
            <script>window.ddjskey = @json($siteKey);</script>
            @once <script src="https://js.datadome.co/tags.js" async defer></script> @endonce
            <p class="text-[10px] text-slate-400">Protected by DataDome Anti-Bot Verification.</p>
        @endif

    @elseif($cap->method === 'aws_waf')
        @php $siteKey = $svc->publicKey('aws_waf'); $awEp = $svc->endpoint('aws_waf'); @endphp
        @if($siteKey !== '')
            <input type="hidden" name="aws-waf-token" value="">
            @if($awEp !== '')
                <script src="{{ $awEp }}" async defer></script>
            @endif
            <p class="text-[10px] text-slate-400">Protected by AWS WAF CAPTCHA.</p>
        @endif

    @elseif($cap->method === 'capy')
        @php $siteKey = $svc->publicKey('capy'); @endphp
        @if($siteKey !== '')
            <div class="capy-puzzle"><script src="https://www.capy.me/puzzle/get_js/?k={{ urlencode($siteKey) }}" async defer></script></div>
        @endif

    @elseif($cap->method === 'procaptcha')
        @php $siteKey = $svc->publicKey('procaptcha'); @endphp
        @if($siteKey !== '')
            <div class="procaptcha" data-sitekey="{{ $siteKey }}"></div>
            @once <script type="module" src="https://js.prosopo.io/js/procaptcha.bundle.js" async defer></script> @endonce
        @endif

    @elseif($cap->method === 'recaptcha_v3')
        @php
            $siteKey = $svc->publicKey('recaptcha');
        @endphp
        @if($siteKey !== '')
            <input type="hidden" name="g-recaptcha-response" id="recaptcha_v3_{{ $fk }}">
            @once
                <script src="https://www.google.com/recaptcha/api.js?render={{ $siteKey }}"></script>
            @endonce
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    if (window.grecaptcha) {
                        window.grecaptcha.ready(function () {
                            window.grecaptcha.execute(@json($siteKey), { action: @json($fk) }).then(function (token) {
                                var el = document.getElementById('recaptcha_v3_{{ $fk }}');
                                if (el) el.value = token;
                            });
                        });
                    }
                });
            </script>
        @endif
    @endif

    @error('captcha')
        <p class="text-xs font-bold text-red-600 mt-1">{{ $message }}</p>
    @enderror
@endif
