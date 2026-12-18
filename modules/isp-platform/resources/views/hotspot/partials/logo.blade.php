@php
    /** Brand band: the reseller's banner photo when one is set, the logo (or a Wi-Fi mark), the name in two tones
        (first word dark, the rest in the brand colour) and the tagline with accent dots — all centred. */
    $hsName = trim((string) ($brand['business_name'] ?? ''));
    $hsWords = $hsName === '' ? [''] : (preg_split('/\s+/', $hsName, 2) ?: [$hsName]);
    $hsTagline = trim((string) ($brand['tagline'] ?? ''));
    $hsTagParts = $hsTagline === '' ? [] : (preg_split('/\s*[·•|]\s*/u', $hsTagline) ?: [$hsTagline]);
@endphp
@if(!empty($brand['banner_url']))<img class="hs-banner" src="{{ $brand['banner_url'] }}" alt="" aria-hidden="true"><span class="hs-banner-scrim" aria-hidden="true"></span>@endif
<a class="hs-logo" href="/isp/">@if(!empty($brand['logo_url']))<img src="{{ $brand['logo_url'] }}" alt="{{ $brand['business_name'] }} logo">@else<span class="hs-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M2.6 9.4a14.5 14.5 0 0 1 18.8 0"/><path d="M6.2 13.2a9.4 9.4 0 0 1 11.6 0"/><path d="M9.6 16.8a4.6 4.6 0 0 1 4.8 0"/><circle cx="12" cy="19.6" r="1.4" fill="currentColor" stroke="none"/></svg></span>@endif<span class="hs-name"><b>{{ $hsWords[0] }}</b>@if(!empty($hsWords[1]))<i>{{ $hsWords[1] }}</i>@endif</span>@if($hsTagParts)<small class="hs-tagline">@foreach($hsTagParts as $i => $part)@if($i)<i aria-hidden="true">•</i>@endif{{ $part }}@endforeach</small>@endif</a>
