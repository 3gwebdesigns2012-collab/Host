{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Admin Messages & Broadcasts — Partner Portal')

@section('content')
<div class="bg-slate-50 py-8 min-h-[80vh]">
    <div class="kad-full max-w-5xl mx-auto px-4 space-y-6">
        @include('sales-agent._nav')

        <form method="POST" action="{{ route('sales-agent.messages.send') }}" class="bg-white rounded-2xl border p-5 space-y-3">
            @csrf
            <h2 class="text-sm font-black">✉️ Message Admin Support Desk</h2>
            <input type="text" name="subject" placeholder="Subject (e.g. KYC review or payout query)" class="w-full px-3 py-2 rounded-xl border text-xs">
            <textarea name="body" rows="3" required placeholder="Type your message to the {{ \App\Support\BrandingConfig::site()['trade_name'] }} team..." class="w-full px-3 py-2 rounded-xl border text-xs tinymce-editor"></textarea>
            <button class="px-5 py-2 rounded-xl bg-[#0b1325] text-white text-xs font-black">Send Message</button>
        </form>

        <div class="space-y-3">
            @forelse($messages as $m)
                <div class="bg-white rounded-2xl border p-4 {{ $m->is_broadcast ? 'border-amber-300 bg-amber-50/40' : ($m->is_from_admin ? 'border-blue-200' : 'border-slate-200') }}">
                    <div class="flex items-center justify-between text-[11px] mb-1">
                        <div class="font-black">
                            @if($m->is_broadcast) 📣 Broadcast @elseif($m->is_from_admin) 🛡️ Admin @else 👤 You @endif
                            — {{ $m->subject ?: 'Message' }}
                        </div>
                        <span class="text-slate-400">{{ $m->created_at?->format('d M Y, H:i') }}</span>
                    </div>
                    <p class="text-xs text-slate-700 whitespace-pre-line">{{ $m->body }}</p>
                </div>
            @empty
                <div class="bg-white rounded-2xl border p-10 text-center text-xs text-slate-500">No messages or announcements yet.</div>
            @endforelse
            <div>{{ $messages->links() }}</div>
        </div>
    </div>
</div>
@endsection
