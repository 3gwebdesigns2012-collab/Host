<?php
namespace App\Http\Middleware;

use App\Support\ExternalCodePolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(18));
        $request->attributes->set('csp_nonce', $nonce);
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // The reseller console shows a captive-portal theme live in an iframe (/hotspot/preview/*): only our own
        // origin may frame those pages, everything else stays unframeable.
        $frameable = $request->is('hotspot/preview/*');
        $response->headers->set('X-Frame-Options', $frameable ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Only the reseller console may open the camera, for "Scan for details" (router label QR); everywhere else it stays off.
        $camera = ($request->is('reseller/*') || $request->is('dashboard')) ? '(self)' : '()';
        $response->headers->set('Permissions-Policy', 'camera='.$camera.', microphone=(), geolocation=()');

        // Captive-portal pages may show a reseller-hosted logo and post the hotspot login to the router (http).
        $portal = $request->is('connect/*') || $request->is('hotspot/preview/*') || $request->attributes->get('portal_request') === true;
        $html = $response instanceof \Illuminate\Http\Response ? (string) $response->getContent() : '';
        // The rich-text loader may load TinyMCE from jsDelivr; allow it only on pages that actually reference it.
        $cdn = str_contains($html, 'assets/rich-text.js') ? ' https://cdn.jsdelivr.net' : '';
        $cmsPage = (bool) $request->attributes->get('cms_public_page');
        $emailPreviewPage = $request->is('admin');
        $remoteImages = $portal || $cmsPage || $emailPreviewPage;

        // Admin-managed external integrations receive only the origins they need. Values are normalized to HTTPS
        // origins by ExternalCodePolicy; arbitrary settings are never copied into the policy string.
        $scriptOrigins = implode(' ', ExternalCodePolicy::scriptOrigins());
        $connectOrigins = implode(' ', ExternalCodePolicy::connectOrigins());
        $frameOrigins = implode(' ', ExternalCodePolicy::frameOrigins());
        $imageOrigins = implode(' ', array_values(array_unique(array_merge(ExternalCodePolicy::imageOrigins(), ExternalCodePolicy::scriptOrigins()))));
        $scriptSrc = "'self' 'nonce-".$nonce."'".$cdn.($scriptOrigins !== '' ? ' '.$scriptOrigins : '');
        $connectSrc = "'self'".($connectOrigins !== '' ? ' '.$connectOrigins : '');
        $frameSrc = "'self'".($frameOrigins !== '' ? ' '.$frameOrigins : '');
        $imgSrc = "'self' data:".($remoteImages ? ' https:' : '').($imageOrigins !== '' ? ' '.$imageOrigins : '');
        $policy = "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors ".($frameable ? "'self'" : "'none'");
        $policy .= "; form-action 'self'".($portal ? ' http:' : '');
        $policy .= "; script-src ".$scriptSrc;
        $policy .= "; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com".$cdn;
        $policy .= "; font-src 'self' data: https://fonts.gstatic.com";
        $policy .= "; img-src ".$imgSrc;
        $policy .= "; connect-src ".$connectSrc;
        $policy .= "; frame-src ".$frameSrc;

        // Portal pages submit the hotspot login form to a router's plain-HTTP /login endpoint.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            if (! $portal) { $policy .= '; upgrade-insecure-requests'; }
        }
        $response->headers->set('Content-Security-Policy', $policy);
        if (str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html')) {
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        }
        return $response;
    }
}
