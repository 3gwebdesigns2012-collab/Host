{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.portal')
@section('heading', 'Technical Support')

@section('title', 'Remitova Support Requests')

@section('content')
<section class="max-w-5xl mx-auto px-4 py-10 text-xs space-y-6">
    <h1 class="text-2xl font-black text-slate-900">🎧 Service &amp; Technical Support</h1>
    @if(session('success'))<div class="bg-emerald-50 border border-emerald-200 text-emerald-900 px-4 py-3 rounded-xl font-bold">{{ session('success') }}</div>@endif

    <form method="POST" action="{{ route('support.tickets.store') }}" class="bg-white rounded-2xl border p-6 space-y-3">
        @csrf
        <h2 class="text-sm font-black">Open a New Ticket</h2>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <select name="category" class="border rounded-xl px-3 py-2"><option value="general">General enquiry</option><option value="billing">Billing &amp; invoices</option><option value="service_orders">Service orders</option><option value="projects">Project delivery</option><option value="hosting_domains">Hosting &amp; domains</option><option value="security">Security concern</option><option value="privacy">Privacy &amp; account data</option><option value="technical">Technical issue</option></select>
            <select name="priority" class="border rounded-xl px-3 py-2"><option value="normal">Normal (24-hour response target)</option><option value="low">Low (48-hour response target)</option><option value="high">High (6-hour response target)</option><option value="urgent">Urgent (2-hour response target)</option></select>
            <input type="text" name="subject" required placeholder="Brief subject *" class="border rounded-xl px-3 py-2">
        </div>
        <textarea name="message" required rows="4" placeholder="Describe how we can help..." class="w-full border rounded-xl px-3 py-2 tinymce-editor"></textarea>
        @include('partials.captcha-widget', ['formKey' => 'support_ticket'])
<button class="px-6 py-2.5 rounded-xl bg-[#dc2626] text-white font-extrabold">Submit Ticket →</button>
    </form>

    <div class="space-y-3">
        @forelse($tickets as $t)
            <div class="bg-white rounded-2xl border p-5 space-y-2">
                <div class="flex flex-wrap justify-between gap-2">
                    <div class="font-black text-sm">{{ $t->ticket_no }} — {{ $t->subject }}</div>
                    <div class="flex gap-1.5">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-slate-100">{{ $t->priority }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ $t->status === 'resolved' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $t->status }}</span>
                    </div>
                </div>
                <p class="text-slate-700">{{ $t->message }}</p>
                <div class="text-[11px] text-slate-500">SLA Due: {{ $t->sla_due_at?->format('d M Y H:i') }} @if($t->isSlaBreached())<span class="text-red-600 font-bold">(SLA Breached)</span>@endif</div>
                @foreach((array) $t->replies_json as $rep)
                    <div class="rounded-xl p-2.5 text-[11px] {{ !empty($rep['is_admin']) ? 'bg-sky-50 border border-sky-200' : 'bg-slate-50 border' }}">
                        <strong>{{ $rep['author'] ?? 'User' }}</strong>: {{ $rep['body'] ?? '' }}
                    </div>
                @endforeach
                @if(!in_array($t->status, ['closed'], true))
                    <form method="POST" action="{{ route('support.tickets.reply', $t) }}" class="pt-2 border-t flex gap-2">
                        @csrf
                        <input type="text" name="body" required minlength="2" placeholder="Add follow-up reply..." class="border rounded-xl px-3 py-1.5 flex-1">
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-[#0b1325] text-white font-bold">Reply</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="bg-white rounded-2xl border p-8 text-center text-slate-500">You have no support tickets yet.</div>
        @endforelse
    </div>
    <div>{{ $tickets->links() }}</div>
</section>
@endsection
