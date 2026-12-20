@php
    $remitovaBrand=\App\Support\BrandingConfig::site();
    $remitovaUser=auth()->user();
    $remitovaHeaderItems=\App\Models\NavigationMenuItem::forLocation('header',$remitovaUser);
    $remitovaSocials=collect($remitovaBrand['socials']??[])->filter();
@endphp
<header class="w-full bg-[#0b1325] text-white text-[11px] py-2 border-b border-slate-800 no-print">
    <div class="w-full px-4 md:px-8 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-slate-300">
            @if(!empty($remitovaBrand['email_primary']))<a href="mailto:{{ $remitovaBrand['email_primary'] }}" class="hover:text-white">✉ {{ $remitovaBrand['email_primary'] }}</a>@endif
            @if(!empty($remitovaBrand['phone_primary']))<a href="tel:{{ $remitovaBrand['phone_tel'] }}" class="hover:text-white">📞 {{ $remitovaBrand['phone_primary'] }}</a>@endif
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <a href="/index.php?rp=/supporttickets" class="hidden font-bold text-slate-300 hover:text-white sm:inline">Helpdesk</a>
            <a href="/index.php?rp=/knowledgebase" class="hidden font-bold text-slate-300 hover:text-white sm:inline">Knowledge Base</a>
            <a href="/contact" class="hidden font-bold text-slate-300 hover:text-white sm:inline">Live Chat</a>
            @if($remitovaSocials->isNotEmpty())
                <nav aria-label="Social channels" class="hidden items-center gap-2 border-l border-slate-700 pl-4 md:flex">
                    @foreach($remitovaSocials as $network=>$url)
                        @if($url && in_array(parse_url((string)$url, PHP_URL_SCHEME), ['http','https'], true))
                            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="text-slate-400 hover:text-white" aria-label="{{ $network }}"><span class="text-[13px] capitalize">{{ mb_substr($network,0,1) }}</span></a>
                        @endif
                    @endforeach
                </nav>
            @endif
            <span class="hidden border-l border-slate-700 pl-4 sm:inline">@auth<a href="{{ $remitovaUser->isAdmin()?'/admin/remitova':'/portal' }}" class="font-bold text-amber-200 hover:text-white">{{ $remitovaUser->isAdmin()?'Operations':'My workspace' }}</a><form method="POST" action="{{ route('logout') }}" class="inline">@csrf<button class="ml-3 text-slate-300 hover:text-white">Sign out</button></form>@else<a href="{{ route('login') }}" class="hover:text-white">Sign in</a><a href="{{ route('register') }}" class="ml-3 rounded-md bg-white/10 px-3 py-1 font-bold text-white hover:bg-white/20">Create account</a>@endauth</span>
        </div>
    </div>
</header>
<nav class="sticky top-0 z-40 w-full border-b border-slate-200 bg-white/95 shadow-sm backdrop-blur no-print" aria-label="Main navigation">
    <div class="w-full px-3 md:px-6 lg:px-8 py-2 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3"><button type="button" @click="mobileOpen=!mobileOpen" class="lg:hidden kad-tap-icon rounded-lg border border-slate-200 text-slate-700" aria-label="Open navigation"><svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg></button><a href="/" class="inline-flex min-h-11 items-center">@include('partials.logo',['variant'=>'light'])</a></div>
        <div class="hidden min-w-0 flex-1 items-center justify-center gap-1 overflow-x-auto text-[12px] font-extrabold text-slate-700 lg:flex [scrollbar-width:none] [&amp;::-webkit-scrollbar]:hidden">@forelse($remitovaHeaderItems as $item)<a href="{{ $item->resolvedUrl() }}" class="rounded-lg px-3 py-2 hover:bg-slate-50 hover:text-[#dc2626]">{{ $item->label }}</a>@empty<a href="/" class="rounded-lg px-3 py-2 hover:bg-slate-50 hover:text-[#dc2626]">Home</a><a href="/hosting" class="rounded-lg px-3 py-2 hover:bg-slate-50 hover:text-[#dc2626]">Hosting</a><a href="/domains" class="rounded-lg px-3 py-2 hover:bg-slate-50 hover:text-[#dc2626]">Domains</a><a href="/services" class="rounded-lg px-3 py-2 hover:bg-slate-50 hover:text-[#dc2626]">IT Solutions</a><a href="/about" class="rounded-lg px-3 py-2 hover:bg-slate-50 hover:text-[#dc2626]">About</a><a href="/contact" class="rounded-lg px-3 py-2 hover:bg-slate-50 hover:text-[#dc2626]">Support</a><a href="/contact" class="rounded-lg px-3 py-2 hover:bg-slate-50 hover:text-[#dc2626]">Contact</a>@endforelse</div>
        <div class="flex items-center gap-2"><a href="/clientarea.php" class="inline-flex min-h-10 items-center rounded-lg bg-[#1d4ed8] px-4 text-xs font-extrabold text-white transition hover:bg-blue-700">Client Login</a></div>
    </div>
</nav>
@foreach(['success'=>'bg-emerald-50 border-emerald-200 text-emerald-800','error'=>'bg-red-50 border-red-200 text-red-800','warning'=>'bg-amber-50 border-amber-200 text-amber-900','info'=>'bg-sky-50 border-sky-200 text-sky-900'] as $key=>$classes)@if(session($key))<div class="w-full px-4 md:px-8 mt-3"><div class="{{ $classes }} border px-4 py-3 rounded-xl text-sm font-semibold">{{ session($key) }}</div></div>@endif @endforeach
