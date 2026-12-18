@php
    $siteCode = (array)($site['external_code'] ?? []);
    $measurementId = \App\Support\ExternalCodePolicy::analyticsId();
    $headCode = \App\Support\ExternalCodePolicy::inlineCode('head_js');
@endphp
@if($measurementId !== '')
<script async src="https://www.googletagmanager.com/gtag/js?id={{ rawurlencode($measurementId) }}" nonce="{{ request()->attributes->get('csp_nonce') }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config',@json($measurementId));</script>
@endif
@foreach(\App\Support\ExternalCodePolicy::scriptUrls() as $scriptUrl)
<script async src="{{ $scriptUrl }}" nonce="{{ request()->attributes->get('csp_nonce') }}"></script>
@endforeach
@if(trim($headCode) !== '')<script nonce="{{ request()->attributes->get('csp_nonce') }}">{!! $headCode !!}</script>@endif
