{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('partials.cms-page', ['page' => $page, 'fallbackTitle' => 'Press & Media Kit', 'fallbackSubtitle' => 'Official announcements, digital services insights, and brand resources.'])
@section('extra_section')
    @php($pressEmail = \App\Support\BrandingConfig::site()['email_support'] ?? '')
    <div class="space-y-4 mt-8">
        @forelse($releases as $rel)
            <div class="bg-white rounded-2xl border border-slate-200 p-6">
                <span class="text-[11px] font-bold text-[#dc2626]">{{ $rel['date'] ?? '' }}</span>
                <h2 class="text-lg font-extrabold text-slate-900 mt-1">{{ $rel['title'] ?? '' }}</h2>
                <p class="text-sm text-slate-600 mt-1">{{ $rel['summary'] ?? '' }}</p>
            </div>
        @empty
            <p class="rounded-2xl border border-slate-200 bg-white p-6 text-sm text-slate-600">{{ \App\Models\Setting::getValue('press.empty_state', '') }} @if($pressEmail) {{ \App\Models\Setting::getValue('press.contact_label', '') }} <a class="font-semibold text-blue-700" href="mailto:{{ $pressEmail }}">{{ $pressEmail }}</a>. @endif</p>
        @endforelse
    </div>
@endsection
