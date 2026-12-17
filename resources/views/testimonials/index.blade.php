@extends('layouts.app')

@section('title', 'Client Feedback — '.\App\Support\BrandingConfig::site()['trade_name'])
@section('meta_description', 'Read verified feedback about Remitova digital services. We publish customer feedback only with permission and never fabricate endorsements.')

@section('content')
<section class="max-w-6xl mx-auto px-4 py-12 sm:py-16">
    <div class="max-w-3xl mx-auto text-center">
        <p class="text-xs font-black uppercase tracking-[0.2em] text-emerald-700">Customer feedback</p>
        <h1 class="mt-3 text-3xl sm:text-5xl font-black text-slate-950">Real experiences. Useful technology.</h1>
        <p class="mt-4 text-base text-slate-600">Feedback is published only when it relates to Remitova software, cloud, hosting, security, support or other digital services and the customer has approved its use.</p>
    </div>

    @if($testimonials->count())
        <div class="mt-10 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($testimonials as $testimonial)
                <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="text-amber-500 tracking-wider" aria-label="{{ min(5, max(0, (int) $testimonial->rating)) }} out of 5 stars">
                        @for($star = 0; $star < min(5, max(0, (int) $testimonial->rating)); $star)★@endfor
                    </div>
                    <blockquote class="mt-4 text-slate-700 leading-relaxed">“{{ $testimonial->quote }}”</blockquote>
                    <div class="mt-5 border-t border-slate-100 pt-4">
                        <p class="font-extrabold text-slate-950">{{ $testimonial->name }}</p>
                        @if($testimonial->role_or_city)<p class="mt-1 text-xs text-slate-500">{{ $testimonial->role_or_city }}</p>@endif
                    </div>
                </article>
            @endforeach
        </div>
        <div class="mt-8">{{ $testimonials->links() }}</div>
    @else
        <div class="mt-10 max-w-2xl mx-auto rounded-2xl border border-dashed border-slate-300 bg-white p-8 sm:p-10 text-center">
            <div class="text-3xl" aria-hidden="true">✦</div>
            <h2 class="mt-3 text-xl font-extrabold text-slate-900">Customer stories are being prepared</h2>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">We are not displaying legacy marketplace reviews as technology endorsements. This page will feature approved feedback from Remitova service customers when available.</p>
            <a href="{{ route('remitova.section', ['section' => 'projects']) }}" class="inline-flex mt-5 rounded-xl bg-slate-950 px-5 py-3 text-sm font-bold text-white hover:bg-slate-800">Discuss a project</a>
        </div>
    @endif
</section>
@endsection
