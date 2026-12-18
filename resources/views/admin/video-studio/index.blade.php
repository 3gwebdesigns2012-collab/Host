{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'AI Video Studio Management')
@section('heading', 'Part 12 Sales Agent AI Video Studio & Templates Console')
@section('content')
<div class="space-y-6 text-xs">
    <div class="grid grid-cols-2 md:grid-cols-6 gap-3">
        <div class="bg-white border border-slate-200 rounded-xl p-3"><p class="text-slate-500">Templates</p><p class="text-xl font-black">{{ $stats['templates'] }}</p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-3"><p class="text-slate-500">Categories</p><p class="text-xl font-black">{{ $stats['categories'] }}</p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-3"><p class="text-slate-500">Music Tracks</p><p class="text-xl font-black">{{ $stats['music'] }}</p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-3"><p class="text-slate-500">AI Voices</p><p class="text-xl font-black">{{ $stats['voices'] }}</p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-3"><p class="text-slate-500">Videos Created</p><p class="text-xl font-black text-emerald-700">{{ $stats['videos_created'] }}</p></div>
        <div class="bg-white border border-slate-200 rounded-xl p-3"><p class="text-slate-500">Shares / Clicks</p><p class="text-xl font-black text-sky-700">{{ $stats['total_shares'] }} / {{ $stats['total_clicks'] }}</p></div>
    </div>

    <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-2">
        <form method="GET" action="{{ route('admin.video-studio.index') }}" class="flex items-center gap-2">
            <label class="font-extrabold">Tenant Branding:</label>
            <select name="tenant_id" onchange="this.form.submit()" class="px-3 py-2 rounded-lg border border-slate-300 font-bold">
                @foreach($tenants as $t)<option value="{{ $t->id }}" {{ $tid === (int) $t->id ? 'selected' : '' }}>{{ $t->name }} ({{ $t->country_code }})</option>@endforeach
            </select>
        </form>
        <a href="{{ route('sales-agent.video-studio') }}" class="px-4 py-2 rounded-xl bg-red-600 text-white font-extrabold hover:bg-red-700">🎬 Open Live Video Studio →</a>
    </div>

    <form method="POST" action="{{ route('admin.video-studio.branding') }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
        @csrf
        <input type="hidden" name="tenant_id" value="{{ $tid }}">
        <h2 class="text-base font-black text-slate-900">Per-Tenant Colors, Flag Stripes, AI Script Prompt &amp; Quotas</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div><label class="font-bold block mb-1">Primary Color</label><input type="text" name="primary_color" value="{{ $vBrand->primary_color }}" class="w-full px-2.5 py-2 rounded border border-slate-300 font-mono"></div>
            <div><label class="font-bold block mb-1">Secondary Color</label><input type="text" name="secondary_color" value="{{ $vBrand->secondary_color }}" class="w-full px-2.5 py-2 rounded border border-slate-300 font-mono"></div>
            <div><label class="font-bold block mb-1">Accent Color</label><input type="text" name="accent_color" value="{{ $vBrand->accent_color }}" class="w-full px-2.5 py-2 rounded border border-slate-300 font-mono"></div>
            <div><label class="font-bold block mb-1">Flag Stripes (CSV hex)</label><input type="text" name="flag_stripes" value="{{ implode(',', (array) ($vBrand->flag_stripe_colors_json ?? ['#000000','#dc2626','#ffffff','#15803d'])) }}" class="w-full px-2.5 py-2 rounded border border-slate-300 font-mono"></div>
            <div><label class="font-bold block mb-1">Default Banner Badge</label><input type="text" name="default_banner_badge" value="{{ $vBrand->default_banner_badge }}" class="w-full px-2.5 py-2 rounded border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Default Language</label><input type="text" name="default_language" value="{{ $vBrand->default_language }}" class="w-full px-2.5 py-2 rounded border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Monthly Quota / Agent</label><input type="number" name="monthly_video_quota" value="{{ $vBrand->monthly_video_quota }}" class="w-full px-2.5 py-2 rounded border border-slate-300"></div>
            <div><label class="font-bold block mb-1">Max Duration (sec)</label><input type="number" name="max_duration_sec" value="{{ $vBrand->max_duration_sec }}" class="w-full px-2.5 py-2 rounded border border-slate-300"></div>
        </div>
        <div><label class="font-bold block mb-1">Legal Disclaimer Line</label><input type="text" name="legal_disclaimer" value="{{ $vBrand->legal_disclaimer }}" class="w-full px-2.5 py-2 rounded border border-slate-300"></div>
        <div><label class="font-bold block mb-1">Custom AI Script Generator System Prompt (Optional)</label><textarea name="script_system_prompt" rows="3" class="w-full px-2.5 py-2 rounded border border-slate-300">{{ $vBrand->script_system_prompt }}</textarea></div>
        <div class="flex flex-wrap gap-4 py-1">
            <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="studio_enabled" value="1" {{ $vBrand->studio_enabled ? 'checked' : '' }}> Studio Enabled</label>
            <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="watermark_enabled" value="1" {{ $vBrand->watermark_enabled ? 'checked' : '' }}> Brand Watermark</label>
            <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="allow_ai_voiceover" value="1" {{ $vBrand->allow_ai_voiceover ? 'checked' : '' }}> AI Voice-Over</label>
            <label class="flex items-center gap-1 font-bold"><input type="checkbox" name="allow_bg_removal" value="1" {{ $vBrand->allow_bg_removal ? 'checked' : '' }}> Webcam Auto BG Removal</label>
        </div>
        <button type="submit" class="px-5 py-2 rounded-xl bg-slate-900 text-white font-extrabold">Save Tenant Video Branding</button>
    </form>

    <form method="POST" action="{{ route('admin.video-studio.templates.store') }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
        @csrf
        <h2 class="text-base font-black text-slate-900">+ Add Custom Video Template</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <select name="category_id" required class="px-2.5 py-2 rounded border border-slate-300">@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->icon }} {{ $c->name }} ({{ $c->templates_count }})</option>@endforeach</select>
            <input type="text" name="title" required placeholder="Template Name" class="px-2.5 py-2 rounded border border-slate-300">
            <input type="text" name="banner_tag" required value="DIGITAL SERVICES" class="px-2.5 py-2 rounded border border-slate-300">
            <input type="text" name="headline_template" required placeholder="Headline (supports {Tenant Name} and {Country})" class="md:col-span-2 px-2.5 py-2 rounded border border-slate-300">
            <input type="text" name="subheadline_template" placeholder="Subheadline" class="px-2.5 py-2 rounded border border-slate-300">
            <select name="backdrop_image" class="px-2.5 py-2 rounded border border-slate-300">
                <option value="/images/banners/banner-general.jpg">Digital Infrastructure &amp; Business District</option>
            </select>
            <select name="style_preset" class="px-2.5 py-2 rounded border border-slate-300"><option value="luxury_gold">Premium Digital</option><option value="breaking_news">Technology Explainer</option><option value="product_showcase">Product Showcase</option><option value="cloud_infrastructure">Cloud &amp; Infrastructure</option><option value="earnings_green">Business Growth</option><option value="holiday_gala">Event &amp; Launch</option></select>
            <div class="flex gap-2">
                <select name="default_aspect_ratio" class="w-1/3 px-2 py-2 rounded border border-slate-300"><option>16:9</option><option>9:16</option><option>1:1</option><option>4:5</option></select>
                <select name="default_duration_sec" class="w-1/3 px-2 py-2 rounded border border-slate-300"><option value="15">15s</option><option value="30" selected>30s</option><option value="60">60s</option></select>
                <select name="referral_badge_position" class="w-1/3 px-2 py-2 rounded border border-slate-300"><option value="left">Badge Left</option><option value="right">Badge Right</option></select>
            </div>
        </div>
        <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-extrabold">Create Template</button>
    </form>

    <div class="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
        <table class="min-w-full text-[11px]">
            <thead class="bg-slate-900 text-white"><tr><th class="px-3 py-2 text-left">Backdrop</th><th class="px-3 py-2 text-left">Title &amp; Category</th><th class="px-3 py-2 text-left">Badge / Ratio</th><th class="px-3 py-2 text-left">Ref Position</th><th class="px-3 py-2 text-left">Exports / Shares</th><th class="px-3 py-2 text-left">Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($templates as $tpl)
                    <tr>
                        <td class="px-3 py-1.5"><img src="{{ $tpl->backdrop_image }}" alt="" class="w-16 h-9 object-cover rounded"></td>
                        <td class="px-3 py-1.5"><p class="font-bold text-slate-900">{{ $tpl->title }}</p><p class="text-slate-400">{{ $tpl->category?->name }}</p></td>
                        <td class="px-3 py-1.5">{{ $tpl->banner_tag }} · {{ $tpl->default_aspect_ratio }} · {{ $tpl->default_duration_sec }}s</td>
                        <td class="px-3 py-1.5 uppercase font-mono">{{ $tpl->referral_badge_position }}</td>
                        <td class="px-3 py-1.5">{{ $tpl->downloads_count }} / {{ $tpl->shares_count }}</td>
                        <td class="px-3 py-1.5">
                            <form method="POST" action="{{ route('admin.video-studio.templates.toggle', $tpl) }}">@csrf<button class="px-2.5 py-1 rounded font-bold {{ $tpl->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $tpl->is_active ? 'Active' : 'Disabled' }}</button></form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div>{{ $templates->links() }}</div>
</div>
@endsection
