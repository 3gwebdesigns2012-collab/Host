<?php
namespace App\Http\Middleware;

use App\Http\Controllers\HotspotPortalController;
use App\Support\CustomDomain;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a reseller's own domain.
 *
 * When the request's Host is a verified, unsuspended domain of an active reseller, the request is bound to that
 * reseller (request attribute "custom_domain") and only the paths that belong to a customer's domain are answered:
 *
 *   /                     the reseller's captive portal (the front page of their domain)
 *   /connect/{slug}       their own portals only
 *   /api/portal/…         their own portals; a customer session token only works for the reseller that issued it
 *   /client/…             the customer account pages
 *   /login, /dashboard, /reseller/…, /security …   their console, branded (unless switched off in config);
 *                         /hotspot/preview/… is the template picker's sample preview
 *   /privacy, /terms      legal pages written for their business
 *   /support              who to contact about the service sold here
 *   assets, branding, service worker, ACME challenge, the HTTPS probe
 *
 * Everything else — the platform's marketing site, its administrator console, its public APIs — is not served from
 * a reseller's domain. A host nobody claimed is left alone, so the platform's own host, its IP address and any
 * staging host keep working exactly as before.
 */
final class ServeCustomDomain
{
    /** Second path segments of /api/portal/* that belong to the signed-in customer rather than to a portal slug. */
    private const PORTAL_SESSION = ['ext', 'receipts', 'notifications', 'topup', 'tickets', 'session', 'router-login', 'referral', 'profile',
        'networks', 'marketing', 'live', 'data-export', 'analytics', 'account'];

    public function handle(Request $request, Closure $next): Response
    {
        $host = CustomDomain::normalizeHost($request->getHost());
        if ($host === '' || CustomDomain::isPlatformHost($host)) { return $next($request); }

        $tenant = CustomDomain::resolve($host);
        if ($tenant === null) {
            // www.<domain> is the same site: send it to the domain the reseller registered.
            if (str_starts_with($host, 'www.')) {
                $apex = substr($host, 4);
                if (CustomDomain::resolve($apex) !== null) { return redirect()->away('https://'.$apex.$request->getRequestUri(), 301); }
            }
            $pending = CustomDomain::pending($host);
            if ($pending !== null) { return response()->view('custom-domain.pending', ['pending' => $pending], 404); }
            return $next($request);
        }

        $request->attributes->set('custom_domain', $tenant);
        $path = '/'.ltrim($request->path(), '/');
        $resellerId = (int) $tenant['reseller']['id'];

        // The portal is the front page of the domain.
        if ($path === '/') {
            $request->attributes->set('portal_request', true);
            $response = app(HotspotPortalController::class)->show((string) $tenant['sales_point']['slug']);
            // "Serving" means over HTTPS: a domain that only answers in the clear is not one to hand to customers.
            if ($request->isSecure()) { CustomDomain::touchLive((int) $tenant['domain']['id']); }
            return $response;
        }
        if ($path === '/robots.txt') {
            return response("User-agent: *\nAllow: /\nDisallow: /client/\nDisallow: /dashboard\nDisallow: /reseller/\nDisallow: /login\nDisallow: /api/\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if ($path === '/privacy' || $path === '/terms') {
            return response()->view('custom-domain.legal', ['kind' => $path === '/terms' ? 'terms' : 'privacy', 'tenant' => $tenant, 'brand' => CustomDomain::brandForView()]);
        }
        // The customer pages link to /support: on this domain that is the reseller's own contact page, not the platform's.
        if ($path === '/support') {
            return response()->view('custom-domain.support', ['tenant' => $tenant, 'brand' => CustomDomain::brandForView()]);
        }
        if ($this->isAsset($path) || $path === '/.well-known/netbill-probe' || str_starts_with($path, '/.well-known/acme-challenge/')) {
            return $next($request);
        }
        if (str_starts_with($path, '/connect/')) {
            return CustomDomain::ownsPortal($resellerId, substr($path, strlen('/connect/'))) ? $next($request) : $this->missing($request, $tenant);
        }
        if (str_starts_with($path, '/api/portal/')) {
            $first = explode('/', substr($path, strlen('/api/portal/')))[0];
            if (! in_array($first, self::PORTAL_SESSION, true)) {
                return CustomDomain::ownsPortal($resellerId, $first) ? $next($request) : $this->missing($request, $tenant);
            }
            // A customer session belongs to one reseller: it is not answered on another reseller's domain.
            $token = (string) $request->bearerToken();
            if ($token !== '' && strlen($token) <= 512) {
                $owner = DB::table('client_sessions')->where('session_token_hash', hash('sha256', $token))->value('reseller_id');
                if ($owner !== null && (int) $owner !== $resellerId) { return $this->missing($request, $tenant); }
            }
            return $next($request);
        }
        if (str_starts_with($path, '/api/')) {
            if (preg_match('#^/api/(login$|logout$|otp/|auth/|password/|account/|reseller/|banks$|cookie-consent$|sessions/|sms/|notifications/)#', $path) === 1) {
                return $next($request);
            }
            return $this->missing($request, $tenant);
        }
        if (str_starts_with($path, '/client/')) { return $next($request); }
        if (config('custom_domains.console') && preg_match('#^/(login$|dashboard$|reseller/|security$|mfa$|verify$|forgot-password$|reset-password$|platform/pay/|invoices/|hotspot/preview/)#', $path) === 1) {
            return $next($request);
        }
        return $this->missing($request, $tenant);
    }

    private function isAsset(string $path): bool
    {
        return str_starts_with($path, '/assets/') || str_starts_with($path, '/branding/')
            || in_array($path, ['/hotspot-sw.js', '/hotspot-manifest.webmanifest', '/favicon.ico', '/apple-touch-icon.png', '/apple-touch-icon-precomposed.png',
                '/manifest.webmanifest', '/site.webmanifest', '/up'], true);
    }

    /** @param array<string,mixed> $tenant */
    private function missing(Request $request, array $tenant): Response
    {
        if ($request->is('api/*') || str_contains((string) $request->header('Accept'), 'application/json')) {
            return response()->json(['message' => 'Not found.'], 404);
        }
        return response()->view('custom-domain.not-found', ['tenant' => $tenant, 'brand' => CustomDomain::brandForView()], 404);
    }
}
