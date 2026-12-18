{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')

@section('title', $activeType ? \Illuminate\Support\Str::limit($activeType->name.' '.\App\Support\BrandingConfig::site()['country_name'].' | '.\App\Support\BrandingConfig::site()['trade_name'], 60, '') : (\App\Support\SeoMetaResolver::pageTitle($seo ?? \App\Support\SeoMetaResolver::forCurrentRoute()) ?? ('Verified IT & Digital Specialists | '.\App\Support\BrandingConfig::site()['trade_name'])))

@section('content')
<div class="bg-slate-50 min-h-[75vh] py-10">
    <div class="kad-full space-y-8">
        <div class="bg-[#0b1325] text-white rounded-3xl p-6 sm:p-10 flex flex-wrap items-center justify-between gap-6 shadow-xl">
            <div class="max-w-2xl">
                <span class="inline-block px-3 py-1 rounded-full bg-amber-400/20 text-amber-300 border border-amber-400/30 text-[11px] font-black uppercase tracking-wider">💻 Verified IT & Digital Service Specialists</span>
                <h1 class="text-3xl sm:text-4xl font-black mt-3">
                    {{ $activeType ? $activeType->icon.' '.$activeType->name : 'Find Verified IT & Digital Specialists' }}
                </h1>
                <p class="text-sm text-slate-300 mt-2">
                    {{ $activeType ? $activeType->tagline : 'Discover technology specialists with verified profiles, QR business cards, downloadable vCards, portfolio histories and merit-based trust badges.' }}
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                @auth
                    <a href="{{ route('professional.wizard') }}" class="min-h-[46px] inline-flex items-center px-6 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-sm shadow-lg">Build My IT Professional Profile →</a>
                @else
                    <a href="{{ route('register') }}" class="min-h-[46px] inline-flex items-center px-6 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white font-extrabold text-sm shadow-lg">Join as a Professional →</a>
                @endauth
            </div>
        </div>

        {{-- 10 Portal Type Selector Grid --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
            @foreach($portalTypes as $pt)
                <a href="{{ route('professionals.by-type', $pt->slug) }}"
                   class="p-3.5 rounded-2xl border transition {{ $activeType && $activeType->id === $pt->id ? 'bg-[#0b1325] text-white border-[#0b1325] shadow-md' : 'bg-white border-slate-200 hover:border-red-400 text-slate-900' }}">
                    <div class="text-2xl">{{ $pt->icon }}</div>
                    <div class="font-extrabold text-xs mt-1.5">{{ $pt->name }}</div>
                    <div class="text-[10px] {{ $activeType && $activeType->id === $pt->id ? 'text-slate-300' : 'text-slate-500' }} line-clamp-2 mt-0.5">{{ $pt->tagline }}</div>
                </a>
            @endforeach
        </div>

        {{-- Search & Filter --}}
        <form method="GET" action="{{ $activeType ? route('professionals.by-type', $activeType->slug) : route('professionals.index') }}" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 text-xs">
            <input type="text" name="q" value="{{ $q }}" placeholder="Search by name, skill, company, or location..." class="flex-1 min-w-[200px] px-4 py-2.5 rounded-xl border border-slate-300">
            <input type="text" name="county" value="{{ $county }}" placeholder="Region or county" class="w-48 px-4 py-2.5 rounded-xl border border-slate-300">
            <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#0b1325] text-white font-extrabold">Filter</button>
            @if($activeType || $q || $county)
                <a href="{{ route('professionals.index') }}" class="px-4 py-2.5 rounded-xl border border-slate-300 font-bold text-slate-600">Reset</a>
            @endif
        </form>

        {{-- Profiles Grid --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($profiles as $pro)
                @php $tier = $pro->badgeTier(); @endphp
                <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm hover:shadow-md transition flex flex-col justify-between gap-4">
                    <div>
                        <div class="flex items-start gap-3.5">
                            @if($pro->photo_path)
                                <img src="{{ $pro->photo_path }}" alt="{{ $pro->full_name }}" class="w-14 h-14 rounded-2xl object-cover border kad-no-wm">
                            @else
                                <div class="w-14 h-14 rounded-2xl bg-[#0b1325] text-white flex items-center justify-center font-black text-lg flex-shrink-0">{{ strtoupper(substr($pro->full_name, 0, 2)) }}</div>
                            @endif
                            <div class="min-w-0">
                                <a href="{{ route('professionals.show', $pro->slug) }}" class="font-black text-slate-900 hover:text-[#dc2626] block truncate">{{ $pro->full_name }}</a>
                                <div class="text-xs text-slate-600 truncate">{{ $pro->headline ?: $pro->portalType?->name }}</div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1.5 text-[10px] font-extrabold">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700">{{ $pro->portalType?->icon }} {{ $pro->portalType?->name }}</span>
                                    @if(! $pro->isPubliclyVisible())<span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900">🔒 Private (Owner/Admin)</span>@endif
                                    @if($pro->kyc_status === 'verified')<span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">✓ KYC Verified</span>@endif
                                    @if($tier)<span class="px-2 py-0.5 rounded text-white" style="background:{{ $tier->color_hex }}">{{ $tier->icon }} {{ $tier->name }}</span>@endif
                                </div>
                            </div>
                        </div>
                        <p class="text-xs text-slate-600 mt-3 line-clamp-2">{{ $pro->summary }}</p>
                    </div>
                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                        <span class="text-slate-500 font-semibold">📍 {{ $pro->county }} · {{ number_format($pro->points) }} pts</span>
                        <div class="flex gap-2">
                            <a href="{{ route('professionals.show', $pro->slug) }}" class="px-3 py-1.5 rounded-lg bg-[#0b1325] text-white font-bold">Profile</a>
                            <a href="{{ route('professionals.cv.pdf', $pro->slug) }}" target="_blank" class="px-3 py-1.5 rounded-lg border border-slate-300 font-bold text-slate-700">CV PDF</a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-3">
                    <div class="text-3xl">🧰</div>
                    <h3 class="font-black text-slate-900">No published profiles in this portal yet</h3>
                    <p class="text-xs text-slate-600">Be among the first listed specialists. Create your IT profile to share your expertise, project history and verified contact card.</p>
                    <a href="{{ auth()->check() ? route('professional.wizard') : route('register') }}" class="inline-flex items-center px-5 py-2.5 rounded-xl bg-[#dc2626] text-white font-extrabold text-xs">Create Professional Profile →</a>
                </div>
            @endforelse
        </div>
        <div>{{ $profiles->links() }}</div>

        {{-- Trust Badge Tiers Legend --}}
        <div class="bg-white rounded-3xl border border-slate-200 p-6">
            <h2 class="text-sm font-black uppercase tracking-wider text-slate-700 mb-3">🏆 Trust Points &amp; Merit Badge Tiers</h2>
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs">
                @foreach($tiers as $t)
                    <div class="p-3 rounded-2xl border border-slate-200 bg-slate-50">
                        <div class="font-black" style="color:{{ $t->color_hex }}">{{ $t->icon }} {{ $t->name }}</div>
                        <div class="text-[11px] font-bold text-slate-700 mt-0.5">{{ number_format($t->min_points) }}+ pts</div>
                        <p class="text-[10px] text-slate-500 mt-1">{{ $t->perks }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
