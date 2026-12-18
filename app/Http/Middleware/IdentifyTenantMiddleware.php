<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Part 52: Domain-based Tenant Resolution Middleware.
 * Resolves the active tenant by host, applies locale/timezone/currency, forces canonical
 * tenant root URL on matched custom domains, and gates maintenance/coming-soon/suspended tenants.
 */
class IdentifyTenantMiddleware
{
    public function __construct(protected TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->tenants->resolveFromRequest($request);

        if ($this->tenants->isUnknownDomain()) {
            return response()->view('errors.tenant-not-configured', [
                'host' => $this->tenants->requestedHost() ?: $request->getHost(),
            ], 404);
        }

        if ($tenant) {
            // Apply tenant timezone
            if (! empty($tenant->timezone)) {
                config(['app.timezone' => $tenant->timezone]);
            }

            // Apply locale: explicit ?lang= query -> session override -> cookie -> tenant default
            $locale = null;
            $qLang = strtolower(preg_replace('/[^a-zA-Z_-]/', '', (string) $request->query('lang', '')) ?? '');
            if ($qLang !== '' && $tenant->cachedLanguages()->firstWhere('language_code', $qLang)) {
                $locale = $qLang;
                if ($request->hasSession()) {
                    $request->session()->put('kad_locale', $qLang);
                }
            }
            if (! $locale && $request->hasSession()) {
                $sessLoc = (string) $request->session()->get('kad_locale', '');
                if ($sessLoc !== '') {
                    $locale = $sessLoc;
                }
            }
            $locale = $locale ?: ($tenant->default_locale ?: config('app.locale', 'en'));
            app()->setLocale($locale);

            // Align root URL strictly from the tenant's DB domain ONLY when the request is genuinely
            // arriving on a host belonging to that non-primary tenant.
            // CRITICAL: Never override URL root during a super-admin's switched /admin session hosted
            // on another domain (e.g. voitures.co.ke viewing Uganda), otherwise every form/CSRF token
            // and country flag button gets rewritten cross-origin and traps the admin out of returning.
            $reqHost = $this->tenants->normalizeDomain($request->getHost());
            $isAdminPath = $request->is('admin') || $request->is('admin/*');
            $isSwitchedAdminSession = $isAdminPath && $this->tenants->isSwitchedTenantSession();
            $reqMatchesTenant = $this->tenants->hostBelongsToTenant($reqHost, $tenant);

            if (! $tenant->is_primary && ! $isSwitchedAdminSession && $reqMatchesTenant && ! $this->tenants->isLocalOrPreviewHost($reqHost) && $reqHost !== '') {
                $dbBase = rtrim($tenant->baseUrl(), '/');
                $scheme = $request->isSecure() ? 'https' : 'http';
                $dbHost = \App\Support\SiteUrl::normalizeHost($dbBase, false) ?: $tenant->primary_domain;
                URL::forceRootUrl("{$scheme}://{$dbHost}");
            } else {
                URL::forceRootUrl(null);
            }

            // Allow super-admins and auth/admin/captcha routes through tenant maintenance/coming-soon/suspended gates
            $user = $request->user();
            $isSuper = $user && method_exists($user, 'isGlobalSuperAdmin') && $user->isGlobalSuperAdmin();
            $bypassPath = $request->is('admin')
                || $request->is('admin/*')
                || $request->is('support/login')
                || $request->is('support/portal')
                || $request->is('support/portal/*')
                || $request->is('login')
                || $request->is('logout')
                || $request->is('forgot-password')
                || $request->is('reset-password')
                || $request->is('reset-password/*')
                || $request->is('verify-account')
                || $request->is('verify-account/*')
                || $request->is('two-factor*')
                || $request->is('captcha/*')
                || $request->is('up');

            if (! $isSuper && ! $bypassPath && in_array($tenant->status, ['suspended', 'maintenance', 'coming_soon', 'inactive'], true) && ! $tenant->is_primary) {
                $code = $tenant->status === 'suspended' ? 403 : 503;

                return response()->view('errors.tenant-status', [
                    'tenant' => $tenant,
                    'branding' => $tenant->branding,
                ], $code);
            }
        }

        $response = $next($request);

        if ($tenant && method_exists($response->headers, 'set')) {
            $response->headers->set('X-Tenant-Slug', $tenant->slug);
        }

        return $response;
    }
}
