{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal', ['portalType' => 'account'])
@section('heading', 'Notification Center')

@section('title', 'Notification Center & Preferences')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-10 space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900">🔔 Notification Center</h1>
            <p class="text-sm text-slate-500">Part 32 · Unread alerts: <strong>{{ $unreadCount }}</strong>. Control channels, event subscriptions &amp; quiet hours below.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('account.security.2fa') }}" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold">🔐 2FA Security</a>
            @if($unreadCount > 0)
                <form method="POST" action="{{ route('account.notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">✓ Mark All Read</button>
                </form>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3.5 text-sm text-emerald-900 font-semibold">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-3">
            <div class="flex flex-wrap gap-1.5 text-xs">
                @foreach(['' => 'All', 'lead' => 'Enquiries', 'price_drop' => 'Service & Package Updates', 'project_delivery' => 'Project Delivery', 'payment' => 'Payments', 'kyc' => 'Account Verification', 'security' => 'Security'] as $ck => $cl)
                    <a href="{{ route('account.notifications', $ck ? ['category' => $ck] : []) }}" class="px-3 py-1.5 rounded-full font-bold {{ $category === $ck ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-700' }}">{{ $cl }}</a>
                @endforeach
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 divide-y divide-slate-100 shadow-sm overflow-hidden">
                @forelse($items as $n)
                    <div class="p-4 flex items-start gap-3 {{ $n->read_at ? 'bg-white' : 'bg-emerald-50/40' }}">
                        <div class="text-xl leading-none pt-0.5">{{ $n->icon ?: '🔔' }}</div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-sm text-slate-900">{{ $n->title }}</span>
                                <span class="text-[11px] text-slate-400 shrink-0">{{ $n->created_at?->diffForHumans() }}</span>
                            </div>
                            @if($n->body)
                                <p class="text-xs text-slate-600 mt-1">{{ $n->body }}</p>
                            @endif
                        </div>
                        @if(! $n->read_at || $n->action_url)
                            <form method="POST" action="{{ route('account.notifications.read', $n) }}">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-bold text-slate-800">
                                    {{ $n->action_url ? 'Open' : 'Read' }}
                                </button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="p-10 text-center text-sm text-slate-400">You are all caught up — no notifications yet!</div>
                @endforelse
            </div>

            {{ $items->links() }}
        </div>

        <form method="POST" action="{{ route('account.notifications.preferences') }}" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4 h-fit text-sm">
            @csrf
            <h2 class="text-base font-extrabold text-slate-900">Delivery Channels</h2>
            <div class="space-y-2 text-xs font-medium">
                <label class="flex items-center gap-2"><input type="checkbox" name="channel_in_app" value="1" @checked($pref->channel_in_app)> In-App Notification Center</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="channel_email" value="1" @checked($pref->channel_email)> Branded Email Alerts</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="channel_sms" value="1" @checked($pref->channel_sms)> SMS Text Alerts</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="channel_whatsapp" value="1" @checked($pref->channel_whatsapp)> WhatsApp Alerts</label>
            </div>

            <h2 class="text-base font-extrabold text-slate-900 pt-3 border-t border-slate-100">Events</h2>
            @php
                $evs = is_array($pref->events_json) ? $pref->events_json : \App\Models\NotificationPreference::DEFAULT_EVENTS;
                $eventLabels = [
                    'lead' => 'New client enquiries and project requests',
                    'price_drop' => 'Service and package updates',
                    'project_delivery' => 'Project delivery milestones',
                    'payment' => 'Payments and receipts',
                    'kyc' => 'Account identity verification',
                    'system' => 'Platform Updates & Tips',
                ];
            @endphp
            <div class="space-y-2 text-xs font-medium">
                @foreach($eventLabels as $ek => $el)
                    <label class="flex items-center gap-2"><input type="checkbox" name="events[{{ $ek }}]" value="1" @checked((bool) ($evs[$ek] ?? ($ek === 'project_delivery' ? ($evs['import'] ?? true) : true)) )> {{ $el }}</label>
                @endforeach
                <div class="text-[11px] text-slate-400">🔒 Security &amp; 2FA alerts are always delivered.</div>
            </div>

            <h2 class="text-base font-extrabold text-slate-900 pt-3 border-t border-slate-100">Quiet Hours</h2>
            <label class="flex items-center gap-2 text-xs font-medium">
                <input type="checkbox" name="quiet_hours_enabled" value="1" @checked($pref->quiet_hours_enabled)> Pause non-urgent pings during quiet hours
            </label>
            <div class="grid grid-cols-2 gap-2 text-xs">
                <div>
                    <label class="font-bold text-slate-600">From</label>
                    <input type="time" name="quiet_start" value="{{ $pref->quiet_start }}" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 mt-0.5">
                </div>
                <div>
                    <label class="font-bold text-slate-600">To</label>
                    <input type="time" name="quiet_end" value="{{ $pref->quiet_end }}" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 mt-0.5">
                </div>
            </div>

            <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs">Save Preferences</button>
        </form>
    </div>
</div>
@endsection
