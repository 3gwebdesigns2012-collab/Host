{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Offline — ' . \App\Support\BrandingConfig::site()['trade_name'])
@section('content')
<section class="max-w-xl mx-auto px-4 py-20 text-center">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-10">
        <div class="text-5xl mb-4">📡</div>
        <h1 class="text-2xl font-extrabold text-slate-900 mb-2">You're Currently Offline</h1>
        <p class="text-sm text-slate-600 mb-6">
            {{ \App\Support\BrandingConfig::site()['trade_name'] }} keeps public resources available when possible. Reconnect to your network to continue using your workspace.
        </p>
        <button onclick="window.location.reload()" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white font-bold px-6 py-3 rounded-xl text-sm">
            Retry Connection
        </button>
    </div>
</section>
@endsection
