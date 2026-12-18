@php
    /** $brand: resolved brand array from HotspotTemplates::resolveBrand(); $slug: sales point slug */
    $layout = $brand['template']['layout'];
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="{{ $brand['primary'] }}">
  <title>{{ $brand['business_name'] }} · Wi-Fi</title>
  <meta name="description" content="{{ $brand['tagline'] }} — choose a package and pay with M-Pesa.">
  {{-- Versioned shell URLs (PortalAssets): a release must reach a phone on its next visit, not one reload later. --}}
  <link rel="stylesheet" href="{{ \App\Support\PortalAssets::url('portal/hotspot.css') }}">
  <link rel="manifest" href="/isp/hotspot-manifest.webmanifest">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <script nonce="{{ request()->attributes->get('csp_nonce') }}">try{var t=localStorage.getItem('hs_theme');if(t==='dark'||(!t&&matchMedia('(prefers-color-scheme: dark)').matches))document.documentElement.setAttribute('data-theme','dark');document.documentElement.lang=(localStorage.getItem('hs_lang')||navigator.language||'en').slice(0,2);}catch(e){}</script>
  <script nonce="{{ request()->attributes->get('csp_nonce') }}">window.__NETBILL_PORTAL__={slug:@json($slug),preview:@json((bool)($preview ?? false)),business_name:@json($brand['business_name']),primary:@json($brand['primary']),samplePackages:@json($samplePackages ?? [])};</script>
  <script src="{{ \App\Support\PortalAssets::url('portal/hotspot.js') }}" defer></script>
</head>
<body class="hs tpl-{{ $layout }} skin-{{ $brand['template']['skin'] ?? 'blue' }}" style="--hs-primary:{{ $brand['primary'] }};--hs-accent:{{ $brand['accent'] }}">
