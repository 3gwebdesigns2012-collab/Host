{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Custom Code (Header & Footer) — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('heading', 'Custom Code — Header & Footer')

@section('content')
@php
    $activeFlag = \App\Services\TenantManager::flagEmojiFor($activeTenant?->country_code ?? 'KE', $activeTenant?->country?->flag_emoji);
    $activeDomain = $activeTenant?->primary_domain ?: request()->getHost();
@endphp

<div class="space-y-6 text-xs">
    {{-- Master Header & Tenant Selector --}}
    <div class="bg-[#0b1325] text-white rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4 shadow-sm">
        <div class="space-y-1 max-w-2xl">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-amber-400 text-slate-950 text-[10px] font-black uppercase">Header &amp; Footer Injector</span>
                <span class="px-2.5 py-0.5 rounded-full bg-white/10 text-emerald-300 text-[10px] font-bold">
                    {{ $activeFlag }} {{ $activeTenant?->name ?? 'Primary Tenant' }} · {{ $activeDomain }}
                </span>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black {{ $customCodeEnabled ? 'bg-emerald-500/20 text-emerald-200 border border-emerald-400/40' : 'bg-rose-500/20 text-rose-200 border border-rose-400/40' }}">
                    {{ $customCodeEnabled ? '● Injection Active' : '○ Injection Paused' }}
                </span>
            </div>
            <h1 class="text-lg sm:text-xl font-black">🧩 Custom Code — Header (&lt;head&gt;), Body &amp; Footer (&lt;/body&gt;)</h1>
            <p class="text-slate-300 leading-relaxed">
                Paste HTML, <code>&lt;script&gt;</code>, <code>&lt;style&gt;</code>, verification <code>&lt;meta&gt;</code> tags, Google Analytics (GA4), Google Tag Manager, Meta/TikTok Pixels, Google AdSense, JSON-LD schema, or live chat widgets. Saved per country tenant so domains never leak tracking codes.
            </p>
        </div>

        <div class="flex flex-col items-end gap-2">
            @if($tenants->count() > 1)
                <form method="GET" action="{{ route('admin.settings.custom-code') }}" class="flex items-center gap-2">
                    <label for="cc-tenant-select" class="text-[11px] font-bold text-slate-300">Country Domain:</label>
                    <select id="cc-tenant-select" name="tenant_id" onchange="this.form.submit()" class="px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-bold text-xs">
                        @foreach($tenants as $t)
                            @php
                                $tf = \App\Services\TenantManager::flagEmojiFor($t->country_code, $t->country?->flag_emoji);
                            @endphp
                            <option value="{{ $t->id }}" @selected($tid === (int) $t->id)>{{ $tf }} {{ $t->name }} ({{ $t->primary_domain ?: $t->country_code }})</option>
                        @endforeach
                    </select>
                </form>
            @endif
            <div class="flex flex-wrap gap-2 text-[11px]">
                <a href="{{ route('home') }}?no_custom_code=1" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-slate-200 font-bold transition" title="Preview homepage with custom scripts temporarily disabled">🛡️ Safe-Mode Preview ↗</a>
                <a href="{{ route('admin.settings.advertising') }}" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-amber-300 font-bold transition">📢 Ad Slots ↗</a>
                <a href="{{ route('admin.settings.seo-files', ['tenant_id' => $tid]) }}" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-sky-300 font-bold transition">🌐 SEO &amp; robots.txt ↗</a>
            </div>
        </div>
    </div>

    {{-- Admin Lockout Protection Info --}}
    <div class="bg-sky-50 border border-sky-200 text-sky-950 rounded-xl px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-[11px]">
        <span>
            <strong>🛡️ Admin Lockout Protection:</strong> Custom code runs on your public website (and optionally user portals below), <strong>never inside <code>/admin</code></strong> — so a mistyped script can never lock you out. Append <code>?no_custom_code=1</code> to any page while logged in as admin to temporarily bypass scripts.
        </span>
        <span class="font-mono text-sky-700">Cache clears instantly on save</span>
    </div>

    {{-- Direct Header / Body Start / Footer Code Form --}}
    <form method="POST" action="{{ route('admin.settings.custom-code.save-global') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="tenant_id" value="{{ $tid }}">

        {{-- Global Controls Bar --}}
        <div id="injection-controls" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-5">
                <label class="inline-flex items-center gap-2 font-extrabold text-slate-900 cursor-pointer">
                    <input type="checkbox" name="custom_code_enabled" value="1" @checked($customCodeEnabled) class="w-4 h-4 accent-emerald-600 rounded">
                    <span>Enable Custom Code on Public Pages</span>
                </label>
                <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                    <input type="checkbox" name="inject_in_portals" value="1" @checked($injectInPortals) class="w-4 h-4 accent-indigo-600 rounded">
                    <span>Also Inject in Client &amp; Admin Workspaces</span>
                </label>
            </div>
            <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-black shadow-sm transition">
                💾 Save Header &amp; Footer Code
            </button>
        </div>

        {{-- 1. Header Code (<head>) --}}
        <div id="header-code" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 bg-slate-900 text-white flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-black text-sm flex items-center gap-2">
                        <span>📌</span>
                        <span>1. Header Code — Inside <code>&lt;head&gt;…&lt;/head&gt;</code></span>
                    </h2>
                    <p class="text-[11px] text-slate-300 mt-0.5">Printed right before the closing <code>&lt;/head&gt;</code> tag on every public page of <strong>{{ $activeDomain }}</strong>. Ideal for Google Analytics (GA4), GTM, AdSense, Meta/TikTok Pixel, Search Console verification <code>&lt;meta&gt;</code> tags, fonts, and custom <code>&lt;style&gt;</code> CSS.</p>
                </div>
                <span id="cc-head-count" class="text-[10px] font-mono px-2.5 py-1 rounded-full bg-white/10 text-sky-300">{{ strlen((string) $seoCfg->custom_head_code) }} chars</span>
            </div>
            <div class="p-4 space-y-2.5">
                <div class="flex flex-wrap items-center gap-1.5 text-[10.5px]">
                    <span class="font-bold text-slate-500 uppercase tracking-wide mr-1">Insert Starter:</span>
                    <button type="button" onclick="kadInsertSnippet('cc-head-textarea', 'ga4')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ GA4 gtag.js</button>
                    <button type="button" onclick="kadInsertSnippet('cc-head-textarea', 'gtm_head')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ Google Tag Manager</button>
                    <button type="button" onclick="kadInsertSnippet('cc-head-textarea', 'meta_pixel')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ Meta Pixel</button>
                    <button type="button" onclick="kadInsertSnippet('cc-head-textarea', 'adsense')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ Google AdSense</button>
                    <button type="button" onclick="kadInsertSnippet('cc-head-textarea', 'gsc_meta')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ Verification &lt;meta&gt;</button>
                    <button type="button" onclick="kadInsertSnippet('cc-head-textarea', 'custom_css')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ Custom &lt;style&gt; CSS</button>
                </div>
                <textarea id="cc-head-textarea"
                          name="custom_head_code"
                          rows="8"
                          spellcheck="false"
                          oninput="document.getElementById('cc-head-count').textContent = this.value.length + ' chars'"
                          placeholder="<!-- Example: Paste Google Analytics, Meta Pixel, AdSense, verification <meta>, or <style> CSS here -->"
                          class="w-full font-mono text-[12px] leading-relaxed bg-slate-950 text-sky-200 border border-slate-800 rounded-xl p-3.5 focus:outline-none focus:ring-2 focus:ring-sky-500">{{ old('custom_head_code', $seoCfg->custom_head_code) }}</textarea>
            </div>
        </div>

        {{-- 2. Body Start Code (after <body>) --}}
        <div id="body-start-code" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 bg-slate-800 text-white flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-black text-sm flex items-center gap-2">
                        <span>🔼</span>
                        <span>2. Body Opening Code — Right After <code>&lt;body&gt;</code></span>
                    </h2>
                    <p class="text-[11px] text-slate-300 mt-0.5">Optional. Ideal for Google Tag Manager <code>&lt;noscript&gt;</code> fallback iframes or top-of-page HTML announcement banners.</p>
                </div>
                <span id="cc-body-count" class="text-[10px] font-mono px-2.5 py-1 rounded-full bg-white/10 text-amber-300">{{ strlen((string) $seoCfg->custom_body_start_code) }} chars</span>
            </div>
            <div class="p-4 space-y-2.5">
                <div class="flex flex-wrap items-center gap-1.5 text-[10.5px]">
                    <span class="font-bold text-slate-500 uppercase tracking-wide mr-1">Insert Starter:</span>
                    <button type="button" onclick="kadInsertSnippet('cc-body-textarea', 'gtm_body')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ GTM &lt;noscript&gt;</button>
                </div>
                <textarea id="cc-body-textarea"
                          name="custom_body_start_code"
                          rows="4"
                          spellcheck="false"
                          oninput="document.getElementById('cc-body-count').textContent = this.value.length + ' chars'"
                          placeholder="<!-- Example: Google Tag Manager <noscript> tag right after opening <body> -->"
                          class="w-full font-mono text-[12px] leading-relaxed bg-slate-950 text-amber-200 border border-slate-800 rounded-xl p-3.5 focus:outline-none focus:ring-2 focus:ring-amber-500">{{ old('custom_body_start_code', $seoCfg->custom_body_start_code) }}</textarea>
            </div>
        </div>

        {{-- 3. Footer Code (before </body>) --}}
        <div id="footer-code" class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 bg-slate-900 text-white flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-black text-sm flex items-center gap-2">
                        <span>📎</span>
                        <span>3. Footer Code — Before <code>&lt;/body&gt;</code></span>
                    </h2>
                    <p class="text-[11px] text-slate-300 mt-0.5">Printed at the very bottom of every page before closing <code>&lt;/body&gt;</code> so it never slows down initial page render. Ideal for Tawk.to, Crisp, Intercom, Hotjar, Microsoft Clarity, WhatsApp widgets, and custom JavaScript.</p>
                </div>
                <span id="cc-footer-count" class="text-[10px] font-mono px-2.5 py-1 rounded-full bg-white/10 text-emerald-300">{{ strlen((string) $seoCfg->custom_body_end_code) }} chars</span>
            </div>
            <div class="p-4 space-y-2.5">
                <div class="flex flex-wrap items-center gap-1.5 text-[10.5px]">
                    <span class="font-bold text-slate-500 uppercase tracking-wide mr-1">Insert Starter:</span>
                    <button type="button" onclick="kadInsertSnippet('cc-footer-textarea', 'custom_js')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ Custom &lt;script&gt; JS</button>
                    <button type="button" onclick="kadInsertSnippet('cc-footer-textarea', 'clarity')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ Microsoft Clarity</button>
                    <button type="button" onclick="kadInsertSnippet('cc-footer-textarea', 'tawk')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold border border-slate-200">+ Tawk.to Live Chat</button>
                </div>
                <textarea id="cc-footer-textarea"
                          name="custom_body_end_code"
                          rows="8"
                          spellcheck="false"
                          oninput="document.getElementById('cc-footer-count').textContent = this.value.length + ' chars'"
                          placeholder="<!-- Example: Paste live chat scripts (Tawk.to, Crisp), Clarity, Hotjar, or custom <script>...</script> here -->"
                          class="w-full font-mono text-[12px] leading-relaxed bg-slate-950 text-emerald-200 border border-slate-800 rounded-xl p-3.5 focus:outline-none focus:ring-2 focus:ring-emerald-500">{{ old('custom_body_end_code', $seoCfg->custom_body_end_code) }}</textarea>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-7 py-3 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-black text-sm shadow transition">
                💾 Save All Header &amp; Footer Code ({{ $activeFlag }} {{ $activeDomain }})
            </button>
        </div>
    </form>

    {{-- 4. Named Page-Scoped Code Snippets Manager --}}
    <div id="snippets" class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3.5 bg-[#0b1325] text-white flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-black text-sm">🗂️ Named &amp; Page-Scoped Code Snippets ({{ $snippets->count() }})</h2>
                <p class="text-[11px] text-slate-300 mt-0.5">Optional modular scripts targeting the homepage, services, projects, hosting, domains, packages, blog, or all pages, with automatic revision history.</p>
            </div>
            <a href="#add-snippet" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-[11px]">+ New Snippet</a>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($snippets as $sn)
                <div class="p-4 space-y-2">
                    <form method="POST" action="{{ route('admin.settings.advertising.snippets.update', $sn) }}" class="space-y-2">
                        @csrf @method('PUT')
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="text" name="name" value="{{ $sn->name }}" class="font-bold px-2.5 py-1.5 rounded-lg border border-slate-300 min-w-[210px]">
                            <select name="placement" class="px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-[11px]">
                                <option value="head" @selected($sn->placement === 'head')>&lt;head&gt; (Header)</option>
                                <option value="body_start" @selected($sn->placement === 'body_start')>&lt;body&gt; Start</option>
                                <option value="footer" @selected($sn->placement === 'footer')>After &lt;footer&gt;</option>
                                <option value="body_end" @selected($sn->placement === 'body_end')>Before &lt;/body&gt;</option>
                            </select>
                            <select name="page_scope" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-[11px]">
                                @foreach(['all' => 'All Pages', 'home' => 'Homepage', 'services' => 'Services', 'projects' => 'Projects', 'hosting' => 'Hosting & Infrastructure', 'domains' => 'Domains', 'packages' => 'Packages', 'seo' => 'SEO & Growth', 'blog' => 'Blog Articles'] as $scKey => $scLbl)
                                    <option value="{{ $scKey }}" @selected($sn->page_scope === $scKey)>{{ $scLbl }}</option>
                                @endforeach
                            </select>
                            <label class="inline-flex items-center gap-1.5 font-bold ml-auto px-2 py-1 rounded-lg {{ $sn->is_active ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-600' }}">
                                <input type="checkbox" name="is_active" value="1" @checked($sn->is_active) class="accent-emerald-600"> Active
                            </label>
                            <span class="text-[10px] text-slate-400">Rev: {{ count($sn->history_json ?? []) }}</span>
                            <button type="submit" class="px-4 py-1.5 rounded-lg bg-[#0b1325] hover:bg-slate-800 text-white font-extrabold">Save</button>
                        </div>
                        <textarea name="code" rows="3" spellcheck="false" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-mono text-[11px] bg-slate-950 text-slate-100">{{ $sn->code }}</textarea>
                    </form>
                    <div class="flex justify-end">
                        <form method="POST" action="{{ route('admin.settings.advertising.snippets.destroy', $sn) }}" onsubmit="return confirm('Delete snippet {{ addslashes($sn->name) }}?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-[11px] text-rose-600 hover:underline font-bold">🗑️ Delete Snippet</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="p-6 text-center text-slate-500">No modular snippets saved yet. Use the direct Header / Footer boxes above or add a page-scoped snippet below.</div>
            @endforelse
        </div>
    </div>

    {{-- Add New Page-Scoped Snippet --}}
    <form id="add-snippet" method="POST" action="{{ route('admin.settings.advertising.snippets.store') }}" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
        @csrf
        <input type="hidden" name="tenant_id" value="{{ $tid }}">
        <h3 class="font-black text-sm text-[#0b1325]">➕ Add New Page-Scoped Header / Body / Footer Snippet</h3>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" name="name" required placeholder="Snippet Name (e.g. TikTok Pixel) *" class="px-3 py-2 rounded-xl border border-slate-300">
            <select name="placement" class="px-3 py-2 rounded-xl border border-slate-300 font-bold">
                <option value="head">&lt;head&gt; — Header</option>
                <option value="body_start">&lt;body&gt; — Opening Tag</option>
                <option value="footer">&lt;footer&gt; — After Footer</option>
                <option value="body_end">&lt;/body&gt; — Before Closing Body</option>
            </select>
            <select name="page_scope" class="px-3 py-2 rounded-xl border border-slate-300 font-bold">
                <option value="all">All Public Pages</option>
                <option value="home">Homepage Only</option>
                <option value="services">Services</option>
                <option value="projects">Projects</option>
                <option value="hosting">Hosting &amp; Infrastructure</option>
                <option value="domains">Domains</option>
                <option value="packages">Packages</option>
                <option value="seo">SEO &amp; Growth</option>
                <option value="blog">Blog Articles</option>
            </select>
        </div>
        <textarea name="code" rows="4" spellcheck="false" placeholder="<script>...</script> or <meta name='...' content='...'> or <style>...</style>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 bg-slate-950 text-sky-200 font-mono text-[11.5px]"></textarea>
        <div class="flex items-center justify-between">
            <label class="inline-flex items-center gap-2 font-bold text-slate-800"><input type="checkbox" name="is_active" value="1" checked class="accent-emerald-600"> Active immediately</label>
            <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold">Add Snippet</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
function kadInsertSnippet(targetId, kind) {
    var el = document.getElementById(targetId);
    if (!el) return;
    var templates = {
        ga4: '<!-- Google Analytics 4 (replace G-XXXXXXXXXX) -->\n<script async src="https://www.googletagmanager.com/gtag/js?id=G-XXXXXXXXXX"><\/script>\n<script>\n  window.dataLayer = window.dataLayer || [];\n  function gtag(){dataLayer.push(arguments);}\n  gtag("js", new Date());\n  gtag("config", "G-XXXXXXXXXX");\n<\/script>',
        gtm_head: '<!-- Google Tag Manager (replace GTM-XXXXXXX) -->\n<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!="dataLayer"?"&l="+l:"";j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i+dl;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer","GTM-XXXXXXX");<\/script>',
        gtm_body: '<!-- Google Tag Manager (noscript) -->\n<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-XXXXXXX" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>',
        meta_pixel: '<!-- Meta Pixel (replace YOUR_PIXEL_ID) -->\n<script>\n  !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version="2.0";n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,"script","https://connect.facebook.net/en_US/fbevents.js");\n  fbq("init", "YOUR_PIXEL_ID");\n  fbq("track", "PageView");\n<\/script>',
        adsense: '<!-- Google AdSense (replace ca-pub-XXXXXXXXXXXXXXXX) -->\n<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-XXXXXXXXXXXXXXXX" crossorigin="anonymous"><\/script>',
        gsc_meta: '<meta name="google-site-verification" content="PASTE_VERIFICATION_TOKEN_HERE">',
        custom_css: '<style>\n  /* Custom site-wide CSS */\n</style>',
        custom_js: '<script>\n  document.addEventListener("DOMContentLoaded", function () {\n    // Custom footer JavaScript\n  });\n<\/script>',
        clarity: '<!-- Microsoft Clarity (replace PROJECT_ID) -->\n<script>\n  (function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script","PROJECT_ID");\n<\/script>',
        tawk: '<!-- Tawk.to Live Chat (replace PROPERTY_ID/WIDGET_ID) -->\n<script>\n  var Tawk_API=Tawk_API||{}, Tawk_LoadStart=new Date();\n  (function(){var s1=document.createElement("script"),s0=document.getElementsByTagName("script")[0];s1.async=true;s1.src="https://embed.tawk.to/PROPERTY_ID/WIDGET_ID";s1.charset="UTF-8";s1.setAttribute("crossorigin","*");s0.parentNode.insertBefore(s1,s0);})();\n<\/script>'
    };
    var tpl = templates[kind];
    if (!tpl) return;
    el.value = el.value.trim() ? (el.value.replace(/\s+$/, '') + '\n\n' + tpl + '\n') : (tpl + '\n');
    el.dispatchEvent(new Event('input'));
    el.focus();
}
</script>
@endpush
