{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Two-Factor Challenge — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('content')
<section class="max-w-md mx-auto px-4 py-14">
    <div class="bg-white rounded-2xl shadow-lg border border-slate-200 p-8">
        <h1 class="text-xl font-extrabold text-slate-900">Two-Factor Authentication</h1>
        <p class="text-xs text-slate-500 mt-1">Enter the 6-digit code from your authenticator app or recovery code.</p>
        <form method="POST" action="{{ route('two-factor.verify', [], false) }}" class="mt-5 space-y-4 text-sm">
            @csrf
            <input type="text" name="code" required inputmode="numeric" maxlength="10" class="w-full border border-slate-300 rounded-xl px-3.5 py-3 text-center text-xl font-black tracking-widest" placeholder="000000">
            <button type="submit" class="w-full bg-[#dc2626] text-white font-bold py-3 rounded-xl">Verify &amp; Sign In</button>
        </form>
    </div>
</section>
@endsection
