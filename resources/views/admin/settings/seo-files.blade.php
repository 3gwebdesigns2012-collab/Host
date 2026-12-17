{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Per-Tenant SEO, Head Codes & Files')
@section('heading', 'Per-Tenant SEO, Analytics Head Codes & robots.txt / llms.txt / .htaccess')
@section('content')
<div class="space-y-6">
    <!-- Tenant Switcher -->
    <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('admin.settings.seo-files') }}" class="flex flex-wrap items-center gap-2 text-xs">
            <label class="font-extrabold text-slate-800">Active Country Tenant:</label>
            <select name="tenant_id" onchange="this.form.submit()" class="px-3 py-2 rounded-lg border border-slate-300 font-bold text-slate-900">
                @foreach($tenants as $t)
                    <option value="{{ $t->id }}" {{ $tid === (int) $t->id ? 'selected' : '' }}>{{ $t->name }} ({{ $t->primary_domain ?: $t->country_code }})</option>
                @endforeach
            </select>
        </form>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <a href="/sitemap-index.xml" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 font-bold">sitemap-index.xml ↗</a>
            <a href="/sitemap-services.xml" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 font-bold">sitemap-services.xml ↗</a>
            <a href="/robots.txt" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 font-bold">robots.txt ↗</a>
            <a href="/llms.txt" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 font-bold">llms.txt ↗</a>
            <a href="/.well-known/security.txt" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 font-bold">security.txt ↗</a>
            <form method="POST" action="{{ route('admin.settings.seo-files.indexnow') }}" class="inline">
                @csrf
                <input type="hidden" name="tenant_id" value="{{ $tid }}">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold hover:bg-emerald-700">⚡ Ping IndexNow</button>
            </form>
        </div>
    </div>

    <!-- 1. Per-Tenant Analytics, Verification, Geo & Custom <head>/<body> Codes -->
    <form method="POST" action="{{ route('admin.settings.seo-files.config') }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-4 text-xs">
        @csrf
        <input type="hidden" name="tenant_id" value="{{ $tid }}">
        <div>
            <h2 class="text-base font-black text-slate-900">1. Isolated Per-Tenant &lt;head&gt; Settings, Analytics &amp; Custom Scripts</h2>
            <p class="text-slate-500">Every tracking ID, verification meta tag, and pasted script here renders <strong>ONLY</strong> on <code>{{ $activeTenant?->primary_domain ?: 'this tenant' }}</code> — zero cross-domain cannibalization or leakage.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div><label class="font-bold block mb-1">GA4 Measurement ID</label><input type="text" name="ga4_id" value="{{ $seoCfg->ga4_id }}" placeholder="G-XXXXXXXXXX" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Google Tag Manager ID</label><input type="text" name="gtm_id" value="{{ $seoCfg->gtm_id }}" placeholder="GTM-XXXXXXX" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Meta Pixel ID</label><input type="text" name="meta_pixel_id" value="{{ $seoCfg->meta_pixel_id }}" placeholder="1234567890" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Google Site Verification</label><input type="text" name="google_verification" value="{{ $seoCfg->google_verification }}" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Bing Webmaster Verification</label><input type="text" name="bing_verification" value="{{ $seoCfg->bing_verification }}" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Yandex Verification</label><input type="text" name="yandex_verification" value="{{ $seoCfg->yandex_verification }}" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">IndexNow API Key</label><input type="text" name="indexnow_key" value="{{ $seoCfg->indexnow_key }}" class="w-full px-3 py-2 rounded-lg border border-slate-300 font-mono"></div>
            <div><label class="font-bold block mb-1">Geo Region / Placename</label><div class="flex gap-2"><input type="text" name="geo_region" value="{{ $seoCfg->geo_region }}" placeholder="KE" class="w-20 px-2.5 py-2 rounded-lg border border-slate-300"><input type="text" name="geo_placename" value="{{ $seoCfg->geo_placename }}" placeholder="Nairobi" class="flex-grow px-2.5 py-2 rounded-lg border border-slate-300"></div></div>
            <div><label class="font-bold block mb-1">Geo ICBM Coordinates</label><input type="text" name="geo_icbm" value="{{ $seoCfg->geo_icbm }}" placeholder="-1.2921;36.8219" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div><label class="font-bold block mb-1">Default Meta Title</label><input type="text" name="default_meta_title" value="{{ $seoCfg->default_meta_title }}" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Default Meta Description</label><input type="text" name="default_meta_description" value="{{ $seoCfg->default_meta_description }}" class="w-full px-3 py-2 rounded-lg border border-slate-300"></div>
        </div>
        <div class="flex flex-wrap gap-4 py-2 border-y border-slate-100">
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="block_ai_scrapers" value="1" {{ $seoCfg->block_ai_scrapers ? 'checked' : '' }}> Block AI training bots in robots.txt</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="noindex_filtered_pages" value="1" {{ $seoCfg->noindex_filtered_pages ? 'checked' : '' }}> noindex filtered pages</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="noindex_search_results" value="1" {{ $seoCfg->noindex_search_results ? 'checked' : '' }}> noindex search queries</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="noindex_sort_pages" value="1" {{ $seoCfg->noindex_sort_pages ? 'checked' : '' }}> noindex sort URLs</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="enable_hreflang" value="1" {{ $seoCfg->enable_hreflang ? 'checked' : '' }}> hreflang tags</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="enable_schema_jsonld" value="1" {{ $seoCfg->enable_schema_jsonld ? 'checked' : '' }}> JSON-LD Schema</label>
            <label class="flex items-center gap-1.5 font-semibold">Crawl-delay: <input type="number" name="crawl_delay" value="{{ $seoCfg->crawl_delay }}" min="0" max="30" class="w-16 px-2 py-1 rounded border border-slate-300"></label>
        </div>
        <div class="flex flex-wrap gap-4 py-2 border-b border-slate-100 text-[11px] bg-slate-50 rounded-xl px-3">
            <span class="font-black text-slate-700 uppercase tracking-wide">RFC 9116 security.txt Visibility:</span>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="publish_security_txt" value="1" {{ ($publishSecurityTxt ?? true) ? 'checked' : '' }}> Publish <code>/.well-known/security.txt</code> publicly (uncheck to return 404)</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="show_security_txt_on_trust_center" value="1" {{ ($showSecurityTxtOnTrust ?? false) ? 'checked' : '' }}> Show link/button on public Trust Center</label>
            <label class="flex items-center gap-1.5 font-semibold"><input type="checkbox" name="hide_email_in_security_txt" value="1" {{ ($hideEmailInSecurityTxt ?? false) ? 'checked' : '' }}> Hide direct email (<code>mailto:</code>) inside security.txt</label>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
            <div><label class="font-bold block mb-1">Custom &lt;head&gt; Code (Tenant Only) · <a href="{{ route('admin.settings.custom-code', ['tenant_id' => $tid]) }}#header-code" class="text-sky-600 underline font-semibold">Full Editor ↗</a></label><textarea name="custom_head_code" rows="5" spellcheck="false" class="w-full font-mono text-[11px] bg-slate-950 text-sky-200 p-2.5 rounded-xl">{{ $seoCfg->custom_head_code }}</textarea></div>
            <div><label class="font-bold block mb-1">Custom &lt;body&gt; Start Code</label><textarea name="custom_body_start_code" rows="5" spellcheck="false" class="w-full font-mono text-[11px] bg-slate-950 text-sky-200 p-2.5 rounded-xl">{{ $seoCfg->custom_body_start_code }}</textarea></div>
            <div><label class="font-bold block mb-1">Custom Footer / &lt;/body&gt; End Code</label><textarea name="custom_body_end_code" rows="5" spellcheck="false" class="w-full font-mono text-[11px] bg-slate-950 text-sky-200 p-2.5 rounded-xl">{{ $seoCfg->custom_body_end_code }}</textarea></div>
        </div>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-extrabold">Save Per-Tenant Head &amp; SEO Settings</button>
    </form>

    <!-- 2. Per-Tenant Editable robots.txt, llms.txt, .htaccess, security.txt -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
        @foreach([
            ['robots', 'robots.txt (Per Tenant)', $robotsContent],
            ['llms', 'llms.txt — AI Crawler Guide (Per Tenant)', $llmsContent],
            ['htaccess', '.htaccess Virtual Rules (Per Tenant)', $tenantHtaccess],
            ['security_txt', '/.well-known/security.txt (RFC 9116)', $securityTxt],
        ] as [$fType, $fTitle, $fVal])
            <form method="POST" action="{{ route('admin.settings.seo-files.file') }}" class="bg-white border border-slate-200 rounded-2xl p-4 space-y-2.5">
                @csrf
                <input type="hidden" name="tenant_id" value="{{ $tid }}">
                <input type="hidden" name="file_type" value="{{ $fType }}">
                <div class="flex items-center justify-between">
                    <h3 class="font-extrabold text-slate-900">{{ $fTitle }}</h3>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-[10px] font-bold">{{ $files->get($fType)?->is_custom ? 'Custom Saved' : 'Dynamic Default' }}</span>
                </div>
                <textarea name="content" rows="10" spellcheck="false" class="w-full font-mono text-[11px] bg-slate-950 text-emerald-200 p-3 rounded-xl">{{ $fVal }}</textarea>
                <div class="flex items-center justify-between">
                    <label class="text-[11px] text-slate-500 flex items-center gap-1"><input type="checkbox" name="reset_default" value="1"> Revert to dynamic auto-generated default</label>
                    <button type="submit" class="px-4 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold">Save {{ $fType }}</button>
                </div>
            </form>
        @endforeach
    </div>

    <!-- 3. Direct Live Server Root & public/.htaccess Editor (Auto-Backup) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
        <form method="POST" action="{{ route('admin.settings.seo-files.htaccess') }}" class="bg-white border border-amber-300 rounded-2xl p-4 space-y-2.5">
            @csrf
            <input type="hidden" name="target" value="root">
            <input type="hidden" name="tenant_id" value="{{ $tid }}">
            <h3 class="font-extrabold text-amber-950">⚙️ Live Server Root <code>/.htaccess</code> (Auto-Backup)</h3>
            <textarea name="content" rows="10" spellcheck="false" class="w-full font-mono text-[11px] bg-slate-950 text-amber-200 p-3 rounded-xl">{{ $rootHtaccess }}</textarea>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-amber-600 text-white font-bold hover:bg-amber-700" onclick="return confirm('Save live root .htaccess? An automatic backup is created first.')">Save Root .htaccess</button>
        </form>
        <form method="POST" action="{{ route('admin.settings.seo-files.htaccess') }}" class="bg-white border border-amber-300 rounded-2xl p-4 space-y-2.5">
            @csrf
            <input type="hidden" name="target" value="public">
            <input type="hidden" name="tenant_id" value="{{ $tid }}">
            <h3 class="font-extrabold text-amber-950">⚙️ Live Server <code>/public/.htaccess</code> (Auto-Backup)</h3>
            <textarea name="content" rows="10" spellcheck="false" class="w-full font-mono text-[11px] bg-slate-950 text-amber-200 p-3 rounded-xl">{{ $publicHtaccess }}</textarea>
            <button type="submit" class="px-4 py-1.5 rounded-lg bg-amber-600 text-white font-bold hover:bg-amber-700" onclick="return confirm('Save live public/.htaccess? An automatic backup is created first.')">Save public/.htaccess</button>
        </form>
    </div>
</div>
@endsection
