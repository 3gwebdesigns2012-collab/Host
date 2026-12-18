{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Bulk Email & Bulk SMS Studio')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-black text-slate-900">📣 Bulk Email &amp; Bulk SMS Studio</h1>
        <p class="text-sm text-slate-500">Send targeted messages to client accounts, business customers, service partners, specialist categories, selected regions, or hand-picked recipients. Merge tags: <code>{name}</code>, <code>{email}</code>, <code>{county}</code>, <code>{site_name}</code>.</p>
    </div>

    <form method="POST" action="{{ route('admin.communications.bulk.send') }}" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5" x-data="{ channel: 'email', audience: 'all' }">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Channel</label>
                <select name="channel" x-model="channel" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                    <option value="email">Branded Email Only (w/ Open Tracking)</option>
                    <option value="sms">Bulk SMS Only</option>
                    <option value="both">Both Email &amp; SMS</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Target Audience</label>
                <select name="audience_type" x-model="audience" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold">
                    <option value="all">All Active Users ({{ number_format($counts['all']) }})</option>
                    <option value="buyers">Clients &amp; Organizations ({{ number_format($counts['buyers']) }})</option>
                    <option value="providers">Service Providers ({{ number_format($counts['providers']) }})</option>
                    <option value="verified_providers">Verified Service Providers ({{ number_format($counts['verified_providers']) }})</option>
                    <option value="pro_category">Specific Service Partner Category</option>
                    <option value="county">Specific Region</option>
                    <option value="custom_users">Select Individual Users Below</option>
                </select>
            </div>
            <div x-show="audience === 'pro_category'">
                <label class="block text-xs font-bold text-slate-600 mb-1">Service Category</label>
                <select name="pro_category_slug" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    @foreach($portalTypes as $pt)
                        <option value="{{ $pt->slug }}">{{ $pt->name }}</option>
                    @endforeach
                </select>
            </div>
            <div x-show="audience === 'county'">
                <label class="block text-xs font-bold text-slate-600 mb-1">County</label>
                <select name="county_name" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    @foreach($counties as $ct)
                        <option value="{{ $ct }}">{{ $ct }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div x-show="channel === 'email' || channel === 'both'" class="space-y-3 p-4 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-xs font-extrabold text-slate-800">📧 Branded Email Message (respects unsubscribe opt-outs &amp; embeds open-tracking pixel)</div>
            <input type="text" name="subject" value="{{ old('subject') }}" placeholder="Email Subject e.g. {name}, explore digital services from {site_name}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <textarea name="email_body" rows="5" placeholder="Write your message here. Use {name}, {county}, {site_name}..." class="w-full rounded-xl border border-slate-300 p-3 text-sm tinymce-editor">{{ old('email_body') }}</textarea>
        </div>

        <div x-show="channel === 'sms' || channel === 'both'" class="space-y-2 p-4 rounded-xl bg-emerald-50 border border-emerald-200">
            <div class="text-xs font-extrabold text-emerald-900">📱 Bulk SMS Text (uses configured SMS provider balance)</div>
            <textarea name="sms_body" rows="3" placeholder="Hi {name}, explore web, hosting and IT support services with {site_name}." class="w-full rounded-xl border border-emerald-300 p-3 text-sm">{{ old('sms_body') }}</textarea>
        </div>

        <div x-show="audience === 'custom_users'" class="space-y-3 p-4 rounded-xl border border-slate-200">
            <div class="font-extrabold text-xs text-slate-800">Tick Individual Recipients (Page {{ $users->currentPage() }} of {{ $users->lastPage() }})</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 text-xs max-h-64 overflow-y-auto">
                @foreach($users as $u)
                    <label class="flex items-start gap-2 p-2 rounded-lg bg-slate-50 border border-slate-200 cursor-pointer">
                        <input type="checkbox" name="user_ids[]" value="{{ $u->id }}" class="mt-0.5">
                        <span class="truncate"><strong>{{ $u->name }}</strong> ({{ $u->role }})<br><span class="text-slate-500">{{ $u->email }}</span></span>
                    </label>
                @endforeach
            </div>
            <div>{{ $users->links() }}</div>
        </div>

        <button type="submit" class="px-6 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-extrabold text-sm">
            🚀 Send Bulk Campaign
        </button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm overflow-x-auto space-y-3">
        <h2 class="text-lg font-extrabold text-slate-900">Campaign History</h2>
        <table class="w-full text-xs text-left">
            <thead class="text-slate-500 border-b border-slate-200">
                <tr><th class="py-2 pr-3">Date</th><th class="py-2 pr-3">Channel</th><th class="py-2 pr-3">Audience</th><th class="py-2 pr-3">Subject / Preview</th><th class="py-2 pr-3">Sent / Total</th><th class="py-2">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($campaigns as $c)
                    <tr>
                        <td class="py-2 pr-3 text-slate-400">{{ $c->created_at?->format('M d, H:i') }}</td>
                        <td class="py-2 pr-3 uppercase font-bold">{{ $c->channel }}</td>
                        <td class="py-2 pr-3">{{ $c->audience_type }}{{ $c->audience_filter ? ' ('.$c->audience_filter.')' : '' }}</td>
                        <td class="py-2 pr-3">{{ \Illuminate\Support\Str::limit((string) ($c->subject ?: $c->sms_body), 60) }}</td>
                        <td class="py-2 pr-3 font-mono font-bold">{{ $c->sent_count }} / {{ $c->total_recipients }}</td>
                        <td class="py-2"><span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">{{ $c->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-5 text-center text-slate-400">No bulk campaigns dispatched yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div>{{ $campaigns->links() }}</div>
    </div>
</div>
@endsection
