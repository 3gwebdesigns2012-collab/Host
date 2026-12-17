{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@php
    $brand = \App\Support\BrandingConfig::site();
@endphp
@section('title', 'Support Team Sign In — '.$brand['trade_name'])

@section('content')
<section class="min-h-[72vh] flex items-center justify-center px-4 py-14 bg-gradient-to-br from-emerald-950 via-teal-900 to-slate-900">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
        <div class="h-2 bg-gradient-to-r from-emerald-600 via-teal-500 to-sky-500"></div>
        <div class="p-7 sm:p-8">
            <div class="flex items-center justify-between gap-2 mb-3">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold uppercase tracking-wider bg-emerald-100 text-emerald-900 border border-emerald-200">
                    🎧 Support Team Desk
                </span>
                <span class="text-[11px] font-semibold text-slate-400">{{ $brand['trade_name'] }}</span>
            </div>
            <h1 class="text-2xl font-black text-slate-900">Support Staff Sign In</h1>
            <p class="text-xs text-slate-500 mt-1">Dedicated portal for Customer Support staff managing service requests, client accounts and support tickets.</p>

            @if($errors->any())
                <div class="mt-4 bg-red-50 border border-red-200 text-red-800 rounded-xl p-3 text-xs font-semibold">
                    {{ $errors->first() }}
                </div>
            @endif
            @if(session('status') || session('success'))
                <div class="mt-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl p-3 text-xs font-semibold">
                    {{ session('status') ?? session('success') }}
                </div>
            @endif

            <form method="POST" action="{{ route('support.login.post', [], false) }}" class="mt-5 space-y-4 text-sm">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Staff Email Address</label>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                           class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 outline-none">
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="font-semibold text-slate-700">Password</label>
                        <a href="{{ route('password.request') }}" class="text-xs font-semibold text-emerald-700 hover:underline">Forgot password?</a>
                    </div>
                    <input type="password" name="password" required autocomplete="current-password"
                           class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 outline-none">
                </div>

                @include('partials.captcha-widget', ['formKey' => 'support_login'])

                <label class="flex items-center gap-2 text-xs text-slate-600">
                    <input type="checkbox" name="remember" class="rounded border-slate-300 text-emerald-600">
                    <span>Keep me signed in on this device</span>
                </label>

                <button type="submit" class="w-full bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold py-3 rounded-xl shadow transition">
                    Open Support Desk →
                </button>
            </form>

            <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
                <a href="{{ route('login') }}" class="hover:text-[#dc2626] font-semibold">← Customer Login</a>
                <span>Need help? {{ $brand['email_support'] }}</span>
            </div>
        </div>
    </div>
</section>
@endsection
