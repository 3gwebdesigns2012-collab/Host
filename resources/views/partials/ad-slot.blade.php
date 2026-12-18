{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $slotName = $slot ?? 'home_hero_below';
    $liveAd = null;
    try {
        if (\Illuminate\Support\Facades\Schema::hasTable('advertisements')) {
            $liveAd = \App\Models\Advertisement::query()->liveForSlot($slotName)->first();
            if ($liveAd && ! app()->runningUnitTests()) {
                $liveAd->increment('impressions');
            }
        }
    } catch (\Throwable) {
        $liveAd = null;
    }
@endphp
@if($liveAd)
    @php
        $scopeClass = match ($liveAd->device_scope) {
            'desktop' => 'hidden md:block',
            'mobile' => 'block md:hidden',
            default => 'block',
        };
        $clickUrl = route('ads.click', $liveAd);
    @endphp
    <div class="w-full {{ $scopeClass }} my-3" data-ad-slot="{{ $slotName }}" data-ad-id="{{ $liveAd->id }}">
        @if(in_array($liveAd->ad_type, ['adsense', 'html'], true) && !empty($liveAd->code_snippet))
            <div class="rounded-2xl border border-slate-200 bg-white p-2 overflow-hidden text-center">
                <div class="text-[9px] uppercase tracking-widest text-slate-400 mb-1">Sponsored</div>
                {!! $liveAd->code_snippet !!}
            </div>
        @elseif($liveAd->ad_type === 'banner' && !empty($liveAd->image_path))
            <a href="{{ $clickUrl }}" @if($liveAd->open_in_new_tab) target="_blank" rel="noopener sponsored" @endif class="block relative rounded-2xl overflow-hidden border border-slate-200 shadow-sm hover:shadow-md transition">
                <img src="{{ $liveAd->image_path }}" alt="{{ $liveAd->headline ?: $liveAd->name }}" class="w-full h-auto max-h-40 object-cover" loading="lazy">
                <span class="absolute top-2 right-2 text-[9px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-slate-900/75 text-white">Sponsored</span>
            </a>
        @else
            <div class="rounded-2xl bg-gradient-to-r from-[#0b1325] via-[#172554] to-[#0b1325] text-white px-5 py-3.5 flex flex-wrap items-center justify-between gap-3 border border-slate-800 shadow-sm">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="px-2 py-0.5 rounded bg-amber-400 text-slate-950 text-[10px] font-black uppercase tracking-wider flex-shrink-0">Featured</span>
                    <p class="text-xs sm:text-sm font-bold text-slate-100 truncate">{{ $liveAd->headline ?: $liveAd->name }}</p>
                </div>
                @if($liveAd->target_url)
                    <a href="{{ $clickUrl }}" @if($liveAd->open_in_new_tab) target="_blank" rel="noopener" @endif class="min-h-[36px] inline-flex items-center px-4 rounded-xl bg-[#dc2626] hover:bg-red-700 text-white text-xs font-extrabold transition flex-shrink-0">
                        {{ $liveAd->cta_text ?: 'Learn More →' }}
                    </a>
                @endif
            </div>
        @endif
    </div>
@endif
