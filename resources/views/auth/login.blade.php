{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@php
    $brand = \App\Support\BrandingConfig::site();
    $hasSocial = ($googleEnabled ?? false) || ($facebookEnabled ?? false) || ($appleEnabled ?? false);
@endphp
@section('title', 'Sign In — '.$brand['trade_name'])

@section('content')
<section class="max-w-md mx-auto px-4 py-14">
    <div class="bg-white rounded-2xl shadow-lg border border-slate-200 overflow-hidden">
        <div class="h-1.5 kenya-gradient-border"></div>
        <div class="p-7 sm:p-8">
            <h1 class="text-2xl font-extrabold text-slate-900">Welcome Back</h1>
            <p class="text-xs text-slate-500 mt-1">Sign in to your {{ $brand['trade_name'] }} client, business, referral partner or team account.</p>

            @if(session('status') || session('success'))
                <div class="mt-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl p-3 text-xs font-semibold">
                    ✓ {{ session('status') ?? session('success') }}
                </div>
            @endif

            @if($errors->any())
                <div class="mt-4 bg-red-50 border border-red-200 text-red-800 rounded-xl p-3 text-xs font-semibold">
                    {{ $errors->first() }}
                </div>
            @endif

            @if($hasSocial)
                <div class="mt-5 space-y-2.5">
                    @if($googleEnabled ?? false)
                        <a href="{{ route('social.redirect', 'google') }}" class="w-full flex items-center justify-center gap-2 border border-slate-300 rounded-xl py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50 transition">
                            <span>Continue with Google</span>
                        </a>
                    @endif
                    @if($facebookEnabled ?? false)
                        <a href="{{ route('social.redirect', 'facebook') }}" class="w-full flex items-center justify-center gap-2 bg-[#1877f2] text-white rounded-xl py-2.5 text-sm font-bold hover:opacity-95 transition">
                            <span>Continue with Facebook</span>
                        </a>
                    @endif
                    @if($appleEnabled ?? false)
                        <a href="{{ route('social.redirect', 'apple') }}" class="w-full flex items-center justify-center gap-2 bg-black text-white rounded-xl py-2.5 text-sm font-bold hover:opacity-90 transition">
                            <span>Continue with Apple</span>
                        </a>
                    @endif
                    <div class="relative py-2 text-center">
                        <span class="bg-white px-3 text-[11px] font-semibold text-slate-400 relative z-10">or sign in with email</span>
                        <div class="absolute inset-x-0 top-1/2 border-t border-slate-200"></div>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('login.post', [], false) }}" class="mt-5 space-y-4 text-sm">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Email Address</label>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-red-500/20 focus:border-[#dc2626] outline-none">
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="font-semibold text-slate-700">Password</label>
                        <a href="{{ route('password.request') }}" class="text-xs font-semibold text-[#dc2626] hover:underline">Forgot password?</a>
                    </div>
                    <input type="password" name="password" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 focus:ring-2 focus:ring-red-500/20 focus:border-[#dc2626] outline-none">
                </div>

                @include('partials.captcha-widget', ['formKey' => 'login'])

                <label class="flex items-center gap-2 text-xs text-slate-600">
                    <input type="checkbox" name="remember" class="rounded border-slate-300 text-[#dc2626]">
                    <span>Keep me signed in on this device</span>
                </label>
                <button type="submit" class="w-full bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold py-3 rounded-xl shadow transition">
                    Sign In →
                </button>
            </form>

            <div class="mt-6 pt-5 border-t border-slate-100 text-center text-xs text-slate-600 space-y-1.5">
                <p>New to {{ $brand['trade_name'] }}? <a href="{{ route('register') }}" class="font-bold text-[#dc2626] hover:underline">Create a client account</a></p>
                <p>Represent a business or team? <a href="{{ route('register') }}" class="font-bold text-[#0b1325] hover:underline">Register a business account</a></p>
            </div>
        </div>
    </div>
</section>
@endsection
