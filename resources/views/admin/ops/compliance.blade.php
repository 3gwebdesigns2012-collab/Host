{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'KDPA 2019 / GDPR Compliance & DSAR Queue')
@section('content')
<div class="space-y-6 text-xs">
    <h1 class="text-2xl font-black text-slate-900">📜 KDPA 2019 / GDPR Compliance &amp; DSAR Center</h1>
    @if(session('success'))<div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl font-bold">{{ session('success') }}</div>@endif

    <div class="bg-white rounded-2xl border overflow-x-auto">
        <div class="p-4 border-b font-black text-sm">Data Subject Access / Deletion Requests (DSAR)</div>
        <table class="w-full">
            <thead class="bg-slate-50 border-b text-left text-[11px] uppercase text-slate-500"><tr><th class="p-3">Ref</th><th class="p-3">User</th><th class="p-3">Type</th><th class="p-3">Status</th><th class="p-3">Due</th><th class="p-3 text-right">Update</th></tr></thead>
            <tbody class="divide-y">
                @forelse($dsar as $req)
                    <tr>
                        <td class="p-3 font-mono font-bold">{{ $req->reference }}</td>
                        <td class="p-3">{{ $req->user?->name }} ({{ $req->user?->email }})</td>
                        <td class="p-3 uppercase font-bold">{{ $req->request_type }}</td>
                        <td class="p-3 uppercase font-black">{{ $req->status }}</td>
                        <td class="p-3">{{ $req->due_at?->format('d M Y') }}</td>
                        <td class="p-3 text-right">
                            <form method="POST" action="{{ route('admin.ops.compliance.dsar.update', $req) }}" class="inline-flex gap-1">
                                @csrf
                                <select name="status" class="border rounded px-2 py-1"><option value="in_review">In Review</option><option value="completed" selected>Completed</option><option value="rejected">Rejected</option></select>
                                <button class="px-2.5 py-1 rounded bg-emerald-600 text-white font-bold">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-6 text-center text-slate-500">No DSAR requests pending.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $dsar->links() }}</div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach($docs as $d)
            <div class="bg-white rounded-2xl border p-4">
                <div class="text-[10px] font-black uppercase text-emerald-700">{{ $d->framework }} · Version {{ $d->version }}</div>
                <div class="font-black text-sm mt-0.5">{{ $d->title }}</div>
                <p class="text-slate-600 mt-1">{{ $d->content }}</p>
            </div>
        @endforeach
    </div>
</div>
@endsection
