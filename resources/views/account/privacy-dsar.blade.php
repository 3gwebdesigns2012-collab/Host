{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal')
@section('heading', 'Privacy & KDPA Data Export')

@section('title', 'KDPA 2019 / GDPR Privacy & Data Export (DSAR)')

@section('content')
<section class="max-w-5xl mx-auto px-4 py-10 text-xs space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900">🛡️ My Data Privacy &amp; DSAR Center (KDPA 2019 / GDPR)</h1>
            <p class="text-slate-600 mt-0.5">Download a machine-readable JSON export of your personal data instantly or submit a formal erasure / rectification request.</p>
        </div>
        <a href="{{ route('account.privacy.export') }}" class="px-5 py-2.5 rounded-xl bg-emerald-600 text-white font-extrabold">⬇️ Download My Data (JSON)</a>
    </div>

    @if(session('success'))<div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl font-bold">{{ session('success') }}</div>@endif

    <form method="POST" action="{{ route('account.privacy.dsar.store') }}" class="bg-white rounded-2xl border p-6 space-y-3">
        @csrf
        <h2 class="text-sm font-black">Submit Formal DSAR Request (14-Day SLA)</h2>
        <select name="request_type" class="border rounded-xl px-3 py-2 font-semibold">
            <option value="export">Full Personal Data Access / Export (KDPA s.26)</option>
            <option value="rectification">Rectification of Inaccurate Data (KDPA s.40)</option>
            <option value="restriction">Restriction / Objection to Processing</option>
            <option value="deletion">Account &amp; Personal Data Erasure (Right to be Forgotten)</option>
        </select>
        <textarea name="reason" rows="3" placeholder="Optional details or fields to update / delete..." class="w-full border rounded-xl px-3 py-2 tinymce-editor"></textarea>
        <button class="px-5 py-2.5 rounded-xl bg-[#0b1325] text-white font-extrabold">Log DSAR Request</button>
    </form>

    <div class="bg-white rounded-2xl border p-5">
        <h2 class="text-sm font-black mb-2">My DSAR History</h2>
        @forelse($requests as $req)
            <div class="flex justify-between py-2 border-b last:border-0">
                <div><strong>{{ $req->reference }}</strong> · <span class="uppercase">{{ $req->request_type }}</span> @if($req->reason)— {{ $req->reason }}@endif</div>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-100 text-amber-800">{{ $req->status }}</span>
            </div>
        @empty
            <p class="text-slate-500">No DSAR requests logged yet.</p>
        @endforelse
    </div>

    <div class="bg-white rounded-2xl border p-5">
        <h2 class="text-sm font-black mb-3">Published Governance &amp; Compliance Documents</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            @foreach($docs as $d)
                <div class="border rounded-xl p-3 bg-slate-50">
                    <div class="text-[10px] font-black uppercase text-emerald-700">{{ $d->framework }} · v{{ $d->version }}</div>
                    <div class="font-bold text-slate-900 mt-0.5">{{ $d->title }}</div>
                    <p class="text-[11px] text-slate-600 mt-1">{{ $d->content }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endsection
