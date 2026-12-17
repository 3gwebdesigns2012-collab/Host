{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@php
    $brand = \App\Support\BrandingConfig::site();
@endphp
@section('title', 'Confirm First-Login OTP — '.$brand['trade_name'])

@section('content')
<section class="max-w-md mx-auto px-4 py-14">
    <div class="bg-white rounded-2xl shadow-lg border border-slate-200 overflow-hidden">
        <div class="h-1.5 bg-gradient-to-r from-[#0b1325] via-emerald-600 to-[#dc2626]"></div>
        <div class="p-7 sm:p-8">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                🔐 First-Login Security Verification
            </span>
            <h1 class="text-2xl font-black text-slate-900 mt-3">Confirm Your 6-Digit OTP</h1>
            <p class="text-xs text-slate-600 mt-1">
                Welcome to <strong>{{ $brand['trade_name'] }}</strong>! To complete activation of your account
                (<strong>{{ auth()->user()->email }}</strong>), please enter the 6-digit verification code sent to your email/phone.
            </p>

            @if($errors->any())
                <div class="mt-4 bg-red-50 border border-red-200 text-red-800 rounded-xl p-3 text-xs font-semibold">
                    {{ $errors->first() }}
                </div>
            @endif
            @if(session('success') || session('warning'))
                <div class="mt-4 bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3 text-xs font-semibold">
                    {{ session('success') ?? session('warning') }}
                </div>
            @endif

            <form method="POST" action="{{ route('account.first-login-otp.verify', [], false) }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">6-Digit OTP Code</label>
                    <input type="text" name="otp_code" inputmode="numeric" maxlength="6" required autofocus
                           placeholder="000000"
                           class="w-full border border-slate-300 rounded-xl px-4 py-3 text-2xl font-black tracking-[0.4em] text-center focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 outline-none">
                </div>
                <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold py-3 rounded-xl shadow transition">
                    Verify &amp; Continue →
                </button>
            </form>

            <div class="mt-4 flex items-center justify-between text-xs text-slate-500">
                <form method="POST" action="{{ route('account.first-login-otp.resend', [], false) }}">
                    @csrf
                    <button type="submit" class="font-bold text-[#dc2626] hover:underline">Resend OTP Code</button>
                </form>
                <form method="POST" action="{{ route('logout', [], false) }}">
                    @csrf
                    <button type="submit" class="hover:text-slate-900">Sign Out</button>
                </form>
            </div>
        </div>
    </div>
</section>
@endsection
