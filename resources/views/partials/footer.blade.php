@php
    $footerBrand=\App\Support\BrandingConfig::site();
    $footerItems=\App\Models\NavigationMenuItem::forLocation('footer',auth()->user());
    $footerGroups=$footerItems->groupBy('group_label');
    // TLD-aware decorative wave: Kenya-flag colours on .co.ke hosts, brand colours elsewhere.
    // Admin override: brand.footer_wave = 'kenya' | 'general' | '' (auto).
    $waveMode=(string)\App\Models\Setting::getValue('brand.footer_wave','');
    $waveHost=strtolower((string)(parse_url((string)config('app.url'),PHP_URL_HOST)?:request()->getHost()));
    $waveCountry=strtolower((string)($footerBrand['country_name']??''));
    $waveIsKenya=$waveMode==='kenya'||($waveMode!==''?false:(str_ends_with($waveHost,'.co.ke')||str_contains($waveHost,'.ke.')||str_contains($waveHost,'kenya')||str_contains($waveCountry,'kenya')));
    // Five parallel sine ribbons (same amplitude/phase) flow left→right across the full width.
    $waveTop=function(int $y):string{return 'M0,'.$y.' q180,-22 360,0 t360,0 t360,0 t360,0';};
    $waveBottom=function(int $y):string{return 'q-180,22 -360,0 t-360,0 t-360,0 t-360,0';};
    $waveRibbon=function(int $top,int $bottom)use($waveTop,$waveBottom):string{
        return $waveTop($top).' L1440,'.$bottom.' '.$waveBottom($bottom).' Z';
    };
    $waveBands=$waveIsKenya
        ? [[16,28,'#000000'],[28,34,'#ffffff'],[34,46,'#bb0000'],[46,52,'#ffffff'],[52,64,'#006600']]
        : [[16,28,'#211d4c'],[28,34,'#ffffff'],[34,46,'#08b7b9'],[46,52,'#ffffff'],[52,64,'#b5d63d']];
@endphp
<footer class="w-full bg-[#0b1325] text-slate-300 no-print">
    {{-- Decorative wave header — Kenya flag colours when served from .co.ke, brand colours otherwise --}}
    <div class="kad-full" aria-hidden="true">
        <svg class="block h-12 w-full md:h-16" viewBox="0 0 1440 64" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" role="presentation">
            <rect width="1440" height="64" fill="#0b1325"/>
            @foreach($waveBands as [$waveTopY,$waveBottomY,$waveColour])
                <path d="{{ $waveRibbon($waveTopY,$waveBottomY) }}" fill="{{ $waveColour }}"/>
            @endforeach
        </svg>
    </div>
    {{-- Row 1 — brand + link directory (Company + four service groups) --}}
    <div class="kad-full pt-10 md:pt-14 pb-8"><div class="mx-auto grid max-w-7xl gap-8 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <div><a href="/" class="inline-flex items-center">@include('partials.logo',['variant'=>'dark'])</a><p class="mt-4 max-w-xs text-xs leading-5 text-slate-400">{{ $footerBrand['about_short'] }}</p><div class="mt-4 text-[10px] font-bold uppercase tracking-[.15em] text-emerald-300">{{ $footerBrand['tagline'] }}</div>@if(collect($footerBrand['socials']??[])->filter()->isNotEmpty())<nav aria-label="Social channels" class="mt-4 flex flex-wrap gap-3 text-xs">@foreach(($footerBrand['socials']??[]) as $network=>$url)@if($url && in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true))<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="capitalize hover:text-white">{{ $network }}</a>@endif @endforeach</nav>@endif</div>
        @foreach($footerGroups as $group=>$items)
            <div><h3 class="text-xs font-extrabold uppercase tracking-wide text-white">{{ $group?:'Explore' }}</h3><div class="mt-4 grid gap-2 text-xs">@foreach($items as $item)<a href="{{ $item->resolvedUrl() }}" class="hover:text-white">{{ $item->label }}</a>@endforeach</div></div>
        @endforeach
    </div></div>
    {{-- Row 2 — contact strip --}}
    <div class="kad-full border-t border-white/10 py-4"><div class="mx-auto max-w-7xl flex flex-wrap items-center justify-between gap-x-6 gap-y-2 text-xs">@if($footerBrand['phone_primary'] || $footerBrand['email_primary'])<div class="flex flex-wrap gap-x-5 gap-y-2">@if($footerBrand['phone_primary'])<a href="tel:{{ $footerBrand['phone_tel'] }}" class="hover:text-white">📞 {{ $footerBrand['phone_primary'] }}</a>@endif @if($footerBrand['email_primary'])<a href="mailto:{{ $footerBrand['email_primary'] }}" class="hover:text-white">✉️ {{ $footerBrand['email_primary'] }}</a>@endif</div>@endif @if(!empty($footerBrand['physical_address']))<span class="text-slate-400">📍 {{ $footerBrand['physical_address'] }}</span>@endif <span class="text-slate-400">{{ $footerBrand['country_name'] }}{{ $footerBrand['country_name'] && $footerBrand['currency_code'] ? ' · ' : '' }}{{ $footerBrand['currency_code'] }}</span><span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/30 bg-emerald-400/10 px-3 py-1 text-[11px] font-extrabold text-emerald-300">🕑 24/7 Support</span></div></div>
    {{-- Row 3 — explore strip --}}
    <div class="kad-full border-t border-white/10 py-4"><div class="mx-auto max-w-7xl"><h3 class="text-xs font-extrabold uppercase tracking-wide text-white">Explore</h3><div class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs"><a href="/services" class="hover:text-white">Services</a><a href="/packages" class="hover:text-white">Packages</a><a href="/projects" class="hover:text-white">Projects</a><a href="/how-it-works" class="hover:text-white">How it works</a><a href="/why-choose-us" class="hover:text-white">Why choose us</a><a href="/contact" class="hover:text-white">Contact</a></div></div></div>
    {{-- Row 4 — legal strip --}}
    <div class="kad-full border-t border-white/10 py-4"><div class="mx-auto max-w-7xl"><h3 class="text-xs font-extrabold uppercase tracking-wide text-white">Legal</h3><div class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-xs"><a href="/terms-of-service" class="hover:text-white">Terms of Service</a><a href="/privacy-policy" class="hover:text-white">Privacy Policy</a><a href="/refund-policy" class="hover:text-white">Refund Policy</a><a href="/disclaimer" class="hover:text-white">Disclaimer</a><a href="/page/data-protection" class="hover:text-white">Data Protection</a><a href="/sitemap" class="hover:text-white">Sitemap</a></div></div></div>
    {{-- Row 5 — copyright bar --}}
    <div class="kad-full border-t border-white/10 pt-5 pb-6 text-[10px] text-slate-500"><div class="mx-auto max-w-7xl"><div class="flex flex-col justify-between gap-2 sm:flex-row"><span>@if($footerBrand['footer_copyright']){{ $footerBrand['footer_copyright'] }}@endif @if($footerBrand['company_legal_name']){{ $footerBrand['footer_copyright']?' · ':'' }}{{ $footerBrand['company_legal_name'] }}@endif @if(!empty($footerBrand['registration_number'])) · Reg. No: {{ $footerBrand['registration_number'] }}@endif</span><span>{{ $footerBrand['country_name'] }}@if($footerBrand['country_name'] && $footerBrand['currency_code']) · @endif{{ $footerBrand['currency_code'] }}@if(!empty($footerBrand['tagline'])) <span class="text-slate-400">|</span> <span class="font-bold text-slate-400">{{ $footerBrand['tagline'] }}</span>@endif</span></div>@if(!empty($footerBrand['footer_row2_text']))<p class="mt-3">{{ $footerBrand['footer_row2_text'] }}</p>@endif</div></div>
</footer>
