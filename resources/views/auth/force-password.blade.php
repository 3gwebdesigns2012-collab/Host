{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', 'Set Your New Password | '.\App\Support\BrandingConfig::site()['trade_name'])

@section('content')
<div class="min-h-[70vh] bg-slate-50 py-14 px-4 flex items-center justify-center">
    <div class="w-full max-w-md bg-white rounded-3xl border border-slate-200 shadow-lg p-7 sm:p-8 space-y-5">
        <div class="text-center pb-2 border-b border-slate-100">
            @include('partials.logo', ['variant' => 'light'])
        </div>
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-2xl bg-[#0b1325] text-white flex items-center justify-center text-xl">🔐</div>
            <div>
                <h1 class="text-xl font-black text-slate-900">Set Your Personal Password</h1>
                <p class="text-xs text-slate-500">Your pre-verified account requires a new password on first login.</p>
            </div>
        </div>

        @if(session('info'))
            <div class="p-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 text-xs font-semibold">{{ session('info') }}</div>
        @endif
        @if($errors->any())
            <div class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs font-semibold">
                <ul class="list-disc pl-4 space-y-1">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('account.force-password.update', [], false) }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Signed in as</label>
                <input type="text" value="{{ auth()->user()->email }}" disabled class="w-full px-3.5 py-2.5 rounded-xl bg-slate-100 border border-slate-200 text-xs font-semibold text-slate-600">
            </div>
            <div>
                <label for="password" class="block text-xs font-bold text-slate-700 mb-1">New Password (min 8 characters) *</label>
                <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-[#dc2626] focus:border-[#dc2626]">
            </div>
            <div>
                <label for="password_confirmation" class="block text-xs font-bold text-slate-700 mb-1">Confirm New Password *</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-[#dc2626] focus:border-[#dc2626]">
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-black text-sm transition">
                Save Password &amp; Continue →
            </button>
        </form>
    </div>
</div>
@endsection
