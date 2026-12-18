{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $branding = $tenant->branding;
    $primary = $branding?->primary_color ?: '#0b1325';
    $accent = $branding?->accent_color ?: '#dc2626';
    $brandName = $branding?->brand_name ?: $tenant->name;
    $status = $tenant->status;
    $headline = match ($status) {
        'coming_soon' => "{$brandName} is Launching Soon!",
        'maintenance' => 'Scheduled Maintenance in Progress',
        'suspended' => 'Service Workspace Temporarily Suspended',
        default => 'Service Workspace Currently Offline',
    };
    $body = match ($status) {
        'coming_soon' => "We are preparing Remitova digital services for {$tenant->country_name}, with local currency pricing ({$tenant->default_currency}) and regional support. Check back shortly!",
        'maintenance' => "We are upgrading {$brandName} to serve you better. Our team will restore service shortly.",
        'suspended' => "Access to {$brandName} has been temporarily paused by the network administrator.",
        default => "{$brandName} digital services for {$tenant->country_name} are currently unavailable.",
    };
@endphp
<!DOCTYPE html>
<html lang="{{ $tenant->default_locale ?: 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $headline }} — {{ $brandName }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: {{ $primary }}; color: #f8fafc; margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card { max-width: 540px; width: 100%; background: #ffffff; color: #0f172a; border-radius: 22px; padding: 40px; text-align: center; box-shadow: 0 25px 60px rgba(0,0,0,.35); border-top: 6px solid {{ $accent }}; }
        .badge { display: inline-block; font-size: 11px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: {{ $accent }}; background: #fef2f2; padding: 5px 12px; border-radius: 999px; margin: 12px 0; }
        h1 { font-size: 26px; margin: 8px 0 12px; font-weight: 900; color: {{ $primary }}; }
        p { color: #475569; font-size: 14px; line-height: 1.65; }
        .meta { margin-top: 22px; font-size: 12px; color: #64748b; }
    </style>
</head>
<body>
    <div class="card">
        <div style="margin-bottom:14px;">@include('partials.logo', ['variant' => 'light'])</div>
        <div class="badge">{{ str_replace('_', ' ', $status) }} · {{ $tenant->country_name }}</div>
        <h1>{{ $headline }}</h1>
        <p>{{ $body }}</p>
        @if($branding?->support_email)
            <div class="meta">Need assistance? Contact <a href="mailto:{{ $branding->support_email }}" style="color:{{ $accent }};font-weight:700;">{{ $branding->support_email }}</a></div>
        @endif
    </div>
</body>
</html>
