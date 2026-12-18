{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Advertising & Custom Code Snippets')
@section('page_title', 'Advertising Slots & Custom Tracking Code')

@section('content')
<div class="space-y-6 text-xs">
    {{-- Quick link to dedicated Header & Footer Custom Code console --}}
    <div class="bg-[#0b1325] text-white rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3 shadow-sm">
        <div>
            <div class="font-black text-sm">🧩 Need direct Header (&lt;head&gt;) &amp; Footer (&lt;/body&gt;) code boxes?</div>
            <p class="text-slate-300 text-[11px] mt-0.5">Use the dedicated Custom Code console for instant paste-in GA4, GTM, Meta Pixel, AdSense, verification meta tags, CSS, and chat scripts per country domain.</p>
        </div>
        <a href="{{ route('admin.settings.custom-code') }}" class="px-4 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black transition">Open Header &amp; Footer Code →</a>
    </div>

    {{-- Create New Ad --}}
    <form method="POST" action="{{ route('admin.settings.advertising.ads.store') }}" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
        @csrf
        <h2 class="font-black text-sm text-[#0b1325]">📢 Create Banner / AdSense / House Ad Slot</h2>
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
            <input type="text" name="name" required placeholder="Campaign Name *" class="px-3 py-2 rounded-xl border border-slate-300">
            <select name="slot" class="px-3 py-2 rounded-xl border border-slate-300 font-bold">
                @foreach($slots as $k => $lbl)<option value="{{ $k }}">{{ $lbl }}</option>@endforeach
            </select>
            <select name="ad_type" class="px-3 py-2 rounded-xl border border-slate-300 font-bold">
                <option value="house">House Promo Strip</option>
                <option value="banner">Uploaded Banner Image</option>
                <option value="adsense">Google AdSense Code</option>
                <option value="html">Custom HTML Ad</option>
            </select>
            <input type="number" name="priority" value="10" min="1" placeholder="Priority" class="px-3 py-2 rounded-xl border border-slate-300">
            <input type="text" name="headline" placeholder="Headline / Alt text" class="sm:col-span-2 px-3 py-2 rounded-xl border border-slate-300">
            <input type="text" name="cta_text" placeholder="CTA button label" class="px-3 py-2 rounded-xl border border-slate-300">
            <input type="text" name="target_url" placeholder="Target path or https://..." class="px-3 py-2 rounded-xl border border-slate-300">
            <div class="sm:col-span-2"><label class="block text-[10px] font-bold text-slate-500">Banner Image Upload (direct file only)</label><input type="file" name="banner_file" accept=".jpg,.jpeg,.png,.webp,.gif" class="w-full bg-slate-50 p-1.5 rounded-lg border"></div>
            <div><label class="block text-[10px] font-bold text-slate-500">Starts At</label><input type="date" name="starts_at" class="w-full px-3 py-1.5 rounded-xl border border-slate-300"></div>
            <div><label class="block text-[10px] font-bold text-slate-500">Ends At</label><input type="date" name="ends_at" class="w-full px-3 py-1.5 rounded-xl border border-slate-300"></div>
        </div>
        <textarea name="code_snippet" rows="2" placeholder="Optional Google AdSense / HTML ad code snippet" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-mono text-[11px]"></textarea>
        <div class="flex items-center justify-between">
            <label class="inline-flex items-center gap-2 font-bold"><input type="checkbox" name="is_active" value="1" checked> Active immediately</label>
            <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#dc2626] text-white font-extrabold">+ Create Ad</button>
        </div>
    </form>

    {{-- Existing Ads --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3 bg-[#0b1325] text-white font-extrabold uppercase">Active &amp; Scheduled Advertisements ({{ $ads->count() }})</div>
        <div class="divide-y divide-slate-100">
            @foreach($ads as $ad)
                <form method="POST" action="{{ route('admin.settings.advertising.ads.update', $ad) }}" enctype="multipart/form-data" class="p-4 grid grid-cols-1 lg:grid-cols-12 gap-2.5 items-center">
                    @csrf @method('PUT')
                    <input type="text" name="name" value="{{ $ad->name }}" class="lg:col-span-3 px-2.5 py-1.5 rounded-lg border font-bold">
                    <select name="slot" class="lg:col-span-2 px-2 py-1.5 rounded-lg border">@foreach($slots as $k => $lbl)<option value="{{ $k }}" @selected($ad->slot === $k)>{{ $k }}</option>@endforeach</select>
                    <select name="ad_type" class="lg:col-span-1 px-2 py-1.5 rounded-lg border">@foreach(['house','banner','adsense','html'] as $t)<option value="{{ $t }}" @selected($ad->ad_type === $t)>{{ $t }}</option>@endforeach</select>
                    <input type="text" name="headline" value="{{ $ad->headline }}" class="lg:col-span-2 px-2.5 py-1.5 rounded-lg border">
                    <div class="lg:col-span-2 text-[11px] text-slate-600">👁️ {{ number_format($ad->impressions) }} · 🖱️ {{ number_format($ad->clicks) }} ({{ $ad->ctrPercent() }}%)</div>
                    <label class="lg:col-span-1 inline-flex items-center gap-1 font-bold"><input type="checkbox" name="is_active" value="1" @checked($ad->is_active)> On</label>
                    <button type="submit" class="lg:col-span-1 px-3 py-1.5 rounded-lg bg-[#0b1325] text-white font-bold">Save</button>
                </form>
            @endforeach
        </div>
    </div>

    {{-- Custom Code Snippets (GA4, GTM, Meta Pixel, TikTok, X, Hotjar, Clarity, Crisp, Tawk) --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3 bg-[#0b1325] text-white font-extrabold uppercase">🧩 Analytics, Pixels &amp; Live Chat Code Snippets ({{ $snippets->count() }})</div>
        <div class="divide-y divide-slate-100">
            @foreach($snippets as $sn)
                <form method="POST" action="{{ route('admin.settings.advertising.snippets.update', $sn) }}" class="p-4 space-y-2">
                    @csrf @method('PUT')
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="text" name="name" value="{{ $sn->name }}" class="font-bold px-2.5 py-1.5 rounded-lg border min-w-[200px]">
                        <select name="placement" class="px-2.5 py-1.5 rounded-lg border">@foreach(['head','body_start','body_end','footer'] as $pl)<option value="{{ $pl }}" @selected($sn->placement === $pl)>{{ $pl }}</option>@endforeach</select>
                        <select name="page_scope" class="px-2.5 py-1.5 rounded-lg border">@foreach(['all','home','services','projects','checkout','blog'] as $sc)<option value="{{ $sc }}" @selected($sn->page_scope === $sc)>scope: {{ $sc }}</option>@endforeach</select>
                        <label class="inline-flex items-center gap-1.5 font-bold ml-auto"><input type="checkbox" name="is_active" value="1" @checked($sn->is_active)> Active</label>
                        <span class="text-[10px] text-slate-400">Revisions: {{ count($sn->history_json ?? []) }}</span>
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-[#0b1325] text-white font-extrabold">Save</button>
                    </div>
                    <textarea name="code" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 font-mono text-[11px] bg-slate-50">{{ $sn->code }}</textarea>
                </form>
            @endforeach
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.advertising.snippets.store') }}" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
        @csrf
        <h3 class="font-black text-sm">+ Add Custom Header / Body / Footer Code Snippet</h3>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" name="name" required placeholder="Snippet Name *" class="px-3 py-2 rounded-xl border">
            <select name="placement" class="px-3 py-2 rounded-xl border"><option value="head">head</option><option value="body_start">body_start</option><option value="body_end">body_end</option><option value="footer">footer</option></select>
            <select name="page_scope" class="px-3 py-2 rounded-xl border"><option value="all">All Pages</option><option value="home">Homepage</option><option value="services">Services</option><option value="projects">Projects</option><option value="hosting">Hosting</option><option value="domains">Domains</option><option value="checkout">Checkout</option></select>
        </div>
        <textarea class="" name="code" rows="3" placeholder="<script>...</script> or <meta ...>" class="w-full px-3 py-2 rounded-xl border font-mono text-[11px]"></textarea>
        <div class="flex items-center justify-between">
            <label class="inline-flex items-center gap-2 font-bold"><input type="checkbox" name="is_active" value="1"> Active</label>
            <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 text-white font-extrabold">Add Snippet</button>
        </div>
    </form>
</div>
@endsection
