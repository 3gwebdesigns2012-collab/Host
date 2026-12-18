{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'API Scopes & Permissions')
@section('heading', 'Granular API Scopes & Permissions Registry (Seeder 48)')

@section('content')
<div class="space-y-5 text-xs">
    <div class="bg-[#0b1325] text-white rounded-2xl p-5 flex flex-wrap justify-between items-center gap-3">
        <div>
            <h2 class="text-lg font-black">🔑 {{ $scopes->count() }} Granular Partner &amp; Mobile API Scopes</h2>
            <p class="text-slate-300">Defines least-privilege scopes for Remitova API credentials; secrets are stored as hashes and can be revoked from Remitova Operations.</p>
        </div>
        <a href="{{ url('/api/v1/remitova/openapi.json') }}" target="_blank" rel="noopener" class="px-4 py-2 rounded-xl bg-white/10 font-bold">View Remitova API specification →</a>
    </div>

    @foreach($grouped as $grp => $items)
        <div class="bg-white rounded-2xl border shadow-sm overflow-hidden">
            <div class="px-5 py-2.5 bg-slate-50 border-b font-black uppercase text-[11px] text-slate-700">{{ $grp }} ({{ $items->count() }})</div>
            <table class="w-full text-left">
                <tbody class="divide-y divide-slate-100">
                    @foreach($items as $sc)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2 font-mono font-bold text-slate-900 w-48">{{ $sc->scope }}</td>
                            <td class="px-4 py-2"><strong>{{ $sc->label }}</strong> — <span class="text-slate-500">{{ $sc->description }}</span></td>
                            <td class="px-4 py-2 w-24"><span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $sc->risk_level === 'critical' ? 'bg-red-100 text-red-800' : ($sc->risk_level === 'high' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600') }}">{{ $sc->risk_level }}</span></td>
                            <td class="px-4 py-2 w-24 font-mono">{{ $sc->default_rate_limit }}/min</td>
                            <td class="px-4 py-2 w-24 text-right">
                                <form method="POST" action="{{ route('admin.part7.api-scopes.toggle', $sc) }}">
                                    @csrf
                                    <button class="px-2.5 py-1 rounded-lg font-bold {{ $sc->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $sc->is_active ? 'Active' : 'Off' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
</div>
@endsection
