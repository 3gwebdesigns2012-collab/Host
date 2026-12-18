{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Blog Social Autopost (28 Platforms)')
@section('heading', '📣 Blog Social Autopost & Syndication Hub')

@section('content')
@if(! empty($tablesAutoCreated))
    <div class="mb-4 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-900">
        ✅ Initialized Blog Social Autopost database tables automatically. You are ready to connect your first platform below!
    </div>
@endif

@if(isset($tablesReady) && ! $tablesReady)
    <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950 space-y-1">
        <p class="font-extrabold">⚠️ Database Migration Pending for Blog Social Autopost</p>
        <p>The <code>social_autopost_settings</code>, <code>social_autopost_accounts</code>, or <code>social_autopost_logs</code> table is not ready yet. Run <code>php artisan migrate --force &amp;&amp; php artisan optimize:clear</code> on your server (or open <strong>Admin → System Health &amp; Sync</strong>) to complete setup.</p>
        @if(! empty($setupError))
            <p class="font-mono text-[10px] text-amber-800 break-all">Detail: {{ \Illuminate\Support\Str::limit((string) $setupError, 240) }}</p>
        @endif
    </div>
@endif

{{-- Top Header Bar --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="text-xs text-slate-600">
        Connect up to <span class="font-black text-[#0b1325]">{{ count($platforms) }} social &amp; publishing platforms</span>
        (Direct Official API, 1-Click OAuth, Easy Webhook Bridge, or Zero-Key RSS) ·
        @if($summary['master_enabled'])
            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[11px]">● Autopost ON</span>
        @else
            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 font-bold text-[11px]">● Master Switch Paused</span>
        @endif
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.blog.index') }}" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50">← Back to Blog CMS</a>
        <a href="{{ route('admin.cron.index') }}" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50">⏱️ Cron Setup</a>
        <a href="{{ $rssUrl }}" target="_blank" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50">RSS XML ↗</a>
        <a href="{{ $jsonFeedUrl }}" target="_blank" class="px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50">JSON Feed ↗</a>
    </div>
</div>

{{-- KPI Summary Strip --}}
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-6 text-xs">
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
        <p class="text-[11px] font-bold uppercase text-slate-400">Active Channels</p>
        <p class="text-2xl font-black text-[#0b1325] mt-1">{{ $summary['active'] }} <span class="text-xs font-semibold text-slate-400">/ {{ $summary['connected'] }} saved</span></p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
        <p class="text-[11px] font-bold uppercase text-slate-400">Queued to Post</p>
        <p class="text-2xl font-black text-sky-700 mt-1">{{ number_format($summary['queued']) }}</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
        <p class="text-[11px] font-bold uppercase text-slate-400">Sent Today</p>
        <p class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($summary['sent_today']) }} <span class="text-xs font-semibold text-slate-400">/ {{ number_format($summary['daily_limit']) }} cap</span></p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
        <p class="text-[11px] font-bold uppercase text-slate-400">Total Delivered</p>
        <p class="text-2xl font-black text-[#0b1325] mt-1">{{ number_format($summary['total_sent']) }}</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
        <p class="text-[11px] font-bold uppercase text-slate-400">Failed</p>
        <p class="text-2xl font-black {{ $summary['failed'] > 0 ? 'text-[#dc2626]' : 'text-slate-400' }} mt-1">{{ number_format($summary['failed']) }}</p>
    </div>
</div>

{{-- 3 Easiest Ways to Connect Guide + One-Click RSS / JSON Feed Copier --}}
<div class="bg-[#0b1325] text-white rounded-2xl p-5 mb-6 shadow-sm text-xs">
    <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
        <div>
            <span class="inline-block px-2.5 py-0.5 rounded-full bg-[#dc2626] text-white text-[10px] font-extrabold uppercase tracking-wider mb-1.5">Recommended Easy Setup Guide</span>
            <h2 class="text-base font-black">3 Ways to Connect Your Blogs to 28+ Social Platforms</h2>
            <p class="text-slate-300 text-[11px] mt-0.5">Every post shares your article's unique branded <code>1200×630</code> OpenGraph image card (<code>/og/blog/{slug}.jpg</code>) and respects your exact daily post count. Duplicate drafts blocked by our anti-duplicate guard are <strong>never</strong> posted.</p>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
        <div class="rounded-xl bg-white/10 border border-white/15 p-3.5">
            <p class="font-extrabold text-emerald-300 mb-1">1. ⚡ Zero API Keys — RSS (30 sec)</p>
            <p class="text-[11px] text-slate-200 leading-relaxed">Copy the RSS URL below into <strong>dlvr.it</strong>, <strong>IFTTT</strong>, <strong>Pinterest Business</strong>, <strong>Buffer</strong>, <strong>Publer</strong>, or <strong>Flipboard</strong>. Auto-posts to Facebook, Tumblr, X, LinkedIn &amp; Pinterest with zero developer apps!</p>
        </div>
        <div class="rounded-xl bg-white/10 border border-white/15 p-3.5">
            <p class="font-extrabold text-amber-300 mb-1">2. 🔗 1 Webhook → 20+ Apps (1 min)</p>
            <p class="text-[11px] text-slate-200 leading-relaxed">Use <strong>Make.com</strong> (free 1,000 ops/mo), <strong>Zapier</strong>, <strong>IFTTT</strong>, <strong>Pabbly</strong>, or <strong>n8n</strong>. Connect <em>any</em> platform below in <strong>Easy Webhook Bridge</strong> mode to skip Meta/TikTok/X app review!</p>
        </div>
        <div class="rounded-xl bg-white/10 border border-white/15 p-3.5">
            <p class="font-extrabold text-sky-300 mb-1">3. 🔐 Direct Official API / 1-Click OAuth</p>
            <p class="text-[11px] text-slate-200 leading-relaxed">Free &amp; unlimited direct posting built in pure PHP — <strong>Telegram, Discord, Slack, Bluesky, Mastodon, DEV.to, Hashnode, WordPress, Ghost, Raindrop</strong> take under 60 sec, plus OAuth for Facebook, Tumblr, LinkedIn, X, Pinterest, Reddit &amp; Blogger.</p>
        </div>
    </div>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-2.5">
        <div class="flex items-center gap-2 bg-slate-900/90 border border-white/15 rounded-xl px-3 py-2">
            <span class="text-[10px] font-bold text-slate-400 shrink-0">RSS XML:</span>
            <input id="sap-rss-url" type="text" readonly value="{{ $rssUrl }}" class="w-full bg-transparent text-[11px] text-white font-mono outline-none">
            <button type="button" onclick="sapCopy('sap-rss-url', this)" class="px-2.5 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-[10px] font-bold shrink-0">Copy</button>
        </div>
        <div class="flex items-center gap-2 bg-slate-900/90 border border-white/15 rounded-xl px-3 py-2">
            <span class="text-[10px] font-bold text-slate-400 shrink-0">JSON FEED:</span>
            <input id="sap-json-url" type="text" readonly value="{{ $jsonFeedUrl }}" class="w-full bg-transparent text-[11px] text-white font-mono outline-none">
            <button type="button" onclick="sapCopy('sap-json-url', this)" class="px-2.5 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-[10px] font-bold shrink-0">Copy</button>
        </div>
        <div class="flex items-center gap-2 bg-slate-900/90 border border-white/15 rounded-xl px-3 py-2">
            <span class="text-[10px] font-bold text-slate-400 shrink-0">BY CATEGORY:</span>
            <select id="sap-cat-rss" onchange="document.getElementById('sap-rss-url').value = this.value ? '{{ $rssUrl }}?category=' + encodeURIComponent(this.value) : '{{ $rssUrl }}';" class="w-full bg-slate-900 text-[11px] text-white outline-none">
                <option value="">All Categories (Full Feed)</option>
                @foreach($pillars as $pSlug => $pLabel)
                    <option value="{{ \Illuminate\Support\Str::slug($pLabel) }}">{{ $pLabel }}</option>
                @endforeach
            </select>
        </div>
    </div>
</div>

{{-- Two-Column Controls: Global Limits + Manual Queue & Run --}}
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6 text-xs">
    {{-- Global Autopost Rules & Exact Count Controls --}}
    <form method="POST" action="{{ route('admin.blog.social-autopost.settings') }}" class="xl:col-span-2 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <div>
                <h2 class="text-sm font-black text-[#0b1325]">🎛️ Global Autopost Limits &amp; Caption Rules</h2>
                <p class="text-[11px] text-slate-500">Control the exact number of blogs auto-posted per run, per day, and when bulk-generating articles.</p>
            </div>
            <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border {{ $settings->is_enabled ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-slate-300 bg-slate-50 text-slate-700' }} font-extrabold cursor-pointer">
                <input type="checkbox" name="is_enabled" value="1" @checked($settings->is_enabled)>
                Enable Master Autopost
            </label>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Global Daily Cap</label>
                <input type="number" name="daily_global_limit" min="1" max="2000" value="{{ old('daily_global_limit', $settings->daily_global_limit) }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold">
                <p class="text-[10px] text-slate-400 mt-0.5">Total sends / day (all platforms)</p>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Posts Per Cron Run</label>
                <input type="number" name="posts_per_run" min="1" max="200" value="{{ old('posts_per_run', $settings->posts_per_run) }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold">
                <p class="text-[10px] text-slate-400 mt-0.5">Max dispatched every 15 min</p>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Bulk Generator Cap</label>
                <input type="number" name="bulk_queue_limit" min="0" max="500" value="{{ old('bulk_queue_limit', $settings->bulk_queue_limit) }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold">
                <p class="text-[10px] text-slate-400 mt-0.5">Blogs queued on bulk create</p>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Default Cooldown (min)</label>
                <input type="number" name="min_interval_minutes" min="0" max="1440" value="{{ old('min_interval_minutes', $settings->min_interval_minutes) }}" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold">
                <p class="text-[10px] text-slate-400 mt-0.5">Gap between posts (anti-spam)</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5 bg-slate-50 border border-slate-200 rounded-xl p-3 font-semibold text-[11px]">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="auto_queue_on_publish" value="1" @checked($settings->auto_queue_on_publish)>
                Auto-queue new single blog posts
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="dispatch_immediately_on_single_publish" value="1" @checked($settings->dispatch_immediately_on_single_publish)>
                Send single post immediately
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="auto_queue_on_bulk_generate" value="1" @checked($settings->auto_queue_on_bulk_generate)>
                Auto-queue bulk batches (up to cap)
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="utm_enabled" value="1" @checked($settings->utm_enabled)>
                Append UTM analytics params
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="never_repost_duplicates" value="1" @checked($settings->never_repost_duplicates)>
                Block duplicate reposts per channel
            </label>
            <div class="flex items-center gap-1.5">
                <span class="text-slate-600">RSS items:</span>
                <input type="number" name="rss_feed_limit" min="5" max="100" value="{{ old('rss_feed_limit', $settings->rss_feed_limit) }}" class="w-16 border border-slate-300 rounded-lg px-2 py-0.5 bg-white">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Default Caption Template</label>
                <textarea name="default_caption_template" rows="3" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-mono text-[11px]">{{ old('default_caption_template', $settings->default_caption_template) }}</textarea>
                <p class="text-[10px] text-slate-400 mt-1">Tokens: <code>{title}</code> <code>{excerpt}</code> <code>{url}</code> <code>{category}</code> <code>{hashtags}</code> <code>{brand}</code> <code>{reading_time}</code></p>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Default Hashtags</label>
                <input type="text" name="default_hashtags" value="{{ old('default_hashtags', $settings->default_hashtags) }}" placeholder="#ITServices #Cloud #Cybersecurity" class="w-full border border-slate-300 rounded-xl px-3 py-2 mb-2">
                <label class="block font-bold text-slate-700 mb-1">Restrict Auto-Queue Categories <span class="font-normal text-slate-400">(leave all unchecked = ALL)</span></label>
                <div class="flex flex-wrap gap-1.5 max-h-20 overflow-y-auto p-1.5 border border-slate-200 rounded-xl bg-slate-50">
                    @php
                        $selectedGlobalCats = is_array($settings->include_categories) ? $settings->include_categories : [];
                    @endphp
                    @foreach($pillars as $pLabel)
                        <label class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-white border border-slate-200 text-[10px] cursor-pointer">
                            <input type="checkbox" name="include_categories[]" value="{{ $pLabel }}" @checked(in_array($pLabel, $selectedGlobalCats, true))>
                            {{ $pLabel }}
                        </label>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0b1325] hover:bg-[#dc2626] text-white font-extrabold transition">💾 Save Global Limits &amp; Template</button>
        </div>
    </form>

    {{-- Manual "Queue Exact Number of Blogs" & Run Dispatcher --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
        <div class="border-b border-slate-100 pb-3">
            <h2 class="text-sm font-black text-[#0b1325]">🚀 Manual Queue &amp; Instant Send</h2>
            <p class="text-[11px] text-slate-500">Pick the exact number of latest unposted blogs to push to your connected accounts.</p>
        </div>

        <form method="POST" action="{{ route('admin.blog.social-autopost.queue-latest') }}" class="space-y-2.5">
            @csrf
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">How Many Blogs?</label>
                    <input type="number" name="count" min="1" max="500" value="5" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-black text-center">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Category</label>
                    <select name="category" class="w-full border border-slate-300 rounded-xl px-2.5 py-2 bg-white text-[11px]">
                        <option value="">All Categories</option>
                        @foreach($pillars as $pLabel)
                            <option value="{{ $pLabel }}">{{ $pLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            @if($accounts->isNotEmpty())
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Target Accounts <span class="font-normal text-slate-400">(blank = all active)</span></label>
                    <select name="account_ids[]" multiple size="3" class="w-full border border-slate-300 rounded-xl px-2 py-1 text-[11px] bg-white">
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->platformMeta()['icon'] ?? '📣' }} {{ $acc->label }} ({{ $acc->is_enabled ? 'ON' : 'OFF' }})</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <label class="flex items-center gap-2 text-[11px] font-semibold text-slate-700 cursor-pointer">
                <input type="checkbox" name="run_immediately" value="1">
                Queue &amp; dispatch immediately (up to limits)
            </label>
            <button type="submit" class="w-full px-4 py-2.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold transition">📥 Queue Latest Unposted Blogs</button>
        </form>

        <hr class="border-slate-100">

        <form method="POST" action="{{ route('admin.blog.social-autopost.run-now') }}" class="space-y-2">
            @csrf
            <div class="flex items-center gap-2">
                <input type="number" name="limit" min="1" max="500" placeholder="Limit ({{ $settings->posts_per_run }})" class="w-28 border border-slate-300 rounded-xl px-2.5 py-2 text-[11px]">
                <button type="submit" class="flex-1 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold transition">▶ Run Queue Now ({{ $summary['queued'] }})</button>
            </div>
            <label class="flex items-center gap-2 text-[10px] font-semibold text-slate-500 cursor-pointer">
                <input type="checkbox" name="ignore_cooldown" value="1">
                Bypass cooldown gap for this manual run (still obeys daily caps)
            </label>
        </form>

        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-[10px] text-slate-600">
            <strong>Auto-Drip Cron (every 15 min):</strong><br>
            <code class="text-[10px] text-slate-900 break-all">php artisan kad:social-autopost-run</code>
        </div>
    </div>
</div>

{{-- Connected Platforms Quick Status List (when user has >= 1 account) --}}
@if($accounts->isNotEmpty())
<div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm mb-6 text-xs">
    <h2 class="text-sm font-black text-[#0b1325] mb-3">✅ Your Connected Accounts ({{ $accounts->count() }})</h2>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-[10px] uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2.5">Platform / Account</th>
                    <th class="px-3 py-2.5">Mode</th>
                    <th class="px-3 py-2.5">Daily Quota</th>
                    <th class="px-3 py-2.5">Per Run / Gap</th>
                    <th class="px-3 py-2.5">Health / Last Test</th>
                    <th class="px-3 py-2.5">Status</th>
                    <th class="px-3 py-2.5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($accounts as $acc)
                    @php
                        $meta = $acc->platformMeta();
                        $sentToday = $acc->effectiveSentToday();
                        $pct = $acc->max_posts_per_day > 0 ? min(100, (int) round(($sentToday / $acc->max_posts_per_day) * 100)) : 0;
                        $ready = $acc->connection_mode === 'rss_only' || $acc->isReadyToDispatch();
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2.5">
                            <div class="flex items-center gap-2">
                                <span class="text-base">{{ $meta['icon'] ?? '📣' }}</span>
                                <div>
                                    <p class="font-bold text-slate-900">{{ $acc->label }}</p>
                                    <p class="text-[10px] text-slate-400">{{ $meta['name'] ?? $acc->platform }} · {{ number_format($acc->total_posts_sent) }} total sent</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">
                            @if($acc->connection_mode === 'webhook_bridge')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-fuchsia-100 text-fuchsia-800">Webhook Bridge</span>
                            @elseif($acc->connection_mode === 'rss_only')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">RSS Only</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">Direct API</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">
                            <span class="font-bold text-slate-800">{{ $sentToday }} / {{ $acc->max_posts_per_day }}</span>
                            <div class="w-20 h-1.5 rounded-full bg-slate-200 mt-1 overflow-hidden">
                                <div class="h-full bg-emerald-600" style="width: {{ $pct }}%"></div>
                            </div>
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap text-[11px] text-slate-600">
                            {{ $acc->max_posts_per_run }}/run · {{ $acc->min_interval_minutes }}m
                        </td>
                        <td class="px-3 py-2.5 max-w-xs">
                            @if(! $ready)
                                <span class="text-[10px] font-bold text-amber-700">⚠️ Needs key / token</span>
                            @elseif($acc->last_test_status === 'ok')
                                <span class="text-[10px] font-bold text-emerald-700" title="{{ $acc->last_test_message }}">✓ {{ \Illuminate\Support\Str::limit((string) $acc->last_test_message, 46) }}</span>
                            @elseif($acc->last_test_status === 'error' || $acc->last_error)
                                <span class="text-[10px] font-bold text-rose-700" title="{{ $acc->last_error ?: $acc->last_test_message }}">✕ {{ \Illuminate\Support\Str::limit((string) ($acc->last_error ?: $acc->last_test_message), 46) }}</span>
                            @else
                                <span class="text-[10px] text-slate-400">Ready — not tested yet</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 whitespace-nowrap">
                            <form method="POST" action="{{ route('admin.blog.social-autopost.accounts.toggle', $acc->id) }}" class="inline">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 rounded-full text-[10px] font-extrabold {{ $acc->is_enabled ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-200 text-slate-600 hover:bg-slate-300' }}">
                                    {{ $acc->is_enabled ? '● Active' : '○ Paused' }}
                                </button>
                            </form>
                        </td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap space-x-1.5">
                            <button type="button" onclick="sapOpenModal('{{ $acc->platform }}', {{ $acc->id }})" class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white font-bold text-slate-700 hover:bg-slate-50 text-[11px]">Edit</button>
                            <form method="POST" action="{{ route('admin.blog.social-autopost.accounts.test', $acc->id) }}" class="inline">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-sky-50 border border-sky-200 text-sky-800 font-bold hover:bg-sky-100 text-[11px]">Test</button>
                            </form>
                            <form method="POST" action="{{ route('admin.blog.social-autopost.accounts.destroy', $acc->id) }}" class="inline" onsubmit="return confirm('Disconnect {{ addslashes($acc->label) }}?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="px-2 py-1 rounded-lg text-slate-400 hover:text-rose-600 font-bold text-[11px]">✕</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- All 28 Platforms Directory Grid --}}
<div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm mb-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div>
            <h2 class="text-sm font-black text-[#0b1325]">🌐 Connect Social &amp; Publishing Platforms ({{ count($platforms) }} Supported)</h2>
            <p class="text-[11px] text-slate-500">Click any platform to connect via Direct Official API, 1-Click OAuth, Easy Webhook Bridge, or RSS — and set its exact daily post limit.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <input id="sap-search" type="search" oninput="sapFilterPlatforms()" placeholder="Search Facebook, Tumblr, Telegram..." class="border border-slate-300 rounded-xl px-3 py-1.5 text-xs w-56">
        </div>
    </div>

    <div class="flex flex-wrap gap-1.5 mb-4" id="sap-filter-pills">
        <button type="button" data-group="all" onclick="sapSetGroup('all', this)" class="sap-pill px-3 py-1.5 rounded-xl font-bold text-[11px] bg-[#0b1325] text-white">All ({{ count($platforms) }})</button>
        <button type="button" data-group="connected" onclick="sapSetGroup('connected', this)" class="sap-pill px-3 py-1.5 rounded-xl font-bold text-[11px] bg-slate-100 text-slate-700 hover:bg-slate-200">Connected ({{ $accounts->pluck('platform')->unique()->count() }})</button>
        <button type="button" data-group="instant" onclick="sapSetGroup('instant', this)" class="sap-pill px-3 py-1.5 rounded-xl font-bold text-[11px] bg-slate-100 text-slate-700 hover:bg-slate-200">⚡ Easiest Instant (10)</button>
        <button type="button" data-group="major" onclick="sapSetGroup('major', this)" class="sap-pill px-3 py-1.5 rounded-xl font-bold text-[11px] bg-slate-100 text-slate-700 hover:bg-slate-200">🔥 Major Social (14)</button>
        <button type="button" data-group="bridge" onclick="sapSetGroup('bridge', this)" class="sap-pill px-3 py-1.5 rounded-xl font-bold text-[11px] bg-slate-100 text-slate-700 hover:bg-slate-200">🔗 Universal Bridges (4)</button>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5" id="sap-platform-grid">
        @foreach($platforms as $slug => $meta)
            @php
                $platAccounts = $accountsByPlatform->get($slug, collect());
                $primaryAcc = $platAccounts->first();
                $isConn = $platAccounts->isNotEmpty();
                $activeCnt = $platAccounts->where('is_enabled', true)->count();
            @endphp
            <div class="sap-card rounded-2xl border {{ $activeCnt > 0 ? 'border-emerald-300 bg-emerald-50/30' : 'border-slate-200 bg-white' }} p-4 flex flex-col justify-between gap-3 hover:shadow-md transition"
                 data-group="{{ $meta['group'] }}"
                 data-connected="{{ $isConn ? '1' : '0' }}"
                 data-search="{{ strtolower($meta['name'].' '.$meta['short_name'].' '.$slug.' '.$meta['summary']) }}">
                <div>
                    <div class="flex items-start justify-between gap-2 mb-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-9 h-9 rounded-xl flex items-center justify-center text-lg border {{ $meta['badge_bg'] }} shrink-0">{{ $meta['icon'] }}</span>
                            <div class="min-w-0">
                                <h3 class="font-black text-slate-900 text-xs truncate">{{ $meta['short_name'] }}</h3>
                                <span class="text-[10px] font-bold text-slate-500">{{ $meta['difficulty'] }}</span>
                            </div>
                        </div>
                        @if($activeCnt > 0)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 shrink-0">{{ $activeCnt }} ON</span>
                        @elseif($isConn)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 shrink-0">Paused</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500 shrink-0">Setup</span>
                        @endif
                    </div>
                    <p class="text-[11px] text-slate-600 leading-snug">{{ $meta['summary'] }}</p>
                    <div class="flex flex-wrap gap-1 mt-2">
                        @if(!empty($meta['supports_oauth']))
                            <span class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[9px] font-bold">1-Click OAuth</span>
                        @endif
                        @if(!empty($meta['supports_native_api']))
                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[9px] font-bold">Direct API</span>
                        @endif
                        <span class="px-1.5 py-0.5 rounded bg-fuchsia-50 text-fuchsia-700 border border-fuchsia-200 text-[9px] font-bold">Webhook Bridge</span>
                        <span class="px-1.5 py-0.5 rounded bg-slate-50 text-slate-500 text-[9px]">Rec: {{ $meta['recommended_daily'] }}/day</span>
                    </div>
                </div>
                <div class="flex items-center gap-1.5 pt-2 border-t border-slate-100">
                    @if($primaryAcc)
                        <button type="button" onclick="sapOpenModal('{{ $slug }}', {{ $primaryAcc->id }})" class="flex-1 px-3 py-1.5 rounded-xl bg-[#0b1325] hover:bg-[#dc2626] text-white font-bold text-[11px] transition">Configure ({{ $primaryAcc->max_posts_per_day }}/day)</button>
                        <button type="button" onclick="sapOpenModal('{{ $slug }}', null)" title="Add another {{ $meta['short_name'] }} account" class="px-2.5 py-1.5 rounded-xl border border-slate-300 bg-white text-slate-700 font-extrabold hover:bg-slate-50 text-[11px]">+</button>
                    @else
                        <button type="button" onclick="sapOpenModal('{{ $slug }}', null)" class="flex-1 px-3 py-1.5 rounded-xl border border-slate-300 bg-white hover:bg-[#0b1325] hover:text-white hover:border-[#0b1325] text-slate-800 font-bold text-[11px] transition">+ Connect {{ $meta['short_name'] }}</button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>

{{-- Queue & Delivery History Log --}}
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden text-xs">
    <div class="p-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-black text-[#0b1325]">📋 Autopost Queue &amp; Delivery Logs</h2>
            <p class="text-[11px] text-slate-500">Every queued, sent, skipped, and failed social share across all 28 platforms.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('admin.blog.social-autopost.index') }}" class="flex items-center gap-1.5">
                <select name="log_status" onchange="this.form.submit()" class="border border-slate-300 rounded-xl px-2.5 py-1.5 bg-white text-[11px]">
                    <option value="">All Statuses</option>
                    <option value="queued" @selected($logStatus === 'queued')>Queued</option>
                    <option value="sent" @selected($logStatus === 'sent')>Sent</option>
                    <option value="failed" @selected($logStatus === 'failed')>Failed</option>
                    <option value="skipped" @selected($logStatus === 'skipped')>Skipped</option>
                </select>
                <select name="log_platform" onchange="this.form.submit()" class="border border-slate-300 rounded-xl px-2.5 py-1.5 bg-white text-[11px]">
                    <option value="">All Platforms</option>
                    @foreach($platforms as $slug => $meta)
                        <option value="{{ $slug }}" @selected($logPlatform === $slug)>{{ $meta['short_name'] }}</option>
                    @endforeach
                </select>
            </form>
            @if($summary['failed'] > 0)
                <form method="POST" action="{{ route('admin.blog.social-autopost.retry-failed') }}" class="inline">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-amber-100 text-amber-900 font-bold hover:bg-amber-200 text-[11px]">↻ Retry Failed ({{ $summary['failed'] }})</button>
                </form>
            @endif
            @if($summary['queued'] > 0)
                <form method="POST" action="{{ route('admin.blog.social-autopost.clear-queued') }}" class="inline" onsubmit="return confirm('Clear all pending queued social posts?')">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white text-slate-600 font-bold hover:bg-rose-50 hover:text-rose-700 text-[11px]">🗑 Clear Queue</button>
                </form>
            @endif
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-[10px] uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-2.5">Platform</th>
                    <th class="px-4 py-2.5">Blog Article &amp; Caption</th>
                    <th class="px-4 py-2.5">Status</th>
                    <th class="px-4 py-2.5">HTTP / Result</th>
                    <th class="px-4 py-2.5">Time</th>
                    <th class="px-4 py-2.5 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($logs as $log)
                    @php
                        $lm = $platforms[$log->platform] ?? ['icon' => '📣', 'short_name' => ucfirst((string) $log->platform)];
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            <span class="font-bold text-slate-800">{{ $lm['icon'] }} {{ $lm['short_name'] }}</span>
                            <p class="text-[10px] text-slate-400">{{ $log->account->label ?? 'Deleted account' }} · {{ $log->connection_mode === 'webhook_bridge' ? 'Webhook' : 'API' }}</p>
                        </td>
                        <td class="px-4 py-2.5 max-w-md">
                            @if($log->blogPost && ! empty($log->blogPost->slug))
                                <a href="{{ route('blog.show', $log->blogPost->slug) }}" target="_blank" class="font-bold text-slate-900 hover:underline block truncate">{{ $log->blogPost->title }}</a>
                            @elseif($log->blogPost)
                                <span class="font-bold text-slate-900 block truncate">{{ $log->blogPost->title }}</span>
                            @else
                                <span class="text-slate-400 italic">Blog removed</span>
                            @endif
                            <p class="text-[10px] text-slate-500 truncate">{{ $log->caption_preview }}</p>
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            @if($log->status === 'sent')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">✓ Sent</span>
                            @elseif($log->status === 'queued')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">◷ Queued</span>
                            @elseif($log->status === 'failed')
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">✕ Failed ({{ $log->attempts }})</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">Skipped</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 max-w-xs text-[11px]">
                            @if($log->external_post_url)
                                <a href="{{ $log->external_post_url }}" target="_blank" rel="noopener noreferrer" class="text-sky-700 font-bold hover:underline">View Live Post ↗</a>
                            @elseif($log->external_post_id)
                                <span class="font-mono text-[10px] text-slate-600">ID: {{ \Illuminate\Support\Str::limit($log->external_post_id, 28) }}</span>
                            @elseif($log->error_message)
                                <span class="text-rose-700 text-[10px]" title="{{ $log->error_message }}">{{ \Illuminate\Support\Str::limit($log->error_message, 70) }}</span>
                            @else
                                <span class="text-slate-400 text-[10px]">{{ $log->http_status ? 'HTTP '.$log->http_status : 'Waiting in queue' }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap text-[10px] text-slate-500">
                            {{ optional($log->sent_at ?? $log->scheduled_at ?? $log->created_at)->diffForHumans() }}
                        </td>
                        <td class="px-4 py-2.5 text-right whitespace-nowrap">
                            <form method="POST" action="{{ route('admin.blog.social-autopost.logs.destroy', $log->id) }}" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-slate-400 hover:text-rose-600 text-[11px] font-bold">Remove</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-400">
                            No autopost logs yet. Connect a platform above and click <strong>Queue Latest Unposted Blogs</strong> to start!
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4 border-t border-slate-100">{{ $logs->links() }}</div>
</div>

{{-- Interactive Configure / Connect Platform Modal --}}
<div id="sap-modal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs overflow-y-auto p-4">
    <div class="max-w-2xl mx-auto my-6 bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden text-xs">
        <div class="bg-[#0b1325] text-white px-5 py-4 flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span id="sap-m-icon" class="text-2xl">📣</span>
                <div>
                    <h3 id="sap-m-title" class="text-sm font-black">Connect Platform</h3>
                    <p id="sap-m-sub" class="text-[11px] text-slate-300"></p>
                </div>
            </div>
            <button type="button" onclick="sapCloseModal()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold">✕</button>
        </div>

        <form method="POST" action="{{ route('admin.blog.social-autopost.accounts.store') }}" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="account_id" id="sap-f-id" value="">
            <input type="hidden" name="platform" id="sap-f-platform" value="">

            {{-- Step-by-Step Guide Box --}}
            <div class="rounded-xl bg-sky-50 border border-sky-200 p-3.5 space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <p class="font-extrabold text-sky-950 text-[11px]">📖 Step-by-Step Setup Guide</p>
                    <a id="sap-m-docs" href="#" target="_blank" rel="noopener noreferrer" class="text-[10px] font-bold text-sky-700 hover:underline">Open Official Console ↗</a>
                </div>
                <ol id="sap-m-steps" class="list-decimal list-inside space-y-1 text-[11px] text-sky-900"></ol>
                <p id="sap-m-rsstip" class="text-[10px] text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg px-2.5 py-1.5 mt-2"></p>
            </div>

            {{-- OAuth Callback + 1-Click Connect Bar (shown on OAuth platforms) --}}
            <div id="sap-m-oauth-box" class="hidden rounded-xl bg-blue-50 border border-blue-200 p-3.5 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-extrabold text-blue-950 text-[11px]">🔐 1-Click OAuth 2.0 Available</span>
                    <a id="sap-m-oauth-btn" href="#" class="hidden px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-extrabold text-[11px]">🔗 Connect with OAuth →</a>
                    <span id="sap-m-oauth-hint" class="text-[10px] text-blue-700 font-semibold">Save Client ID &amp; Secret first to enable button</span>
                </div>
                <div class="flex items-center gap-1.5 bg-white border border-blue-200 rounded-lg px-2.5 py-1.5">
                    <span class="text-[10px] font-bold text-slate-500 shrink-0">Callback URL:</span>
                    <input id="sap-m-callback" type="text" readonly class="w-full text-[10px] font-mono text-slate-800 bg-transparent outline-none">
                    <button type="button" onclick="sapCopy('sap-m-callback', this)" class="px-2 py-0.5 rounded bg-blue-100 text-blue-800 font-bold text-[10px] shrink-0">Copy</button>
                </div>
            </div>

            {{-- Label & Connection Mode --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Account Label *</label>
                    <input type="text" name="label" id="sap-f-label" required maxlength="120" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Connection Mode *</label>
                    <select name="connection_mode" id="sap-f-mode" onchange="sapToggleModeFields()" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white font-semibold">
                        <option value="native_api">Direct Official API / OAuth</option>
                        <option value="webhook_bridge">Easy Webhook Bridge (Make / Zapier / IFTTT / n8n)</option>
                        <option value="rss_only">RSS-Only Reminder (Uses /blog/feed.xml)</option>
                    </select>
                </div>
            </div>

            {{-- Native API Fields Container --}}
            <div id="sap-m-native-fields" class="space-y-3 border border-slate-200 rounded-xl p-3.5 bg-slate-50"></div>

            {{-- Easy Webhook Bridge Fields Container --}}
            <div id="sap-m-bridge-fields" class="hidden space-y-3 border border-fuchsia-200 rounded-xl p-3.5 bg-fuchsia-50/50">
                <div>
                    <label class="block font-bold text-slate-800 mb-1">HTTPS Webhook URL * <span id="sap-mask-bridge_webhook_url" class="text-emerald-700 font-mono text-[10px]"></span></label>
                    <input type="password" autocomplete="new-password" name="secrets[bridge_webhook_url]" id="sap-f-bridge-url" placeholder="https://hook.eu2.make.com/... or https://hooks.zapier.com/..." class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white">
                    <p class="text-[10px] text-slate-500 mt-0.5">Encrypted at rest. Leave blank when editing to keep your saved webhook URL.</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Bearer Token (optional) <span id="sap-mask-bridge_bearer_token" class="text-emerald-700 font-mono text-[10px]"></span></label>
                        <input type="password" autocomplete="new-password" name="secrets[bridge_bearer_token]" placeholder="Optional Authorization header" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">HMAC Signing Secret (optional) <span id="sap-mask-bridge_signing_secret" class="text-emerald-700 font-mono text-[10px]"></span></label>
                        <input type="password" autocomplete="new-password" name="secrets[bridge_signing_secret]" placeholder="Sends X-Remitova-Signature header" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white">
                    </div>
                </div>
            </div>

            {{-- RSS-Only Note --}}
            <div id="sap-m-rss-fields" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-[11px] text-amber-900">
                In <strong>RSS-Only</strong> mode, your site does not make outbound API calls for this account. Simply paste <code>{{ $rssUrl }}</code> into your external tool (dlvr.it, IFTTT, Pinterest Business, Buffer, Publer, or Flipboard).
            </div>

            {{-- Per-Platform Exact Quota Controls --}}
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Max Posts / Day *</label>
                    <input type="number" name="max_posts_per_day" id="sap-f-daily" min="1" max="500" value="5" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-black">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Max Posts / Run *</label>
                    <input type="number" name="max_posts_per_run" id="sap-f-perrun" min="1" max="100" value="2" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Cooldown (min) *</label>
                    <input type="number" name="min_interval_minutes" id="sap-f-interval" min="0" max="1440" value="30" required class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold">
                </div>
            </div>

            <div class="flex flex-wrap gap-4 font-semibold text-[11px]">
                <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="is_enabled" id="sap-f-enabled" value="1" checked> Enabled (Active)</label>
                <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="auto_post_new_blogs" id="sap-f-auto" value="1" checked> Auto-queue new published blogs</label>
                <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="include_image" id="sap-f-img" value="1" checked> Attach branded OG image card</label>
            </div>

            <details class="rounded-xl border border-slate-200 p-3 bg-slate-50">
                <summary class="font-bold text-slate-700 cursor-pointer">Optional: Custom Caption, Hashtags &amp; Category Filter</summary>
                <div class="mt-3 space-y-2.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Caption Template Override <span class="font-normal text-slate-400">(blank = global default)</span></label>
                        <textarea name="caption_template" id="sap-f-caption" rows="2" placeholder="{title} — {url} {hashtags}" class="w-full border border-slate-300 rounded-xl px-3 py-1.5 bg-white font-mono text-[11px]"></textarea>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Extra Hashtags Override</label>
                        <input type="text" name="extra_hashtags" id="sap-f-tags" placeholder="#Technology #Nairobi" class="w-full border border-slate-300 rounded-xl px-3 py-1.5 bg-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Only Post These Categories <span class="font-normal text-slate-400">(none checked = ALL)</span></label>
                        <div class="flex flex-wrap gap-1.5" id="sap-f-cats">
                            @foreach($pillars as $pLabel)
                                <label class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-slate-200 text-[10px] cursor-pointer">
                                    <input type="checkbox" name="categories_filter[]" value="{{ $pLabel }}">
                                    {{ $pLabel }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </details>

            <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="sapCloseModal()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white font-bold text-slate-700">Cancel</button>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold shadow">🔒 Save Encrypted Connection</button>
            </div>
        </form>
    </div>
</div>

<script>
const SAP_PLATFORMS = @json($platforms, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
const SAP_ACCOUNTS = @json($accountPayloadJson, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
const SAP_CALLBACKS = @json($callbackUrls, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
let sapActiveGroup = 'all';

function sapCopy(inputId, btn) {
    const el = document.getElementById(inputId);
    if (!el) return;
    navigator.clipboard ? navigator.clipboard.writeText(el.value) : (el.select(), document.execCommand('copy'));
    const orig = btn.textContent;
    btn.textContent = 'Copied!';
    setTimeout(() => { btn.textContent = orig; }, 1400);
}

function sapSetGroup(group, btn) {
    sapActiveGroup = group;
    document.querySelectorAll('.sap-pill').forEach(b => {
        b.className = 'sap-pill px-3 py-1.5 rounded-xl font-bold text-[11px] bg-slate-100 text-slate-700 hover:bg-slate-200';
    });
    if (btn) {
        btn.className = 'sap-pill px-3 py-1.5 rounded-xl font-bold text-[11px] bg-[#0b1325] text-white';
    }
    sapFilterPlatforms();
}

function sapFilterPlatforms() {
    const q = (document.getElementById('sap-search')?.value || '').trim().toLowerCase();
    document.querySelectorAll('.sap-card').forEach(card => {
        const g = card.dataset.group;
        const c = card.dataset.connected === '1';
        const s = card.dataset.search || '';
        const matchGroup = sapActiveGroup === 'all' || (sapActiveGroup === 'connected' ? c : g === sapActiveGroup);
        const matchSearch = q === '' || s.includes(q);
        card.style.display = (matchGroup && matchSearch) ? '' : 'none';
    });
}

function sapEsc(str) {
    return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function sapOpenModal(slug, accountId) {
    const meta = SAP_PLATFORMS[slug];
    if (!meta) return;
    const acc = accountId ? (SAP_ACCOUNTS[accountId] || null) : null;

    document.getElementById('sap-m-icon').textContent = meta.icon || '📣';
    document.getElementById('sap-m-title').textContent = (acc ? 'Edit ' : 'Connect ') + meta.name;
    document.getElementById('sap-m-sub').textContent = (meta.difficulty || '') + ' · Max ' + (meta.max_chars || 2000) + ' chars · Encrypted with Laravel APP_KEY';

    const docs = document.getElementById('sap-m-docs');
    if (meta.docs_url) { docs.href = meta.docs_url; docs.classList.remove('hidden'); } else { docs.classList.add('hidden'); }

    const stepsEl = document.getElementById('sap-m-steps');
    stepsEl.innerHTML = (meta.easy_steps || []).map(st => '<li>' + sapEsc(st) + '</li>').join('');
    document.getElementById('sap-m-rsstip').innerHTML = '<strong>RSS Tip:</strong> ' + sapEsc(meta.rss_tip || '');

    // OAuth box
    const oauthBox = document.getElementById('sap-m-oauth-box');
    const oauthBtn = document.getElementById('sap-m-oauth-btn');
    const oauthHint = document.getElementById('sap-m-oauth-hint');
    if (meta.supports_oauth && SAP_CALLBACKS[slug]) {
        oauthBox.classList.remove('hidden');
        document.getElementById('sap-m-callback').value = SAP_CALLBACKS[slug];
        if (acc && acc.oauth_ready) {
            oauthBtn.href = acc.oauth_redirect_url;
            oauthBtn.classList.remove('hidden');
            oauthHint.classList.add('hidden');
        } else {
            oauthBtn.classList.add('hidden');
            oauthHint.classList.remove('hidden');
        }
    } else {
        oauthBox.classList.add('hidden');
    }

    document.getElementById('sap-f-id').value = acc ? acc.id : '';
    document.getElementById('sap-f-platform').value = slug;
    document.getElementById('sap-f-label').value = acc ? acc.label : meta.name;

    const modeSel = document.getElementById('sap-f-mode');
    modeSel.options[0].disabled = !meta.supports_native_api;
    modeSel.value = acc ? acc.connection_mode : (meta.default_mode || (meta.supports_native_api ? 'native_api' : 'webhook_bridge'));

    document.getElementById('sap-f-daily').value = acc ? acc.max_posts_per_day : (meta.recommended_daily || 5);
    document.getElementById('sap-f-perrun').value = acc ? acc.max_posts_per_run : 2;
    document.getElementById('sap-f-interval').value = acc ? acc.min_interval_minutes : 30;
    document.getElementById('sap-f-enabled').checked = acc ? !!acc.is_enabled : true;
    document.getElementById('sap-f-auto').checked = acc ? !!acc.auto_post_new_blogs : true;
    document.getElementById('sap-f-img').checked = acc ? !!acc.include_image : true;
    document.getElementById('sap-f-caption').value = acc ? (acc.caption_template || '') : '';
    document.getElementById('sap-f-tags').value = acc ? (acc.extra_hashtags || '') : '';

    // Categories filter checkboxes
    const selCats = acc && Array.isArray(acc.categories_filter) ? acc.categories_filter : [];
    document.querySelectorAll('#sap-f-cats input[type="checkbox"]').forEach(cb => {
        cb.checked = selCats.includes(cb.value);
    });

    // Render Native API fields cleanly (NEVER pre-fill secret values — only masked badges!)
    const nativeBox = document.getElementById('sap-m-native-fields');
    const pubCfg = acc && acc.public_config ? acc.public_config : {};
    const masked = acc && acc.masked_secrets ? acc.masked_secrets : {};
    let html = '';

    (meta.public_fields || []).forEach(f => {
        const val = pubCfg[f.key] || '';
        html += '<div><label class="block font-bold text-slate-700 mb-1">' + sapEsc(f.label) + (f.required ? ' *' : '') + '</label>'
            + '<input type="text" name="public[' + sapEsc(f.key) + ']" value="' + sapEsc(val) + '" placeholder="' + sapEsc(f.placeholder || '') + '" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white"></div>';
    });

    (meta.secret_fields || []).forEach(f => {
        const mBadge = masked[f.key] ? ' <span class="text-emerald-700 font-mono text-[10px]">(Saved: ' + sapEsc(masked[f.key]) + ' — leave blank to keep)</span>' : '';
        html += '<div><label class="block font-bold text-slate-700 mb-1">🔒 ' + sapEsc(f.label) + mBadge + '</label>'
            + '<input type="password" autocomplete="new-password" name="secrets[' + sapEsc(f.key) + ']" value="" placeholder="' + sapEsc(masked[f.key] ? 'Saved encrypted — paste new value only to replace' : (f.placeholder || '')) + '" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white"></div>';
    });

    nativeBox.innerHTML = html || '<p class="text-slate-500 text-[11px]">This platform uses Easy Webhook Bridge mode below.</p>';

    // Bridge masked badges + clear previous inputs
    ['bridge_webhook_url', 'bridge_bearer_token', 'bridge_signing_secret'].forEach(k => {
        const b = document.getElementById('sap-mask-' + k);
        if (b) b.textContent = masked[k] ? '(Saved: ' + masked[k] + ')' : '';
        const inp = document.querySelector('#sap-m-bridge-fields input[name="secrets[' + k + ']"]');
        if (inp) inp.value = '';
    });

    sapToggleModeFields();
    document.getElementById('sap-modal').classList.remove('hidden');
}

function sapToggleModeFields() {
    const mode = document.getElementById('sap-f-mode').value;
    document.getElementById('sap-m-native-fields').classList.toggle('hidden', mode !== 'native_api');
    document.getElementById('sap-m-bridge-fields').classList.toggle('hidden', mode !== 'webhook_bridge');
    document.getElementById('sap-m-rss-fields').classList.toggle('hidden', mode !== 'rss_only');
}

function sapCloseModal() {
    document.getElementById('sap-modal').classList.add('hidden');
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') sapCloseModal();
});
</script>
@endsection
