{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Notification Templates — Admin')
@section('heading', '🔔 Notification Templates (Email, SMS, WhatsApp, Push)')

@section('content')
<div class="space-y-5">
    @foreach($templates as $tpl)
        <form method="POST" action="{{ route('admin.settings.notifications.save', $tpl) }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span class="text-[10px] font-extrabold uppercase px-2 py-0.5 rounded bg-slate-900 text-white">{{ $tpl->channel }}</span>
                    <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-slate-100 text-slate-700">{{ $tpl->module }}</span>
                    <h3 class="font-extrabold text-sm text-slate-900 inline ml-2">{{ $tpl->name }}</h3>
                    <code class="text-[10px] text-slate-400 ml-1">{{ $tpl->event_key }}</code>
                </div>
                <div class="flex items-center gap-3 text-xs">
                    <select name="digest_mode" class="px-2.5 py-1 rounded border border-slate-300 text-xs">
                        @foreach(['instant','daily','weekly','monthly'] as $dm)
                            <option value="{{ $dm }}" @selected($tpl->digest_mode === $dm)>{{ ucfirst($dm) }}</option>
                        @endforeach
                    </select>
                    <label class="flex items-center gap-1.5 font-bold"><input type="checkbox" name="is_active" value="1" @checked($tpl->is_active)> Active</label>
                </div>
            </div>
            @if($tpl->channel === 'email' || $tpl->channel === 'push')
                <input type="text" name="subject" value="{{ $tpl->subject }}" placeholder="Subject line..." class="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs font-semibold">
            @endif
            <textarea name="body" rows="2" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs font-mono">{{ $tpl->body }}</textarea>
            <div class="flex justify-end">
                <button type="submit" class="px-4 py-1.5 rounded-lg bg-[#0b1325] hover:bg-[#dc2626] text-white text-xs font-bold transition">Save Template</button>
            </div>
        </form>
    @endforeach
</div>
@endsection
