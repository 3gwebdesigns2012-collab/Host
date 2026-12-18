<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Support\SiteUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs at the very start of the `web` and `api` middleware stacks (BEFORE StartSession
 * and ValidateCsrfToken) so moving the primary site to a new domain (or serving multiple
 * country tenant domains behind Hostinger LiteSpeed / Cloudflare TLS proxies) never breaks
 * session cookies, CSRF tokens, storage asset URLs, or `config('app.url')`.
 *
 * Non-primary tenant canonical domain forcing continues to be handled by IdentifyTenantMiddleware.
 */
class NormalizeDynamicHostMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $rawHost = SiteUrl::normalizeHost($request->getHost(), false);

        // 1. Prevent stale .env SESSION_DOMAIN (e.g. old domain after migration, or cross-tenant domain)
        //    from causing browsers to silently drop session/CSRF cookies on login.
        $sessionDomain = config('session.domain');
        if (is_string($sessionDomain) && trim($sessionDomain) !== '') {
            if (! SiteUrl::isSessionDomainCompatible($sessionDomain, $rawHost)) {
                Config::set('session.domain', null);
            }
        }

        // 2. If SESSION_SECURE_COOKIE=true was left set in .env while serving plain HTTP
        //    (e.g. pre-SSL domain cutover or local testing), avoid dropping the cookie silently.
        if (config('session.secure') === true && ! $request->isSecure()) {
            Config::set('session.secure', false);
        }

        // 3. Ensure file session directory exists when using the file session driver.
        if (config('session.driver') === 'file') {
            $sessDir = (string) config('session.files', storage_path('framework/sessions'));
            if ($sessDir !== '' && ! is_dir($sessDir)) {
                @mkdir($sessDir, 0775, true);
            }
        }

        // 4. Sync runtime app.url & public disk URL dynamically to the active request origin
        //    (leaves bare http://localhost untouched inside PHPUnit tests so default assertions stay stable).
        $reqOrigin = SiteUrl::requestBaseUrl($request);
        if ($reqOrigin !== null) {
            $normHost = SiteUrl::normalizeHost($rawHost, true);
            $isUnitTestDefaultHost = app()->runningUnitTests() && in_array($normHost, ['localhost', '127.0.0.1'], true);

            if (! $isUnitTestDefaultHost) {
                Config::set('app.url', $reqOrigin);
                Config::set('filesystems.disks.public.url', $reqOrigin.'/storage');
                Config::set('import.company.website', $reqOrigin);
            }
        }

        return $next($request);
    }
}
