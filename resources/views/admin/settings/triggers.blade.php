{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', 'Notification Triggers (Email, SMS & WhatsApp)')
@section('heading', 'Notification Triggers (Email, SMS & WhatsApp)')

@section('content')
<div class="space-y-6" x-data="{ showNew: false }">
    {{-- Header & Actions --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="{{ route('admin.settings.index') }}" class="inline-flex items-center gap-1 text-xs font-bold text-slate-500 hover:text-[#dc2626] mb-1">← Back to All Settings</a>
            <h1 class="text-2xl font-black text-slate-900">⚡ Event Notification Triggers ({{ $stats['total'] ?? $triggers->count() }})</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Every trigger supports independent <strong>Email</strong> (all rendered with the single uniform master template), <strong>SMS</strong>, and <strong>WhatsApp</strong> switches plus full message editing.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs font-extrabold">
            <a href="{{ route('admin.settings.emails') }}" class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 text-slate-800 hover:bg-slate-50">🎨 Unified Email Template</a>
            <form method="POST" action="{{ route('admin.settings.triggers.sync') }}" class="inline">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white">↻ Sync Default Triggers</button>
            </form>
            <button type="button" @click="showNew = !showNew" class="px-3.5 py-2 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white">+ New Custom Trigger</button>
        </div>
    </div>

    {{-- Summary KPI Cards --}}
    @if(isset($stats))
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                <div class="text-slate-500 font-semibold">Total Triggers</div>
                <div class="text-2xl font-black text-slate-900 mt-0.5">{{ $stats['total'] }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-sm">
                <div class="text-emerald-700 font-semibold">Active</div>
                <div class="text-2xl font-black text-emerald-700 mt-0.5">{{ $stats['active'] }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-blue-200 p-4 shadow-sm">
                <div class="text-blue-700 font-semibold">✉ Email ON</div>
                <div class="text-2xl font-black text-blue-700 mt-0.5">{{ $stats['email_on'] }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-sm">
                <div class="text-amber-700 font-semibold">📱 SMS ON</div>
                <div class="text-2xl font-black text-amber-700 mt-0.5">{{ $stats['sms_on'] }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-green-200 p-4 shadow-sm">
                <div class="text-green-700 font-semibold">💬 WhatsApp ON</div>
                <div class="text-2xl font-black text-green-700 mt-0.5">{{ $stats['whatsapp_on'] }}</div>
            </div>
        </div>
    @endif

    {{-- Create Custom Trigger Form --}}
    <div x-show="showNew" x-cloak class="bg-white rounded-2xl border-2 border-[#0b1325] p-6 shadow-md space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 class="text-base font-black text-slate-900">Create Custom Multi-Channel Trigger</h2>
            <button type="button" @click="showNew = false" class="text-xs font-bold text-slate-500 hover:text-slate-900">✕ Close</button>
        </div>
        <form method="POST" action="{{ route('admin.settings.triggers.store') }}" class="space-y-4 text-xs">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Event Key (snake_case) *</label>
                    <input type="text" name="event_key" required pattern="[a-z0-9_]+" placeholder="e.g. service_order_updated" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Display Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Service Order Update" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Placeholders</label>
                    <input type="text" name="available_placeholders" value="{name}, {email}, {url}, {site_name}" class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono">
                </div>
                <div class="md:col-span-3">
                    <label class="block font-bold text-slate-700 mb-1">Description</label>
                    <input type="text" name="description" placeholder="When does this notification fire?" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-4 font-bold">
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_active" value="1" checked> Active</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="send_email" value="1" checked> ✉ Email</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="send_sms" value="1" checked> 📱 SMS</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="send_whatsapp" value="1" checked> 💬 WhatsApp</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="send_push" value="1"> 🔔 Push</label>
            </div>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                <div class="space-y-2">
                    <label class="block font-bold text-slate-700">Email Subject &amp; Body *</label>
                    <input type="text" name="email_subject" required placeholder="Subject line" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    <textarea name="email_body" rows="4" required placeholder="Hello {name}, ..." class="w-full rounded-xl border border-slate-300 p-2.5 tinymce-editor"></textarea>
                </div>
                <div class="space-y-2">
                    <label class="block font-bold text-slate-700">SMS Content *</label>
                    <textarea name="sms_body" rows="6" required placeholder="{site_name}: ..." class="w-full rounded-xl border border-slate-300 p-2.5 tinymce-editor"></textarea>
                </div>
                <div class="space-y-2">
                    <label class="block font-bold text-slate-700">WhatsApp Content *</label>
                    <textarea name="whatsapp_body" rows="6" required placeholder="Hi *{name}*, ..." class="w-full rounded-xl border border-slate-300 p-2.5"></textarea>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold">Create Trigger →</button>
            </div>
        </form>
    </div>

    {{-- Search, Filters & Bulk Channel Controls --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3 text-xs">
        <form method="GET" action="{{ route('admin.settings.triggers') }}" class="flex flex-wrap items-center gap-2">
            <input type="text" name="q" value="{{ $q ?? '' }}" placeholder="Search trigger name, event key or subject..."
                   class="flex-1 min-w-[200px] rounded-xl border border-slate-300 px-3 py-2">
            <select name="status" class="rounded-xl border border-slate-300 px-3 py-2 bg-white font-semibold">
                <option value="all" @selected(($status ?? 'all') === 'all')>All Triggers</option>
                <option value="active" @selected(($status ?? '') === 'active')>Active Only</option>
                <option value="paused" @selected(($status ?? '') === 'paused')>Paused Only</option>
                <option value="email_off" @selected(($status ?? '') === 'email_off')>Email Disabled</option>
                <option value="sms_off" @selected(($status ?? '') === 'sms_off')>SMS Disabled</option>
                <option value="whatsapp_off" @selected(($status ?? '') === 'whatsapp_off')>WhatsApp Disabled</option>
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-bold">Filter</button>
            @if(!empty($q) || (($status ?? 'all') !== 'all'))
                <a href="{{ route('admin.settings.triggers') }}" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Reset</a>
            @endif
        </form>

        <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100">
            <span class="font-extrabold text-slate-500 uppercase text-[10px] mr-1">Bulk Toggle All:</span>
            @foreach([
                ['send_email', '1', '✉ Enable All Email', 'bg-blue-50 text-blue-800 border-blue-200'],
                ['send_email', '0', '✉ Disable All Email', 'bg-slate-50 text-slate-600 border-slate-200'],
                ['send_sms', '1', '📱 Enable All SMS', 'bg-amber-50 text-amber-800 border-amber-200'],
                ['send_sms', '0', '📱 Disable All SMS', 'bg-slate-50 text-slate-600 border-slate-200'],
                ['send_whatsapp', '1', '💬 Enable All WhatsApp', 'bg-green-50 text-green-800 border-green-200'],
                ['send_whatsapp', '0', '💬 Disable All WhatsApp', 'bg-slate-50 text-slate-600 border-slate-200'],
            ] as [$ch, $en, $btnText, $btnClass])
                <form method="POST" action="{{ route('admin.settings.triggers.bulk') }}" class="inline">
                    @csrf
                    <input type="hidden" name="channel" value="{{ $ch }}">
                    <input type="hidden" name="enabled" value="{{ $en }}">
                    <button type="submit" class="px-2.5 py-1 rounded-lg border font-bold hover:opacity-80 transition {{ $btnClass }}">{{ $btnText }}</button>
                </form>
            @endforeach
        </div>
    </div>

    {{-- Triggers List (Independent Per-Channel Toggles + Full Editable Contents) --}}
    <div class="space-y-3">
        @forelse($triggers as $idx => $t)
            <div x-data="{ open: {{ $idx < 2 ? 'true' : 'false' }}, smsLen: {{ strlen((string) $t->sms_body) }} }"
                 class="bg-white rounded-2xl border {{ $t->is_active ? 'border-slate-200' : 'border-slate-200 bg-slate-50/60 opacity-80' }} shadow-sm overflow-hidden">
                <form method="POST" action="{{ route('admin.settings.triggers.update', $t) }}" class="p-4 sm:p-5 space-y-4">
                    @csrf
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="font-extrabold text-slate-900 flex flex-wrap items-center gap-2 text-sm">
                                <span class="inline-block w-2.5 h-2.5 rounded-full {{ $t->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                <span>{{ $t->name }}</span>
                                <code class="text-[10.5px] px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono">{{ $t->event_key }}</code>
                                <span class="text-[10.5px] font-semibold text-slate-400">Fired {{ number_format($t->dispatched_count) }}×</span>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">{{ $t->description }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-xs font-bold shrink-0">
                            <label class="px-2.5 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" name="is_active" value="1" @checked($t->is_active) class="accent-emerald-600"> Active
                            </label>
                            <label class="px-2.5 py-1.5 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 inline-flex items-center gap-1 cursor-pointer">
                                <input type="checkbox" name="send_email" value="1" @checked($t->send_email) class="accent-blue-600"> ✉ Email
                            </label>
                            <label class="px-2.5 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 inline-flex items-center gap-1 cursor-pointer">
                                <input type="checkbox" name="send_sms" value="1" @checked($t->send_sms) class="accent-amber-600"> 📱 SMS
                            </label>
                            <label class="px-2.5 py-1.5 rounded-xl bg-green-50 border border-green-200 text-green-900 inline-flex items-center gap-1 cursor-pointer">
                                <input type="checkbox" name="send_whatsapp" value="1" @checked($t->send_whatsapp) class="accent-green-600"> 💬 WhatsApp
                            </label>
                            <label class="px-2 py-1.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 inline-flex items-center gap-1 cursor-pointer">
                                <input type="checkbox" name="send_push" value="1" @checked($t->send_push)> Push
                            </label>
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#0b1325] hover:bg-slate-800 text-white text-xs font-extrabold">Save</button>
                            <button type="button" @click="open = !open"
                                    class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 font-extrabold">
                                <span x-text="open ? 'Hide Editor ▲' : 'Edit Content ▼'">Edit Content ▼</span>
                            </button>
                        </div>
                    </div>

                    <div x-show="open" class="pt-4 border-t border-slate-100 space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Trigger Title</label>
                                <input type="text" name="name" value="{{ $t->name }}" class="w-full rounded-xl border border-slate-300 px-3 py-1.5 font-semibold">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Description</label>
                                <input type="text" name="description" value="{{ $t->description }}" class="w-full rounded-xl border border-slate-300 px-3 py-1.5">
                            </div>
                        </div>

                        @if($t->available_placeholders)
                            <div class="text-[11px] text-slate-600 flex flex-wrap items-center gap-1.5">
                                <strong class="text-slate-700">Available Placeholders (click to copy):</strong>
                                @foreach(array_filter(array_map('trim', explode(',', (string) $t->available_placeholders))) as $ph)
                                    <button type="button"
                                            onclick="navigator.clipboard && navigator.clipboard.writeText(this.textContent.trim())"
                                            class="px-2 py-0.5 rounded bg-slate-100 hover:bg-slate-200 border border-slate-200 font-mono text-[10.5px] text-slate-800">{{ $ph }}</button>
                                @endforeach
                            </div>
                        @endif

                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 text-xs">
                            <div class="space-y-2">
                                <label class="block font-bold text-blue-900">✉ Email Subject &amp; Body <span class="font-normal text-slate-400">(Unified Master Template)</span></label>
                                <input type="text" name="email_subject" value="{{ $t->email_subject }}" required class="w-full rounded-xl border border-slate-300 px-3 py-1.5 font-semibold">
                                <textarea name="email_body" rows="5" required class="w-full rounded-xl border border-slate-300 p-2.5 leading-relaxed tinymce-editor">{{ $t->email_body }}</textarea>
                            </div>
                            <div class="space-y-2">
                                <div class="flex items-center justify-between">
                                    <label class="font-bold text-amber-900">📱 SMS Content</label>
                                    <span class="text-[10px] text-slate-400 font-mono" x-text="smsLen + ' chars (' + Math.max(1, Math.ceil(smsLen / 160)) + ' SMS)'"></span>
                                </div>
                                <textarea name="sms_body" rows="7" required @input="smsLen = $event.target.value.length" class="w-full rounded-xl border border-slate-300 p-2.5 leading-relaxed tinymce-editor">{{ $t->sms_body }}</textarea>
                            </div>
                            <div class="space-y-2">
                                <label class="block font-bold text-green-900">💬 WhatsApp Content <span class="font-normal text-slate-400">(*bold*, `code`)</span></label>
                                <textarea name="whatsapp_body" rows="7" required class="w-full rounded-xl border border-slate-300 p-2.5 leading-relaxed">{{ $t->whatsapp_body }}</textarea>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <button type="submit" class="px-5 py-2 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white text-xs font-extrabold shadow-sm">Save Trigger Changes →</button>
                        </div>
                    </div>
                </form>

                {{-- Live Test Email Sender (outside main update form so forms never nest) --}}
                <div x-show="open" class="px-4 sm:px-5 pb-4 bg-slate-50 border-t border-slate-100 pt-3">
                    <form method="POST" action="{{ route('admin.settings.triggers.test', $t) }}" class="flex flex-wrap items-center gap-2 text-xs">
                        @csrf
                        <span class="font-bold text-slate-600">Send Test Email Preview:</span>
                        <input type="email" name="test_email" required value="{{ auth()->user()?->email }}" placeholder="you@domain.com" class="rounded-lg border border-slate-300 px-3 py-1.5 bg-white w-60">
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold">✉ Send Preview</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
                No notification triggers match your filter. <a href="{{ route('admin.settings.triggers') }}" class="text-[#dc2626] font-bold underline">Show all triggers</a>.
            </div>
        @endforelse
    </div>

    {{-- Dispatch Logs --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm overflow-x-auto space-y-3">
        <h2 class="text-lg font-extrabold text-slate-900">Recent Trigger Dispatch Logs</h2>
        <table class="w-full text-xs text-left">
            <thead class="text-slate-500 border-b border-slate-200">
                <tr><th class="py-2 pr-3">Time</th><th class="py-2 pr-3">Event</th><th class="py-2 pr-3">Channel</th><th class="py-2 pr-3">Recipient</th><th class="py-2 pr-3">Status</th><th class="py-2">Message Preview</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($logs as $l)
                    <tr>
                        <td class="py-2 pr-3 text-slate-400">{{ $l->created_at?->diffForHumans() }}</td>
                        <td class="py-2 pr-3 font-mono font-bold">{{ $l->event_key }}</td>
                        <td class="py-2 pr-3 uppercase font-bold">{{ $l->channel }}</td>
                        <td class="py-2 pr-3">{{ $l->recipient_email ?: $l->recipient_phone }}</td>
                        <td class="py-2 pr-3"><span class="px-2 py-0.5 rounded-full {{ $l->status === 'sent' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ $l->status }}</span></td>
                        <td class="py-2 truncate max-w-xs">{{ \Illuminate\Support\Str::limit((string) $l->rendered_message, 90) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-4 text-center text-slate-400">No triggers dispatched yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div>{{ $logs->links() }}</div>
    </div>
</div>
@endsection
