{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Email Preferences Updated — ' . \App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<section class="max-w-lg mx-auto px-4 py-16 text-center">
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-8">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-emerald-50 border border-emerald-200 flex items-center justify-center text-2xl mb-4">✉️</div>
        <h1 class="text-2xl font-black text-slate-900">
            {{ $isPreview ? 'Unsubscribe Link Preview' : 'You Have Been Unsubscribed' }}
        </h1>
        <p class="text-sm text-slate-600 mt-3 leading-relaxed">
            @if($isPreview)
                This confirms your footer unsubscribe link works properly for real email recipients.
            @elseif($email)
                <strong>{{ $email }}</strong> has been removed from non-essential marketing emails. Essential security OTP &amp; active transaction notices will still be delivered when required.
            @else
                Your email preferences have been updated. You will no longer receive promotional updates from us.
            @endif
        </p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="{{ route('home') }}" class="min-h-[44px] inline-flex items-center px-6 rounded-xl bg-[#0b1325] text-white font-bold text-sm">Return Home</a>
            <a href="{{ url('/services') }}" class="min-h-[44px] inline-flex items-center px-6 rounded-xl border border-slate-300 text-slate-700 font-bold text-sm">Explore Services</a>
        </div>
    </div>
</section>
@endsection
