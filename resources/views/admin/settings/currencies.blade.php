{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Currencies & Exchange Rates — Admin')
@section('heading', '💱 Currencies & Live FX Rates (Base: KES)')

@section('content')
<div class="space-y-5">
    <div class="flex justify-end">
        <form method="POST" action="{{ route('admin.settings.currencies.sync') }}">
            @csrf
            <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-slate-900 hover:bg-slate-700 text-white text-xs font-bold">🔄 Sync API Exchange Rates Now</button>
        </form>
    </div>

    <form method="POST" action="{{ route('admin.settings.currencies.save') }}" class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        @csrf
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-600 uppercase">
                    <tr>
                        <th class="px-4 py-3">Currency</th>
                        <th class="px-3 py-3">Rate to 1 KES (e.g. 1 USD = 130 KES)</th>
                        <th class="px-3 py-3">Source</th>
                        <th class="px-3 py-3">Decimals</th>
                        <th class="px-3 py-3 text-center">Active</th>
                        <th class="px-3 py-3 text-center">Display to Clients</th>
                        <th class="px-3 py-3">Last Updated</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($currencies as $c)
                        <tr>
                            <td class="px-4 py-3 font-extrabold text-slate-900">{{ $c->code }} ({{ $c->symbol }}) <span class="block font-normal text-slate-500">{{ $c->name }}</span></td>
                            <td class="px-3 py-3">
                                <input type="number" step="0.0001" name="currencies[{{ $c->id }}][rate_to_kes]" value="{{ $c->rate_to_kes }}" @if($c->is_base) readonly @endif class="w-32 px-2.5 py-1.5 rounded border border-slate-300 font-mono font-bold {{ $c->is_base ? 'bg-slate-100' : '' }}">
                            </td>
                            <td class="px-3 py-3">
                                <select name="currencies[{{ $c->id }}][rate_source]" class="px-2 py-1.5 rounded border border-slate-300">
                                    <option value="manual" @selected($c->rate_source === 'manual')>Manual Override</option>
                                    <option value="api" @selected($c->rate_source === 'api')>API Feed</option>
                                </select>
                            </td>
                            <td class="px-3 py-3"><input type="number" name="currencies[{{ $c->id }}][decimal_places]" value="{{ $c->decimal_places }}" min="0" max="4" class="w-14 px-2 py-1.5 rounded border border-slate-300"></td>
                            <td class="px-3 py-3 text-center"><input type="checkbox" name="currencies[{{ $c->id }}][is_active]" value="1" @checked($c->is_active)></td>
                            <td class="px-3 py-3 text-center"><input type="checkbox" name="currencies[{{ $c->id }}][show_to_buyers]" value="1" @checked($c->show_to_buyers)></td>
                            <td class="px-3 py-3 text-slate-500">{{ $c->last_synced_at?->diffForHumans() ?? 'Never' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4 bg-slate-50 border-t border-slate-200 flex justify-end">
            <button type="submit" class="min-h-[44px] px-6 rounded-xl bg-[#dc2626] text-white font-bold text-sm">Save Exchange Rates</button>
        </div>
    </form>
</div>
@endsection
