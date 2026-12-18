{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('partials.cms-page', ['page' => $page, 'fallbackTitle' => 'Our Partners', 'fallbackSubtitle' => 'Technology providers, digital agencies, infrastructure partners, and regional specialists extending Remitova services.'])
@section('extra_section')
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-8">
        @foreach($partnerGroups as $group => $items)
            <div class="bg-white rounded-2xl border border-slate-200 p-6">
                <h2 class="text-base font-extrabold text-slate-900 mb-3">{{ $group }}</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach($items as $name)
                        <span class="px-3 py-1.5 rounded-xl bg-slate-50 border text-xs font-bold text-slate-700">{{ is_array($name) ? ($name['name'] ?? '') : $name }}</span>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@endsection
