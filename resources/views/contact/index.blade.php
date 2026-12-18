{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Contact ' . \App\Support\BrandingConfig::site()['trade_name'] . ' — '.ucfirst($department ?? 'General'))
@section('content')
@php
    $brandSite = \App\Support\BrandingConfig::site();
    $contactOffices = \App\Support\BrandingConfig::offices();
    $officeCitiesSummary = collect($contactOffices)->pluck('city')->filter()->take(4)->implode(' • ');
    if ($officeCitiesSummary === '') {
        $officeCitiesSummary = trim(($brandSite['county'] ? $brandSite['county'].', ' : '').($brandSite['country_name'] ?? ''));
    }
@endphp
<section class="bg-[#0b1325] text-white py-12 px-4 md:px-8">
    <div class="max-w-5xl mx-auto">
        <h1 class="text-3xl font-black">Contact {{ $brandSite['trade_name'] }}</h1>
        <p class="text-sm text-slate-300 mt-1">Team: <strong class="text-amber-300 uppercase">{{ $department ?? 'general' }}</strong>@if($officeCitiesSummary !== '') • {{ $officeCitiesSummary }}@endif</p>
        <div class="flex flex-wrap gap-2 mt-5 text-xs font-bold">
            <a href="{{ route('contact') }}" class="px-3.5 py-1.5 rounded-lg {{ request()->routeIs('contact') ? 'bg-[#dc2626]' : 'bg-white/10' }}">General</a>
            <a href="{{ route('contact.sales') }}" class="px-3.5 py-1.5 rounded-lg {{ request()->routeIs('contact.sales') ? 'bg-[#dc2626]' : 'bg-white/10' }}">Business Services</a>
            <a href="{{ route('contact.support') }}" class="px-3.5 py-1.5 rounded-lg {{ request()->routeIs('contact.support') ? 'bg-[#dc2626]' : 'bg-white/10' }}">Technical Support</a>
            <a href="{{ route('contact.offices') }}" class="px-3.5 py-1.5 rounded-lg {{ request()->routeIs('contact.offices') ? 'bg-[#dc2626]' : 'bg-white/10' }}">Regional Offices</a>
        </div>
    </div>
</section>
<section class="max-w-5xl mx-auto px-4 md:px-8 py-12 grid grid-cols-1 lg:grid-cols-12 gap-8">
    <form method="POST" action="{{ route('contact.submit') }}" class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 space-y-4 text-sm">
        @csrf
        <input type="hidden" name="department" value="{{ $department ?? 'general' }}">
        <h2 class="text-lg font-extrabold text-slate-900">Send Us a Message</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="block text-xs font-bold mb-1">Full Name *</label><input type="text" name="name" value="{{ old('name') }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5"></div>
            <div><label class="block text-xs font-bold mb-1">Phone *</label><input type="text" name="phone" value="{{ old('phone') }}" required placeholder="0712345678" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5"></div>
        </div>
        <div><label class="block text-xs font-bold mb-1">Email *</label><input type="email" name="email" value="{{ old('email') }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5"></div>
        <div><label class="block text-xs font-bold mb-1">Subject *</label><input type="text" name="subject" value="{{ old('subject') }}" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5"></div>
        <div><label class="block text-xs font-bold mb-1">Message *</label><textarea name="message" rows="4" required class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 tinymce-editor">{{ old('message') }}</textarea></div>
        @include('partials.captcha-widget', ['formKey' => 'contact'])

        <button type="submit" class="bg-[#dc2626] hover:bg-[#b91c1c] text-white font-extrabold px-6 py-3 rounded-xl text-xs">Send Message →</button>
    </form>
    <div class="lg:col-span-5 space-y-4 text-xs">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-2">
            <h3 class="text-sm font-extrabold text-slate-900">{{ $brandSite['company_legal_name'] }}</h3>
            @if($brandSite['physical_address'])<p class="text-slate-600">{{ $brandSite['physical_address'] }}</p>@endif
            @if($brandSite['postal_address'])<p class="text-slate-600">{{ $brandSite['postal_address'] }}</p>@endif
            @if($brandSite['phone_primary'])<p><strong>Phone:</strong> <a href="tel:{{ $brandSite['phone_tel'] }}" class="underline">{{ $brandSite['phone_primary'] }}</a></p>@endif
            @if($brandSite['phone_secondary'])<p><strong>Alt Phone:</strong> <a href="tel:{{ preg_replace('/[^\d\+]/', '', $brandSite['phone_secondary']) }}" class="underline">{{ $brandSite['phone_secondary'] }}</a></p>@endif
            @if($brandSite['email_primary'])<p><strong>Email:</strong> <a href="mailto:{{ $brandSite['email_primary'] }}" class="underline">{{ $brandSite['email_primary'] }}</a></p>@endif
            @if($brandSite['registration_number'])<p><strong>Reg. No:</strong> {{ $brandSite['registration_number'] }}</p>@endif
            @if($brandSite['working_hours'])<p><strong>Hours:</strong> {{ $brandSite['working_hours'] }}</p>@endif
            <div class="flex flex-wrap gap-2 pt-2">
                @if(! empty($brandSite['maps_url']))
                    <a href="{{ $brandSite['maps_url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-[#0b1325] text-white font-bold">🗺️ View on Map</a>
                @endif
                <a href="{{ route('contact.offices') }}" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 font-bold hover:bg-slate-50">📍 All Offices ({{ count($contactOffices) }}) →</a>
            </div>
        </div>
        @if($brandSite['whatsapp_digits'] !== '')
        <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-6">
            <h3 class="text-sm font-extrabold text-emerald-900">WhatsApp Instant Support</h3>
            <p class="text-emerald-800 mt-1">Need help with a service request, hosting setup, software project, or account access?</p>
            <a href="https://wa.me/{{ $brandSite['whatsapp_digits'] }}" target="_blank" rel="noopener" class="inline-block mt-3 bg-emerald-600 text-white font-bold px-4 py-2 rounded-xl">Chat on WhatsApp →</a>
        </div>
        @endif
    </div>
</section>
@endsection
