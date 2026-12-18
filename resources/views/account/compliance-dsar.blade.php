{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal', ['portalType' => 'account'])
@section('title', 'Regional Privacy & DSAR Portal')
@section('content')
<div class="space-y-5 text-xs">
    <div class="bg-white border border-slate-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-black text-slate-900">Privacy &amp; Data Subject Rights ({{ $compliance->primary_law_code ?? 'KDPA' }})</h1>
            <p class="text-slate-600 mt-1">{{ $compliance->primary_law_name ?? 'Data Protection Act' }} — Export a portable JSON copy of your personal data or submit an access, rectification, restriction, or erasure request.</p>
        </div>
        <a href="{{ route('account.compliance.dsar.export') }}" class="px-4 py-2.5 rounded-xl bg-emerald-600 text-white font-extrabold">⬇ Download My Data (JSON)</a>
    </div>

    <form method="POST" action="{{ route('account.compliance.dsar.store') }}" class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
        @csrf
        <h2 class="font-black text-sm text-slate-900">Submit Formal Privacy Request</h2>
        <select name="request_type" required class="px-3 py-2 rounded-lg border border-slate-300">
            <option value="export">Right of Access / Data Portability Export</option>
            <option value="rectification">Correction / Rectification</option>
            <option value="deletion">Account Erasure / Deletion</option>
            <option value="restriction">Restrict Processing</option>
        </select>
        <textarea name="reason" rows="3" placeholder="Optional details regarding your request..." class="w-full px-3 py-2 rounded-lg border border-slate-300 tinymce-editor"></textarea>
        <button type="submit" class="px-5 py-2 rounded-xl bg-slate-900 text-white font-extrabold">Submit DSAR Request</button>
    </form>

    <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
        <div class="px-4 py-3 font-extrabold border-b border-slate-100">My Previous Requests</div>
        <div class="divide-y divide-slate-100">
            @forelse($requests as $r)
                <div class="px-4 py-3 flex justify-between"><span><strong class="font-mono">{{ $r->reference }}</strong> · {{ ucfirst((string) $r->request_type) }}</span><span class="uppercase font-bold text-slate-600">{{ $r->status }} (Due {{ optional($r->due_at)->format('M j, Y') ?: 'TBD' }})</span></div>
            @empty
                <div class="px-4 py-6 text-center text-slate-400">No requests submitted yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
