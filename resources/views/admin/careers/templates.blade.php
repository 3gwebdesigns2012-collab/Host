{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Communication Templates (100) — '.\App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">✉️ Polite Branded Communication Templates</h1>
            <p class="text-xs text-slate-500">Per-tenant editable templates: <strong>{{ $counts['email'] }} Email</strong> · <strong>{{ $counts['sms'] }} SMS</strong> · <strong>{{ $counts['whatsapp'] }} WhatsApp</strong>. Variables auto-inject tenant DB branding.</p>
        </div>
        <div class="flex gap-1.5 text-xs font-extrabold">
            <a href="{{ route('admin.careers.templates', ['channel'=>'email']) }}" class="px-3.5 py-2 rounded-xl {{ $channel==='email' ? 'bg-[#dc2626] text-white' : 'bg-white border text-slate-700' }}">📧 Email ({{ $counts['email'] }})</a>
            <a href="{{ route('admin.careers.templates', ['channel'=>'sms']) }}" class="px-3.5 py-2 rounded-xl {{ $channel==='sms' ? 'bg-[#dc2626] text-white' : 'bg-white border text-slate-700' }}">📱 SMS ({{ $counts['sms'] }})</a>
            <a href="{{ route('admin.careers.templates', ['channel'=>'whatsapp']) }}" class="px-3.5 py-2 rounded-xl {{ $channel==='whatsapp' ? 'bg-emerald-600 text-white' : 'bg-white border text-slate-700' }}">💬 WhatsApp ({{ $counts['whatsapp'] }})</a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3 max-h-[70vh] overflow-y-auto">
            <form method="GET" class="flex gap-1.5 text-xs">
                <input type="hidden" name="channel" value="{{ $channel }}">
                <input type="text" name="q" value="{{ $q }}" placeholder="Filter templates..." class="flex-1 rounded-lg border px-2.5 py-1.5">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-bold">Go</button>
            </form>
            <div class="divide-y divide-slate-100 text-xs">
                @forelse($templates as $tpl)
                    <a href="{{ route('admin.careers.templates', ['channel'=>$channel, 'edit'=>$tpl->id]) }}"
                       class="block py-2 px-2.5 rounded-lg transition {{ $editing?->id === $tpl->id ? 'bg-red-50 text-[#dc2626] font-bold' : 'hover:bg-slate-50 text-slate-700' }}">
                        <div>{{ $tpl->name }}</div>
                        <div class="text-[10px] font-mono text-slate-400">{{ $tpl->template_key }} · {{ $tpl->category }}</div>
                    </a>
                @empty
                    <p class="py-4 text-slate-400">No templates seeded yet for this channel.</p>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-6">
            @if($editing)
                <form method="POST" action="{{ route('admin.careers.templates.save', $editing) }}" class="space-y-4 text-xs">
                    @csrf
                    <div class="flex items-center justify-between">
                        <span class="px-2.5 py-1 rounded-full bg-slate-100 font-mono font-bold text-slate-700">{{ strtoupper($editing->channel) }} · {{ $editing->template_key }}</span>
                        <label class="flex items-center gap-1.5 font-bold">
                            <input type="checkbox" name="is_active" value="1" {{ $editing->is_active ? 'checked' : '' }}> Active
                        </label>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Template Name</label>
                        <input type="text" name="name" value="{{ $editing->name }}" required class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    @if($editing->channel === 'email')
                        <div>
                            <label class="block font-bold mb-1">Subject Line</label>
                            <input type="text" name="subject" value="{{ $editing->subject }}" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        </div>
                    @endif
                    <div>
                        <label class="block font-bold mb-1">Message Body</label>
                        <textarea class="tinymce-editor" name="body" rows="{{ $editing->channel === 'email' ? 12 : 5 }}" required class="w-full rounded-xl border border-slate-300 p-3 font-mono text-xs {{ $editing->channel === 'email' ? 'tinymce-editor' : '' }}">{{ $editing->body }}</textarea>
                        <p class="text-[10px] text-slate-400 mt-1">
                            Available variables: <code>{company}</code>, <code>{name}</code>, <code>{email}</code>, <code>{job_title}</code>, <code>{application_code}</code>, <code>{amount}</code>, <code>{currency}</code>, <code>{wallet_balance}</code>, <code>{otp_code}</code>, <code>{temp_password}</code>, <code>{support_email}</code>, <code>{support_phone}</code>, <code>{site_url}</code>
                        </p>
                    </div>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0b1325] text-white font-black">💾 Save Template</button>
                </form>
            @else
                <p class="text-xs text-slate-400">Select a template from the left list to edit.</p>
            @endif
        </div>
    </div>
</div>
@endsection
