{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.admin')
@section('title', 'Verified Document Registry — Admin')
@section('heading', '🛡️ Official Document Verification Registry (QR & Barcode)')

@section('content')
<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-wrap items-center justify-between gap-4">
        <form method="GET" action="{{ route('admin.documents.registry') }}" class="flex flex-1 min-w-[260px] gap-2">
            <input type="text" name="q" value="{{ $q }}" placeholder="Search verification code, reference, holder, title..." class="flex-1 px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <button type="submit" class="min-h-[40px] px-5 rounded-xl bg-[#0b1325] text-white font-bold text-xs">Search</button>
        </form>
        <div class="flex gap-2">
            <a href="{{ route('documents.verify.index') }}" target="_blank" class="min-h-[40px] inline-flex items-center px-4 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50">Public Verify Portal ↗</a>
            <a href="{{ route('admin.settings.documents') }}" class="min-h-[40px] inline-flex items-center px-4 rounded-xl bg-red-50 text-[#dc2626] border border-red-200 text-xs font-bold">PDF Branding &amp; Signature</a>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-900 text-white uppercase">
                    <tr>
                        <th class="px-4 py-3">Verification Code</th>
                        <th class="px-4 py-3">Type &amp; Title</th>
                        <th class="px-4 py-3">Ref #</th>
                        <th class="px-4 py-3">Holder</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Scans</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($docs as $d)
                        <tr>
                            <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ $d->verification_code }}</td>
                            <td class="px-4 py-3">
                                <span class="font-bold text-slate-900">{{ $d->title }}</span>
                                <span class="block text-[10px] text-slate-500">{{ strtoupper(str_replace('_', ' ', $d->document_type)) }} &bull; {{ $d->issued_at?->format('d M Y') }}</span>
                            </td>
                            <td class="px-4 py-3 font-mono">{{ $d->reference_number }}</td>
                            <td class="px-4 py-3">{{ $d->holder_name ?: '—' }}</td>
                            <td class="px-4 py-3 font-bold">{{ $d->amount_kes !== null ? $d->currency.' '.number_format((float)$d->amount_kes, 2) : '—' }}</td>
                            <td class="px-4 py-3">{{ number_format($d->scan_count) }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $d->status === 'valid' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">{{ $d->status }}</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                <a href="{{ route('documents.verify.show', $d->verification_code) }}" target="_blank" class="text-sky-700 font-bold hover:underline">Inspect ↗</a>
                                <form method="POST" action="{{ route('admin.documents.registry.toggle', $d) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="font-bold {{ $d->status === 'valid' ? 'text-red-600' : 'text-emerald-700' }} hover:underline">
                                        {{ $d->status === 'valid' ? 'Revoke' : 'Restore' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">No issued documents yet. Documents auto-register whenever contracts, receipts, inspections, or verified CVs are generated.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($docs->hasPages())
            <div class="p-4 border-t border-slate-100">{{ $docs->links() }}</div>
        @endif
    </div>
</div>
@endsection
