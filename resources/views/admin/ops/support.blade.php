{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Remitova Support Operations')
@section('content')
<div class="space-y-6 text-xs">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black text-slate-900">🎧 Remitova Support Operations</h1>
            <p class="text-slate-500 mt-0.5">Respond to client service requests, manage response targets, assign work and use {{ $templates->count() }} approved reply templates.</p>
        </div>
        @if(auth()->user()?->isSupportStaff())
            <span class="px-3 py-1.5 rounded-full bg-sky-100 text-sky-900 font-extrabold text-[11px] border border-sky-200">Support Staff Desk</span>
        @endif
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl font-bold">{{ session('success') }}</div>
    @endif

    @php($tc = $ticketCounts ?? ['open' => 0, 'in_progress' => 0, 'waiting_user' => 0, 'resolved' => 0, 'mine' => 0])
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        <a href="{{ route('admin.ops.support', ['status' => 'open']) }}" class="bg-white border {{ ($status ?? '') === 'open' ? 'border-red-500 ring-2 ring-red-100' : 'border-slate-200' }} rounded-2xl p-4 hover:shadow-sm transition">
            <div class="text-[10px] font-black uppercase tracking-wider text-red-600">Open</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $tc['open'] }}</div>
        </a>
        <a href="{{ route('admin.ops.support', ['status' => 'in_progress']) }}" class="bg-white border {{ ($status ?? '') === 'in_progress' ? 'border-amber-500 ring-2 ring-amber-100' : 'border-slate-200' }} rounded-2xl p-4 hover:shadow-sm transition">
            <div class="text-[10px] font-black uppercase tracking-wider text-amber-600">In Progress</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $tc['in_progress'] }}</div>
        </a>
        <a href="{{ route('admin.ops.support', ['status' => 'waiting_user']) }}" class="bg-white border {{ ($status ?? '') === 'waiting_user' ? 'border-sky-500 ring-2 ring-sky-100' : 'border-slate-200' }} rounded-2xl p-4 hover:shadow-sm transition">
            <div class="text-[10px] font-black uppercase tracking-wider text-sky-600">Waiting User</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $tc['waiting_user'] }}</div>
        </a>
        <a href="{{ route('admin.ops.support', ['assigned' => 'mine']) }}" class="bg-white border {{ ($assigned ?? '') === 'mine' ? 'border-indigo-500 ring-2 ring-indigo-100' : 'border-slate-200' }} rounded-2xl p-4 hover:shadow-sm transition">
            <div class="text-[10px] font-black uppercase tracking-wider text-indigo-600">Assigned to Me</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $tc['mine'] }}</div>
        </a>
        <a href="{{ route('admin.ops.support', ['status' => 'resolved']) }}" class="bg-white border {{ ($status ?? '') === 'resolved' ? 'border-emerald-500 ring-2 ring-emerald-100' : 'border-slate-200' }} rounded-2xl p-4 hover:shadow-sm transition">
            <div class="text-[10px] font-black uppercase tracking-wider text-emerald-600">Resolved</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $tc['resolved'] }}</div>
        </a>
    </div>

    {{-- Filter & Search Bar --}}
    <form method="GET" action="{{ route('admin.ops.support') }}" class="bg-white border border-slate-200 rounded-2xl p-3 flex flex-wrap gap-2 items-center">
        <input type="text" name="q" value="{{ $q ?? '' }}" placeholder="Search ticket #, subject, message..." class="border border-slate-300 rounded-xl px-3 py-2 flex-1 min-w-[200px]">
        <select name="status" class="border border-slate-300 rounded-xl px-2.5 py-2">
            <option value="">All Statuses</option>
            @foreach(['open' => 'Open', 'in_progress' => 'In Progress', 'waiting_user' => 'Waiting User', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $sk => $sl)
                <option value="{{ $sk }}" @selected(($status ?? '') === $sk)>{{ $sl }}</option>
            @endforeach
        </select>
        <select name="priority" class="border border-slate-300 rounded-xl px-2.5 py-2">
            <option value="">All Priorities</option>
            @foreach(['urgent', 'high', 'normal', 'low'] as $pk)
                <option value="{{ $pk }}" @selected(($priority ?? '') === $pk)>{{ ucfirst($pk) }}</option>
            @endforeach
        </select>
        <select name="assigned" class="border border-slate-300 rounded-xl px-2.5 py-2">
            <option value="">Any Assignee</option>
            <option value="mine" @selected(($assigned ?? '') === 'mine')>Assigned to Me</option>
            <option value="unassigned" @selected(($assigned ?? '') === 'unassigned')>Unassigned</option>
        </select>
        <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold">Filter</button>
        @if(($status ?? '') !== '' || ($priority ?? '') !== '' || ($q ?? '') !== '' || ($assigned ?? '') !== '')
            <a href="{{ route('admin.ops.support') }}" class="px-3 py-2 rounded-xl border border-slate-200 text-slate-600 font-bold hover:bg-slate-50">Reset</a>
        @endif
    </form>

    <div class="space-y-3">
        @forelse($tickets as $t)
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <div class="flex flex-wrap justify-between items-start gap-2">
                    <div>
                        <div class="font-black text-sm text-slate-900">
                            {{ $t->ticket_no }} — {{ $t->subject }}
                            <span class="text-slate-400 font-normal text-xs">by {{ $t->user?->name ?? 'Guest' }} ({{ $t->user?->email ?? '—' }})</span>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Created {{ optional($t->created_at)->diffForHumans() }} · Category: {{ ucwords(str_replace('_', ' ', (string) ($t->category ?? 'general'))) }}</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        @if($t->assigned_admin_id !== auth()->id())
                            <form method="POST" action="{{ route('admin.ops.support.assign', $t) }}">
                                @csrf
                                <button class="px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-indigo-50 text-indigo-800 border border-indigo-200 hover:bg-indigo-100">Assign to Me</button>
                            </form>
                        @else
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-indigo-600 text-white">Assigned to You</span>
                        @endif
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-slate-100">{{ $t->priority }} ({{ $t->sla_hours }}h SLA)</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $t->isSlaBreached() ? 'bg-red-600 text-white' : 'bg-emerald-100 text-emerald-800' }}">{{ $t->isSlaBreached() ? 'BREACHED' : $t->status }}</span>
                    </div>
                </div>

                <p class="text-slate-700 bg-slate-50 rounded-xl p-3 border border-slate-100">{{ $t->message }}</p>

                @if(! empty($t->replies_json) && is_array($t->replies_json))
                    <div class="space-y-1.5 pl-3 border-l-2 border-slate-200">
                        @foreach($t->replies_json as $r)
                            <div class="text-[11px] {{ ! empty($r['is_admin']) ? 'bg-sky-50 border-sky-200' : 'bg-slate-50 border-slate-200' }} border rounded-lg px-3 py-2">
                                <span class="font-extrabold text-slate-900">{{ $r['author'] ?? 'Staff' }}</span>
                                <span class="text-slate-400 ml-1">{{ ! empty($r['at']) ? \Illuminate\Support\Carbon::parse($r['at'])->diffForHumans() : '' }}</span>
                                <div class="text-slate-700 mt-0.5">{{ $r['body'] ?? '' }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.ops.support.resolve', $t) }}" class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row gap-2">
                    @csrf
                    <input type="text" id="reply-{{ $t->id }}" name="reply_body" placeholder="Type reply or click a canned template below..." class="border border-slate-300 rounded-xl px-3 py-2 flex-1">
                    <select name="status" class="border border-slate-300 rounded-xl px-2.5 py-2">
                        <option value="open" @selected($t->status === 'open')>Open</option>
                        <option value="in_progress" @selected($t->status === 'in_progress')>In Progress</option>
                        <option value="waiting_user" @selected($t->status === 'waiting_user')>Waiting User</option>
                        <option value="resolved" selected>Resolved</option>
                        <option value="closed">Closed</option>
                    </select>
                    <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white font-extrabold hover:bg-slate-800">Send &amp; Update</button>
                </form>
            </div>
        @empty
            <div class="bg-white rounded-2xl border p-8 text-center text-slate-500">No support tickets match the current filter.</div>
        @endforelse
    </div>
    <div>{{ $tickets->links() }}</div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <h2 class="font-black text-sm mb-3">📋 Canned Support Response Templates ({{ $templates->count() }})</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            @foreach($templates as $tpl)
                <div class="border border-slate-200 rounded-xl p-3 bg-slate-50 flex flex-col justify-between gap-2">
                    <div>
                        <div class="flex justify-between gap-2">
                            <strong class="text-slate-900">{{ $tpl->title }}</strong>
                            <span class="text-[10px] uppercase font-bold text-slate-500">{{ $tpl->category }} · {{ $tpl->default_sla_hours }}h</span>
                        </div>
                        <p class="text-[11px] text-slate-600 mt-1">{{ $tpl->body }}</p>
                    </div>
                    <button type="button" data-tpl="{{ $tpl->body }}" onclick="var inp=document.querySelector('input[id^=reply-]');if(inp){inp.value=this.dataset.tpl;inp.focus();}" class="self-start text-[10px] font-extrabold text-sky-700 hover:underline">↙ Insert into first ticket reply</button>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
