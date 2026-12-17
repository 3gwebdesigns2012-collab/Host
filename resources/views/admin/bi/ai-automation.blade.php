{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')

@section('title', '32 AI Agents, Automation Rules & Customer Journeys')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900">🤖 AI Agents ({{ $agents->count() }}), Automation &amp; Customer Journeys</h1>
            <p class="text-xs text-slate-600 mt-0.5">Orchestrate autonomous agents across {{ $providers->count() }} AI providers, {{ $rules->count() }} workflow rules, and {{ $journeys->count() }} multi-step journeys covering {{ $triggerCount }} lifecycle triggers.</p>
        </div>
        <a href="{{ route('admin.settings.ai') }}" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-extrabold">← AI &amp; Security Settings</a>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl text-xs font-bold">{{ session('success') }}</div>
    @endif

    <div class="bg-white rounded-2xl border p-5">
        <h2 class="text-sm font-black text-slate-900 mb-3">Autonomous AI Agents ({{ $agents->count() }})</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 text-xs">
            @foreach($agents as $ag)
                <form method="POST" action="{{ route('admin.bi.agents.toggle', $ag) }}" class="border rounded-xl p-3 flex flex-col justify-between {{ $ag->is_active ? 'bg-slate-50 border-slate-200' : 'bg-slate-100/70 opacity-70' }}">
                    @csrf
                    <div>
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded-full bg-[#0b1325] text-white">{{ $ag->department }}</span>
                            <span class="text-[10px] font-bold text-slate-500">{{ $ag->trigger_mode }}</span>
                        </div>
                        <div class="font-black text-slate-900 mt-2">{{ $ag->name }}</div>
                        <p class="text-[11px] text-slate-500 mt-0.5">{{ $ag->description }}</p>
                    </div>
                    <div class="mt-3 pt-2 border-t flex items-center justify-between gap-2">
                        <select name="provider_slug" class="border rounded-lg px-2 py-1 text-[11px] bg-white max-w-[115px]">
                            @foreach($providers as $p)
                                <option value="{{ $p->slug }}" @selected($ag->provider_slug === $p->slug)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" name="is_active" value="{{ $ag->is_active ? '0' : '1' }}" class="px-2.5 py-1 rounded-lg font-extrabold text-[10px] {{ $ag->is_active ? 'bg-emerald-600 text-white' : 'bg-slate-400 text-white' }}">
                            {{ $ag->is_active ? 'ON' : 'OFF' }}
                        </button>
                    </div>
                </form>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="bg-white rounded-2xl border p-5">
            <h2 class="text-sm font-black text-slate-900 mb-3">Workflow Automation Rules ({{ $rules->count() }})</h2>
            <div class="divide-y">
                @foreach($rules as $rule)
                    <div class="py-3 flex items-center justify-between gap-3">
                        <div>
                            <div class="font-bold text-slate-900">{{ $rule->name }}</div>
                            <div class="text-[11px] text-slate-500">Trigger: <code>{{ $rule->trigger_event }}</code> · Actions: {{ implode(', ', (array) $rule->actions_json) }}</div>
                        </div>
                        <form method="POST" action="{{ route('admin.bi.rules.toggle', $rule) }}">@csrf<button class="px-3 py-1 rounded-lg font-bold {{ $rule->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $rule->is_active ? 'Active' : 'Paused' }}</button></form>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-2xl border p-5">
            <h2 class="text-sm font-black text-slate-900 mb-3">Customer Journey Orchestration ({{ $journeys->count() }} Templates · {{ $triggerCount }} Triggers)</h2>
            <div class="space-y-3">
                @foreach($journeys as $j)
                    <div class="border rounded-xl p-3 bg-slate-50">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <div class="font-black text-slate-900">{{ $j->name }}</div>
                                <div class="text-[11px] text-slate-500">Audience: <strong>{{ $j->audience }}</strong> · Entry: <code>{{ $j->entry_trigger }}</code> · {{ count((array) $j->steps_json) }} steps</div>
                            </div>
                            <form method="POST" action="{{ route('admin.bi.journeys.toggle', $j) }}">@csrf<button class="px-3 py-1 rounded-lg font-bold {{ $j->is_active ? 'bg-emerald-600 text-white' : 'bg-slate-400 text-white' }}">{{ $j->is_active ? 'Live' : 'Paused' }}</button></form>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-1">
                            @foreach((array) $j->supported_triggers_json as $trg)
                                <span class="px-2 py-0.5 rounded bg-white border text-[10px] font-mono text-slate-600">{{ $trg }}</span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
