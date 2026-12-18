{{-- Remitova's compact digital-services contact widget. --}}
@php
    $brandSite = \App\Support\BrandingConfig::site();
    $contactUrl = route('contact');
    $projectUrl = url('/projects');
    $waDigits = preg_replace('/\\D+/', '', (string) ($brandSite['whatsapp_digits'] ?? ''));
    $waText = rawurlencode("Hello {$brandSite['trade_name']}, I would like to discuss software, cloud, cybersecurity or managed IT services.");
    $waUrl = $waDigits !== '' ? "https://wa.me/{$waDigits}?text={$waText}" : $contactUrl;
@endphp

<div x-data="{ open: false }" class="no-print fixed bottom-5 right-5 z-50">
    <div x-show="open" x-cloak x-transition class="mb-3 w-[min(92vw,340px)] rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-extrabold text-slate-950">Talk to Remitova</h2>
                <p class="mt-1 text-xs leading-5 text-slate-600">Tell us about your software, hosting, cloud, security or IT-support needs. Our team will help you plan next steps.</p>
            </div>
            <button type="button" @click="open = false" class="rounded-md px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Close contact panel">×</button>
        </div>
        <div class="mt-4 grid gap-2">
            <a href="{{ $projectUrl }}" class="rounded-lg bg-[#0b1325] px-4 py-3 text-center text-xs font-bold text-white hover:bg-slate-800">Describe a project</a>
            <a href="{{ $waUrl }}" class="rounded-lg bg-emerald-700 px-4 py-3 text-center text-xs font-bold text-white hover:bg-emerald-800">Contact us on WhatsApp</a>
            <a href="{{ $contactUrl }}" class="rounded-lg border border-slate-200 px-4 py-3 text-center text-xs font-bold text-slate-700 hover:bg-slate-50">Other contact options</a>
        </div>
    </div>
    <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-label="Contact Remitova about digital services" class="flex min-h-12 items-center gap-2 rounded-full bg-[#0b1325] px-5 text-xs font-extrabold text-white shadow-xl hover:bg-slate-800">
        <span aria-hidden="true">✦</span><span>Talk to Remitova</span>
    </button>
</div>
