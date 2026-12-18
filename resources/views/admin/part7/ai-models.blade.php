{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', '100+ AI Models Router')
@section('heading', 'AI Deep Integration — 100+ Routable Models (Pillar CM)')

@section('content')
<div class="space-y-5 text-xs">
    <div class="bg-[#0b1325] text-white rounded-2xl p-5 flex flex-wrap justify-between items-center gap-3">
        <div>
            <h2 class="text-lg font-black">🧠 {{ $stats['total'] }} AI Models in <code>ai_providers</code> ({{ $stats['active'] }} active · {{ $stats['vision'] }} vision-capable)</h2>
            <p class="text-slate-300 mt-0.5">All Part 7 models default to <strong>INACTIVE</strong>. Front-end assistant responses strictly hide underlying provider/model identities.</p>
        </div>
        <a href="{{ route('admin.settings.ai') }}" class="px-4 py-2 rounded-xl bg-white/10 font-bold">Core AI Settings →</a>
    </div>

    <form method="GET" class="bg-white rounded-2xl border p-4 flex flex-wrap gap-3">
        <input type="text" name="q" value="{{ $q }}" placeholder="Search model name, ID, driver..." class="flex-1 min-w-[200px] border rounded-xl px-3 py-2">
        <select name="category" class="border rounded-xl px-3 py-2">
            <option value="">All Categories</option>
            @foreach($categories as $c)<option value="{{ $c }}" @selected($cat === $c)>{{ strtoupper($c) }}</option>@endforeach
        </select>
        <button class="px-5 py-2 rounded-xl bg-[#dc2626] text-white font-bold">Filter</button>
    </form>

    <div class="bg-white rounded-2xl border shadow-sm overflow-x-auto">
        <table class="w-full text-left">
            <thead class="bg-slate-50 border-b text-[10px] uppercase text-slate-500">
                <tr><th class="px-3 py-2.5">Provider / Model</th><th class="px-3 py-2.5">Driver / Cat</th><th class="px-3 py-2.5">Context</th><th class="px-3 py-2.5">Priority</th><th class="px-3 py-2.5">Status</th><th class="px-3 py-2.5 text-right">Configure</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($models as $m)
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2">
                            <p class="font-extrabold text-slate-900">{{ $m->name }}</p>
                            <p class="font-mono text-[10px] text-slate-500">{{ $m->default_model }}</p>
                        </td>
                        <td class="px-3 py-2 text-[10px] uppercase font-bold">{{ $m->driver }} · <span class="text-sky-700">{{ $m->category ?? 'llm' }}</span></td>
                        <td class="px-3 py-2 font-mono">{{ $m->context_window ? number_format((int)$m->context_window) : '—' }}</td>
                        <td class="px-3 py-2 font-mono">{{ $m->priority }}</td>
                        <td class="px-3 py-2">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $m->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">{{ $m->is_active ? 'ACTIVE' : 'OFF' }}</span>
                        </td>
                        <td class="px-3 py-2 text-right">
                            <form method="POST" action="{{ route('admin.part7.ai-models.toggle', $m) }}" class="inline-flex items-center gap-1.5">
                                @csrf
                                <input type="password" name="api_key" placeholder="{{ $m->api_key_encrypted ? 'Key set' : 'API key' }}" class="w-28 border rounded-lg px-2 py-1 text-[10px]">
                                <input type="number" name="priority" value="{{ $m->priority }}" class="w-14 border rounded-lg px-1.5 py-1 font-mono text-[10px]">
                                <button type="submit" class="px-2.5 py-1 rounded-lg font-bold {{ $m->is_active ? 'bg-slate-200 text-slate-800' : 'bg-emerald-600 text-white' }}">
                                    {{ $m->is_active ? 'Disable' : 'Activate' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div>{{ $models->links() }}</div>
</div>
@endsection
