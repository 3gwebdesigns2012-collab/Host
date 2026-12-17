<?php
namespace App\Http\Middleware;

use App\Support\HotspotNetwork;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer portal pages (/client/dashboard, /client/billing) open only for a device connected to a
 * reseller's Wi-Fi or hotspot — the captive-portal flow that takes the customer to the network's
 * portal to pay and view the connection. Off-network visitors get the "connect to your network"
 * panel instead of a public dashboard; the resolved network is shared with the view and remembered
 * on the device so the dashboard keeps opening while it stays on that network.
 */
final class EnsureClientOnHotspot
{
    public function handle(Request $request, Closure $next): Response
    {
        $network = HotspotNetwork::resolve($request);
        $tenant = $request->attributes->get('custom_domain');
        if (is_array($tenant) && $network !== null && (string) ($network['reseller_slug'] ?? '') !== (string) $tenant['reseller']['slug']) { $network = null; }
        $request->attributes->set('client_network', $network);
        $response = $next($request);
        if ($network !== null && ! is_string($request->cookie(HotspotNetwork::COOKIE)) && $response instanceof \Illuminate\Http\Response) {
            $response->withCookie(HotspotNetwork::markCookie($network['slug']));
        }
        return $response;
    }
}
