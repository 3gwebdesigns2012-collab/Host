@php
    $isDark = ($variant ?? 'light') === 'dark';
    $logoBrand = \App\Support\BrandingConfig::site();
    $logoPath = $isDark ? ($logoBrand['logo_dark_path'] ?? '') : ($logoBrand['logo_path'] ?? '');
    $logoLabel = trim((string) ($logoBrand['trade_name'] ?? $logoBrand['site_name'] ?? ''));
@endphp
@if($logoPath !== '')
    <img src="{{ str_starts_with($logoPath, 'http') ? $logoPath : asset(ltrim($logoPath, '/')) }}" alt="{{ $logoLabel }}" class="h-10 w-auto max-w-[190px] object-contain" loading="eager">
@endif
