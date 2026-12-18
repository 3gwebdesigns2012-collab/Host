{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Confirm Password — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('content')
<section class="max-w-md mx-auto px-4 py-14">
    <div class="bg-white rounded-2xl shadow-lg border border-slate-200 p-8">
        <h1 class="text-xl font-extrabold text-slate-900">Confirm Your Password</h1>
        <p class="text-xs text-slate-500 mt-1">Please re-enter your password before continuing with this sensitive action.</p>
        <form method="POST" action="{{ route('password.confirm.post', [], false) }}" class="mt-5 space-y-4 text-sm">
            @csrf
            <input type="password" name="password" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5" placeholder="Current password">
            <button type="submit" class="w-full bg-[#dc2626] text-white font-bold py-3 rounded-xl">Confirm &amp; Continue</button>
        </form>
    </div>
</section>
@endsection
