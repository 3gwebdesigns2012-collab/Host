@php
    /** Master captive-portal view. $brand (resolved), $slug, $layout chosen from $brand['template']['layout']. */
    $layoutFile = 'hotspot.layouts.' . ($brand['template']['layout'] ?? 'classic');
    if (!view()->exists($layoutFile)) { $layoutFile = 'hotspot.layouts.classic'; }
@endphp
@include($layoutFile, ['brand' => $brand, 'slug' => $slug, 'preview' => $preview ?? false, 'samplePackages' => $samplePackages ?? [], 'whiteLabel' => $whiteLabel ?? false])
