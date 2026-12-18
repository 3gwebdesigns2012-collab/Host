<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BrandingAssets;
use App\Support\HotspotNetwork;
use App\Support\HotspotTemplates;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

final class HotspotPortalController extends Controller
{
    /**
     * Captive portal for a sales point. Branding (template + business details) comes from sales_points.branding.
     * A device the router's hotspot servlet sent here (login/mac/ip hand-off) is on this network, so the
     * network is remembered on the device: the client dashboard opens only on-network and needs to know it.
     */
    public function show(string $slug): \Illuminate\Http\Response
    {
        $point = DB::table('sales_points')->where('slug', $slug)->first();
        abort_unless($point && $point->status === 'active', 404);
        $branding = json_decode($point->branding ?: 'null', true) ?: [];
        $branding['business_name'] = $branding['business_name'] ?? $point->name;
        $brand = HotspotTemplates::resolveBrand($branding);
        // On a reseller's own domain the tenant is already resolved; otherwise ask the white-label licence of this portal's reseller.
        $tenant = request()->attributes->get('custom_domain');
        $whiteLabel = is_array($tenant) ? (bool) $tenant['white_label'] : \App\Support\CustomDomain::whiteLabel((int) $point->reseller_id);
        $response = response()->view('hotspot.portal', ['brand' => $brand, 'slug' => $slug, 'preview' => false, 'whiteLabel' => $whiteLabel]);
        if (HotspotNetwork::captiveArrival(request())) { $response->withCookie(HotspotNetwork::markCookie($slug)); }
        return $response;
    }

    /** Streams an uploaded portal logo from private storage (keeps logos same-origin for the CSP). */
    public function logo(string $file)
    {
        $resolved = BrandingAssets::resolve($file);
        abort_unless($resolved, 404);
        [$path, $mime] = $resolved;
        return response()->file($path, ['Content-Type' => $mime, 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Live preview of any template with the reseller's brand (used by the dashboard picker; no packages loaded). */
    public function preview(string $template): View
    {
        $meta = HotspotTemplates::find($template);
        abort_unless($meta, 404);
        $branding = ['template' => $template];
        foreach (HotspotTemplates::BRAND_FIELDS as $field => $m) {
            $value = request()->query($field);
            if (is_string($value) && trim($value) !== '') { $branding[$field] = $value; }
        }
        $brand = HotspotTemplates::resolveBrand($branding);
        $samplePackages = [
            ['id' => 1, 'name' => '1 Hour', 'price_minor' => 1000, 'currency' => 'KES', 'speed_mbps' => 5, 'validity_minutes' => 60, 'data_cap_mb' => 500],
            ['id' => 2, 'name' => 'Daily', 'price_minor' => 5000, 'currency' => 'KES', 'speed_mbps' => 10, 'validity_minutes' => 1440, 'data_cap_mb' => null],
            ['id' => 3, 'name' => 'Weekly', 'price_minor' => 25000, 'currency' => 'KES', 'speed_mbps' => 12, 'validity_minutes' => 10080, 'data_cap_mb' => null],
            ['id' => 4, 'name' => 'Monthly', 'price_minor' => 80000, 'currency' => 'KES', 'speed_mbps' => 20, 'validity_minutes' => 43200, 'data_cap_mb' => null],
        ];
        return view('hotspot.portal', ['brand' => $brand, 'slug' => 'preview', 'preview' => true, 'samplePackages' => $samplePackages, 'whiteLabel' => false]);
    }
}
