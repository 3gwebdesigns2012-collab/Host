{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Database Explorer & Editor')
@section('heading', 'Database Explorer & Table Editor')
@section('content')
<div class="space-y-4">
    <div class="bg-slate-900 text-white rounded-xl p-3.5 text-xs flex flex-wrap items-center justify-between gap-2">
        <div>
            <span class="font-extrabold">Database:</span> <code class="text-emerald-300">{{ $dbName }}</code>
            <span class="mx-2 text-slate-500">|</span>
            <span><strong>{{ count($tables) }}</strong> active application tables</span>
            <span class="mx-2 text-slate-500">|</span>
            <span class="text-amber-300">Immutable audit logs cannot be altered.</span>
            <span class="text-slate-300">Retired marketplace tables are hidden from this workspace.</span>
        </div>
        <a href="{{ route('admin.system.files') }}" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 font-bold">← Website File Manager</a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <!-- Left Tables List -->
        <div class="lg:col-span-3 bg-white border border-slate-200 rounded-xl overflow-hidden" x-data="{ filter: '' }">
            <div class="p-2.5 bg-slate-100 border-b border-slate-200">
                <input x-model="filter" type="text" placeholder="Filter {{ count($tables) }} tables..." class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs bg-white">
            </div>
            <div class="divide-y divide-slate-100 max-h-[680px] overflow-y-auto text-xs">
                @foreach($tables as $t)
                    <a href="{{ route('admin.system.database', ['table' => $t['name']]) }}"
                       x-show="!filter || @js(strtolower($t['name'])).includes(filter.toLowerCase())"
                       class="flex items-center justify-between px-3 py-2 {{ $selected === $t['name'] ? 'bg-red-600 text-white font-bold' : 'hover:bg-slate-50 text-slate-700' }}">
                        <span class="truncate font-mono text-[11px]">{{ $t['name'] }}</span>
                        <span class="text-[10px] {{ $selected === $t['name'] ? 'text-red-100' : 'text-slate-400' }} ml-1 shrink-0">{{ number_format($t['rows']) }}</span>
                    </a>
                @endforeach
            </div>
        </div>

        <!-- Right Table Data & Editor -->
        <div class="lg:col-span-9 space-y-4">
            @if($selected !== '')
                <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-mono font-black text-base text-slate-900">`{{ $selected }}`
                            @if($isImmutable)
                                <span class="ml-2 text-[10px] font-sans uppercase px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">🔒 Immutable Read-Only</span>
                            @endif
                        </h2>
                        <p class="text-xs text-slate-500">{{ count($columns) }} columns · Primary key: <code>{{ $primaryKey ?: 'none' }}</code></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <form method="GET" action="{{ route('admin.system.database') }}" class="flex gap-1.5">
                            <input type="hidden" name="table" value="{{ $selected }}">
                            <input type="text" name="q" value="{{ $search }}" placeholder="Search rows..." class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs w-44">
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-bold">Search</button>
                        </form>
                        <a href="{{ route('admin.system.database.export', ['table' => $selected, 'format' => 'csv']) }}" class="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold">Export CSV</a>
                        <a href="{{ route('admin.system.database.export', ['table' => $selected, 'format' => 'json']) }}" class="px-3 py-1.5 rounded-lg bg-sky-50 text-sky-800 border border-sky-200 font-bold">Export JSON</a>
                    </div>
                </div>

                @if($editRow && ! $isImmutable && $primaryKey)
                    @php $editArr = (array) $editRow; @endphp
                    <form method="POST" action="{{ route('admin.system.database.update', $selected) }}" class="bg-amber-50 border border-amber-300 rounded-xl p-4 space-y-3 text-xs">
                        @csrf
                        <input type="hidden" name="_pk_col" value="{{ $primaryKey }}">
                        <input type="hidden" name="_pk_val" value="{{ $editArr[$primaryKey] ?? '' }}">
                        <div class="flex items-center justify-between">
                            <p class="font-extrabold text-amber-950">✏️ Editing row <code>{{ $primaryKey }} = {{ $editArr[$primaryKey] ?? '' }}</code></p>
                            <a href="{{ route('admin.system.database', ['table' => $selected]) }}" class="text-amber-800 underline">Cancel</a>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 max-h-96 overflow-y-auto pr-1">
                            @foreach($columns as $col)
                                @php $cn = $col['field']; $val = $editArr[$cn] ?? null; @endphp
                                <div class="bg-white p-2.5 rounded-lg border border-amber-200">
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="font-mono font-bold text-[11px] text-slate-900">{{ $cn }} <span class="font-normal text-slate-400">({{ $col['type'] }})</span></label>
                                        @if($col['nullable'] && $cn !== $primaryKey)
                                            <label class="text-[10px] text-slate-500 flex items-center gap-1"><input type="checkbox" name="nulls[{{ $cn }}]" value="1" {{ $val === null ? 'checked' : '' }}> NULL</label>
                                        @endif
                                    </div>
                                    @if($cn === $primaryKey)
                                        <input type="text" value="{{ $val }}" disabled class="w-full px-2 py-1 rounded bg-slate-100 border border-slate-200 font-mono text-xs">
                                    @elseif(str_contains($col['type'], 'text') || str_contains($col['type'], 'json'))
                                        <textarea name="cols[{{ $cn }}]" rows="2" class="w-full px-2 py-1 rounded border border-slate-300 font-mono text-xs">{{ is_scalar($val) ? $val : json_encode($val) }}</textarea>
                                    @else
                                        <input type="text" name="cols[{{ $cn }}]" value="{{ is_scalar($val) ? $val : '' }}" class="w-full px-2 py-1 rounded border border-slate-300 font-mono text-xs">
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-extrabold">Save Row Update</button>
                    </form>
                @endif

                @if(! $isImmutable)
                    <details class="bg-white border border-slate-200 rounded-xl overflow-hidden text-xs">
                        <summary class="px-4 py-2.5 bg-emerald-50 text-emerald-900 font-extrabold cursor-pointer">+ Insert New Row into `{{ $selected }}`</summary>
                        <form method="POST" action="{{ route('admin.system.database.insert', $selected) }}" class="p-4 space-y-3">
                            @csrf
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 max-h-80 overflow-y-auto">
                                @foreach($columns as $col)
                                    @php $cn = $col['field']; @endphp
                                    <div>
                                        <label class="block font-mono font-bold text-[11px] text-slate-700 mb-0.5">{{ $cn }} <span class="text-slate-400 font-normal">({{ $col['type'] }}{{ $col['extra'] ? ', '.$col['extra'] : '' }})</span></label>
                                        <input type="text" name="cols[{{ $cn }}]" value="{{ $col['default'] ?? '' }}" placeholder="{{ str_contains($col['extra'], 'auto_increment') ? 'auto' : ($col['nullable'] ? 'NULL' : '') }}" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs">
                                    </div>
                                @endforeach
                            </div>
                            <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold">Insert Row</button>
                        </form>
                    </details>
                @endif

                <div class="bg-white border border-slate-200 rounded-xl overflow-x-auto">
                    <table class="min-w-full text-xs">
                        <thead class="bg-slate-900 text-white font-mono text-[11px]">
                            <tr>
                                @if(! $isImmutable && $primaryKey)
                                    <th class="px-3 py-2 text-left">Actions</th>
                                @endif
                                @foreach($columns as $col)
                                    <th class="px-3 py-2 text-left whitespace-nowrap">{{ $col['field'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($rows as $row)
                                @php $arr = (array) $row; @endphp
                                <tr class="hover:bg-slate-50">
                                    @if(! $isImmutable && $primaryKey)
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            <div class="flex items-center gap-1.5">
                                                <a href="{{ route('admin.system.database', ['table' => $selected, 'edit' => $arr[$primaryKey] ?? '']) }}" class="px-2 py-0.5 rounded bg-amber-100 text-amber-900 font-bold">Edit</a>
                                                <form method="POST" action="{{ route('admin.system.database.delete', $selected) }}" onsubmit="return confirm('Delete this row permanently?')">
                                                    @csrf
                                                    <input type="hidden" name="_pk_col" value="{{ $primaryKey }}">
                                                    <input type="hidden" name="_pk_val" value="{{ $arr[$primaryKey] ?? '' }}">
                                                    <button type="submit" class="px-2 py-0.5 rounded bg-red-100 text-red-800 font-bold">Del</button>
                                                </form>
                                            </div>
                                        </td>
                                    @endif
                                    @foreach($columns as $col)
                                        @php $cell = $arr[$col['field']] ?? null; @endphp
                                        <td class="px-3 py-2 max-w-[220px] truncate font-mono text-[11px] {{ $cell === null ? 'text-slate-400 italic' : 'text-slate-800' }}" title="{{ is_scalar($cell) ? $cell : '' }}">
                                            {{ $cell === null ? 'NULL' : \Illuminate\Support\Str::limit((string) $cell, 60) }}
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="{{ count($columns) + 1 }}" class="px-4 py-8 text-center text-slate-400">No rows found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div>{{ $rows->links() }}</div>
            @else
                <div class="bg-white border border-slate-200 rounded-xl p-12 text-center text-slate-500 text-sm">
                    <p class="text-3xl mb-2">🗄️</p>
                    <p class="font-bold text-slate-900">Choose a database table on the left to inspect, search, edit, insert, or export rows.</p>
                    <p class="text-xs mt-1">All inserts, updates, deletes, and exports are logged in the immutable SHA-256 audit chain.</p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
