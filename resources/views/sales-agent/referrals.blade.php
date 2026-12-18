{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'My Service Referrals — Partner Portal')

@section('content')
<div class="bg-slate-50 py-8 min-h-[80vh]">
    <div class="kad-full max-w-7xl mx-auto px-4 space-y-6">
        @include('sales-agent._nav')

        <form method="GET" class="bg-white rounded-2xl border p-3.5 flex flex-wrap gap-2">
            <input type="text" name="q" value="{{ $q }}" placeholder="Search referred user..." class="px-3 py-2 rounded-xl border text-xs w-64">
            <select name="status" class="px-3 py-2 rounded-xl border text-xs">
                <option value="">All Status</option>
                @foreach(['signed_up','converted','inactive','flagged'] as $st)<option value="{{ $st }}" @selected($status === $st)>{{ ucfirst(str_replace('_',' ',$st)) }}</option>@endforeach
            </select>
            <button class="px-4 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-bold">Filter</button>
        </form>

        <div class="bg-white rounded-2xl border overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase font-black text-slate-600 border-b">
                    <tr><th class="px-4 py-3">Referred User</th><th class="px-4 py-3">Role / Source</th><th class="px-4 py-3">Spent (KES)</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">CRM Note / Tags</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($referrals as $r)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-black">{{ $r->referredUser?->name }}</div>
                                <div class="text-[10px] text-slate-500">{{ $r->referredUser?->county ?: 'Kenya' }} · Joined {{ $r->signup_at?->format('d M Y') }}</div>
                            </td>
                            <td class="px-4 py-3 uppercase text-[10px] font-bold">{{ $r->referredUser?->role }} <div class="text-slate-400 normal-case">{{ $r->utm_source ?: 'direct' }}</div></td>
                            <td class="px-4 py-3 font-black">KES {{ number_format((float) $r->total_spent) }}</td>
                            <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $r->status === 'converted' ? 'bg-emerald-100 text-emerald-800' : ($r->status === 'flagged' ? 'bg-red-100 text-red-700' : 'bg-slate-100') }}">{{ $r->status }}</span></td>
                            <td class="px-4 py-3">
                                <form method="POST" action="{{ route('sales-agent.referrals.note', $r) }}" class="flex gap-1.5">
                                    @csrf
                                    <input type="text" name="tags" value="{{ $r->tags }}" placeholder="Tag" class="w-24 px-2 py-1 rounded border text-[11px]">
                                    <input type="text" name="notes" value="{{ $r->notes }}" placeholder="Follow-up note..." class="flex-1 px-2 py-1 rounded border text-[11px]">
                                    <button class="px-2.5 py-1 rounded bg-slate-800 text-white text-[10px] font-bold">Save</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-slate-500">No referred signups yet. Share <code>{{ $agent->referralUrl() }}</code>!</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4 border-t">{{ $referrals->links() }}</div>
        </div>
    </div>
</div>
@endsection
