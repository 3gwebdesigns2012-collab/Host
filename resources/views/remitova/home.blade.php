@extends('layouts.app')
@php
    $sections=$homeSections??[];
    $brand=\App\Support\BrandingConfig::site();
    $heroTitle=$sections['hero_title']??$cmsPage?->title??'Power Your Online Success';
    $heroHighlight=$sections['hero_highlight']??'with Remitova';
    $heroDescription=$sections['hero_description']??$cmsPage?->subtitle??'Reliable web hosting, powerful IT solutions and expert support — all in one place.';
    $activeTenant = app()->bound('tenant') ? app('tenant') : null;
    $isPrimaryTenant = ! $activeTenant || $activeTenant->is_primary;
    $resolvedHomeMeta = \App\Support\SeoMetaResolver::resolveHomeMeta(null, $activeTenant, null, $brand);
    $savedMetaDescription=trim((string) ($cmsPage?->meta_description ?? ''));
    $safeSavedMetaDescription=\App\Support\SeoMetaResolver::sanitizeText($savedMetaDescription, (string) ($brand['trade_name'] ?? ''));
    $homeMetaDescription=trim((string) ($resolvedHomeMeta['description'] ?? ''));
    if ($isPrimaryTenant && empty($resolvedHomeMeta['description_is_custom'])) {
        $homeMetaDescription = $safeSavedMetaDescription ?: ($homeMetaDescription ?: (trim((string) $heroDescription) ?: trim((string) ($brand['about_short'] ?? ''))));
    }
    $savedOgDescription=trim((string) ($cmsPage?->og_description ?? ''));
    $safeOgDescription=\App\Support\SeoMetaResolver::sanitizeText($savedOgDescription, (string) ($brand['trade_name'] ?? ''));
    $homeOgDescription=trim((string) ($resolvedHomeMeta['og_description'] ?? ''));
    if ($isPrimaryTenant && empty($resolvedHomeMeta['description_is_custom'])) {
        $homeOgDescription = $safeOgDescription ?: ($homeOgDescription ?: $homeMetaDescription);
    }
    $rvCategories=[
        ['icon'=>'🖥️','label'=>'Web Hosting','url'=>'/hosting'],
        ['icon'=>'🌐','label'=>'Domains','url'=>'/domains'],
        ['icon'=>'☁️','label'=>'VPS & Cloud','url'=>'/services/hosting'],
        ['icon'=>'🎨','label'=>'Website Design','url'=>'/services/website-development'],
        ['icon'=>'💻','label'=>'Software Development','url'=>'/services/software-development'],
        ['icon'=>'🛠️','label'=>'Managed IT Services','url'=>'/services'],
        ['icon'=>'📈','label'=>'Digital Marketing','url'=>'/services/digital-marketing'],
    ];
    $rvHostingPlans=[
        ['name'=>'Starter','tag'=>'Perfect for personal projects','price'=>'299','popular'=>false,'features'=>['1 Website','10 GB SSD Storage','Free SSL']],
        ['name'=>'Business','tag'=>'Power your business online','price'=>'599','popular'=>true,'features'=>['Unlimited Websites','50 GB SSD Storage','Free Domain']],
        ['name'=>'Pro','tag'=>'For high performance needs','price'=>'999','popular'=>false,'features'=>['Unlimited Websites','100 GB SSD Storage','Free Domain','Priority Support']],
    ];
    $rvWhy=[
        ['icon'=>'⚡','title'=>'Blazing Fast Performance','text'=>'Experience lightning fast speeds.'],
        ['icon'=>'🛡️','title'=>'Enterprise-Grade Security','text'=>'Your data is always protected.'],
        ['icon'=>'🎧','title'=>'24/7 Expert Support','text'=>'Get help anytime, anywhere.'],
        ['icon'=>'💰','title'=>'Affordable Plans','text'=>'Premium services at great prices.'],
        ['icon'=>'🤝','title'=>'Trusted Partner','text'=>'Join thousands of satisfied clients.'],
    ];
    $rvServices=[
        ['icon'=>'🖥️','title'=>'Web Hosting','text'=>'Reliable Website Hosting Solutions','url'=>'/services/hosting'],
        ['icon'=>'🌐','title'=>'Domain Registration','text'=>'Get your perfect domain name','url'=>'/services/domains'],
        ['icon'=>'☁️','title'=>'VPS & Cloud','text'=>'Scalable Cloud Infrastructure','url'=>'/services/hosting'],
        ['icon'=>'🎨','title'=>'Website Design','text'=>'Professional Responsive Websites','url'=>'/services/website-development'],
        ['icon'=>'💻','title'=>'Software Development','text'=>'Custom Software Solutions','url'=>'/services/software-development'],
        ['icon'=>'🛠️','title'=>'Managed IT Services','text'=>'Keep Your Business Secure','url'=>'/services'],
        ['icon'=>'🚀','title'=>'Digital Marketing','text'=>'Grow Your Brand Online','url'=>'/services/digital-marketing'],
        ['icon'=>'📊','title'=>'IT Consulting','text'=>'Expert Technology Consulting','url'=>'/services'],
    ];
    $rvWhmcsFeatures=[
        ['icon'=>'👤','title'=>'Client Login','text'=>'Access your account','url'=>'/clientarea.php'],
        ['icon'=>'🧾','title'=>'View Invoices','text'=>'Check your billing','url'=>'/clientarea.php'],
        ['icon'=>'🎫','title'=>'Support Tickets','text'=>'Get help & advice','url'=>'/index.php?rp=/supporttickets'],
        ['icon'=>'📚','title'=>'Knowledge Base','text'=>'Find guides & tutorials','url'=>'/index.php?rp=/knowledgebase'],
        ['icon'=>'🔗','title'=>'Domain Management','text'=>'Manage your domains','url'=>'/index.php?rp=/clientarea/domains'],
        ['icon'=>'⬆️','title'=>'Order & Upgrade','text'=>'Enhance your service','url'=>'/cart.php'],
    ];
    $rvTestimonials=[
        ['initials'=>'JM','name'=>'James Mwangi','role'=>'Business Owner, Nairobi','quote'=>'Remitova has been our go-to hosting provider. Fast, reliable and excellent support!'],
        ['initials'=>'AW','name'=>'Amina Wanjiku','role'=>'Executive, Kenya','quote'=>'Professional and affordable. Their support team is amazing!'],
        ['initials'=>'DO','name'=>'David Ochieng','role'=>'IT Manager, Mombasa','quote'=>'Top-notch services. Our website has never been faster!'],
    ];
@endphp
@section('title',$cmsPage?->meta_title??'')
@section('meta_description',$homeMetaDescription)
@section('og_title',$cmsPage?->og_title??$cmsPage?->meta_title??'')
@section('og_description',$homeOgDescription)
@section('body_class','bg-slate-50 text-slate-900')
@push('head')
<script type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'Organization','name'=>$brand['trade_name']??'','slogan'=>$brand['tagline']??'','url'=>url('/'),'description'=>$homeMetaDescription],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
@section('content')
<div class="w-full">

    {{-- ============ HERO ============ --}}
    <section class="relative isolate overflow-hidden bg-[#0b1325] text-white">
        <div class="absolute inset-0 bg-cover bg-center opacity-60" style="background-image:url('{{ asset('/images/remitova/hero-server.jpg') }}')" aria-hidden="true"></div>
        <div class="absolute inset-0" aria-hidden="true" style="background:linear-gradient(100deg,#0b1325 8%,rgba(11,19,37,.88) 46%,rgba(11,19,37,.35) 78%,rgba(11,19,37,.6) 100%)"></div>
        <div class="relative z-10 w-full px-5 md:px-10 xl:px-16 py-16 md:py-24">
            <div class="max-w-3xl">
                <h1 class="text-3xl font-black leading-[1.12] tracking-tight md:text-5xl">{{ $heroTitle }}<br><span class="text-[#5ec8f2]">{{ $heroHighlight }}</span></h1>
                <p class="mt-5 max-w-xl text-sm leading-6 text-slate-300 md:text-base">{{ $heroDescription }}</p>
                <div class="mt-6 flex flex-wrap gap-x-6 gap-y-2 text-xs font-bold text-slate-200 md:text-sm">
                    @foreach(($sections['trust_points']??['99.9% Uptime','Free SSL Certificates','24/7 Expert Support']) as $point)
                        <span class="inline-flex items-center gap-2"><span class="flex h-5 w-5 items-center justify-center rounded-full bg-[#15803d] text-[10px] text-white">✓</span>{{ $point }}</span>
                    @endforeach
                </div>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ $sections['primary_cta_url']??'/hosting' }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-lg bg-[#dc2626] px-7 text-sm font-extrabold text-white shadow-lg transition hover:bg-[#b91c1c]">{{ $sections['primary_cta_label']??'Get Started Now' }} <span aria-hidden="true">→</span></a>
                    <a href="{{ $sections['secondary_cta_url']??'/services' }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-lg border border-white/30 bg-white/10 px-7 text-sm font-bold text-white transition hover:bg-white/20"><span aria-hidden="true">▶</span>{{ $sections['secondary_cta_label']??'Explore Services' }}</a>
                </div>
            </div>
        </div>
        <div class="absolute right-[6%] top-[16%] hidden rotate-[-8deg] rounded-xl bg-[#1d4ed8] px-5 py-3 text-center shadow-2xl lg:block">
            <div class="text-sm font-black leading-tight text-white">Your<br>Trusted<br>IT Partner</div>
        </div>
        <div class="absolute bottom-0 left-0 h-1.5 w-full bg-gradient-to-r from-[#0b1325] via-white to-[#15803d]" aria-hidden="true"></div>
    </section>

    {{-- ============ CATEGORY STRIP ============ --}}
    <section class="kad-full relative z-10 -mt-6">
        <div class="mx-auto grid max-w-7xl grid-cols-2 gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xl sm:grid-cols-4 lg:grid-cols-7">
            @foreach($rvCategories as $cat)
                <a href="{{ $cat['url'] }}" class="group flex flex-col items-center gap-2 rounded-xl border border-slate-100 bg-white px-2 py-4 text-center transition hover:-translate-y-0.5 hover:border-blue-200 hover:shadow-md">
                    <span class="flex h-11 w-11 items-center justify-center rounded-lg bg-blue-50 text-xl">{{ $cat['icon'] }}</span>
                    <span class="text-[11px] font-extrabold leading-tight text-slate-800 group-hover:text-[#1d4ed8]">{{ $cat['label'] }}</span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- ============ WHMCS HOSTING PACKAGES ============ --}}
    <section class="kad-full py-14 md:py-20">
        <div class="mx-auto max-w-7xl">
            <div class="mb-8 text-center">
                <span class="inline-block rounded-full bg-[#1d4ed8] px-4 py-1.5 text-[11px] font-black uppercase tracking-wide text-white">WHMCS Hosting Packages Here</span>
                <h2 class="mt-4 text-2xl font-black tracking-tight text-slate-950 md:text-4xl">Choose the Perfect<br>Hosting Plan</h2>
                <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-slate-600">Fast, secure and reliable hosting packages for your website, business or online store.</p>
                <a href="/hosting" class="mt-4 inline-flex items-center gap-1 text-sm font-extrabold text-[#1d4ed8] hover:underline">View All Hosting Plans →</a>
            </div>
            <div class="grid gap-5 md:grid-cols-3">
                @foreach($rvHostingPlans as $plan)
                    <div class="relative flex flex-col rounded-2xl border {{ $plan['popular']?'border-[#1d4ed8] bg-white shadow-2xl ring-2 ring-[#1d4ed8]/30 md:-translate-y-3':'border-slate-200 bg-white shadow-sm' }} p-6">
                        @if($plan['popular'])<span class="absolute -top-3.5 left-1/2 -translate-x-1/2 rounded-full bg-[#1d4ed8] px-5 py-1.5 text-[11px] font-black text-white">Most Popular</span>@endif
                        <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-2xl">🚀</div>
                        <h3 class="mt-4 text-lg font-black text-slate-950">{{ $plan['name'] }}</h3>
                        <p class="mt-1 text-xs text-slate-500">{{ $plan['tag'] }}</p>
                        <div class="mt-4 flex items-baseline gap-1">
                            <span class="text-sm font-bold text-slate-500">KSh</span>
                            <span class="text-4xl font-black tracking-tight text-[#1d4ed8]">{{ $plan['price'] }}</span>
                            <span class="text-sm font-semibold text-slate-500">/mo</span>
                        </div>
                        <ul class="mt-5 space-y-2.5 text-sm text-slate-600">
                            @foreach($plan['features'] as $feature)
                                <li class="flex items-center gap-2"><span class="flex h-4 w-4 items-center justify-center rounded-full bg-[#15803d] text-[9px] text-white">✓</span>{{ $feature }}</li>
                            @endforeach
                        </ul>
                        <a href="/cart.php" class="mt-6 inline-flex min-h-[44px] items-center justify-center rounded-lg {{ $plan['popular']?'bg-[#1d4ed8] hover:bg-blue-800':'bg-[#0b1325] hover:bg-slate-800' }} px-4 text-sm font-extrabold text-white transition">Order Now →</a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============ WHMCS DOMAINS SEARCH ============ --}}
    <section id="domain-search" class="kad-full overflow-hidden bg-[#0b1325] py-14 text-white md:py-16">
        <div class="mx-auto grid max-w-7xl items-center gap-8 lg:grid-cols-[1.1fr_1fr]">
            <div>
                <span class="inline-block rounded-full bg-[#1d4ed8] px-4 py-1.5 text-[11px] font-black uppercase tracking-wide text-white">WHMCS Domains Search Here</span>
                <h2 class="mt-4 text-2xl font-black tracking-tight md:text-3xl">Find and register your ideal<br>domain name today!</h2>
                <p class="mt-3 max-w-md text-sm leading-6 text-slate-300">Search across hundreds of extensions and secure the perfect address for your brand.</p>
                <form method="get" action="/domains" class="mt-6 flex flex-col gap-3 sm:flex-row" id="rv-domain-form">
                    <label class="sr-only" for="rv-sld">Domain name</label>
                    <input id="rv-sld" name="sld" required maxlength="63" pattern="[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?" placeholder="Enter your domain name..." class="min-h-[52px] flex-1 rounded-lg border border-white/20 bg-white px-4 text-sm font-semibold text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#5ec8f2]">
                    <label class="sr-only" for="rv-tld">Extension</label>
                    <select id="rv-tld" name="tld" class="min-h-[52px] rounded-lg border border-white/20 bg-white px-3 text-sm font-bold text-slate-900 focus:outline-none">
                        @foreach(['co.ke','ke','com','net','org','africa','info'] as $tldOption)
                            <option value="{{ $tldOption }}" @selected(($sections['domain_default_tld']??'co.ke')===$tldOption)> .{{ $tldOption }}</option>
                        @endforeach
                    </select>
                    <button class="min-h-[52px] rounded-lg bg-[#dc2626] px-6 text-sm font-extrabold text-white transition hover:bg-[#b91c1c]">Search Domain →</button>
                </form>
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach(['ke','com.ke','net','org','africa','info'] as $chip)
                        <button type="button" data-tld="{{ $chip }}" class="rv-tld-chip rounded-full border border-white/25 bg-white/10 px-3.5 py-1.5 text-[11px] font-bold text-slate-200 transition hover:border-[#5ec8f2] hover:bg-white/20">.{{ $chip }}</button>
                    @endforeach
                </div>
            </div>
            <div class="relative hidden lg:block" aria-hidden="true">
                <div class="absolute inset-0 rounded-full bg-gradient-to-br from-[#1d4ed8]/40 to-[#5ec8f2]/10 blur-2xl"></div>
                <div class="relative mx-auto flex h-64 w-64 items-center justify-center rounded-full border border-white/15 bg-white/5 text-[110px] shadow-[0_0_80px_rgba(94,200,242,.25)]">🌍</div>
            </div>
        </div>
    </section>

    {{-- ============ WHY CHOOSE ============ --}}
    <section class="kad-full py-14 md:py-20">
        <div class="mx-auto max-w-7xl">
            <div class="text-center">
                <h2 class="text-2xl font-black tracking-tight text-slate-950 md:text-4xl">Why Choose Remitova?</h2>
                <p class="mt-3 text-sm text-slate-600">More than a hosting provider — a complete IT partner.</p>
            </div>
            <div class="mt-9 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                @foreach($rvWhy as $why)
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 text-center shadow-sm transition hover:-translate-y-1 hover:shadow-lg">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-2xl">{{ $why['icon'] }}</div>
                        <h3 class="mt-3 text-sm font-black text-slate-950">{{ $why['title'] }}</h3>
                        <p class="mt-1.5 text-xs leading-5 text-slate-500">{{ $why['text'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============ COMPREHENSIVE SERVICES ============ --}}
    <section class="kad-full bg-white py-14 md:py-20">
        <div class="mx-auto max-w-7xl">
            <div class="text-center">
                <span class="inline-block rounded-full bg-[#1d4ed8] px-4 py-1.5 text-[11px] font-black uppercase tracking-wide text-white">Our Comprehensive Services</span>
                <h2 class="mt-4 text-2xl font-black tracking-tight text-slate-950 md:text-4xl">Everything You Need for Digital Success</h2>
                <p class="mt-3 text-sm text-slate-600">From hosting to cloud solutions, we've got you covered.</p>
            </div>
            <div class="mt-9 grid items-start gap-8 lg:grid-cols-[1.6fr_1fr]">
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach($rvServices as $service)
                        <a href="{{ $service['url'] }}" class="group flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-4 transition hover:-translate-y-0.5 hover:border-blue-300 hover:shadow-md">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-xl">{{ $service['icon'] }}</span>
                            <span>
                                <span class="block text-sm font-black text-slate-950 group-hover:text-[#1d4ed8]">{{ $service['title'] }}</span>
                                <span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ $service['text'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
                <div class="relative mx-auto w-full max-w-sm">
                    <img src="{{ asset('/images/remitova/team-portrait.jpg') }}" alt="Remitova IT consultant" loading="lazy" class="w-full rounded-3xl object-cover shadow-xl" style="aspect-ratio:4/5">
                    <div class="absolute -left-3 top-6 rotate-[-6deg] rounded-xl bg-[#1d4ed8] px-4 py-2.5 text-center text-sm font-black leading-tight text-white shadow-lg">Your Vision...<br>Our Technology!</div>
                </div>
            </div>
        </div>
    </section>

    {{-- ============ HOW IT WORKS ============ --}}
    <section class="kad-full py-14 md:py-18">
        <div class="mx-auto max-w-5xl text-center">
            <h2 class="text-2xl font-black tracking-tight text-slate-950 md:text-4xl">How It Works</h2>
            <p class="mt-3 text-sm text-slate-600">Get started in just 3 simple steps</p>
            <div class="mt-10 grid gap-8 md:grid-cols-3">
                @foreach([
                    ['n'=>'1','icon'=>'🛒','title'=>'Choose a Service','text'=>'Pick the plan that suits you.'],
                    ['n'=>'2','icon'=>'💳','title'=>'Make Payment','text'=>'Secure & easy checkout.'],
                    ['n'=>'3','icon'=>'✅','title'=>'Start Using','text'=>'Enjoy our services.'],
                ] as $step)
                    <div class="relative flex flex-col items-center">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-[#1d4ed8] text-lg font-black text-white">{{ $step['n'] }}</div>
                        <div class="mt-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-2xl">{{ $step['icon'] }}</div>
                        <h3 class="mt-3 text-base font-black text-slate-950">{{ $step['title'] }}</h3>
                        <p class="mt-1.5 text-xs text-slate-500">{{ $step['text'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============ EXPLORE WHMCS FEATURES ============ --}}
    <section class="kad-full overflow-hidden rounded-3xl bg-gradient-to-r from-[#0b1325] to-[#123055] py-12 text-white md:py-14">
        <div class="mx-auto grid max-w-7xl items-center gap-8 lg:grid-cols-[1fr_1.4fr_auto]">
            <div>
                <h2 class="text-xl font-black leading-snug md:text-2xl">Explore WHMCS<br>Features on Our Website</h2>
                <p class="mt-3 text-xs leading-5 text-slate-300">Manage your hosting, domains and billing with ease using WHMCS.</p>
                <a href="/clientarea.php" class="mt-5 inline-flex min-h-[44px] items-center gap-2 rounded-lg bg-[#1d4ed8] px-5 text-sm font-extrabold text-white transition hover:bg-blue-700">Go to Client Area →</a>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                @foreach($rvWhmcsFeatures as $feature)
                    <a href="{{ $feature['url'] }}" class="rounded-xl border border-white/10 bg-white/5 p-3.5 transition hover:bg-white/10">
                        <span class="text-lg">{{ $feature['icon'] }}</span>
                        <span class="mt-1.5 block text-xs font-black">{{ $feature['title'] }}</span>
                        <span class="mt-0.5 block text-[10px] leading-4 text-slate-400">{{ $feature['text'] }}</span>
                    </a>
                @endforeach
            </div>
            <div class="hidden items-center justify-center rounded-2xl border border-white/15 bg-white/10 px-8 py-10 lg:flex">
                <span class="text-3xl font-black tracking-tight text-white">WHM<span class="text-[#5ec8f2]">CS</span></span>
            </div>
        </div>
    </section>

    {{-- ============ TESTIMONIALS ============ --}}
    <section class="kad-full py-14 md:py-18">
        <div class="mx-auto max-w-7xl text-center">
            <h2 class="text-2xl font-black tracking-tight text-slate-950 md:text-4xl">What Our Clients Say</h2>
            <p class="mt-3 text-sm text-slate-600">Trusted by individuals, businesses and organizations worldwide.</p>
            <div class="mt-9 grid gap-5 md:grid-cols-3">
                @foreach($rvTestimonials as $t)
                    <figure class="rounded-2xl border border-slate-200 bg-white p-6 text-left shadow-sm">
                        <div class="flex items-center gap-3">
                            <span class="flex h-12 w-12 items-center justify-center rounded-full bg-[#0b1325] text-sm font-black text-white">{{ $t['initials'] }}</span>
                            <figcaption>
                                <div class="text-sm font-black text-slate-950">{{ $t['name'] }}</div>
                                <div class="text-[11px] text-slate-500">{{ $t['role'] }}</div>
                            </figcaption>
                        </div>
                        <blockquote class="mt-4 text-sm italic leading-6 text-slate-600">"{{ $t['quote'] }}"</blockquote>
                        <div class="mt-3 text-sm tracking-widest text-amber-400">★★★★★</div>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============ CLOSING CTA ============ --}}
    <section class="kad-full pb-16">
        <div class="mx-auto flex max-w-7xl flex-col items-start justify-between gap-5 rounded-2xl bg-[#0b1325] p-7 text-white md:flex-row md:items-center md:p-9">
            <div>
                <h2 class="text-xl font-black md:text-2xl">{{ $sections['closing_title']??'Ready to Transform Your Online Presence?' }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ $sections['closing_description']??'Join thousands of satisfied customers and get started today with Remitova.' }}</p>
            </div>
            <a href="{{ $sections['closing_cta_url']??'/hosting' }}" class="inline-flex min-h-[48px] shrink-0 items-center gap-2 rounded-lg bg-[#dc2626] px-7 text-sm font-extrabold text-white transition hover:bg-[#b91c1c]">{{ $sections['closing_cta_label']??'Get Started Now' }} <span>→</span></a>
        </div>
    </section>

</div>
@push('head')
<script>
document.addEventListener('click', function (e) {
    var chip = e.target.closest('.rv-tld-chip');
    if (!chip) return;
    var sel = document.getElementById('rv-tld');
    if (sel) sel.value = chip.getAttribute('data-tld');
});
</script>
@endpush
@endsection
