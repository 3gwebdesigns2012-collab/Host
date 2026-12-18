{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'AI Video Generator & Recording Studio — '.$brand['trade_name'])
@section('content')
@php
    $firstTpl = $templates->first();
    $tplJsList = $templates->map(static function ($t) use ($vars) {
        return [
            'id' => $t->id,
            'cat' => $t->category?->slug ?? '',
            'cat_name' => $t->category?->name ?? 'General',
            'title' => $t->title,
            'banner_tag' => $t->interpolate((string) $t->banner_tag, $vars),
            'headline' => $t->interpolate((string) $t->headline_template, $vars),
            'subheadline' => $t->interpolate((string) ($t->subheadline_template ?? ''), $vars),
            'style' => $t->style_preset,
            'backdrop' => $t->backdrop_image,
            'ratio' => $t->default_aspect_ratio,
            'duration' => (int) $t->default_duration_sec,
            'ref_side' => $t->referral_badge_position ?: 'left',
            'featured' => (bool) $t->is_featured,
        ];
    })->values();
    $flagStripes = (array) ($vBrand->flag_stripe_colors_json ?: ['#000000', '#dc2626', '#ffffff', '#15803d']);
    $refCode = strtoupper((string) ($agent->coupon?->code ?: ($agent->referral_code ?: $agent->agent_code)));
    $agentCode = strtoupper((string) ($agent->agent_code ?: $refCode));
    $agentDisplayName = trim((string) ($agent->user?->name ?: 'Verified Agent'));
    $defaultRatio = $firstTpl?->default_aspect_ratio ?: '9:16';
@endphp

<div class="max-w-7xl mx-auto py-5 px-3 sm:px-6 space-y-5 text-xs" id="kad-video-studio-root">
    {{-- Compact Branded Broadcast Header --}}
    <div class="bg-gradient-to-br from-[#0b1325] via-slate-900 to-[#172554] text-white rounded-3xl p-4 sm:p-6 border border-slate-700/80 shadow-xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="space-y-1.5 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('sales-agent.dashboard', [], false) }}" class="px-2.5 py-0.5 rounded-full bg-white/10 hover:bg-white/20 text-slate-200 font-bold text-[10px] transition">← Partner Portal</a>
                    <span class="px-2.5 py-0.5 rounded-full bg-red-600 text-white font-black text-[10px] uppercase tracking-wider">📺 HD TV Studio</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 font-bold text-[10px]">{{ $templates->count() }} Templates · AI Green Screen · Front &amp; Back HD Cam</span>
                </div>
                <h1 class="text-xl sm:text-3xl font-black tracking-tight">Referral Partner Video Studio</h1>
                <p class="text-slate-300 text-[11px] sm:text-xs max-w-2xl">
                    Stand on screen like a <strong>TV news anchor</strong> — your real room background is automatically replaced with the template in crisp HD, while your code
                    <code class="px-2 py-0.5 rounded bg-amber-400 text-slate-950 font-black">{{ $refCode }}</code> stays locked in a safe zone off your face.
                </p>
            </div>
            <div class="grid grid-cols-3 gap-2 text-center shrink-0">
                <div class="bg-white/10 border border-white/10 rounded-xl px-3 py-2">
                    <p class="text-base sm:text-lg font-black">{{ $monthCount }}/{{ $vBrand->monthly_video_quota }}</p>
                    <p class="text-[10px] text-slate-300">Monthly</p>
                </div>
                <div class="bg-white/10 border border-white/10 rounded-xl px-3 py-2">
                    <p class="text-base sm:text-lg font-black text-emerald-400">{{ $totalShares }}</p>
                    <p class="text-[10px] text-slate-300">Shares</p>
                </div>
                <div class="bg-white/10 border border-white/10 rounded-xl px-3 py-2">
                    <p class="text-base sm:text-lg font-black text-amber-300">{{ $totalClicks }}</p>
                    <p class="text-[10px] text-slate-300">Clicks</p>
                </div>
            </div>
        </div>

        {{-- Effortless 3-Step Quick Guide Strip --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-3 border-t border-white/10 text-[11px]">
            <div class="flex items-center gap-2.5 bg-white/5 rounded-xl px-3 py-2">
                <span class="w-6 h-6 rounded-full bg-sky-500 text-slate-950 font-black flex items-center justify-center shrink-0">1</span>
                <span class="text-slate-200"><strong class="text-white">Turn On Camera</strong> — choose <strong>Front</strong> (selfie) or <strong>Back</strong> (useful for screen and workspace shots).</span>
            </div>
            <div class="flex items-center gap-2.5 bg-white/5 rounded-xl px-3 py-2">
                <span class="w-6 h-6 rounded-full bg-amber-400 text-slate-950 font-black flex items-center justify-center shrink-0">2</span>
                <span class="text-slate-200"><strong class="text-white">Pick Size &amp; Template</strong> — AI removes your room background automatically.</span>
            </div>
            <div class="flex items-center gap-2.5 bg-white/5 rounded-xl px-3 py-2">
                <span class="w-6 h-6 rounded-full bg-red-500 text-white font-black flex items-center justify-center shrink-0">3</span>
                <span class="text-slate-200"><strong class="text-white">Record, Preview &amp; Share</strong> — save HD MP4/WebM straight to WhatsApp &amp; TikTok.</span>
            </div>
        </div>
    </div>

    {{-- Main 2-Column Interactive TV Studio --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
        {{-- LEFT: Live HD Composite Stage + One-Tap Framing & Recording Transport --}}
        <div class="xl:col-span-7 space-y-4">
            <div class="bg-slate-950 rounded-3xl p-3 sm:p-4 border border-slate-800 shadow-2xl space-y-3">
                {{-- Top Status & Telemetry Strip --}}
                <div class="flex flex-wrap items-center justify-between gap-2 text-white">
                    <div class="flex items-center gap-2 min-w-0">
                        <span id="vs-rec-dot" class="w-2.5 h-2.5 rounded-full bg-slate-500 shrink-0"></span>
                        <span id="vs-status" class="font-bold text-[11px] text-slate-200 truncate">Ready — Tap Enable Camera &amp; choose Front or Back lens</span>
                    </div>
                    <div class="flex items-center gap-1.5 font-mono text-[10px] shrink-0">
                        <span id="vs-fps-badge" class="hidden px-2 py-0.5 rounded bg-slate-800 text-sky-300 font-bold">30 FPS</span>
                        <span id="vs-res-badge" class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 font-bold">HD</span>
                        <span id="vs-timer" class="px-2 py-0.5 rounded bg-slate-800 text-emerald-300 font-bold">00:00</span>
                        <span id="vs-ratio-badge" class="px-2 py-0.5 rounded bg-red-600 font-black">{{ $defaultRatio }}</span>
                    </div>
                </div>

                {{-- Quick Aspect Ratio Selector Pills --}}
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <div class="flex flex-wrap items-center gap-1.5" id="vs-ratio-pills">
                        <button type="button" data-ratio="9:16" class="vs-ratio-btn px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold border border-slate-700">📱 9:16 Status / TikTok</button>
                        <button type="button" data-ratio="16:9" class="vs-ratio-btn px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold border border-slate-700">📺 16:9 TV / YouTube</button>
                        <button type="button" data-ratio="4:5" class="vs-ratio-btn px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold border border-slate-700">📷 4:5 Instagram</button>
                        <button type="button" data-ratio="1:1" class="vs-ratio-btn px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold border border-slate-700">⬜ 1:1 Square</button>
                    </div>
                    <select id="vs-in-quality" class="px-2.5 py-1 rounded-lg bg-slate-900 border border-slate-700 text-emerald-300 font-bold text-[10px]" title="Recording video sharpness & bitrate">
                        <option value="hd" selected>✨ HD Crisp (5.5 Mbps · Smooth)</option>
                        <option value="ultra">💎 Full HD 1080p (8.5 Mbps)</option>
                        <option value="fast">⚡ WhatsApp Light (3.5 Mbps)</option>
                    </select>
                </div>

                {{-- Live Composited Broadcast Canvas Stage --}}
                <div class="relative w-full bg-black rounded-2xl overflow-hidden flex items-center justify-center min-h-[300px] sm:min-h-[420px]">
                    <canvas id="vs-canvas" width="1280" height="720" class="max-w-full max-h-[540px] w-auto h-auto rounded-xl shadow-lg"></canvas>

                    {{-- CRITICAL: Never use display:none (`hidden`) on <video> — Android Chrome suspends hardware frame decoding for hidden videos, causing a solid black cutout! --}}
                    <video id="vs-cam-video" autoplay playsinline webkit-playsinline muted
                           style="position:fixed;left:-9999px;top:0;width:16px;height:16px;opacity:0.001;pointer-events:none;"></video>

                    {{-- High-resolution presenter canvas + compact decoupled AI mask canvases (for razor-sharp face @ smooth 30 FPS) --}}
                    <canvas id="vs-seg-canvas" width="960" height="720" class="hidden"></canvas>
                    <canvas id="vs-ai-canvas" width="320" height="240" class="hidden"></canvas>
                    <canvas id="vs-mask-canvas" width="320" height="240" class="hidden"></canvas>
                    <canvas id="vs-mask-feather" width="320" height="240" class="hidden"></canvas>
                    <canvas id="vs-raw-canvas" width="160" height="120" class="hidden"></canvas>
                    <canvas id="vs-bgplate-canvas" width="160" height="120" class="hidden"></canvas>
                    <canvas id="vs-bg-cache" width="1280" height="720" class="hidden"></canvas>

                    {{-- Optional Live Raw Camera Sensor Mini-Monitor (hidden from exported recording) --}}
                    <canvas id="vs-pip-monitor" width="160" height="120" class="hidden absolute bottom-2.5 right-2.5 w-24 sm:w-32 rounded-lg border-2 border-emerald-400 shadow-lg z-10 pointer-events-none bg-slate-900"></canvas>

                    {{-- Active Lens + AI Background Cutout Status Pill --}}
                    <span id="vs-lens-badge" class="hidden absolute top-2.5 left-2.5 px-2.5 py-1 rounded-full bg-slate-950/85 border border-sky-400/60 text-sky-200 text-[10px] font-black z-10 pointer-events-none">🤳 Front Cam</span>
                    <span id="vs-ai-badge" class="hidden absolute top-2.5 right-2.5 px-2.5 py-1 rounded-full bg-slate-950/85 border border-emerald-400/60 text-emerald-300 text-[10px] font-black z-10 pointer-events-none">✨ AI BG Engine: Ready</span>

                    {{-- Subtle Center Eye-Line Guide when camera is on (NEVER baked into recorded video!) --}}
                    <div id="vs-guide-overlay" class="hidden absolute inset-0 pointer-events-none z-10 border border-dashed border-white/15">
                        <div class="absolute left-0 right-0 border-t border-dashed border-amber-300/35" style="top: 44%;">
                            <span class="ml-2 px-1.5 py-0.5 rounded bg-black/60 text-[9px] text-amber-200 font-bold">Ideal eye line (hidden in recording)</span>
                        </div>
                    </div>

                    {{-- 3-2-1 Countdown Overlay --}}
                    <div id="vs-countdown" class="hidden absolute inset-0 bg-black/75 backdrop-blur-sm flex flex-col items-center justify-center text-white z-20">
                        <span id="vs-countdown-num" class="text-8xl font-black drop-shadow-2xl">3</span>
                        <span class="text-xs font-bold text-amber-300 uppercase tracking-widest mt-2">Look at the camera lens &amp; smile</span>
                    </div>

                    {{-- Scrolling Teleprompter Overlay (NOT baked into exported video!) --}}
                    <div id="vs-prompter-box" class="hidden absolute top-3 inset-x-4 sm:inset-x-8 max-h-28 overflow-hidden bg-slate-950/80 backdrop-blur-sm text-white rounded-xl px-4 py-2 border border-amber-300/40 pointer-events-none z-10">
                        <p class="text-[9px] uppercase tracking-wider text-amber-300 font-black">📜 Teleprompter (only you see this — hidden in video)</p>
                        <div id="vs-prompter-text" class="text-sm font-bold leading-snug mt-1 will-change-transform"></div>
                    </div>
                </div>

                {{-- One-Tap Broadcast Framing Presets (TV News Anchor is Default!) --}}
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-2 space-y-1.5">
                    <div class="flex items-center justify-between px-1">
                        <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">📺 On-Screen Layout</span>
                        <span id="vs-frame-hint" class="text-[10px] text-emerald-300 font-bold">Half-screen+ TV Anchor · Room BG Removed</span>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-1.5" id="vs-framing-bar">
                        <button type="button" data-frame="tv_anchor" class="vs-frame-btn px-2 py-2 rounded-xl bg-red-600 text-white font-black text-[10px] text-center shadow">📺 TV Anchor<br><span class="font-semibold opacity-90 text-[9px]">BG Removed</span></button>
                        <button type="button" data-frame="close_anchor" class="vs-frame-btn px-2 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-[10px] text-center">🎬 Close Anchor<br><span class="opacity-75 text-[9px]">Large Cutout</span></button>
                        <button type="button" data-frame="full_camera" class="vs-frame-btn px-2 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-[10px] text-center">🎬 Full Cam<br><span class="opacity-75 text-[9px]">Service Demo</span></button>
                        <button type="button" data-frame="studio_frame" class="vs-frame-btn px-2 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-[10px] text-center">🖼️ Studio Box<br><span class="opacity-75 text-[9px]">Framed TV</span></button>
                        <button type="button" data-frame="voice_only" class="vs-frame-btn col-span-2 sm:col-span-1 px-2 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-[10px] text-center">🎙️ Voice Only<br><span class="opacity-75 text-[9px]">No Camera</span></button>
                    </div>
                </div>

                {{-- Back-Camera Smart Notice Bar (shown when rear camera is active) --}}
                <div id="vs-backcam-tip" class="hidden rounded-xl border border-sky-500/40 bg-sky-950/60 text-sky-100 px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[10px]">
                    <span>📷 <strong>Back HD Camera Active</strong> (mirror auto-off so logos &amp; plates read normally).</span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" id="vs-tip-anchor" class="px-2 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-black">Filming Agent (Remove BG)</button>
                        <button type="button" id="vs-tip-service" class="px-2 py-1 rounded-lg bg-sky-600 hover:bg-sky-500 text-white font-black">Service Demo (Full Screen)</button>
                    </div>
                </div>

                {{-- Camera / Microphone Permission Recovery Banner --}}
                <div id="vs-perm-banner" class="hidden rounded-2xl border border-amber-400/70 bg-amber-950/90 text-amber-100 p-3 text-[11px] space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="font-black text-amber-300" id="vs-perm-title">⚠️ Camera &amp; Microphone Permission Required</p>
                            <p class="mt-0.5 leading-snug" id="vs-perm-msg">Tap the lock / tune icon beside the website URL in your browser address bar → Permissions → set <strong>Camera</strong> and <strong>Microphone</strong> to <strong>Allow</strong>, then tap Retry.</p>
                        </div>
                        <button type="button" id="vs-btn-retry-cam" class="shrink-0 px-3 py-1.5 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 font-black">🔄 Retry</button>
                    </div>
                </div>

                {{-- Step 1: Camera Controls — Explicit Front / Back Selector + Lens Picker --}}
                <div class="bg-slate-900 rounded-2xl p-2.5 space-y-2 border border-slate-800">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="vs-btn-cam" class="px-3.5 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-black shadow-sm">📷 Enable Camera &amp; Mic</button>

                        {{-- Always-visible Front / Back Segmented Switch --}}
                        <div class="inline-flex rounded-xl bg-slate-950 p-1 border border-slate-700" role="group" aria-label="Camera lens selector">
                            <button type="button" id="vs-btn-front" class="px-3 py-1.5 rounded-lg bg-sky-600 text-white font-black text-[11px] transition">🤳 Front</button>
                            <button type="button" id="vs-btn-back" class="px-3 py-1.5 rounded-lg text-slate-300 hover:text-white font-bold text-[11px] transition">📷 Back</button>
                        </div>

                        <button type="button" id="vs-btn-flip" class="px-3 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-sky-300 font-bold border border-slate-600" title="Switch between front selfie and rear HD camera">🔄 Flip Cam</button>

                        <select id="vs-cam-select" class="hidden flex-1 min-w-[140px] px-2.5 py-2 rounded-xl bg-slate-950 border border-slate-700 text-slate-200 font-bold text-[11px]" aria-label="Choose specific camera lens"></select>

                        <button type="button" id="vs-btn-cam-stop" class="hidden px-2.5 py-2 rounded-xl bg-slate-800 hover:bg-red-900/70 text-slate-300 hover:text-red-200 font-bold text-[10px] border border-slate-700" title="Turn off camera">⏹ Cam Off</button>
                    </div>

                    {{-- Live Mic Level Meter + Permission Pills --}}
                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-300 pt-1 border-t border-slate-800">
                        <div class="flex items-center gap-2 flex-grow min-w-[150px]">
                            <span class="font-bold">🎙️ Mic:</span>
                            <div class="flex-grow h-2.5 bg-slate-950 rounded-full overflow-hidden border border-slate-800">
                                <div id="vs-meter-bar" class="h-full bg-emerald-500 transition-all duration-75" style="width: 4%"></div>
                            </div>
                            <span id="vs-audio-alert" class="text-[10px] font-bold text-slate-400 w-14 text-right">Idle</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 text-[10px]">
                            <span id="vs-perm-cam-pill" class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 font-bold">📷 Cam: Tap Enable</span>
                            <span id="vs-perm-mic-pill" class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 font-bold">🎙️ Mic: Tap Enable</span>
                        </div>
                    </div>
                </div>

                {{-- Recording Transport Bar --}}
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="vs-btn-record" class="flex-1 min-w-[175px] px-4 py-3 rounded-xl bg-red-600 hover:bg-red-500 active:scale-[0.99] transition text-white font-black text-xs shadow-lg">⏺ Start Recording (3-2-1)</button>
                    <button type="button" id="vs-btn-pause" disabled class="px-3.5 py-3 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold disabled:opacity-40">⏸ Pause</button>
                    <button type="button" id="vs-btn-stop" disabled class="px-4 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black disabled:opacity-40">⏹ Stop &amp; Review</button>
                    <button type="button" id="vs-btn-tts" class="px-3 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold" title="Listen to AI Voice reading your script">🗣️ AI Voice</button>
                    <button type="button" id="vs-btn-snapshot" class="px-3 py-3 rounded-xl bg-slate-700 hover:bg-slate-600 text-white font-bold" title="Save HD PNG still poster">📸 Poster</button>
                </div>

                {{-- Completed Export Preview & Easy Download / Native Share Bar --}}
                <div id="vs-export-result" class="hidden bg-emerald-950/95 border border-emerald-500 rounded-2xl p-3.5 text-white space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="font-black text-emerald-300 text-xs">✓ Your HD Broadcast Video is Ready!</p>
                            <p id="vs-export-meta" class="text-[10px] text-emerald-100/80 mt-0.5"></p>
                        </div>
                        <button type="button" id="vs-btn-retake" class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-[10px] font-bold">🔄 New Take</button>
                    </div>
                    <video id="vs-preview-player" controls playsinline webkit-playsinline class="w-full max-h-64 rounded-xl bg-black border border-emerald-700/60"></video>
                    <div class="flex flex-wrap gap-2">
                        <a id="vs-dl-link" href="#" download="agent-promo.mp4" class="flex-1 text-center px-3.5 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black">⬇ Download HD Video</a>
                        <button type="button" id="vs-btn-native-share" class="hidden px-3.5 py-2.5 rounded-xl bg-sky-500 hover:bg-sky-400 text-slate-950 font-black">📤 Share to WhatsApp / Gallery</button>
                        <button type="button" id="vs-btn-save-cloud" class="px-3.5 py-2.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black">☁️ Save &amp; Get Tracked Link</button>
                    </div>
                    <p id="vs-export-tip" class="text-[10px] text-emerald-200/80">Tip: If your phone browser doesn't start the download immediately, tap <strong>Share to WhatsApp / Gallery</strong> or <strong>Save &amp; Get Tracked Link</strong> for a direct server file download.</p>
                    <div id="vs-share-bar" class="hidden pt-2 border-t border-emerald-800 flex flex-wrap items-center gap-2 text-[11px]"></div>
                </div>
            </div>
        </div>

        {{-- RIGHT: Clean, Easy Broadcast Controls (Text, AI Script, Music & Collapsible Fine-Tune) --}}
        <div class="xl:col-span-5 space-y-4">
            {{-- 1. Template Headline, On-Screen Name & Background Mode --}}
            <div class="bg-white border border-slate-200 rounded-2xl p-4 space-y-3 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-black text-sm text-slate-900">1. Headline, Badge &amp; Studio Look</h2>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 font-black text-[10px]">Code: {{ $refCode }}</span>
                </div>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="font-bold block mb-1 text-slate-700">Top Tag / Badge</label>
                        <input id="vs-in-badge" type="text" value="{{ $firstTpl ? $firstTpl->interpolate((string) $firstTpl->banner_tag, $vars) : 'BREAKING NEWS' }}" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 font-bold">
                    </div>
                    <div>
                        <label class="font-bold block mb-1 text-slate-700">Referral Code Zone</label>
                        <select id="vs-in-refside" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 font-bold text-emerald-800">
                            <option value="left">⬅ Left Safe Zone</option>
                            <option value="right">➡ Right Safe Zone</option>
                            <option value="bottom-left">↙ Bottom-Left Corner</option>
                            <option value="bottom-right">↘ Bottom-Right Corner</option>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label class="font-bold block mb-1 text-slate-700">Main Screen Headline</label>
                        <input id="vs-in-headline" type="text" value="{{ $firstTpl ? $firstTpl->interpolate((string) $firstTpl->headline_template, $vars) : 'Digital Services for Growing Teams' }}" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 font-bold">
                    </div>
                    <div class="col-span-2">
                        <label class="font-bold block mb-1 text-slate-700">Scrolling Ticker Text</label>
                        <input id="vs-in-sub" type="text" value="{{ $firstTpl ? $firstTpl->interpolate((string) ($firstTpl->subheadline_template ?? ''), $vars) : 'Digital Services • Clear Scope • Human Support' }}" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300">
                    </div>
                    <div>
                        <label class="font-bold block mb-1 text-slate-700">Background Mode</label>
                        <select id="vs-in-bgmode" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 font-bold">
                            <option value="ai_auto">🪄 Auto Remove Real BG → Template</option>
                            <option value="full_camera">🎥 Full HD Presenter + Service Overlay</option>
                            <option value="chroma_key">🟢 Green/Blue Chroma-Key</option>
                            <option value="studio_frame">🖼️ Rounded Studio Box</option>
                            <option value="voice_only">🎙️ Voice-Over Only (No Cam)</option>
                        </select>
                    </div>
                    <div>
                        <label class="font-bold block mb-1 text-slate-700">Platform Preset</label>
                        <select id="vs-in-preset" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300">
                            @foreach($presets as $pr)
                                <option value="{{ $pr->slug }}" data-ratio="{{ $pr->aspect_ratio }}" data-w="{{ $pr->width }}" data-h="{{ $pr->height }}" data-fmt="{{ $pr->recommended_format }}">{{ $pr->label }} ({{ $pr->aspect_ratio }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 pt-1 text-[11px]">
                    <label class="flex items-center gap-1 font-bold text-emerald-800"><input type="checkbox" id="vs-chk-video-ai" checked> ✨ Studio Lighting &amp; Clarity</label>
                    <label class="flex items-center gap-1 font-bold text-sky-800"><input type="checkbox" id="vs-chk-voice-ai" checked> 🎙️ Studio Voice Clarity</label>
                    <label class="flex items-center gap-1 font-bold text-slate-800"><input type="checkbox" id="vs-chk-prompter" checked> 📜 Teleprompter</label>
                    <label class="flex items-center gap-1 font-bold text-slate-700"><input type="checkbox" id="vs-chk-nameplate" checked> 🪪 Name Tag</label>
                </div>

                {{-- Collapsible Pro Fine-Tuning Drawer (Keeps Studio Simple & Clean!) --}}
                <details class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-[11px]">
                    <summary class="cursor-pointer font-black text-slate-800 select-none">⚙️ Fine-Tune Framing, Lighting &amp; BG Cutout (Optional)</summary>
                    <div class="mt-3 space-y-2.5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-2 text-slate-700">
                            <label class="space-y-0.5">
                                <span class="flex justify-between font-bold"><span>Anchor Size</span><span id="vs-lbl-scale" class="font-mono text-slate-500">100%</span></span>
                                <input type="range" id="vs-person-scale" min="75" max="135" value="100" class="w-full">
                            </label>
                            <label class="space-y-0.5">
                                <span class="flex justify-between font-bold"><span>Headroom / Vertical</span><span id="vs-lbl-head" class="font-mono text-slate-500">Auto</span></span>
                                <input type="range" id="vs-headroom" min="0" max="45" value="12" class="w-full">
                            </label>
                            <label class="space-y-0.5">
                                <span class="flex justify-between font-bold"><span>Face Brightness</span><span id="vs-lbl-bright" class="font-mono text-slate-500">106%</span></span>
                                <input type="range" id="vs-bright" min="85" max="135" value="106" class="w-full">
                            </label>
                            <label class="space-y-0.5">
                                <span class="flex justify-between font-bold"><span>Edge Softness</span><span id="vs-lbl-blur" class="font-mono text-slate-500">2.0px</span></span>
                                <input type="range" id="vs-edge-blur" min="0" max="5" step="0.5" value="2" class="w-full">
                            </label>
                            <label class="space-y-0.5">
                                <span class="flex justify-between font-bold"><span>BG Cutout Tightness</span><span id="vs-lbl-thresh" class="font-mono text-slate-500">48</span></span>
                                <input type="range" id="vs-bg-thresh" min="15" max="85" value="48" class="w-full">
                            </label>
                            <label class="space-y-0.5">
                                <span class="flex justify-between font-bold"><span>Prompter Speed</span><span id="vs-lbl-speed" class="font-mono text-slate-500">3</span></span>
                                <input type="range" id="vs-prompter-speed" min="1" max="10" value="3" class="w-full">
                            </label>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                            <div>
                                <label class="font-bold block mb-1 text-slate-700">AI Cutout Precision</label>
                                <select id="vs-ai-model" class="w-full px-2 py-1 rounded-lg border border-slate-300 bg-white font-bold text-[10px]">
                                    <option value="1" selected>⚡ Smooth 30 FPS (Recommended Mobile)</option>
                                    <option value="0">🎯 Ultra-Sharp Hair (Fast Phone / PC)</option>
                                </select>
                            </div>
                            <div>
                                <label class="font-bold block mb-1 text-slate-700">On-Screen Anchor Name</label>
                                <input id="vs-in-anchor-name" type="text" maxlength="44" value="{{ $agentDisplayName }}" class="w-full px-2 py-1 rounded-lg border border-slate-300 bg-white text-[11px]">
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            <label class="flex items-center gap-1 font-bold text-slate-700"><input type="checkbox" id="vs-chk-mirror" checked> Mirror Front Cam</label>
                            <label class="flex items-center gap-1 font-bold text-slate-700"><input type="checkbox" id="vs-chk-guide"> Eye-Line Guide</label>
                            <label class="flex items-center gap-1 font-bold text-slate-700"><input type="checkbox" id="vs-chk-pip"> Raw Cam Preview</label>
                            <label class="flex items-center gap-1 font-bold text-slate-700"><input type="checkbox" id="vs-chk-live-dot" checked> ● LIVE Dot</label>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1.5 border-t border-slate-200">
                            <button type="button" id="vs-btn-plate" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-amber-300 font-bold text-[10px]" title="Step briefly aside and click to capture an empty room frame for offline backup subtraction">🪄 Capture Room BG (Offline Backup)</button>
                            <button type="button" id="vs-btn-reset-tune" class="px-2.5 py-1.5 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-[10px]">Reset Defaults</button>
                        </div>
                    </div>
                </details>
            </div>

            {{-- 2. AI Script Writer & Teleprompter --}}
            <div class="bg-white border border-slate-200 rounded-2xl p-4 space-y-2.5 shadow-sm">
                <h2 class="font-black text-sm text-slate-900">2. ✨ AI Script &amp; Teleprompter</h2>
                <div class="grid grid-cols-3 gap-2">
                    <select id="vs-sc-lang" class="px-2 py-1.5 rounded-lg border border-slate-300 font-semibold">
                        <option value="en">English</option>
                        <option value="sw">Kiswahili</option>
                        <option value="fr">Français</option>
                        <option value="ar">العربية</option>
                        <option value="lg">Luganda</option>
                        <option value="pt">Português</option>
                    </select>
                    <select id="vs-sc-tone" class="px-2 py-1.5 rounded-lg border border-slate-300">
                        <option value="urgent">Urgent</option>
                        <option value="authoritative">Authoritative</option>
                        <option value="friendly">Friendly</option>
                        <option value="professional" selected>Professional</option>
                        <option value="playful">Playful</option>
                    </select>
                    <select id="vs-sc-dur" class="px-2 py-1.5 rounded-lg border border-slate-300">
                        <option value="15">15 sec (~35w)</option>
                        <option value="30" selected>30 sec (~75w)</option>
                        <option value="60">60 sec (~150w)</option>
                    </select>
                </div>
                <div class="flex gap-2">
                    <input id="vs-sc-topic" type="text" placeholder="Topic (e.g. software, hosting, digital operations)..." value="Digital Services for Growing Teams" class="flex-grow px-2.5 py-1.5 rounded-lg border border-slate-300">
                    <button type="button" id="vs-btn-genscript" class="px-3.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-extrabold shrink-0">✨ Generate 3</button>
                </div>
                <div id="vs-var-tabs" class="hidden flex flex-wrap gap-1.5"></div>
                <textarea id="vs-script" rows="4" class="w-full p-2.5 rounded-xl border border-slate-300 text-xs leading-relaxed tinymce-editor" placeholder="Write or AI-generate your teleprompter &amp; voice-over script...">Discover {{ $brand['trade_name'] }} — a digital services partner for organizations in {{ $brand['country_name'] ?? 'your region' }}. Share your goals, explore the service catalogue and request a project proposal at {{ $tenantDomain }}. Use my referral code {{ $refCode }}.</textarea>
                <p id="vs-hashtags" class="text-[11px] text-sky-700 font-semibold">#DigitalServices #Technology #Remitova #{{ preg_replace('/[^A-Za-z0-9]/', '', (string) ($brand['country_name'] ?? 'Africa')) }}</p>
            </div>

            {{-- 3. Music Auto-Ducking & AI Voices --}}
            <div class="bg-white border border-slate-200 rounded-2xl p-4 space-y-2.5 shadow-sm">
                <h2 class="font-black text-sm text-slate-900">3. 🎵 Background Music &amp; AI Voices</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div>
                        <label class="font-bold block mb-1 text-slate-700">Background Music Track</label>
                        <select id="vs-in-music" class="w-full px-2 py-1.5 rounded-lg border border-slate-300">
                            <option value="none">— No Background Music —</option>
                            @foreach($musicTracks as $mt)
                                <option value="{{ $mt->synth_preset }}" data-bpm="{{ $mt->bpm }}">{{ $mt->title }} ({{ $mt->bpm }} BPM)</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="font-bold block mb-1 text-slate-700">AI TTS Voice Profile</label>
                        <select id="vs-in-voice" class="w-full px-2 py-1.5 rounded-lg border border-slate-300">
                            @foreach($voices as $vp)
                                <option value="{{ $vp->browser_lang_hint }}" data-rate="{{ $vp->default_rate }}" data-pitch="{{ $vp->default_pitch }}">{{ $vp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>Auto-ducking gently lowers music (-14 dB) while you speak.</span>
                    <button type="button" id="vs-btn-music-toggle" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-slate-800">▶ Test Beat</button>
                </div>
            </div>

            {{-- Quick Pro Recording Tips Card --}}
            <div class="bg-amber-50 border border-amber-200 rounded-2xl p-3.5 text-[11px] text-amber-950 space-y-1">
                <p class="font-black text-amber-900">💡 Quick Tips for TV-Quality Videos</p>
                <ul class="list-disc pl-4 space-y-0.5 text-amber-900/90">
                    <li>Face a window or bright light (avoid strong light behind your back).</li>
                    <li>For the <strong>sharpest image</strong>, switch to the <strong>📷 Back Camera</strong> on a stand or have a teammate hold it.</li>
                    <li>Stand an arm's length away so your head &amp; shoulders sit cleanly above the news bar.</li>
                </ul>
            </div>
        </div>
    </div>

    {{-- 120-Template Gallery Browser --}}
    <div class="bg-white border border-slate-200 rounded-3xl p-4 sm:p-5 space-y-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-black text-slate-900">🎨 Broadcast Template Backgrounds ({{ $templates->count() }} Templates)</h2>
                <p class="text-slate-500">Tap any template to replace your studio background, headline, badge, and referral code position instantly.</p>
            </div>
            <input id="vs-tpl-search" type="text" placeholder="Search templates (e.g. digital services, technology, business)..." class="px-3.5 py-2 rounded-xl border border-slate-300 w-full sm:w-72 text-xs">
        </div>

        <div class="flex flex-wrap gap-1.5" id="vs-cat-pills">
            <button type="button" data-cat="" class="vs-cat-btn px-3 py-1.5 rounded-full bg-slate-900 text-white font-bold text-[11px]">All ({{ $templates->count() }})</button>
            @foreach($categories as $cat)
                <button type="button" data-cat="{{ $cat->slug }}" class="vs-cat-btn px-3 py-1.5 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-[11px]">{{ $cat->icon }} {{ $cat->name }}</button>
            @endforeach
        </div>

        <div id="vs-tpl-grid" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 max-h-[520px] overflow-y-auto pr-1"></div>
    </div>

    {{-- My Saved Videos & Tracked UTM Sharing Library --}}
    <div class="bg-white border border-slate-200 rounded-3xl p-4 sm:p-5 space-y-3 shadow-sm">
        <h2 class="text-lg font-black text-slate-900">📚 My Saved Videos &amp; Tracked UTM Links ({{ $myVideos->count() }})</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            @forelse($myVideos as $mv)
                @php
                    $sUrl = route('video.share.redirect', ['token' => $mv->share_token]);
                    $dlUrl = $mv->video_path ? route('sales-agent.video-studio.download', $mv, false) : null;
                @endphp
                <div class="border border-slate-200 rounded-2xl p-3.5 space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded bg-red-100 text-red-700">{{ $mv->banner_tag }}</span>
                            <p class="font-extrabold text-slate-900 truncate mt-1">{{ $mv->title }}</p>
                            <p class="text-[10px] text-slate-500">{{ $mv->aspect_ratio }} · {{ $mv->duration_sec }}s · {{ strtoupper($mv->export_format ?: 'webm') }} · BG: {{ $mv->bg_removal_mode }}</p>
                        </div>
                        <span class="text-[10px] font-mono text-slate-400">{{ $mv->share_token }}</span>
                    </div>
                    <div class="flex justify-between text-[11px] bg-slate-50 rounded-lg px-2.5 py-1.5">
                        <span>Shares: <strong>{{ $mv->shares_count }}</strong></span>
                        <span>Clicks: <strong class="text-emerald-700">{{ $mv->clicks_count }}</strong></span>
                        <span>Sales: <strong>{{ $mv->conversions_count }}</strong></span>
                    </div>
                    <div class="flex flex-wrap gap-1.5 text-[10px]">
                        @if($dlUrl)
                            <a href="{{ $dlUrl }}" class="px-2.5 py-1 rounded bg-slate-900 hover:bg-slate-800 text-white font-bold">⬇ Video</a>
                        @endif
                        <a href="{{ route('sales-agent.video-studio.srt', $mv, false) }}" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 font-bold text-slate-800">CC .SRT</a>
                        <a href="https://wa.me/?text={{ rawurlencode($mv->headline_text.' — '.$sUrl) }}" target="_blank" rel="noopener" class="px-2 py-1 rounded bg-emerald-600 text-white font-bold">WhatsApp</a>
                        <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($sUrl) }}" target="_blank" rel="noopener" class="px-2 py-1 rounded bg-blue-600 text-white font-bold">Facebook</a>
                        <a href="https://twitter.com/intent/tweet?text={{ rawurlencode($mv->headline_text) }}&url={{ rawurlencode($sUrl) }}" target="_blank" rel="noopener" class="px-2 py-1 rounded bg-slate-800 text-white font-bold">X</a>
                    </div>
                </div>
            @empty
                <p class="col-span-full text-slate-400 text-center py-6">Record or export your first HD promotional video above to see tracked links here!</p>
            @endforelse
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    'use strict';

    var TEMPLATES = @json($tplJsList);
    var BRAND = {
        name: @json($brand['trade_name'] ?? 'Remitova'),
        domain: @json($tenantDomain),
        phone: @json($brand['phone_primary'] ?? ''),
        country: @json($brand['country_name'] ?? 'Kenya'),
        refCode: @json($refCode),
        agentCode: @json($agentCode),
        agentName: @json($agentDisplayName),
        primary: @json($vBrand->primary_color ?: '#dc2626'),
        secondary: @json($vBrand->secondary_color ?: '#0b1325'),
        accent: @json($vBrand->accent_color ?: '#facc15'),
        stripes: @json($flagStripes),
        disclaimer: @json($vBrand->legal_disclaimer ?: '')
    };

    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var CSRF = csrfMeta ? csrfMeta.content : '';
    // Same-origin relative URLs prevent Mixed Content fetch() errors behind TLS reverse proxies.
    var SCRIPT_URL = @json(route('sales-agent.video-studio.script', [], false));
    var SAVE_URL = @json(route('sales-agent.video-studio.save', [], false));

    var el = function (id) { return document.getElementById(id); };

    var canvas = el('vs-canvas');
    var ctx = canvas.getContext('2d', { alpha: false }) || canvas.getContext('2d');
    var camVideo = el('vs-cam-video');

    // Full-HD presenter compositing canvas (crisp eyes, face & clothing — never 640x360!)
    var segCanvas = el('vs-seg-canvas');
    var segCtx = segCanvas.getContext('2d');

    // Lightweight decoupled AI mask pipeline (runs smoothly at 30 FPS on mobile & desktop!)
    var aiCanvas = el('vs-ai-canvas');
    var aiCtx = aiCanvas.getContext('2d');
    var maskCanvas = el('vs-mask-canvas');
    var maskCtx = maskCanvas.getContext('2d', { willReadFrequently: true });
    var maskFeather = el('vs-mask-feather');
    var maskFeatherCtx = maskFeather.getContext('2d');

    // Ultra-fast 160px backup mask canvas (only used while Neural AI loads or offline)
    var rawCanvas = el('vs-raw-canvas');
    var rawCtx = rawCanvas.getContext('2d', { willReadFrequently: true });
    var bgPlateCanvas = el('vs-bgplate-canvas');
    var bgPlateCtx = bgPlateCanvas.getContext('2d', { willReadFrequently: true });

    // Cached offscreen static backdrop canvas (avoids repainting photo/gradients/stripes every frame!)
    var bgCache = el('vs-bg-cache');
    var bgCacheCtx = bgCache.getContext('2d', { alpha: false }) || bgCache.getContext('2d');
    var bgCacheDirty = true;

    var pipMonitor = el('vs-pip-monitor');
    var pipCtx = pipMonitor ? pipMonitor.getContext('2d') : null;

    var activeTpl = TEMPLATES[0] || {
        id: null,
        title: 'Promo',
        backdrop: '/images/remitova/service-default.svg',
        banner_tag: 'NO. 1 IN AFRICA',
        headline: 'Digital Services for Growing Teams',
        subheadline: 'Digital Services • Clear Scope • Human Support',
        ratio: '9:16',
        duration: 30,
        ref_side: 'left',
        style: 'luxury_gold'
    };

    var bgImg = new Image();
    bgImg.crossOrigin = 'anonymous';
    bgImg.onload = function () { bgCacheDirty = true; };
    bgImg.onerror = function () { bgCacheDirty = true; };
    bgImg.src = activeTpl.backdrop || '/images/remitova/service-default.svg';

    var currentRatio = activeTpl.ratio || '9:16';
    var currentFramePreset = 'tv_anchor'; // tv_anchor | close_anchor | full_camera | studio_frame | voice_only
    var camStream = null;
    var facingMode = 'user'; // 'user' | 'environment'
    var selectedDeviceId = '';
    var availableCameras = [];
    var camFrameWarm = false;
    var camSwitching = false;
    var bgPlateData = null;

    // MediaPipe Selfie Segmentation state with dual-CDN failover
    var MP_CDNS = [
        'https://cdn.jsdelivr.net/npm/@mediapipe/selfie_segmentation@0.1',
        'https://unpkg.com/@mediapipe/selfie_segmentation@0.1'
    ];
    var mpCdnIndex = 0;
    var mpSegmenter = null;
    var mpLoading = false;
    var mpReady = false;
    var mpBusy = false;
    var mpHasMask = false;
    var mpFailed = false;
    var lastSegVideoTime = -1;
    var lastSegSentAt = 0;
    var prevMaskAlpha = null; // Temporal smoothing buffer (eliminates hair edge flicker!)
    var alphaLut = new Uint8Array(256);

    // Cached backup frame timing
    var lastBackupMaskAt = 0;
    var hasBackupMask = false;

    // Audio & Recording state
    var audioCtx = null;
    var micAnalyser = null;
    var micDataArr = null;
    var enhancedDest = null;
    var musicGain = null;
    var musicTimer = null;
    var musicPlaying = false;
    var recorder = null;
    var recordedChunks = [];
    var lastBlob = null;
    var lastBlobUrl = '';
    var lastExportExt = 'webm';
    var lastExportMime = 'video/webm';
    var recStart = 0;
    var recPauseStarted = 0;
    var recPausedTotal = 0;
    var recPaused = false;
    var recDurationActual = 30;

    // Smooth delta-time animation & FPS telemetry
    var lastFrameTs = 0;
    var fpsAccum = 0;
    var fpsCount = 0;
    var fpsLastUpdate = 0;
    var tickerX = 0;
    var prompterOffset = 0;
    var activeCat = '';

    var BLOB_TTL_MS = 180000;

    function sleep(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    function escapeHtml(s) {
        return String(s || '').replace(/[&<>"']/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
        });
    }

    // Build 256-entry Hermite smoothstep LUT for crisp, solid person core & zero ghostly wall bleed
    function rebuildAlphaLut() {
        var threshEl = el('vs-bg-thresh');
        var t = threshEl ? Number(threshEl.value || 48) : 48;
        // t=15 -> looser (keeps more hair/edges), t=85 -> tighter (cuts aggressive bright/busy walls)
        var lowCut = Math.max(0.10, Math.min(0.62, 0.14 + (t / 100) * 0.42));
        var highCut = Math.max(lowCut + 0.14, Math.min(0.92, lowCut + 0.30));
        var span = highCut - lowCut;
        for (var i = 0; i < 256; i++) {
            var v = i / 255;
            if (v <= lowCut) {
                alphaLut[i] = 0;
            } else if (v >= highCut) {
                alphaLut[i] = 255;
            } else {
                var u = (v - lowCut) / span;
                var s = u * u * (3 - 2 * u); // smoothstep
                alphaLut[i] = Math.round(s * 255);
            }
        }
    }
    rebuildAlphaLut();

    function getStageDimensions(ratio) {
        var qEl = el('vs-in-quality');
        var q = qEl ? qEl.value : 'hd';
        if (q === 'ultra') {
            var ultra = { '16:9': [1920, 1080], '9:16': [1080, 1920], '1:1': [1080, 1080], '4:5': [1080, 1350] };
            return ultra[ratio] || [1920, 1080];
        }
        var hd = { '16:9': [1280, 720], '9:16': [720, 1280], '1:1': [1080, 1080], '4:5': [864, 1080] };
        return hd[ratio] || [1280, 720];
    }

    function getLowerThirdHeight(w, h) {
        if (h > w * 1.2) return Math.round(h * 0.135); // Slim sleek TV desk band on 9:16 portrait
        if (w > h * 1.2) return Math.round(h * 0.148); // Sleek CNN/Citizen TV lower third on 16:9
        return Math.round(h * 0.14); // 1:1 / 4:5
    }

    // Compute exact News-Anchor Presenter Box (guarantees at least HALF the screen from below!)
    function computeAnchorBox(w, h) {
        var scaleEl = el('vs-person-scale');
        var userScale = scaleEl ? (Number(scaleEl.value || 100) / 100) : 1.0;
        var presetBoost = currentFramePreset === 'close_anchor' ? 1.15 : 1.0;
        var scale = userScale * presetBoost;

        var isPortrait = h > w * 1.2;
        var isSquareish = !isPortrait && w <= h * 1.2;
        var barH = getLowerThirdHeight(w, h);
        var anchorBottomY = h - Math.round(barH * 0.45); // Tuck chest flush behind lower-third desk line!

        var targetH, targetW;
        if (isPortrait) {
            // 9:16 WhatsApp Status / TikTok / Reels:
            // At default 100%, agent rises ~66% from the bottom (>=52% strictly visible above the lower-third bar!).
            targetH = Math.round(h * 0.65 * scale);
            targetH = Math.max(Math.round(h * 0.52), Math.min(Math.round(h * 0.86), targetH));
            targetW = Math.round(Math.min(w * 1.08, targetH * 0.92));
            // Keep wide shoulders comfortable in portrait frame
            if (targetW < w * 0.92) targetW = Math.round(w * 0.96);
        } else if (isSquareish) {
            // 1:1 & 4:5: ~69% height from bottom (>=55% strictly visible above the bar!)
            targetH = Math.round(h * 0.69 * scale);
            targetH = Math.max(Math.round(h * 0.54), Math.min(Math.round(h * 0.86), targetH));
            targetW = Math.round(Math.min(w * 0.96, targetH * 1.05));
        } else {
            // 16:9 TV News Desk: ~80% height from bottom (~65% strictly visible above the lower-third!)
            targetH = Math.round(h * 0.80 * scale);
            targetH = Math.max(Math.round(h * 0.60), Math.min(Math.round(h * 0.92), targetH));
            targetW = Math.round(Math.min(w * 0.78, targetH * 1.28));
        }

        var px = Math.round((w - targetW) / 2);
        var py = anchorBottomY - targetH;
        return { x: px, y: py, w: targetW, h: targetH, barH: barH };
    }

    // Resize HD presenter canvas & lightweight decoupled AI mask canvases to exact box aspect ratio
    function syncPresenterCanvases() {
        var box = computeAnchorBox(canvas.width, canvas.height);
        // Full sharp HD for presenter pixels (capped sensibly to keep mobile GPU memory smooth)
        var maxSegW = canvas.width >= 1600 ? 1280 : 960;
        var maxSegH = canvas.height >= 1600 ? 1280 : 960;
        var sw = Math.max(320, Math.min(maxSegW, box.w));
        var sh = Math.max(240, Math.min(maxSegH, Math.round(sw * (box.h / Math.max(1, box.w)))));
        if (sh > maxSegH) {
            sh = maxSegH;
            sw = Math.max(240, Math.round(sh * (box.w / Math.max(1, box.h))));
        }

        if (segCanvas.width !== sw || segCanvas.height !== sh) {
            segCanvas.width = sw;
            segCanvas.height = sh;
        }

        // Compact AI mask canvas (keeps MediaPipe running at buttery 30 FPS!)
        var aspect = sw / sh;
        var aw, ah;
        if (aspect >= 1) {
            aw = 320;
            ah = Math.max(144, Math.round(320 / aspect));
        } else {
            ah = 320;
            aw = Math.max(144, Math.round(320 * aspect));
        }
        // Round to multiples of 4 for optimal WASM/WebGL texture alignment
        aw = Math.round(aw / 4) * 4;
        ah = Math.round(ah / 4) * 4;

        if (aiCanvas.width !== aw || aiCanvas.height !== ah) {
            aiCanvas.width = aw;
            aiCanvas.height = ah;
            maskCanvas.width = aw;
            maskCanvas.height = ah;
            maskFeather.width = aw;
            maskFeather.height = ah;
            prevMaskAlpha = null;
            mpHasMask = false;
        }

        var rw = Math.max(96, Math.round(aw / 2));
        var rh = Math.max(96, Math.round(ah / 2));
        if (rawCanvas.width !== rw || rawCanvas.height !== rh) {
            rawCanvas.width = rw;
            rawCanvas.height = rh;
            bgPlateCanvas.width = rw;
            bgPlateCanvas.height = rh;
            bgPlateData = null;
        }
    }

    function updateRatioButtons() {
        document.querySelectorAll('.vs-ratio-btn').forEach(function (btn) {
            var active = btn.dataset.ratio === currentRatio;
            btn.className = 'vs-ratio-btn px-2.5 py-1 rounded-lg font-bold border text-[11px] transition ' +
                (active
                    ? 'bg-red-600 text-white border-red-400 shadow'
                    : 'bg-slate-800 hover:bg-slate-700 text-slate-200 border-slate-700');
        });
    }

    function setCanvasRatio(ratio) {
        currentRatio = ratio || '9:16';
        var dims = getStageDimensions(currentRatio);
        canvas.width = dims[0];
        canvas.height = dims[1];
        bgCache.width = dims[0];
        bgCache.height = dims[1];
        bgCacheDirty = true;

        var rb = el('vs-ratio-badge');
        if (rb) rb.textContent = currentRatio;
        var resB = el('vs-res-badge');
        if (resB) resB.textContent = dims[0] + '×' + dims[1];

        updateRatioButtons();
        syncPresenterCanvases();
    }

    function applyFramePreset(preset) {
        currentFramePreset = preset || 'tv_anchor';
        var bgModeEl = el('vs-in-bgmode');
        var hintEl = el('vs-frame-hint');

        if (preset === 'tv_anchor') {
            if (bgModeEl && (bgModeEl.value !== 'chroma_key')) bgModeEl.value = 'ai_auto';
            if (hintEl) hintEl.textContent = 'Half-screen+ TV Anchor · Room BG Removed';
        } else if (preset === 'close_anchor') {
            if (bgModeEl && (bgModeEl.value !== 'chroma_key')) bgModeEl.value = 'ai_auto';
            if (hintEl) hintEl.textContent = 'Large Chest-Up Anchor · Room BG Removed';
        } else if (preset === 'full_camera') {
            if (bgModeEl) bgModeEl.value = 'full_camera';
            if (hintEl) hintEl.textContent = 'Full-Screen HD Camera + TV Graphics Bar';
        } else if (preset === 'studio_frame') {
            if (bgModeEl) bgModeEl.value = 'studio_frame';
            if (hintEl) hintEl.textContent = 'Large Framed TV Window · Gold Accent';
        } else if (preset === 'voice_only') {
            if (bgModeEl) bgModeEl.value = 'voice_only';
            if (hintEl) hintEl.textContent = 'Template Graphics + Voice-Over (No Cam)';
        }

        document.querySelectorAll('.vs-frame-btn').forEach(function (btn) {
            var active = btn.dataset.frame === currentFramePreset;
            var spanCls = btn.dataset.frame === 'voice_only' ? 'col-span-2 sm:col-span-1 ' : '';
            btn.className = 'vs-frame-btn ' + spanCls + 'px-2 py-2 rounded-xl text-[10px] text-center transition ' +
                (active
                    ? 'bg-red-600 text-white font-black shadow ring-2 ring-red-400/50'
                    : 'bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold');
        });

        if (camStream && bgModeEl && bgModeEl.value === 'ai_auto') {
            ensureNeuralSegmenter();
        }
        syncPresenterCanvases();
    }

    function selectTemplate(tpl) {
        activeTpl = tpl;
        bgImg = new Image();
        bgImg.crossOrigin = 'anonymous';
        bgImg.onload = function () { bgCacheDirty = true; };
        bgImg.onerror = function () { bgCacheDirty = true; };
        bgImg.src = tpl.backdrop || '/images/remitova/service-default.svg';
        bgCacheDirty = true;

        if (el('vs-in-badge')) el('vs-in-badge').value = tpl.banner_tag;
        if (el('vs-in-headline')) el('vs-in-headline').value = tpl.headline;
        if (el('vs-in-sub')) el('vs-in-sub').value = tpl.subheadline;
        if (el('vs-in-refside')) el('vs-in-refside').value = tpl.ref_side || 'left';
        if (el('vs-sc-topic')) el('vs-sc-topic').value = tpl.headline;
        setCanvasRatio(tpl.ratio || currentRatio || '9:16');
        if (el('vs-status')) el('vs-status').textContent = '✓ Template loaded: ' + tpl.title;
    }

    function renderTemplateGrid() {
        var searchEl = el('vs-tpl-search');
        var q = (searchEl ? searchEl.value : '').toLowerCase().trim();
        var filtered = TEMPLATES.filter(function (t) {
            if (activeCat && t.cat !== activeCat) return false;
            if (q && !(
                t.title.toLowerCase().indexOf(q) >= 0 ||
                t.headline.toLowerCase().indexOf(q) >= 0 ||
                t.banner_tag.toLowerCase().indexOf(q) >= 0 ||
                t.cat_name.toLowerCase().indexOf(q) >= 0
            )) return false;
            return true;
        });
        var grid = el('vs-tpl-grid');
        if (!grid) return;

        grid.innerHTML = filtered.map(function (t) {
            var isSel = activeTpl && activeTpl.id === t.id;
            return '<button type="button" data-tpl-id="' + t.id + '" class="vs-tpl-card text-left border ' +
                (isSel ? 'border-red-600 ring-2 ring-red-200' : 'border-slate-200 hover:border-slate-400') +
                ' rounded-2xl overflow-hidden bg-white transition flex flex-col">' +
                '<div class="relative h-28 bg-slate-900 overflow-hidden">' +
                    '<img src="' + escapeHtml(t.backdrop) + '" data-no-watermark="1" loading="lazy" alt="" class="kad-no-wm w-full h-full object-cover">' +
                    '<span class="absolute top-1.5 left-1.5 px-2 py-0.5 rounded text-[9px] font-black uppercase bg-red-600 text-white shadow">' + escapeHtml(t.banner_tag) + '</span>' +
                    '<span class="absolute top-1.5 right-1.5 px-1.5 py-0.5 rounded text-[9px] font-mono bg-black/75 text-white">' + escapeHtml(t.ratio) + '</span>' +
                    '<span class="absolute bottom-1.5 ' + (t.ref_side === 'right' ? 'right-1.5' : 'left-1.5') + ' px-1.5 py-0.5 rounded text-[8px] font-black bg-amber-400 text-slate-950">CODE: ' + escapeHtml(BRAND.refCode) + '</span>' +
                '</div>' +
                '<div class="p-2.5">' +
                    '<p class="font-extrabold text-slate-900 text-[11px] line-clamp-1">' + escapeHtml(t.title) + '</p>' +
                    '<p class="text-[10px] text-slate-500 line-clamp-1 mt-0.5">' + escapeHtml(t.headline) + '</p>' +
                    '<p class="text-[9px] text-slate-400 mt-1">' + escapeHtml(t.cat_name) + ' · ' + t.duration + 's</p>' +
                '</div>' +
            '</button>';
        }).join('');

        grid.querySelectorAll('.vs-tpl-card').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = Number(btn.dataset.tplId);
                var found = TEMPLATES.find(function (x) { return x.id === id; });
                if (found) {
                    selectTemplate(found);
                    renderTemplateGrid();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            });
        });
    }

    // Bake static studio backdrop + subtle depth glow + top country flag stripe into offscreen cache
    function rebuildBackdropCache() {
        var w = bgCache.width, h = bgCache.height;
        bgCacheCtx.imageSmoothingEnabled = true;
        if ('imageSmoothingQuality' in bgCacheCtx) bgCacheCtx.imageSmoothingQuality = 'high';

        if (bgImg && bgImg.complete && bgImg.naturalWidth > 0) {
            var ir = bgImg.naturalWidth / bgImg.naturalHeight;
            var cr = w / h;
            var dw = w, dh = h, dx = 0, dy = 0;
            if (ir > cr) { dw = h * ir; dx = (w - dw) / 2; }
            else { dh = w / ir; dy = (h - dh) / 2; }
            bgCacheCtx.drawImage(bgImg, dx, dy, dw, dh);
        } else {
            // Sleek virtual TV newsroom fallback gradient
            var g = bgCacheCtx.createLinearGradient(0, 0, w, h);
            g.addColorStop(0, '#090f1f');
            g.addColorStop(0.5, '#13244a');
            g.addColorStop(1, '#0b1325');
            bgCacheCtx.fillStyle = g;
            bgCacheCtx.fillRect(0, 0, w, h);
        }

        // Gentle broadcast depth glow behind the news anchor (makes cutout pop naturally like real TV!)
        var rad = bgCacheCtx.createRadialGradient(w * 0.5, h * 0.62, Math.min(w, h) * 0.04, w * 0.5, h * 0.62, Math.max(w, h) * 0.52);
        rad.addColorStop(0, 'rgba(56, 189, 248, 0.16)');
        rad.addColorStop(0.55, 'rgba(11, 19, 37, 0.08)');
        rad.addColorStop(1, 'rgba(11, 19, 37, 0.42)');
        bgCacheCtx.fillStyle = rad;
        bgCacheCtx.fillRect(0, 0, w, h);

        // Top subtle legibility scrim so LIVE badge & Brand pill pop crisply
        var topScrim = bgCacheCtx.createLinearGradient(0, 0, 0, h * 0.16);
        topScrim.addColorStop(0, 'rgba(11, 19, 37, 0.65)');
        topScrim.addColorStop(1, 'rgba(11, 19, 37, 0)');
        bgCacheCtx.fillStyle = topScrim;
        bgCacheCtx.fillRect(0, 0, w, h * 0.16);

        // Bottom grounding vignette behind lower-third bar
        var botScrim = bgCacheCtx.createLinearGradient(0, h * 0.64, 0, h);
        botScrim.addColorStop(0, 'rgba(11, 19, 37, 0)');
        botScrim.addColorStop(1, 'rgba(11, 19, 37, 0.84)');
        bgCacheCtx.fillStyle = botScrim;
        bgCacheCtx.fillRect(0, h * 0.64, w, h * 0.36);

        // Country flag accent ribbon at top edge
        var stripeH = Math.max(7, Math.round(h * 0.011));
        var sw = w / Math.max(1, BRAND.stripes.length);
        for (var i = 0; i < BRAND.stripes.length; i++) {
            bgCacheCtx.fillStyle = BRAND.stripes[i];
            bgCacheCtx.fillRect(i * sw, 0, sw + 1, stripeH);
        }

        bgCacheDirty = false;
    }

    function updateAiBadge(text, tone) {
        var badge = el('vs-ai-badge');
        if (!badge) return;
        badge.classList.remove('hidden');
        badge.textContent = text;
        var toneCls = tone === 'emerald'
            ? 'border-emerald-400/80 text-emerald-300'
            : (tone === 'amber' ? 'border-amber-400/80 text-amber-300' : 'border-sky-400/80 text-sky-300');
        badge.className = 'absolute top-2.5 right-2.5 px-2.5 py-1 rounded-full bg-slate-950/85 border text-[10px] font-black z-10 pointer-events-none ' + toneCls;
    }

    function updateLensBadge(label, resText) {
        var b = el('vs-lens-badge');
        if (!b) return;
        if (!camStream) {
            b.classList.add('hidden');
            return;
        }
        b.classList.remove('hidden');
        b.textContent = label + (resText ? ' · ' + resText : '');
    }

    // Refine MediaPipe neural mask with Hermite alpha curve + temporal anti-flicker smoothing + edge feather.
    // Supports all WebGL mask encodings: rgba(p,p,p,255), rgba(255,255,255,p), rgba(p,0,0,p), and rgba(0,0,0,p).
    function processNeuralMask(segMask) {
        var mw = maskCanvas.width, mh = maskCanvas.height;
        maskCtx.clearRect(0, 0, mw, mh);
        maskCtx.drawImage(segMask, 0, 0, mw, mh);

        var imgData = maskCtx.getImageData(0, 0, mw, mh);
        var d = imgData.data;
        var count = mw * mh;

        // Detect alpha-only (0,0,0,p) masks in one tiny sparse probe
        var anyRgb = false;
        var step = Math.max(1, (count / 64) | 0);
        for (var s = 0; s < count; s += step) {
            var si = s * 4;
            if (d[si] > 4 || d[si + 1] > 4 || d[si + 2] > 4) { anyRgb = true; break; }
        }

        var hasPrev = !!(prevMaskAlpha && prevMaskAlpha.length === count);
        if (!hasPrev) {
            prevMaskAlpha = new Uint8Array(count);
        }

        for (var p = 0; p < count; p++) {
            var idx = p * 4;
            var aCh = d[idx + 3];
            var prob;
            if (anyRgb) {
                var rCh = d[idx], gCh = d[idx + 1], bCh = d[idx + 2];
                var maxRgb = rCh >= gCh ? (rCh >= bCh ? rCh : bCh) : (gCh >= bCh ? gCh : bCh);
                prob = maxRgb < aCh ? maxRgb : aCh;
            } else {
                prob = aCh;
            }

            var nextA = alphaLut[prob];
            var outA = nextA;
            if (hasPrev) {
                var prevA = prevMaskAlpha[p];
                var diff = nextA - prevA;
                // Snap immediately on fast hand/body movement; gently smooth hair-edge shimmer
                if (diff <= 88 && diff >= -88) {
                    outA = ((prevA * 34 + nextA * 66) / 100) | 0;
                }
            }
            prevMaskAlpha[p] = outA;
            d[idx] = 255;
            d[idx + 1] = 255;
            d[idx + 2] = 255;
            d[idx + 3] = outA;
        }
        maskCtx.putImageData(imgData, 0, 0);

        // Apply crisp controllable soft edge feather onto maskFeather canvas
        var blurEl = el('vs-edge-blur');
        var blurPx = blurEl ? Number(blurEl.value || 2) : 2;
        maskFeatherCtx.save();
        maskFeatherCtx.clearRect(0, 0, mw, mh);
        if (blurPx > 0 && 'filter' in maskFeatherCtx) {
            maskFeatherCtx.filter = 'blur(' + blurPx + 'px)';
        }
        maskFeatherCtx.drawImage(maskCanvas, 0, 0, mw, mh);
        maskFeatherCtx.restore();
    }

    // Load MediaPipe Selfie Segmentation with dual-CDN failover (jsDelivr -> unpkg)
    function ensureNeuralSegmenter(forceReloadModel) {
        if (forceReloadModel && mpReady && mpSegmenter) {
            var mSel = el('vs-ai-model') ? Number(el('vs-ai-model').value || 1) : 1;
            try {
                mpSegmenter.setOptions({ modelSelection: mSel, selfieMode: false });
                prevMaskAlpha = null;
                updateAiBadge(mSel === 0 ? '🎯 AI Ultra-Sharp Active' : '✨ AI BG Removal Active', 'emerald');
            } catch (_) {}
            return;
        }
        if (mpReady || mpLoading || mpFailed) return;
        mpLoading = true;
        var base = MP_CDNS[mpCdnIndex] || MP_CDNS[0];
        updateAiBadge('⏳ Loading AI Green Screen…', 'amber');

        var boot = function (cdnBase) {
            try {
                if (typeof window.SelfieSegmentation !== 'function') {
                    throw new Error('SelfieSegmentation unavailable');
                }
                var modelSel = el('vs-ai-model') ? Number(el('vs-ai-model').value || 1) : 1;
                mpSegmenter = new window.SelfieSegmentation({
                    locateFile: function (file) { return cdnBase + '/' + file; }
                });
                mpSegmenter.setOptions({
                    modelSelection: modelSel,
                    selfieMode: false
                });
                mpSegmenter.onResults(function (results) {
                    if (results && results.segmentationMask) {
                        processNeuralMask(results.segmentationMask);
                        if (!mpHasMask) {
                            mpHasMask = true;
                            var lbl = (el('vs-ai-model') && el('vs-ai-model').value === '0')
                                ? '🎯 AI Ultra-Sharp BG Active'
                                : '✨ AI BG Removal Active';
                            updateAiBadge(lbl, 'emerald');
                            if (el('vs-status') && (!recorder || recorder.state !== 'recording')) {
                                el('vs-status').textContent = '✓ HD Camera & AI background removal active — ready to record!';
                            }
                        }
                    }
                    mpBusy = false;
                });
                mpReady = true;
                mpLoading = false;
            } catch (err) {
                tryNextCdn();
            }
        };

        var tryNextCdn = function () {
            mpCdnIndex++;
            mpLoading = false;
            if (mpCdnIndex < MP_CDNS.length) {
                ensureNeuralSegmenter(false);
            } else {
                mpFailed = true;
                updateAiBadge('🪄 Smart BG Mode (Offline)', 'sky');
            }
        };

        if (typeof window.SelfieSegmentation === 'function') {
            boot(base);
            return;
        }

        var settled = false;
        var s = document.createElement('script');
        s.src = base + '/selfie_segmentation.js';
        s.crossOrigin = 'anonymous';
        s.async = true;
        var timeoutId = setTimeout(function () {
            if (!settled) {
                settled = true;
                tryNextCdn();
            }
        }, 12000);
        s.onload = function () {
            if (settled) return;
            settled = true;
            clearTimeout(timeoutId);
            boot(base);
        };
        s.onerror = function () {
            if (settled) return;
            settled = true;
            clearTimeout(timeoutId);
            tryNextCdn();
        };
        document.head.appendChild(s);
    }

    // Draw camera video preserving TRUE native aspect ratio with configurable TV anchor headroom
    function drawVideoAspectFit(targetCtx, tw, th, mirror, headroomFrac, skipClear) {
        var vw = camVideo.videoWidth || 0;
        var vh = camVideo.videoHeight || 0;
        if (!vw || !vh) return false;
        var vr = vw / vh;
        var tr = tw / th;
        var sx = 0, sy = 0, sw = vw, sh = vh;
        var yAnchor = typeof headroomFrac === 'number' ? headroomFrac : 0.12;

        if (vr > tr) {
            sw = vh * tr;
            sx = (vw - sw) / 2;
        } else {
            sh = vw / tr;
            sy = Math.max(0, Math.min(vh - sh, (vh - sh) * yAnchor));
        }

        targetCtx.save();
        targetCtx.imageSmoothingEnabled = true;
        if ('imageSmoothingQuality' in targetCtx) targetCtx.imageSmoothingQuality = 'high';
        if (!skipClear) targetCtx.clearRect(0, 0, tw, th);
        if (mirror) {
            targetCtx.translate(tw, 0);
            targetCtx.scale(-1, 1);
        }
        targetCtx.drawImage(camVideo, sx, sy, sw, sh, 0, 0, tw, th);
        targetCtx.restore();
        return true;
    }

    // Prevent solid black cutout while mobile camera sensor warms up its first decoded frame
    function checkNonBlackFrame(frameData, sw, sh) {
        if (camFrameWarm) return true;
        var pts = [
            [0.25, 0.25], [0.50, 0.25], [0.75, 0.25],
            [0.25, 0.50], [0.50, 0.50], [0.75, 0.50],
            [0.35, 0.72], [0.50, 0.72], [0.65, 0.72]
        ];
        var sum = 0;
        for (var i = 0; i < pts.length; i++) {
            var idx = (Math.floor(sh * pts[i][1]) * sw + Math.floor(sw * pts[i][0])) * 4;
            sum += frameData[idx] + frameData[idx + 1] + frameData[idx + 2];
        }
        if (sum > 24) {
            camFrameWarm = true;
            return true;
        }
        return false;
    }

    // Fast 160px offline backup alpha mask (<1.5ms/frame!) — composited onto FULL-HD video!
    function computeFastBackupMask(mirror, headroomFrac, mode) {
        var rw = rawCanvas.width, rh = rawCanvas.height;
        if (!drawVideoAspectFit(rawCtx, rw, rh, mirror, headroomFrac)) return false;

        var frame = rawCtx.getImageData(0, 0, rw, rh);
        var d = frame.data;
        var threshEl = el('vs-bg-thresh');
        var thresh = threshEl ? Number(threshEl.value || 48) : 48;

        if (mode === 'chroma_key') {
            var sens = 1.06 + ((85 - thresh) / 145);
            for (var c = 0; c < d.length; c += 4) {
                var cr0 = d[c], cg0 = d[c + 1], cb0 = d[c + 2];
                var maxRB = cr0 > cb0 ? cr0 : cb0;
                var maxRG = cr0 > cg0 ? cr0 : cg0;
                var alpha = 255;
                if (cg0 > 68 && cg0 > maxRB * sens) {
                    var exG = cg0 - maxRB * sens;
                    alpha = exG > 26 ? 0 : Math.round((1 - exG / 26) * 255);
                } else if (cb0 > 74 && cb0 > maxRG * (sens + 0.04)) {
                    var exB = cb0 - maxRG * (sens + 0.04);
                    alpha = exB > 26 ? 0 : Math.round((1 - exB / 26) * 255);
                }
                d[c] = 255; d[c + 1] = 255; d[c + 2] = 255; d[c + 3] = alpha;
            }
        } else {
            var plate = bgPlateData && bgPlateData.data.length === d.length ? bgPlateData.data : null;
            var bgSamples = [];
            if (!plate) {
                var topCols = [0.05, 0.16, 0.30, 0.50, 0.70, 0.84, 0.95];
                for (var tc = 0; tc < topCols.length; tc++) {
                    var ti = (2 * rw + Math.floor(topCols[tc] * (rw - 1))) * 4;
                    bgSamples.push([d[ti], d[ti + 1], d[ti + 2]]);
                }
                var sideRows = [0.20, 0.42, 0.64];
                for (var sr = 0; sr < sideRows.length; sr++) {
                    var row = Math.floor(sideRows[sr] * (rh - 1)) * rw;
                    var li = (row + 2) * 4;
                    var ri = (row + rw - 3) * 4;
                    bgSamples.push([d[li], d[li + 1], d[li + 2]]);
                    bgSamples.push([d[ri], d[ri + 1], d[ri + 2]]);
                }
            }

            var tLow = thresh * 1.55;
            var tHigh = thresh * 2.45;
            var span = Math.max(1, tHigh - tLow);
            for (var y = 0; y < rh; y++) {
                var yf = y / rh;
                var shoulderHalf = 0.25 + yf * 0.23;
                for (var x = 0; x < rw; x++) {
                    var i = (y * rw + x) * 4;
                    var r = d[i], g = d[i + 1], b = d[i + 2];
                    var a = 255;
                    if (plate) {
                        var dr = r - plate[i], dg = g - plate[i + 1], db = b - plate[i + 2];
                        var dist = Math.sqrt(dr * dr * 0.3 + dg * dg * 0.59 + db * db * 0.11) * 2.2;
                        if (dist < tLow) a = 0;
                        else if (dist < tHigh) a = Math.round(((dist - tLow) / span) * 255);
                    } else {
                        var minDist = 999;
                        for (var k = 0; k < bgSamples.length; k++) {
                            var s = bgSamples[k];
                            var md = Math.abs(r - s[0]) + Math.abs(g - s[1]) + Math.abs(b - s[2]);
                            if (md < minDist) minDist = md;
                        }
                        // Protect all human skin tones across complexions (YCbCr heuristic)
                        var cb = 128 - 0.168736 * r - 0.331264 * g + 0.5 * b;
                        var cr = 128 + 0.5 * r - 0.418688 * g - 0.081312 * b;
                        var isSkin = cb >= 74 && cb <= 133 && cr >= 131 && cr <= 179;

                        var nx = Math.abs((x / rw) - 0.5);
                        var isOuter = nx > shoulderHalf || yf < 0.04;
                        var cutLow = thresh * (isOuter ? 2.35 : 1.25);
                        var cutHi = thresh * (isOuter ? 3.10 : 1.80);
                        if (!isSkin && minDist < cutLow) {
                            a = 0;
                        } else if (!isSkin && minDist < cutHi) {
                            a = Math.round(((minDist - cutLow) / Math.max(1, cutHi - cutLow)) * 255);
                        }
                        if (nx > 0.42) {
                            var borderA = Math.round(Math.max(0, (0.495 - nx) / 0.075) * 255);
                            if (borderA < a) a = borderA;
                        }
                    }
                    d[i] = 255; d[i + 1] = 255; d[i + 2] = 255; d[i + 3] = a;
                }
            }
        }

        rawCtx.putImageData(frame, 0, 0);
        var mw = maskFeather.width, mh = maskFeather.height;
        var blurEl = el('vs-edge-blur');
        var blurPx = Math.max(1.5, blurEl ? Number(blurEl.value || 2) : 2);
        maskFeatherCtx.save();
        maskFeatherCtx.clearRect(0, 0, mw, mh);
        if ('filter' in maskFeatherCtx) {
            maskFeatherCtx.filter = 'blur(' + blurPx + 'px)';
        }
        maskFeatherCtx.drawImage(rawCanvas, 0, 0, mw, mh);
        maskFeatherCtx.restore();
        hasBackupMask = true;
        return true;
    }

    function getStudioVideoFilter() {
        var enhanceEl = el('vs-chk-video-ai');
        if (!enhanceEl || !enhanceEl.checked) return 'none';
        var brightEl = el('vs-bright');
        var bright = brightEl ? (Number(brightEl.value || 106) / 100) : 1.06;
        return 'brightness(' + bright.toFixed(2) + ') contrast(1.06) saturate(1.09)';
    }

    // Real-time FULL-HD camera compositing at silky 30 FPS
    function drawWebcamLayer(w, h, nowTs) {
        var modeEl = el('vs-in-bgmode');
        var mode = modeEl ? modeEl.value : 'ai_auto';
        if (mode === 'voice_only' || !camStream) {
            if (pipMonitor) pipMonitor.classList.add('hidden');
            return;
        }
        if (camVideo.readyState < 2 || !camVideo.videoWidth || !camVideo.videoHeight) {
            drawCameraWarmupBadge(w, h, 'Starting HD camera…');
            return;
        }

        var mirrorEl = el('vs-chk-mirror');
        var mirror = mirrorEl ? mirrorEl.checked : (facingMode === 'user');
        var headEl = el('vs-headroom');
        var headroomFrac = headEl ? (Number(headEl.value || 12) / 100) : 0.12;
        var filterStr = getStudioVideoFilter();

        // Warm-up black-frame check on tiny 160px canvas (zero GPU stall)
        if (!camFrameWarm) {
            drawVideoAspectFit(rawCtx, rawCanvas.width, rawCanvas.height, mirror, headroomFrac);
            var sample = rawCtx.getImageData(0, 0, rawCanvas.width, rawCanvas.height);
            if (!checkNonBlackFrame(sample.data, rawCanvas.width, rawCanvas.height)) {
                drawCameraWarmupBadge(w, h, 'Adjusting HD exposure…');
                return;
            }
        }

        // Optional live raw camera mini-monitor (hidden from recorded stream)
        var pipChk = el('vs-chk-pip');
        if (pipMonitor && pipCtx && pipChk && pipChk.checked) {
            pipMonitor.classList.remove('hidden');
            drawVideoAspectFit(pipCtx, pipMonitor.width, pipMonitor.height, mirror, headroomFrac);
        } else if (pipMonitor) {
            pipMonitor.classList.add('hidden');
        }

        // MODE A: Full-Screen HD Camera + Broadcast TV Graphics (ideal for product or service demonstrations!)
        if (mode === 'full_camera') {
            ctx.save();
            if (filterStr !== 'none' && 'filter' in ctx) ctx.filter = filterStr;
            drawVideoAspectFit(ctx, w, h, mirror, 0.5, true);
            ctx.restore();
            // Subtle top & bottom gradient scrim so badges & lower-third text remain razor-readable
            var topG = ctx.createLinearGradient(0, 0, 0, h * 0.14);
            topG.addColorStop(0, 'rgba(11,19,37,0.58)');
            topG.addColorStop(1, 'rgba(11,19,37,0)');
            ctx.fillStyle = topG;
            ctx.fillRect(0, 0, w, h * 0.14);
            return;
        }

        var box = computeAnchorBox(w, h);

        // MODE B: Large Bottom-Anchored Framed TV Studio Box
        if (mode === 'studio_frame') {
            var barH = box.barH;
            var fw = w > h ? Math.round(w * 0.58) : Math.round(w * 0.88);
            var fh = w > h ? Math.round(h * 0.68) : Math.round(h * 0.56);
            var fx = Math.round((w - fw) / 2);
            var fy = h - barH - fh - Math.round(h * 0.015);

            ctx.save();
            roundRect(ctx, fx, fy, fw, fh, 24);
            ctx.fillStyle = '#0b1325';
            ctx.fill();
            ctx.clip();
            ctx.translate(fx, fy);
            if (filterStr !== 'none' && 'filter' in ctx) ctx.filter = filterStr;
            drawVideoAspectFit(ctx, fw, fh, mirror, headroomFrac, true);
            ctx.restore();

            ctx.save();
            ctx.strokeStyle = BRAND.accent;
            ctx.lineWidth = Math.max(4, Math.round(Math.min(w, h) * 0.006));
            roundRect(ctx, fx, fy, fw, fh, 24);
            ctx.stroke();
            ctx.restore();
            return;
        }

        // MODE C: True TV News-Anchor Cutout (`ai_auto` Neural Segmentation OR `chroma_key`)
        var sw = segCanvas.width, sh = segCanvas.height;

        if (mode === 'ai_auto') {
            if (!mpReady && !mpLoading && !mpFailed) ensureNeuralSegmenter(false);

            // Feed lightweight 320px AI canvas asynchronously only when a NEW camera frame arrived (~24-30 Hz)
            var vidTime = camVideo.currentTime || 0;
            if (mpReady && mpSegmenter && !mpBusy && (vidTime !== lastSegVideoTime) && (nowTs - lastSegSentAt >= 30)) {
                mpBusy = true;
                lastSegVideoTime = vidTime;
                lastSegSentAt = nowTs;
                if (drawVideoAspectFit(aiCtx, aiCanvas.width, aiCanvas.height, mirror, headroomFrac)) {
                    try {
                        var p = mpSegmenter.send({ image: aiCanvas });
                        if (p && typeof p.catch === 'function') {
                            p.catch(function () { mpBusy = false; });
                        }
                    } catch (_) {
                        mpBusy = false;
                    }
                } else {
                    mpBusy = false;
                }
            }

            // While Neural AI loads (first 1–2s) or if offline, run fast 160px mask at ~15 Hz (never blocks 30 FPS render!)
            if (!mpHasMask && (nowTs - lastBackupMaskAt >= 55 || !hasBackupMask)) {
                lastBackupMaskAt = nowTs;
                computeFastBackupMask(mirror, headroomFrac, 'ai_auto');
            }
        } else if (mode === 'chroma_key') {
            if (nowTs - lastBackupMaskAt >= 33 || !hasBackupMask) {
                lastBackupMaskAt = nowTs;
                computeFastBackupMask(mirror, headroomFrac, 'chroma_key');
            }
        }

        // Composite FULL-HD camera video with feathered alpha mask using GPU destination-in!
        segCtx.save();
        segCtx.clearRect(0, 0, sw, sh);
        if (filterStr !== 'none' && 'filter' in segCtx) {
            segCtx.filter = filterStr;
        }
        drawVideoAspectFit(segCtx, sw, sh, mirror, headroomFrac);
        segCtx.filter = 'none';

        if ((mode === 'ai_auto' && (mpHasMask || hasBackupMask)) || (mode === 'chroma_key' && hasBackupMask)) {
            segCtx.globalCompositeOperation = 'destination-in';
            segCtx.imageSmoothingEnabled = true;
            if ('imageSmoothingQuality' in segCtx) segCtx.imageSmoothingQuality = 'high';
            segCtx.drawImage(maskFeather, 0, 0, sw, sh);
            segCtx.globalCompositeOperation = 'source-over';
        }
        segCtx.restore();

        // Draw razor-sharp HD news-anchor onto the broadcast stage (NO heavy per-frame shadowBlur lag!)
        ctx.save();
        ctx.imageSmoothingEnabled = true;
        if ('imageSmoothingQuality' in ctx) ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(segCanvas, box.x, box.y, box.w, box.h);
        ctx.restore();
    }

    function drawCameraWarmupBadge(w, h, label) {
        ctx.save();
        var bw = Math.min(380, Math.round(w * 0.56));
        var bh = 48;
        var bx = (w - bw) / 2;
        var by = Math.round(h * 0.56);
        ctx.fillStyle = 'rgba(11,19,37,0.9)';
        roundRect(ctx, bx, by, bw, bh, 24);
        ctx.fill();
        ctx.strokeStyle = '#38bdf8';
        ctx.lineWidth = 2;
        ctx.stroke();
        ctx.fillStyle = '#e0f2fe';
        ctx.font = '800 ' + Math.max(14, Math.round(Math.min(w, h) * 0.024)) + 'px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('📷 ' + label, w / 2, by + 30);
        ctx.restore();
    }

    function roundRect(c, x, y, w, h, r) {
        var rr = Math.min(r, w / 2, h / 2);
        c.beginPath();
        c.moveTo(x + rr, y);
        c.arcTo(x + w, y, x + w, y + h, rr);
        c.arcTo(x + w, y + h, x, y + h, rr);
        c.arcTo(x, y + h, x, y, rr);
        c.arcTo(x, y, x + w, y, rr);
        c.closePath();
    }

    function drawFrame(nowTs) {
        if (!nowTs) nowTs = performance.now();
        var dt = lastFrameTs ? Math.min(0.1, (nowTs - lastFrameTs) / 1000) : (1 / 30);
        lastFrameTs = nowTs;

        // Update FPS pill smoothly once per second while camera or recording is active
        fpsAccum += dt;
        fpsCount++;
        if (nowTs - fpsLastUpdate >= 1000) {
            var fpsB = el('vs-fps-badge');
            if (fpsB) {
                if (camStream || (recorder && recorder.state === 'recording')) {
                    var fps = Math.max(1, Math.min(60, Math.round(fpsCount / Math.max(0.01, fpsAccum))));
                    fpsB.textContent = fps + ' FPS';
                    fpsB.classList.remove('hidden');
                } else {
                    fpsB.classList.add('hidden');
                }
            }
            fpsAccum = 0;
            fpsCount = 0;
            fpsLastUpdate = nowTs;
        }

        var w = canvas.width, h = canvas.height;
        var isPortrait = h > w * 1.2;
        var minDim = Math.min(w, h);
        var pad = Math.round(w * 0.028);
        var stripeH = Math.max(7, Math.round(h * 0.011));

        if (bgCacheDirty || bgCache.width !== w || bgCache.height !== h) {
            rebuildBackdropCache();
        }
        ctx.drawImage(bgCache, 0, 0);

        // Full-HD News-Anchor Camera Layer (rises flush from behind the broadcast lower-third!)
        drawWebcamLayer(w, h, nowTs);

        // If full_camera mode was active, repaint crisp top country flag ribbon over raw video
        var bgModeVal = el('vs-in-bgmode') ? el('vs-in-bgmode').value : 'ai_auto';
        if (bgModeVal === 'full_camera' && camStream) {
            var swf = w / Math.max(1, BRAND.stripes.length);
            for (var fi = 0; fi < BRAND.stripes.length; fi++) {
                ctx.fillStyle = BRAND.stripes[fi];
                ctx.fillRect(fi * swf, 0, swf + 1, stripeH);
            }
        }

        // Top-Left LIVE / Template Tag Pill + Top-Right Brand Pill
        var badgeText = ((el('vs-in-badge') ? el('vs-in-badge').value : '') || 'BREAKING NEWS').toUpperCase();
        var showLiveDot = !el('vs-chk-live-dot') || el('vs-chk-live-dot').checked;
        var topY = stripeH + Math.round(pad * 0.75);
        var bh = Math.round(minDim * (isPortrait ? 0.056 : 0.058));

        ctx.save();
        var badgeFont = Math.max(14, Math.round(minDim * (isPortrait ? 0.028 : 0.029)));
        ctx.font = '900 ' + badgeFont + 'px system-ui, -apple-system, sans-serif';
        var dotSpace = showLiveDot ? Math.round(bh * 0.45) : 0;
        var bw = Math.min(Math.round(w * 0.56), ctx.measureText(badgeText).width + 32 + dotSpace);
        ctx.fillStyle = BRAND.primary;
        roundRect(ctx, pad, topY, bw, bh, 10);
        ctx.fill();
        if (showLiveDot) {
            var pulse = 0.55 + 0.45 * Math.sin(nowTs * 0.006);
            ctx.fillStyle = 'rgba(255,255,255,' + pulse.toFixed(2) + ')';
            ctx.beginPath();
            ctx.arc(pad + 16, topY + bh / 2, Math.max(4, Math.round(bh * 0.14)), 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.fillStyle = '#ffffff';
        ctx.fillText(badgeText, pad + 14 + dotSpace, topY + bh * 0.68, bw - 26 - dotSpace);

        // Opposite corner brand glass pill
        var brandFont = Math.max(13, Math.round(minDim * 0.024));
        ctx.font = '800 ' + brandFont + 'px system-ui, -apple-system, sans-serif';
        var bn = BRAND.name;
        var bnw = Math.min(Math.round(w * 0.36), ctx.measureText(bn).width + 28);
        ctx.fillStyle = 'rgba(11,19,37,0.86)';
        roundRect(ctx, w - bnw - pad, topY, bnw, bh, 10);
        ctx.fill();
        ctx.strokeStyle = 'rgba(255,255,255,0.28)';
        ctx.lineWidth = 2;
        ctx.stroke();
        ctx.fillStyle = '#ffffff';
        ctx.fillText(bn, w - bnw - pad + 14, topY + bh * 0.68, bnw - 28);
        ctx.restore();

        // STRICT OFF-FACE REFERRAL CODE CARD
        // On 9:16 vertical, placed cleanly ABOVE anchor head height in the upper sky safe zone!
        // On 16:9 landscape, placed in the far-left or far-right vertical column!
        var barH = getLowerThirdHeight(w, h);
        var barY = h - barH;
        var side = (el('vs-in-refside') ? el('vs-in-refside').value : 'left') || 'left';
        var cardW = isPortrait
            ? Math.round(Math.min(w * 0.42, 310))
            : Math.round(Math.min(w * 0.215, 290));
        var cardH = Math.round(cardW * (isPortrait ? 0.44 : 0.56));
        var cx = (side === 'right' || side === 'bottom-right') ? (w - cardW - pad) : pad;
        var cy;
        if (side === 'bottom-left' || side === 'bottom-right') {
            cy = barY - cardH - Math.round(h * 0.018);
        } else if (isPortrait) {
            // Sits neatly right under the top LIVE/Brand bar — 100% clear of the half-screen anchor below!
            cy = topY + bh + Math.round(h * 0.016);
        } else {
            cy = Math.round(h * 0.20);
        }

        ctx.save();
        ctx.fillStyle = 'rgba(11,19,37,0.92)';
        roundRect(ctx, cx, cy, cardW, cardH, 14);
        ctx.fill();
        ctx.strokeStyle = BRAND.accent;
        ctx.lineWidth = 3;
        ctx.stroke();

        ctx.fillStyle = BRAND.accent;
        ctx.font = '900 ' + Math.max(10, Math.round(cardH * 0.145)) + 'px system-ui, sans-serif';
        ctx.fillText('USE PROMO / REF CODE', cx + 14, cy + Math.round(cardH * 0.26), cardW - 28);

        ctx.fillStyle = '#ffffff';
        ctx.font = '900 ' + Math.max(16, Math.round(cardH * 0.30)) + 'px ui-monospace, SFMono-Regular, monospace';
        ctx.fillText(BRAND.refCode, cx + 14, cy + Math.round(cardH * 0.61), cardW - 28);

        ctx.fillStyle = '#86efac';
        ctx.font = '700 ' + Math.max(10, Math.round(cardH * 0.135)) + 'px system-ui, sans-serif';
        ctx.fillText(BRAND.domain, cx + 14, cy + Math.round(cardH * 0.85), cardW - 28);
        ctx.restore();

        // SLEEK MODERN TV BROADCAST LOWER-THIRD DESK BAR
        ctx.save();
        // Optional subtle anchor nameplate tab sitting cleanly on the left edge of the TV desk line
        var showNameplate = !el('vs-chk-nameplate') || el('vs-chk-nameplate').checked;
        var anchorName = ((el('vs-in-anchor-name') ? el('vs-in-anchor-name').value : '') || BRAND.agentName || '').trim();
        if (showNameplate && anchorName && bgModeVal !== 'voice_only' && side !== 'bottom-left') {
            var npH = Math.max(24, Math.round(barH * 0.24));
            var npText = anchorName.toUpperCase() + '  ·  ' + BRAND.agentCode;
            ctx.font = '900 ' + Math.max(11, Math.round(npH * 0.50)) + 'px system-ui, sans-serif';
            var npW = Math.min(Math.round(w * 0.65), ctx.measureText(npText).width + 26);
            ctx.fillStyle = BRAND.primary;
            roundRect(ctx, pad, barY - npH + 2, npW, npH, 8);
            ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.fillText(npText, pad + 13, barY - Math.round(npH * 0.28), npW - 26);
        }

        // Main lower-third glass bar
        var barGrad = ctx.createLinearGradient(0, barY, w, h);
        barGrad.addColorStop(0, 'rgba(9, 15, 31, 0.96)');
        barGrad.addColorStop(0.55, 'rgba(15, 23, 42, 0.95)');
        barGrad.addColorStop(1, 'rgba(23, 37, 84, 0.96)');
        ctx.fillStyle = barGrad;
        ctx.fillRect(0, barY, w, barH);

        // Crisp glowing top broadcast accent stripe
        ctx.fillStyle = BRAND.primary;
        ctx.fillRect(0, barY, w, Math.max(4, Math.round(barH * 0.045)));

        // Main Headline
        var hl = (el('vs-in-headline') ? el('vs-in-headline').value : '') || BRAND.name;
        var hlSize = Math.max(18, Math.round(Math.min(w * (isPortrait ? 0.044 : 0.032), barH * 0.34)));
        ctx.fillStyle = '#ffffff';
        ctx.font = '900 ' + hlSize + 'px system-ui, -apple-system, sans-serif';
        ctx.fillText(hl.slice(0, 72), pad, barY + Math.round(barH * 0.48), w - pad * 2);

        // Smooth Delta-Time Scrolling Gold Ticker Strip
        var tickH = Math.round(barH * 0.31);
        var tickTop = h - tickH;
        ctx.fillStyle = BRAND.accent;
        ctx.fillRect(0, tickTop, w, tickH);

        var subBase = (el('vs-in-sub') ? el('vs-in-sub').value : '') || '';
        var sub = subBase + '   ★   ' + BRAND.domain + '   ★   CODE: ' + BRAND.refCode + (BRAND.phone ? '   ★   ' + BRAND.phone : '');
        var subSize = Math.max(13, Math.round(tickH * 0.56));
        ctx.fillStyle = '#0b1325';
        ctx.font = '800 ' + subSize + 'px system-ui, sans-serif';
        var tw = ctx.measureText(sub).width + Math.round(w * 0.14);
        var pxPerSec = Math.max(70, Math.round(w * 0.085));
        tickerX = (tickerX - pxPerSec * dt) % tw;
        var textBaseY = tickTop + Math.round(tickH * 0.70);
        ctx.fillText(sub, tickerX, textBaseY);
        ctx.fillText(sub, tickerX + tw, textBaseY);
        ctx.fillText(sub, tickerX + tw * 2, textBaseY);
        ctx.restore();

        // Live Mic Meter + Auto Music Ducking (reuses pre-allocated typed array — zero GC lag!)
        if (micAnalyser && micDataArr) {
            micAnalyser.getByteTimeDomainData(micDataArr);
            var peak = 0;
            for (var m = 0; m < micDataArr.length; m++) {
                var v = Math.abs(micDataArr[m] - 128) / 128;
                if (v > peak) peak = v;
            }
            var pct = Math.min(100, Math.round(peak * 185));
            var mb = el('vs-meter-bar');
            if (mb) {
                mb.style.width = pct + '%';
                mb.className = 'h-full transition-all duration-75 ' + (pct > 90 ? 'bg-red-500' : (pct > 10 ? 'bg-emerald-500' : 'bg-amber-400'));
            }
            var aa = el('vs-audio-alert');
            if (aa) aa.textContent = pct > 90 ? '⚠ Loud' : (pct < 3 ? 'Quiet' : 'Optimal');
            if (musicGain && audioCtx) {
                var targetGain = pct > 12 ? 0.035 : 0.15; // -14 dB auto-duck when speaking
                musicGain.gain.setTargetAtTime(targetGain, audioCtx.currentTime, 0.12);
            }
        }

        // Smooth delta-time Teleprompter & Pause-Accurate Recording Timer
        if (recorder && recorder.state === 'recording') {
            if (el('vs-chk-prompter') && el('vs-chk-prompter').checked) {
                var spdVal = el('vs-prompter-speed') ? Number(el('vs-prompter-speed').value || 3) : 3;
                prompterOffset += spdVal * 11 * dt;
                var pt = el('vs-prompter-text');
                if (pt) pt.style.transform = 'translateY(-' + prompterOffset.toFixed(1) + 'px)';
            }
            var elapsedMs = Math.max(0, Date.now() - recStart - recPausedTotal);
            var secs = Math.floor(elapsedMs / 1000);
            recDurationActual = Math.max(5, Math.min(180, secs || 5));
            var tm = el('vs-timer');
            if (tm) tm.textContent = String(Math.floor(secs / 60)).padStart(2, '0') + ':' + String(secs % 60).padStart(2, '0');
        }

        requestAnimationFrame(drawFrame);
    }

    // Studio Web Audio Voice Chain (85 Hz Rumble High-Pass -> 3.2 kHz Clarity EQ -> Broadcast Compressor)
    function initAudioGraph(stream) {
        if (audioCtx && audioCtx.state !== 'closed') {
            try { audioCtx.close(); } catch (_) {}
        }
        micAnalyser = null;
        micDataArr = null;
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return;
        audioCtx = new AC();
        enhancedDest = audioCtx.createMediaStreamDestination();
        musicGain = audioCtx.createGain();
        musicGain.gain.value = 0.14;
        musicGain.connect(enhancedDest);
        musicGain.connect(audioCtx.destination);

        if (stream && stream.getAudioTracks().length > 0) {
            var src = audioCtx.createMediaStreamSource(stream);
            var hp = audioCtx.createBiquadFilter();
            hp.type = 'highpass';
            hp.frequency.value = 85;
            var eq = audioCtx.createBiquadFilter();
            eq.type = 'peaking';
            eq.frequency.value = 3200;
            eq.gain.value = (el('vs-chk-voice-ai') && el('vs-chk-voice-ai').checked) ? 3.5 : 0;
            eq.Q.value = 1.1;
            var comp = audioCtx.createDynamicsCompressor();
            comp.threshold.value = -22;
            comp.ratio.value = 4;
            comp.attack.value = 0.005;
            comp.release.value = 0.18;
            micAnalyser = audioCtx.createAnalyser();
            micAnalyser.fftSize = 256;
            micDataArr = new Uint8Array(micAnalyser.frequencyBinCount);

            src.connect(hp);
            hp.connect(eq);
            eq.connect(comp);
            comp.connect(micAnalyser);
            comp.connect(enhancedDest);
        }
    }

    function toggleMusicBeat(forceStop) {
        if (musicPlaying || forceStop) {
            clearInterval(musicTimer);
            musicPlaying = false;
            if (el('vs-btn-music-toggle')) el('vs-btn-music-toggle').textContent = '▶ Test Beat';
            return;
        }
        var musicEl = el('vs-in-music');
        var preset = musicEl ? musicEl.value : 'none';
        if (preset === 'none') return;
        if (!audioCtx) initAudioGraph(camStream);
        if (audioCtx && audioCtx.state === 'suspended') audioCtx.resume();
        var opt = musicEl.selectedOptions ? musicEl.selectedOptions[0] : null;
        var bpm = Number(opt && opt.dataset ? opt.dataset.bpm : 112) || 112;
        var notes = preset === 'pulse_news'
            ? [220, 261.6, 329.6, 261.6]
            : (preset === 'luxe_pad' ? [196, 246.9, 293.7, 392] : [261.6, 329.6, 392, 440]);
        var step = 0;
        musicPlaying = true;
        if (el('vs-btn-music-toggle')) el('vs-btn-music-toggle').textContent = '⏹ Stop Beat';
        musicTimer = setInterval(function () {
            if (!audioCtx || !musicGain) return;
            var o = audioCtx.createOscillator();
            var g = audioCtx.createGain();
            o.type = preset === 'pulse_news' ? 'triangle' : 'sine';
            o.frequency.value = notes[step % notes.length];
            g.gain.setValueAtTime(0.001, audioCtx.currentTime);
            g.gain.exponentialRampToValueAtTime(0.45, audioCtx.currentTime + 0.04);
            g.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.35);
            o.connect(g);
            g.connect(musicGain);
            o.start();
            o.stop(audioCtx.currentTime + 0.38);
            step++;
        }, Math.round(60000 / bpm));
    }

    function setPermPill(id, icon, label, state) {
        var node = el(id);
        if (!node) return;
        var map = {
            granted: ['Allowed ✓', 'bg-emerald-900/70 text-emerald-300'],
            denied: ['Blocked ✕', 'bg-red-900/80 text-red-200'],
            prompt: ['Tap Enable', 'bg-slate-800 text-slate-300'],
            unavailable: ['Unavailable', 'bg-amber-900/70 text-amber-200']
        };
        var pair = map[state] || map.prompt;
        node.textContent = icon + ' ' + label + ': ' + pair[0];
        node.className = 'px-2 py-0.5 rounded font-bold ' + pair[1];
    }

    function showPermBanner(title, msg) {
        var b = el('vs-perm-banner');
        if (!b) return;
        if (el('vs-perm-title')) el('vs-perm-title').textContent = title;
        if (el('vs-perm-msg')) el('vs-perm-msg').innerHTML = msg;
        b.classList.remove('hidden');
    }

    function hidePermBanner() {
        var b = el('vs-perm-banner');
        if (b) b.classList.add('hidden');
    }

    function updateFacingToggleUI() {
        var frontBtn = el('vs-btn-front');
        var backBtn = el('vs-btn-back');
        if (frontBtn && backBtn) {
            var isBack = facingMode === 'environment';
            frontBtn.className = 'px-3 py-1.5 rounded-lg text-[11px] transition ' +
                (!isBack ? 'bg-sky-600 text-white font-black shadow' : 'text-slate-300 hover:text-white font-bold');
            backBtn.className = 'px-3 py-1.5 rounded-lg text-[11px] transition ' +
                (isBack ? 'bg-emerald-600 text-white font-black shadow' : 'text-slate-300 hover:text-white font-bold');
        }
        var tip = el('vs-backcam-tip');
        if (tip) {
            tip.classList.toggle('hidden', !(camStream && facingMode === 'environment'));
        }
    }

    // Score videoinput devices to reliably select the PRIMARY rear / front lens (avoiding macro/depth/IR sensors!)
    function isBackCameraLabel(label) {
        return /\b(back|rear|environment|world|facing back|external)\b/i.test(label || '');
    }
    function isFrontCameraLabel(label) {
        return /\b(front|user|selfie|facetime|facing front)\b/i.test(label || '');
    }
    function isSecondaryLensLabel(label) {
        return /\b(macro|depth|tof|bokeh|tele|ir|infrared|mono|ultra[- ]?wide|0\.5x|wide-angle secondary)\b/i.test(label || '');
    }

    function pickBestDeviceForFacing(devices, targetFacing) {
        if (!devices || !devices.length) return null;
        var matches = devices.filter(function (d) {
            return targetFacing === 'environment'
                ? isBackCameraLabel(d.label)
                : isFrontCameraLabel(d.label);
        });
        if (matches.length > 0) {
            // Prefer primary main lens over macro/depth/tele/ultra-wide; prefer camera2 0 for rear
            matches.sort(function (a, b) {
                var aSec = isSecondaryLensLabel(a.label) ? 1 : 0;
                var bSec = isSecondaryLensLabel(b.label) ? 1 : 0;
                if (aSec !== bSec) return aSec - bSec;
                var aMain = /\b(camera2\s*0|main|back camera$)\b/i.test(a.label) ? 0 : 1;
                var bMain = /\b(camera2\s*0|main|back camera$)\b/i.test(b.label) ? 0 : 1;
                return aMain - bMain;
            });
            return matches[0];
        }
        // Fallback when labels exist only vaguely: on phones, 2nd device is frequently rear (or non-active device)
        if (devices.length >= 2 && selectedDeviceId) {
            var other = devices.find(function (d) { return d.deviceId && d.deviceId !== selectedDeviceId; });
            if (other) return other;
        }
        return null;
    }

    async function refreshCameraDeviceList(activeDeviceId) {
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.enumerateDevices !== 'function') return [];
        try {
            var all = await navigator.mediaDevices.enumerateDevices();
            availableCameras = all.filter(function (d) { return d.kind === 'videoinput'; });
            var sel = el('vs-cam-select');
            if (sel) {
                if (availableCameras.length >= 2) {
                    sel.innerHTML = availableCameras.map(function (d, idx) {
                        var raw = (d.label || '').trim();
                        var friendly = raw || ('Camera ' + (idx + 1));
                        if (isBackCameraLabel(raw)) friendly = '📷 ' + friendly;
                        else if (isFrontCameraLabel(raw)) friendly = '🤳 ' + friendly;
                        return '<option value="' + escapeHtml(d.deviceId) + '">' + escapeHtml(friendly) + '</option>';
                    }).join('');
                    if (activeDeviceId) sel.value = activeDeviceId;
                    sel.classList.remove('hidden');
                } else {
                    sel.classList.add('hidden');
                }
            }
            return availableCameras;
        } catch (_) {
            return availableCameras;
        }
    }

    async function checkPermissions() {
        if (!window.isSecureContext) {
            setPermPill('vs-perm-cam-pill', '📷', 'Cam', 'unavailable');
            setPermPill('vs-perm-mic-pill', '🎙️', 'Mic', 'unavailable');
            showPermBanner(
                '🔒 HTTPS Required for Camera & Microphone',
                'Browsers only grant camera access on secure <strong>https://</strong> connections. Open this studio via <strong>https://' + escapeHtml(BRAND.domain) + '</strong>.'
            );
            return;
        }
        if (navigator.permissions && navigator.permissions.query) {
            var checks = [
                ['camera', 'vs-perm-cam-pill', '📷', 'Cam'],
                ['microphone', 'vs-perm-mic-pill', '🎙️', 'Mic']
            ];
            for (var i = 0; i < checks.length; i++) {
                (function (pair) {
                    navigator.permissions.query({ name: pair[0] }).then(function (st) {
                        setPermPill(pair[1], pair[2], pair[3], st.state);
                        st.onchange = function () {
                            setPermPill(pair[1], pair[2], pair[3], st.state);
                            if (st.state === 'granted') hidePermBanner();
                        };
                    }).catch(function () {});
                })(checks[i]);
            }
        }
    }

    function stopCurrentCamera() {
        if (camStream) {
            camStream.getTracks().forEach(function (t) {
                try { t.stop(); } catch (_) {}
            });
            camStream = null;
        }
        camFrameWarm = false;
        mpHasMask = false;
        hasBackupMask = false;
        mpBusy = false;
        lastSegVideoTime = -1;
        prevMaskAlpha = null;
        camVideo.srcObject = null;
        updateLensBadge('', '');
        if (el('vs-btn-cam-stop')) el('vs-btn-cam-stop').classList.add('hidden');
        if (el('vs-backcam-tip')) el('vs-backcam-tip').classList.add('hidden');
    }

    // Reliable Front & Back HD Camera Activation (handles Android Camera2 HAL release delay + exact deviceId!)
    async function enableCameraAndMic(preferredFacing, explicitDeviceId) {
        if (camSwitching) return;
        var prevFacing = facingMode;
        var requestedFacing = preferredFacing || facingMode || 'user';
        var isExplicitSwitch = !!preferredFacing && preferredFacing !== prevFacing && !!camStream;
        hidePermBanner();

        if (!window.isSecureContext) {
            showPermBanner('🔒 HTTPS Required', 'Please reload this page over <strong>https://</strong> so your browser can unlock the camera and microphone.');
            return;
        }
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            showPermBanner('⚠️ Browser Camera API Unavailable', 'Open this page directly in Chrome, Safari, Firefox, or Edge (avoid in-app mini-browsers like WhatsApp/Facebook) to use your camera.');
            return;
        }

        camSwitching = true;
        var btn = el('vs-btn-cam');
        var hadStream = !!camStream;
        if (btn) {
            btn.disabled = true;
            btn.textContent = requestedFacing === 'environment' ? '⏳ Opening Back HD Cam…' : '⏳ Opening Front HD Cam…';
        }
        if (el('vs-status')) {
            el('vs-status').textContent = 'Starting ' + (requestedFacing === 'environment' ? 'rear HD camera' : 'front HD camera') + ' & mic…';
        }

        // Snapshot device list BEFORE releasing existing stream (so labels stay populated!)
        if (availableCameras.length === 0) {
            await refreshCameraDeviceList(selectedDeviceId);
        }

        stopCurrentCamera();
        // CRITICAL for Android Camera2 HAL: allow hardware 220ms to release the previous camera sensor
        // before requesting the opposite lens, otherwise Chrome throws NotReadableError or re-opens the front lens!
        if (hadStream) {
            await sleep(220);
        }

        var audioHD = {
            echoCancellation: true,
            noiseSuppression: true,
            autoGainControl: true,
            sampleRate: { ideal: 48000 }
        };

        var targetDevId = explicitDeviceId || '';
        if (!targetDevId && availableCameras.length >= 2) {
            var matched = pickBestDeviceForFacing(availableCameras, requestedFacing);
            if (matched && matched.deviceId) {
                targetDevId = matched.deviceId;
            }
        }

        // Build strict-first HD ladder (requests crisp 1080p -> 720p @ 30fps on the EXACT requested lens!)
        var videoCandidates = [];
        if (explicitDeviceId) {
            videoCandidates.push({ deviceId: { exact: explicitDeviceId }, width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 30, max: 30 } });
            videoCandidates.push({ deviceId: { exact: explicitDeviceId }, width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 30 } });
            videoCandidates.push({ deviceId: { exact: explicitDeviceId } });
        } else {
            // 1. Exact facingMode (forces iOS Safari & Android Chrome onto the real rear camera!)
            videoCandidates.push({ facingMode: { exact: requestedFacing }, width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 30, max: 30 } });
            videoCandidates.push({ facingMode: { exact: requestedFacing }, width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 30 } });
            videoCandidates.push({ facingMode: { exact: requestedFacing } });
            // 2. Exact enumerated deviceId (for Android phones where facingMode exact is picky)
            if (targetDevId) {
                videoCandidates.push({ deviceId: { exact: targetDevId }, width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 30 } });
                videoCandidates.push({ deviceId: { exact: targetDevId }, width: { ideal: 1280 }, height: { ideal: 720 } });
                videoCandidates.push({ deviceId: { exact: targetDevId } });
            }
            // 3. Soft fallback ladder (ideal facing -> any camera)
            videoCandidates.push({ facingMode: { ideal: requestedFacing }, width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 30 } });
            videoCandidates.push({ facingMode: { ideal: requestedFacing }, width: { ideal: 1280 }, height: { ideal: 720 } });
            videoCandidates.push({ width: { ideal: 1280 }, height: { ideal: 720 } });
            videoCandidates.push(true);
        }

        var stream = null;
        var lastErr = null;
        var permDenied = false;

        // Pass 1: Video + HD Audio
        for (var i = 0; i < videoCandidates.length; i++) {
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: videoCandidates[i], audio: audioHD });
                if (stream && stream.getVideoTracks().length > 0) break;
            } catch (e1) {
                lastErr = e1;
                if (e1 && (e1.name === 'NotAllowedError' || e1.name === 'PermissionDeniedError' || e1.name === 'SecurityError')) {
                    permDenied = true;
                    break;
                }
            }
        }

        // Pass 2: Simple audio fallback if HD audio constraints failed
        if (!stream && !permDenied) {
            for (var j = 0; j < Math.min(4, videoCandidates.length); j++) {
                try {
                    stream = await navigator.mediaDevices.getUserMedia({ video: videoCandidates[j], audio: true });
                    if (stream && stream.getVideoTracks().length > 0) break;
                } catch (e2) {
                    lastErr = e2;
                }
            }
        }

        // Pass 3: Video-only fallback if microphone was denied or missing
        if (!stream) {
            var voList = explicitDeviceId
                ? [{ deviceId: { exact: explicitDeviceId } }]
                : [{ facingMode: { exact: requestedFacing } }, { facingMode: { ideal: requestedFacing } }, true];
            for (var k = 0; k < voList.length; k++) {
                try {
                    stream = await navigator.mediaDevices.getUserMedia({ video: voList[k], audio: false });
                    if (stream && stream.getVideoTracks().length > 0) break;
                } catch (e3) {
                    lastErr = e3;
                    if (e3 && (e3.name === 'NotAllowedError' || e3.name === 'SecurityError')) break;
                }
            }
        }

        camSwitching = false;
        if (btn) btn.disabled = false;

        if (!stream) {
            var name = (lastErr && lastErr.name) ? lastErr.name : 'Error';
            var msg = (lastErr && lastErr.message) ? lastErr.message : 'Camera access denied';
            if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') {
                setPermPill('vs-perm-cam-pill', '📷', 'Cam', 'denied');
                showPermBanner(
                    '🚫 Camera Permission Blocked',
                    'Your browser blocked camera access. Tap the <strong>lock / tune icon</strong> in the address bar → <strong>Permissions / Site Settings</strong> → allow <strong>Camera</strong> &amp; <strong>Microphone</strong>, then tap <strong>Retry</strong>.'
                );
            } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
                setPermPill('vs-perm-cam-pill', '📷', 'Cam', 'unavailable');
                showPermBanner('📷 No Camera Detected', 'No camera was found on this device. You can still record in <strong>Voice-Over Only</strong> mode.');
            } else if (name === 'NotReadableError' || name === 'TrackStartError') {
                showPermBanner('📷 Camera Busy', 'Another app (WhatsApp, Zoom, Instagram, or another tab) is using your camera. Close it and tap <strong>Retry</strong>.');
            } else {
                showPermBanner('⚠️ Camera Error (' + escapeHtml(name) + ')', escapeHtml(msg) + ' — tap <strong>Retry</strong> or try switching Front/Back.');
            }
            if (btn) btn.textContent = '📷 Enable Camera & Mic';
            if (el('vs-status')) el('vs-status').textContent = 'Camera unavailable — check permissions above or use Voice-Over Only.';
            return;
        }

        camStream = stream;
        var vTrack = camStream.getVideoTracks()[0];

        // Request continuous auto-focus, exposure & white-balance for sharper video when supported
        try {
            if (vTrack && typeof vTrack.getCapabilities === 'function' && typeof vTrack.applyConstraints === 'function') {
                var caps = vTrack.getCapabilities();
                var adv = {};
                if (caps.focusMode && caps.focusMode.indexOf('continuous') >= 0) adv.focusMode = 'continuous';
                if (caps.exposureMode && caps.exposureMode.indexOf('continuous') >= 0) adv.exposureMode = 'continuous';
                if (caps.whiteBalanceMode && caps.whiteBalanceMode.indexOf('continuous') >= 0) adv.whiteBalanceMode = 'continuous';
                if (Object.keys(adv).length > 0) {
                    vTrack.applyConstraints({ advanced: [adv] }).catch(function () {});
                }
            }
        } catch (_) {}

        var settings = (vTrack && typeof vTrack.getSettings === 'function') ? vTrack.getSettings() : {};
        selectedDeviceId = settings.deviceId || selectedDeviceId;
        var trackLabel = (vTrack && vTrack.label) ? vTrack.label : '';

        // Detect ACTUAL active facing mode from hardware settings / label
        if (settings.facingMode === 'environment' || isBackCameraLabel(trackLabel)) {
            facingMode = 'environment';
        } else if (settings.facingMode === 'user' || isFrontCameraLabel(trackLabel)) {
            facingMode = 'user';
        } else {
            facingMode = requestedFacing;
        }

        camVideo.setAttribute('playsinline', '');
        camVideo.setAttribute('webkit-playsinline', '');
        camVideo.muted = true;
        camVideo.srcObject = camStream;

        await new Promise(function (resolve) {
            if (camVideo.readyState >= 1 && camVideo.videoWidth > 0) return resolve();
            var timer = setTimeout(resolve, 2800);
            camVideo.onloadedmetadata = function () { clearTimeout(timer); resolve(); };
        });
        try { await camVideo.play(); } catch (_) {}

        // Refresh camera dropdown now that permission granted unlocks real device labels!
        await refreshCameraDeviceList(selectedDeviceId);

        // If user asked for Back camera on a phone with labels only unlocked AFTER first prompt,
        // automatically jump straight to the rear deviceId once!
        if (!explicitDeviceId && requestedFacing === 'environment' && facingMode !== 'environment' && availableCameras.length >= 2) {
            var rearAfterPerm = pickBestDeviceForFacing(availableCameras, 'environment');
            if (rearAfterPerm && rearAfterPerm.deviceId && rearAfterPerm.deviceId !== selectedDeviceId) {
                return enableCameraAndMic('environment', rearAfterPerm.deviceId);
            }
        }

        var hasAudio = camStream.getAudioTracks().length > 0;
        setPermPill('vs-perm-cam-pill', '📷', 'Cam', 'granted');
        setPermPill('vs-perm-mic-pill', '🎙️', 'Mic', hasAudio ? 'granted' : 'denied');
        initAudioGraph(camStream);

        // Auto-disable mirror on back camera so mirrored text or logos aren't reversed!
        if (el('vs-chk-mirror')) {
            el('vs-chk-mirror').checked = (facingMode !== 'environment');
        }
        updateFacingToggleUI();
        if (el('vs-btn-cam-stop')) el('vs-btn-cam-stop').classList.remove('hidden');

        var vw = camVideo.videoWidth || settings.width || 0;
        var vh = camVideo.videoHeight || settings.height || 0;
        var resText = (vw && vh) ? (vw + '×' + vh) : 'HD';
        var lensText = facingMode === 'environment' ? '📷 Back HD' : '🤳 Front Cam';
        updateLensBadge(lensText, resText);
        if (btn) btn.textContent = '✓ ' + (facingMode === 'environment' ? 'Back Cam Active' : 'Front Cam Active');

        if (isExplicitSwitch && requestedFacing === 'environment' && facingMode !== 'environment' && availableCameras.length <= 1) {
            if (el('vs-status')) el('vs-status').textContent = 'ℹ️ Only 1 camera found on this device — keeping front camera active (' + resText + ').';
        } else if (el('vs-status')) {
            el('vs-status').textContent = hasAudio
                ? '✓ ' + lensText + ' (' + resText + ') & crisp TV mic active!'
                : '✓ ' + lensText + ' (' + resText + ') active (mic muted/blocked — video only).';
        }

        // If user was in voice-only mode and turned on camera, switch cleanly to TV Anchor
        if (el('vs-in-bgmode') && el('vs-in-bgmode').value === 'voice_only') {
            applyFramePreset('tv_anchor');
        }
        syncPresenterCanvases();

        if (el('vs-in-bgmode') && el('vs-in-bgmode').value === 'ai_auto') {
            ensureNeuralSegmenter(false);
        }
    }

    // Smart High-Quality Codec Selection (MP4 H.264 first for WhatsApp/iPhone/TikTok, then WebM H.264/VP9/VP8)
    function pickBestRecorderMime() {
        if (typeof MediaRecorder === 'undefined' || typeof MediaRecorder.isTypeSupported !== 'function') {
            return { mime: '', ext: 'webm', format: 'webm' };
        }
        var list = [
            { mime: 'video/mp4;codecs=avc1.42E01E,mp4a.40.2', ext: 'mp4', format: 'mp4' },
            { mime: 'video/mp4;codecs=avc1.4d002a,mp4a.40.2', ext: 'mp4', format: 'mp4' },
            { mime: 'video/mp4', ext: 'mp4', format: 'mp4' },
            { mime: 'video/webm;codecs=h264,opus', ext: 'webm', format: 'webm' },
            { mime: 'video/webm;codecs=vp9,opus', ext: 'webm', format: 'webm' },
            { mime: 'video/webm;codecs=vp8,opus', ext: 'webm', format: 'webm' },
            { mime: 'video/webm', ext: 'webm', format: 'webm' }
        ];
        for (var i = 0; i < list.length; i++) {
            try {
                if (MediaRecorder.isTypeSupported(list[i].mime)) return list[i];
            } catch (_) {}
        }
        return { mime: '', ext: 'webm', format: 'webm' };
    }

    function getTargetVideoBitrate() {
        var q = el('vs-in-quality') ? el('vs-in-quality').value : 'hd';
        if (q === 'ultra') return 8500000;
        if (q === 'fast') return 3500000;
        return 5500000;
    }

    function startActualRecording() {
        if (typeof MediaRecorder === 'undefined') {
            alert('Your browser does not support video recording. Please open this page in Chrome, Safari, Edge, or Firefox.');
            return;
        }
        if (!audioCtx) initAudioGraph(camStream);
        if (audioCtx && audioCtx.state === 'suspended') audioCtx.resume();
        if (el('vs-in-music') && el('vs-in-music').value !== 'none' && !musicPlaying) toggleMusicBeat(false);

        var cStream = canvas.captureStream(30);
        var tracks = cStream.getVideoTracks().slice();
        if (enhancedDest) {
            var aTracks = enhancedDest.stream.getAudioTracks();
            for (var i = 0; i < aTracks.length; i++) tracks.push(aTracks[i]);
        }
        var combined = new MediaStream(tracks);

        var picked = pickBestRecorderMime();
        lastExportExt = picked.ext;
        lastExportMime = picked.mime ? picked.mime.split(';')[0] : ('video/' + picked.ext);
        var opts = {
            videoBitsPerSecond: getTargetVideoBitrate(),
            audioBitsPerSecond: 160000
        };
        if (picked.mime) opts.mimeType = picked.mime;

        recordedChunks = [];
        try {
            recorder = new MediaRecorder(combined, opts);
        } catch (_) {
            // Safe fallback if device rejects custom bitrate/codec combo
            recorder = picked.mime ? new MediaRecorder(combined, { mimeType: picked.mime }) : new MediaRecorder(combined);
        }

        recorder.ondataavailable = function (e) {
            if (e.data && e.data.size > 0) recordedChunks.push(e.data);
        };
        recorder.onstop = function () {
            toggleMusicBeat(true);
            if (el('vs-prompter-box')) el('vs-prompter-box').classList.add('hidden');

            var blobType = (recorder && recorder.mimeType) ? recorder.mimeType.split(';')[0] : lastExportMime;
            if (blobType.indexOf('mp4') >= 0) {
                lastExportExt = 'mp4';
            }
            lastBlob = new Blob(recordedChunks, { type: blobType || 'video/webm' });

            var prevUrl = lastBlobUrl;
            lastBlobUrl = URL.createObjectURL(lastBlob);
            if (prevUrl) {
                setTimeout(function () { try { URL.revokeObjectURL(prevUrl); } catch (_) {} }, 10000);
            }
            var capturedUrl = lastBlobUrl;
            setTimeout(function () {
                if (lastBlobUrl !== capturedUrl) {
                    try { URL.revokeObjectURL(capturedUrl); } catch (_) {}
                }
            }, BLOB_TTL_MS);

            var fileName = (BRAND.refCode || 'promo').toLowerCase().replace(/[^a-z0-9_-]+/g, '') + '-tv-video.' + lastExportExt;
            var dl = el('vs-dl-link');
            if (dl) {
                dl.href = lastBlobUrl;
                dl.download = fileName;
                dl.textContent = '⬇ Download HD ' + lastExportExt.toUpperCase() + ' (' + (lastBlob.size / 1048576).toFixed(1) + ' MB)';
            }

            var player = el('vs-preview-player');
            if (player) {
                player.src = lastBlobUrl;
                player.load();
            }

            var meta = el('vs-export-meta');
            if (meta) {
                meta.textContent = canvas.width + '×' + canvas.height + ' · ' + lastExportExt.toUpperCase() + ' · ' + recDurationActual + 's · ' + (lastBlob.size / 1048576).toFixed(2) + ' MB';
            }

            // Enable native Share to WhatsApp / Gallery button when supported on mobile
            var shareBtn = el('vs-btn-native-share');
            if (shareBtn) {
                var canShare = false;
                try {
                    if (navigator.share && typeof File !== 'undefined') {
                        var testFile = new File([lastBlob], fileName, { type: lastBlob.type || 'video/mp4' });
                        canShare = !navigator.canShare || navigator.canShare({ files: [testFile] });
                    }
                } catch (_) {
                    canShare = false;
                }
                shareBtn.classList.toggle('hidden', !canShare);
            }

            // Reset cloud save button for the fresh take
            var saveBtn = el('vs-btn-save-cloud');
            if (saveBtn) {
                saveBtn.disabled = false;
                saveBtn.textContent = '☁️ Save & Get Tracked Link';
            }
            if (el('vs-share-bar')) el('vs-share-bar').classList.add('hidden');
            if (el('vs-export-result')) el('vs-export-result').classList.remove('hidden');
            if (el('vs-rec-dot')) el('vs-rec-dot').className = 'w-2.5 h-2.5 rounded-full bg-emerald-400 shrink-0';
            if (el('vs-status')) el('vs-status').textContent = '✓ HD Video ready (' + (lastBlob.size / 1048576).toFixed(2) + ' MB · ' + lastExportExt.toUpperCase() + ') — watch, download or share below!';
            if (el('vs-btn-pause')) { el('vs-btn-pause').disabled = true; el('vs-btn-pause').textContent = '⏸ Pause'; }
            if (el('vs-btn-stop')) el('vs-btn-stop').disabled = true;
            if (el('vs-btn-record')) el('vs-btn-record').disabled = false;
            recPaused = false;
        };

        recorder.start(300);
        recStart = Date.now();
        recPausedTotal = 0;
        recPauseStarted = 0;
        recPaused = false;
        recDurationActual = 5;
        prompterOffset = 0;

        if (el('vs-chk-prompter') && el('vs-chk-prompter').checked) {
            if (el('vs-prompter-text')) {
                el('vs-prompter-text').textContent = el('vs-script') ? el('vs-script').value : '';
                el('vs-prompter-text').style.transform = 'translateY(0px)';
            }
            if (el('vs-prompter-box')) el('vs-prompter-box').classList.remove('hidden');
        }
        if (el('vs-export-result')) el('vs-export-result').classList.add('hidden');
        if (el('vs-rec-dot')) el('vs-rec-dot').className = 'w-2.5 h-2.5 rounded-full bg-red-500 animate-ping shrink-0';
        if (el('vs-status')) el('vs-status').textContent = '🔴 RECORDING HD ' + canvas.width + '×' + canvas.height + ' (' + lastExportExt.toUpperCase() + ')…';
        if (el('vs-btn-pause')) el('vs-btn-pause').disabled = false;
        if (el('vs-btn-stop')) el('vs-btn-stop').disabled = false;
        if (el('vs-btn-record')) el('vs-btn-record').disabled = true;
    }

    // Wire up Camera & Lens Controls
    if (el('vs-btn-cam')) el('vs-btn-cam').addEventListener('click', function () { enableCameraAndMic(facingMode, ''); });
    if (el('vs-btn-retry-cam')) el('vs-btn-retry-cam').addEventListener('click', function () { enableCameraAndMic(facingMode, ''); });
    if (el('vs-btn-front')) el('vs-btn-front').addEventListener('click', function () {
        bgPlateData = null;
        enableCameraAndMic('user', '');
    });
    if (el('vs-btn-back')) el('vs-btn-back').addEventListener('click', function () {
        bgPlateData = null;
        enableCameraAndMic('environment', '');
    });
    if (el('vs-btn-flip')) el('vs-btn-flip').addEventListener('click', function () {
        var next = facingMode === 'user' ? 'environment' : 'user';
        bgPlateData = null;
        enableCameraAndMic(next, '');
    });
    if (el('vs-cam-select')) el('vs-cam-select').addEventListener('change', function (e) {
        var devId = e.target.value;
        if (!devId) return;
        bgPlateData = null;
        var found = availableCameras.find(function (d) { return d.deviceId === devId; });
        var guessFacing = (found && isBackCameraLabel(found.label)) ? 'environment' : 'user';
        enableCameraAndMic(guessFacing, devId);
    });
    if (el('vs-btn-cam-stop')) el('vs-btn-cam-stop').addEventListener('click', function () {
        stopCurrentCamera();
        if (el('vs-btn-cam')) el('vs-btn-cam').textContent = '📷 Enable Camera & Mic';
        if (el('vs-ai-badge')) el('vs-ai-badge').classList.add('hidden');
        if (el('vs-status')) el('vs-status').textContent = 'Camera turned off. Tap Enable Camera or Front/Back anytime.';
    });
    if (el('vs-tip-anchor')) el('vs-tip-anchor').addEventListener('click', function () { applyFramePreset('tv_anchor'); });
    if (el('vs-tip-service')) el('vs-tip-service').addEventListener('click', function () { applyFramePreset('full_camera'); });

    window.addEventListener('beforeunload', stopCurrentCamera);

    // Quick Framing Presets & Aspect Ratio Pills
    document.querySelectorAll('.vs-frame-btn').forEach(function (btn) {
        btn.addEventListener('click', function () { applyFramePreset(btn.dataset.frame); });
    });
    document.querySelectorAll('.vs-ratio-btn').forEach(function (btn) {
        btn.addEventListener('click', function () { setCanvasRatio(btn.dataset.ratio); });
    });
    if (el('vs-in-quality')) el('vs-in-quality').addEventListener('change', function () {
        setCanvasRatio(currentRatio);
    });
    if (el('vs-in-bgmode')) el('vs-in-bgmode').addEventListener('change', function (e) {
        var v = e.target.value;
        if (v === 'full_camera') applyFramePreset('full_camera');
        else if (v === 'studio_frame') applyFramePreset('studio_frame');
        else if (v === 'voice_only') applyFramePreset('voice_only');
        else {
            if (currentFramePreset !== 'close_anchor') currentFramePreset = 'tv_anchor';
            if (v === 'ai_auto' && camStream) ensureNeuralSegmenter(false);
            document.querySelectorAll('.vs-frame-btn').forEach(function (btn) {
                var active = btn.dataset.frame === currentFramePreset;
                var spanCls = btn.dataset.frame === 'voice_only' ? 'col-span-2 sm:col-span-1 ' : '';
                btn.className = 'vs-frame-btn ' + spanCls + 'px-2 py-2 rounded-xl text-[10px] text-center transition ' +
                    (active ? 'bg-red-600 text-white font-black shadow' : 'bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold');
            });
        }
    });

    // Fine-Tune Slider Readouts
    if (el('vs-person-scale')) el('vs-person-scale').addEventListener('input', function (e) {
        if (el('vs-lbl-scale')) el('vs-lbl-scale').textContent = e.target.value + '%';
        syncPresenterCanvases();
    });
    if (el('vs-headroom')) el('vs-headroom').addEventListener('input', function (e) {
        if (el('vs-lbl-head')) el('vs-lbl-head').textContent = e.target.value + '%';
    });
    if (el('vs-bright')) el('vs-bright').addEventListener('input', function (e) {
        if (el('vs-lbl-bright')) el('vs-lbl-bright').textContent = e.target.value + '%';
    });
    if (el('vs-edge-blur')) el('vs-edge-blur').addEventListener('input', function (e) {
        if (el('vs-lbl-blur')) el('vs-lbl-blur').textContent = Number(e.target.value).toFixed(1) + 'px';
    });
    if (el('vs-bg-thresh')) el('vs-bg-thresh').addEventListener('input', function (e) {
        if (el('vs-lbl-thresh')) el('vs-lbl-thresh').textContent = e.target.value;
        rebuildAlphaLut();
    });
    if (el('vs-prompter-speed')) el('vs-prompter-speed').addEventListener('input', function (e) {
        if (el('vs-lbl-speed')) el('vs-lbl-speed').textContent = e.target.value;
    });
    if (el('vs-ai-model')) el('vs-ai-model').addEventListener('change', function () {
        if (camStream) ensureNeuralSegmenter(true);
    });
    if (el('vs-chk-guide')) el('vs-chk-guide').addEventListener('change', function (e) {
        if (el('vs-guide-overlay')) el('vs-guide-overlay').classList.toggle('hidden', !e.target.checked);
    });
    if (el('vs-btn-reset-tune')) el('vs-btn-reset-tune').addEventListener('click', function () {
        if (el('vs-person-scale')) { el('vs-person-scale').value = 100; if (el('vs-lbl-scale')) el('vs-lbl-scale').textContent = '100%'; }
        if (el('vs-headroom')) { el('vs-headroom').value = 12; if (el('vs-lbl-head')) el('vs-lbl-head').textContent = 'Auto'; }
        if (el('vs-bright')) { el('vs-bright').value = 106; if (el('vs-lbl-bright')) el('vs-lbl-bright').textContent = '106%'; }
        if (el('vs-edge-blur')) { el('vs-edge-blur').value = 2; if (el('vs-lbl-blur')) el('vs-lbl-blur').textContent = '2.0px'; }
        if (el('vs-bg-thresh')) { el('vs-bg-thresh').value = 48; if (el('vs-lbl-thresh')) el('vs-lbl-thresh').textContent = '48'; }
        if (el('vs-prompter-speed')) { el('vs-prompter-speed').value = 3; if (el('vs-lbl-speed')) el('vs-lbl-speed').textContent = '3'; }
        rebuildAlphaLut();
        syncPresenterCanvases();
    });

    if (el('vs-btn-plate')) el('vs-btn-plate').addEventListener('click', function () {
        if (!camStream || camVideo.readyState < 2 || !camVideo.videoWidth) {
            alert('Enable camera first, step slightly aside, then tap Capture Room BG.');
            return;
        }
        var mirror = el('vs-chk-mirror') ? el('vs-chk-mirror').checked : (facingMode === 'user');
        var headEl = el('vs-headroom');
        var hf = headEl ? (Number(headEl.value || 12) / 100) : 0.12;
        drawVideoAspectFit(bgPlateCtx, bgPlateCanvas.width, bgPlateCanvas.height, mirror, hf);
        bgPlateData = bgPlateCtx.getImageData(0, 0, bgPlateCanvas.width, bgPlateCanvas.height);
        if (el('vs-status')) el('vs-status').textContent = '✓ Room background plate captured for offline backup subtraction!';
    });

    // Recording Transport Events
    if (el('vs-btn-record')) el('vs-btn-record').addEventListener('click', function () {
        var cd = el('vs-countdown');
        var num = el('vs-countdown-num');
        if (!cd || !num) { startActualRecording(); return; }
        cd.classList.remove('hidden');
        var n = 3;
        num.textContent = n;
        var iv = setInterval(function () {
            n--;
            if (n > 0) { num.textContent = n; return; }
            clearInterval(iv);
            cd.classList.add('hidden');
            startActualRecording();
        }, 750);
    });

    if (el('vs-btn-pause')) el('vs-btn-pause').addEventListener('click', function () {
        if (!recorder) return;
        if (!recPaused) {
            recorder.pause();
            recPaused = true;
            recPauseStarted = Date.now();
            el('vs-btn-pause').textContent = '▶ Resume';
            if (el('vs-status')) el('vs-status').textContent = '⏸ Recording paused — tap Resume when ready.';
        } else {
            recorder.resume();
            recPaused = false;
            if (recPauseStarted > 0) recPausedTotal += (Date.now() - recPauseStarted);
            recPauseStarted = 0;
            el('vs-btn-pause').textContent = '⏸ Pause';
            if (el('vs-status')) el('vs-status').textContent = '🔴 RECORDING HD…';
        }
    });

    if (el('vs-btn-stop')) el('vs-btn-stop').addEventListener('click', function () {
        if (recorder && recorder.state !== 'inactive') recorder.stop();
    });

    if (el('vs-btn-retake')) el('vs-btn-retake').addEventListener('click', function () {
        if (el('vs-export-result')) el('vs-export-result').classList.add('hidden');
        var p = el('vs-preview-player');
        if (p) { try { p.pause(); } catch (_) {} }
        if (el('vs-timer')) el('vs-timer').textContent = '00:00';
        if (el('vs-status')) el('vs-status').textContent = 'Ready for a fresh take — tap Start Recording!';
    });

    if (el('vs-btn-native-share')) el('vs-btn-native-share').addEventListener('click', function () {
        if (!lastBlob || !navigator.share) return;
        var fileName = (BRAND.refCode || 'promo').toLowerCase().replace(/[^a-z0-9_-]+/g, '') + '-tv-video.' + lastExportExt;
        try {
            var f = new File([lastBlob], fileName, { type: lastBlob.type || 'video/mp4' });
            navigator.share({
                files: [f],
                title: (el('vs-in-headline') ? el('vs-in-headline').value : BRAND.name),
                text: ((el('vs-in-headline') ? el('vs-in-headline').value : '') + ' — Use code ' + BRAND.refCode + ' on https://' + BRAND.domain).trim()
            }).catch(function () {});
        } catch (_) {}
    });

    // Reliable Blob-based Poster PNG export (never hits Chrome's 2 MB data-URI link limit!)
    if (el('vs-btn-snapshot')) el('vs-btn-snapshot').addEventListener('click', function () {
        var name = (BRAND.refCode || 'promo').toLowerCase().replace(/[^a-z0-9_-]+/g, '') + '-poster.png';
        var trigger = function (url, revoke) {
            var a = document.createElement('a');
            a.href = url;
            a.download = name;
            a.rel = 'noopener';
            a.style.display = 'none';
            document.body.appendChild(a);
            a.click();
            setTimeout(function () { if (a.parentNode) a.parentNode.removeChild(a); }, 500);
            if (revoke) setTimeout(function () { try { URL.revokeObjectURL(url); } catch (_) {} }, 120000);
        };
        if (typeof canvas.toBlob === 'function') {
            canvas.toBlob(function (blob) {
                if (blob) trigger(URL.createObjectURL(blob), true);
            }, 'image/png', 1.0);
        } else {
            trigger(canvas.toDataURL('image/png'), false);
        }
    });

    if (el('vs-btn-music-toggle')) el('vs-btn-music-toggle').addEventListener('click', function () { toggleMusicBeat(false); });

    if (el('vs-btn-tts')) el('vs-btn-tts').addEventListener('click', function () {
        if (!('speechSynthesis' in window)) return alert('Your browser does not support built-in Speech Synthesis.');
        window.speechSynthesis.cancel();
        var voiceEl = el('vs-in-voice');
        var u = new SpeechSynthesisUtterance(el('vs-script') ? el('vs-script').value : '');
        var opt = voiceEl && voiceEl.selectedOptions ? voiceEl.selectedOptions[0] : null;
        u.lang = (voiceEl ? voiceEl.value : '') || 'en-KE';
        u.rate = Number(opt && opt.dataset ? opt.dataset.rate : 1) || 1;
        u.pitch = Number(opt && opt.dataset ? opt.dataset.pitch : 1) || 1;
        window.speechSynthesis.speak(u);
    });

    if (el('vs-in-preset')) el('vs-in-preset').addEventListener('change', function (e) {
        var opt = e.target.selectedOptions ? e.target.selectedOptions[0] : null;
        if (opt && opt.dataset && opt.dataset.ratio) setCanvasRatio(opt.dataset.ratio);
    });

    // AI Script Generator (relative same-origin URL)
    if (el('vs-btn-genscript')) el('vs-btn-genscript').addEventListener('click', async function () {
        var btn = el('vs-btn-genscript');
        btn.disabled = true;
        btn.textContent = 'Writing…';
        try {
            var res = await fetch(SCRIPT_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({
                    template_id: activeTpl ? activeTpl.id : null,
                    topic: (el('vs-sc-topic') ? el('vs-sc-topic').value : '') || (el('vs-in-headline') ? el('vs-in-headline').value : ''),
                    language: el('vs-sc-lang') ? el('vs-sc-lang').value : 'en',
                    tone: el('vs-sc-tone') ? el('vs-sc-tone').value : 'professional',
                    duration_sec: Number(el('vs-sc-dur') ? el('vs-sc-dur').value : 30) || 30
                })
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            var data = await res.json();
            if (data.ok && Array.isArray(data.variations) && data.variations.length) {
                el('vs-script').value = data.variations[0];
                if (data.hashtags && el('vs-hashtags')) el('vs-hashtags').textContent = data.hashtags.join(' ');
                var tabs = el('vs-var-tabs');
                if (tabs) {
                    tabs.classList.remove('hidden');
                    tabs.innerHTML = data.variations.map(function (v, i) {
                        return '<button type="button" data-i="' + i + '" class="px-2.5 py-1 rounded-lg ' +
                            (i === 0 ? 'bg-slate-900 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-800') +
                            ' font-bold text-[10px]">Variation ' + (i + 1) + '</button>';
                    }).join('');
                    tabs.querySelectorAll('button').forEach(function (b) {
                        b.addEventListener('click', function () {
                            el('vs-script').value = data.variations[Number(b.dataset.i)];
                            tabs.querySelectorAll('button').forEach(function (x) {
                                x.className = 'px-2.5 py-1 rounded-lg font-bold text-[10px] ' +
                                    (x === b ? 'bg-slate-900 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-800');
                            });
                        });
                    });
                }
            }
        } catch (err) {
            if (el('vs-status')) el('vs-status').textContent = '⚠️ Could not generate AI script right now — edit your script manually below.';
        } finally {
            btn.disabled = false;
            btn.textContent = '✨ Generate 3';
        }
    });

    // Save recorded HD video & get tracked UTM share link + genuine HTTP attachment download link
    if (el('vs-btn-save-cloud')) el('vs-btn-save-cloud').addEventListener('click', async function () {
        var btn = el('vs-btn-save-cloud');
        btn.disabled = true;
        btn.textContent = '⏳ Uploading…';
        try {
            var fd = new FormData();
            if (activeTpl && activeTpl.id) fd.append('template_id', activeTpl.id);
            fd.append('title', (activeTpl && activeTpl.title) || el('vs-in-headline').value || 'Agent Promo');
            fd.append('headline_text', el('vs-in-headline').value || BRAND.name);
            fd.append('subheadline_text', el('vs-in-sub').value || '');
            fd.append('banner_tag', el('vs-in-badge').value || 'BREAKING NEWS');
            fd.append('aspect_ratio', currentRatio || '9:16');
            fd.append('duration_sec', String(recDurationActual || Number(el('vs-sc-dur').value || 30)));
            fd.append('language_code', el('vs-sc-lang').value || 'en');
            fd.append('bg_removal_mode', el('vs-in-bgmode').value || 'ai_auto');
            fd.append('video_ai_enhanced', el('vs-chk-video-ai').checked ? '1' : '0');
            fd.append('voice_ai_enhanced', el('vs-chk-voice-ai').checked ? '1' : '0');
            fd.append('referral_badge_side', el('vs-in-refside').value || 'left');
            fd.append('export_format', lastExportExt === 'mp4' ? 'mp4' : 'webm');
            fd.append('export_preset_slug', el('vs-in-preset') ? el('vs-in-preset').value : '');
            fd.append('script_text', el('vs-script') ? el('vs-script').value : '');
            if (lastBlob) {
                fd.append('video_blob', lastBlob, 'agent-video.' + (lastExportExt === 'mp4' ? 'mp4' : 'webm'));
            }

            var res = await fetch(SAVE_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: fd
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            var data = await res.json();
            if (data.ok) {
                var sb = el('vs-share-bar');
                if (sb) {
                    sb.classList.remove('hidden');
                    var su = data.share_url;
                    var directLink = data.download_url
                        ? '<a href="' + escapeHtml(data.download_url) + '" class="px-2.5 py-1 rounded bg-red-600 hover:bg-red-500 text-white font-black">⬇ Direct Save</a>'
                        : '';
                    sb.innerHTML =
                        '<span class="font-bold text-emerald-300">Tracked Link:</span>' +
                        '<input type="text" readonly value="' + escapeHtml(su) + '" class="px-2 py-1 rounded bg-slate-900 text-white font-mono text-[10px] w-52">' +
                        directLink +
                        '<a href="https://wa.me/?text=' + encodeURIComponent(el('vs-in-headline').value + ' ' + su) + '" target="_blank" rel="noopener" class="px-2.5 py-1 rounded bg-emerald-500 text-slate-950 font-black">WhatsApp</a>' +
                        '<a href="https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(su) + '" target="_blank" rel="noopener" class="px-2.5 py-1 rounded bg-blue-500 text-white font-bold">Facebook</a>' +
                        '<a href="' + escapeHtml(data.srt_url) + '" class="px-2.5 py-1 rounded bg-white text-slate-950 font-bold">⬇ Captions .SRT</a>';
                }
                btn.textContent = '✓ Saved to Library!';
            } else {
                throw new Error('Save failed');
            }
        } catch (err) {
            btn.disabled = false;
            btn.textContent = '🔄 Retry Save';
            if (el('vs-status')) el('vs-status').textContent = '⚠️ Cloud save failed (you can still download the video directly to your device).';
        }
    });

    // Category filter & search
    if (el('vs-tpl-search')) el('vs-tpl-search').addEventListener('input', renderTemplateGrid);
    document.querySelectorAll('.vs-cat-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeCat = btn.dataset.cat || '';
            document.querySelectorAll('.vs-cat-btn').forEach(function (b) {
                var active = (b.dataset.cat || '') === activeCat;
                b.className = 'vs-cat-btn px-3 py-1.5 rounded-full font-bold text-[11px] ' +
                    (active ? 'bg-slate-900 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-800');
            });
            renderTemplateGrid();
        });
    });

    // Boot Studio
    renderTemplateGrid();
    updateFacingToggleUI();
    setCanvasRatio(currentRatio);
    applyFramePreset('tv_anchor');
    checkPermissions();
    requestAnimationFrame(drawFrame);
})();
</script>
@endpush
@endsection
