@php
    /** Shared public-site footer. Brand, logo, contacts and social links come from the admin settings ($site). */
    $brand = $site['brand'] ?? ['name' => 'RemitOva', 'tagline' => '', 'logo_url' => '/assets/remitova-logo.svg', 'legal_name' => 'RemitOva', 'wordmark' => ['before' => 'Remit', 'accent' => 'Ova', 'after' => '']];
    $contact = $site['contact'] ?? [];
    $mark = $brand['wordmark'];
    $phone = trim((string)($contact['phone'] ?? '')); $email = trim((string)($contact['email'] ?? '')); $address = trim((string)($contact['address'] ?? ''));
    $socials = array_filter([$contact['facebook'] ?? '', $contact['x'] ?? '', $contact['instagram'] ?? '', $contact['linkedin'] ?? '']);
    $whatsappNumber = trim((string)($contact['whatsapp'] ?? ''));
    $whatsappDigits = preg_replace('/\D/', '', $whatsappNumber) ?? '';
    if (strlen($whatsappDigits) < 9 || strlen($whatsappDigits) > 15) {
        // Older or partially completed contact settings may have a phone but no WhatsApp value.
        // Keep the floating chat link available using the published business number in that case.
        $whatsappNumber = trim((string)($contact['phone'] ?? ''));
        $whatsappDigits = preg_replace('/[^0-9]/', '', $whatsappNumber) ?? '';
    }
    $whatsappUrl = strlen($whatsappDigits) >= 9 && strlen($whatsappDigits) <= 15
        ? \App\Support\SiteContent::whatsapp($whatsappNumber, 'Hello '.($brand['name'] ?? 'RemitOva'))
        : '';
    $publicBodyCode = \App\Support\ExternalCodePolicy::inlineCode('body_js');
@endphp
  <footer class="site-footer"><div class="footer-main"><div><a class="wordmark light" href="/isp/">@if(!empty($brand['logo_path']))<img class="brand-logo" src="{{ $brand['logo_url'] }}" alt="{{ $brand['name'] }}">@else<span class="wifi-mark"><img src="{{ $brand['logo_url'] }}" alt="" width="30" height="30"></span><span>{{ $mark['before'] }}<b>{{ $mark['accent'] }}</b>{{ $mark['after'] }}<small>{{ $brand['tagline'] }}</small></span>@endif</a><p>{{ $brand['footer_tagline'] ?? '' }}</p>@if($socials)<div class="social large">@if(!empty($contact['facebook']))<a href="{{ $contact['facebook'] }}" aria-label="Facebook">f</a>@endif @if(!empty($contact['x']))<a href="{{ $contact['x'] }}" aria-label="X">𝕏</a>@endif @if(!empty($contact['instagram']))<a href="{{ $contact['instagram'] }}" aria-label="Instagram">◎</a>@endif @if(!empty($contact['linkedin']))<a href="{{ $contact['linkedin'] }}" aria-label="LinkedIn">in</a>@endif</div>@endif</div><div><h3>Quick Links</h3><a href="/isp/">Home</a><a href="/isp/services">Services</a><a href="/isp/packages">Billing packages</a><a href="/isp/shop">Shop routers &amp; accessories</a><a href="/isp/billing">Billing</a><a href="/isp/blog">Blog</a><a href="/isp/sitemap">Sitemap</a>@foreach($publicPages ?? [] as $publicPage)<a href="/{{ $publicPage['slug'] }}">{{ $publicPage['label'] }}</a>@endforeach<a href="/isp/client/dashboard">Customer Portal</a></div><div><h3>Support</h3><a href="/isp/support">Help Center</a><a href="/isp/support#faq">FAQs</a><a href="/isp/contact">Contact Us</a><a href="/isp/terms">Terms of Service</a><a href="/isp/privacy">Privacy Policy</a></div><div><h3>Contact Us</h3>@if($phone !== '')<p>☎ {{ $phone }}</p>@endif @if($email !== '')<p>✉ {{ $email }}</p>@endif @if($address !== '')<p>⌖ {{ $address }}</p>@endif</div></div><div class="copyright">© {{ date('Y') }} {{ $brand['legal_name'] ?: $brand['name'] }}. All rights reserved. <span>Hotspot billing · WLAN billing · Payments</span></div></footer>
@if($whatsappUrl !== '')<a class="whatsapp-float" href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" aria-label="Chat with {{ $brand['name'] }} on WhatsApp"><span class="whatsapp-icon" aria-hidden="true">☎</span><span>Chat on WhatsApp</span></a>@endif
@if(trim($publicBodyCode) !== '')<script nonce="{{ request()->attributes->get('csp_nonce') }}">{!! $publicBodyCode !!}</script>@endif
