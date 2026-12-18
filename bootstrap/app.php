<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use App\Http\Middleware\CheckInstalledMiddleware;
use App\Http\Middleware\EmergencyKillSwitchMiddleware;
use App\Http\Middleware\EnsureAccountIsVerified;
use App\Http\Middleware\EnsureUserIsNotBanned;
use App\Http\Middleware\HandleRedirectRules;
use App\Http\Middleware\HttpCacheHeadersMiddleware;
use App\Http\Middleware\IdentifyTenantMiddleware;
use App\Http\Middleware\ImpersonationGuardMiddleware;
use App\Http\Middleware\NormalizeDynamicHostMiddleware;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\SupportStaffAccessMiddleware;
use App\Http\Middleware\TrackReferralAndPasswordPolicyMiddleware;
use App\Http\Middleware\TrackUserPresenceMiddleware;
use App\Http\Middleware\VisitorTrackingMiddleware;
use App\Http\Middleware\WafSecurityMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trust reverse proxy headers (Hostinger LiteSpeed / Cloudflare) so HTTPS, host & client IP detect accurately
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'perm' => \App\Http\Middleware\EnsurePermission::class,
            'portal.session' => \App\Http\Middleware\PortalSessionGuard::class,
            'support.guard' => SupportStaffAccessMiddleware::class,
            'tenant' => IdentifyTenantMiddleware::class,
            'not_banned' => EnsureUserIsNotBanned::class,
            'verified.account' => EnsureAccountIsVerified::class,
            'verified_account' => EnsureAccountIsVerified::class,
            'installed' => CheckInstalledMiddleware::class,
            'remitova.api' => \App\Http\Middleware\AuthenticateApiCredential::class,
            'remitova.scope' => \App\Http\Middleware\RequireApiScope::class,
        ]);

        $middleware->append(WafSecurityMiddleware::class);
        $middleware->append(SecurityHeadersMiddleware::class);
        $middleware->append(HttpCacheHeadersMiddleware::class);
        $middleware->web(prepend: [
            NormalizeDynamicHostMiddleware::class,
            CheckInstalledMiddleware::class,
            HandleRedirectRules::class,
        ]);
        $middleware->web(append: [
            IdentifyTenantMiddleware::class,
            EmergencyKillSwitchMiddleware::class,
            ImpersonationGuardMiddleware::class,
            TrackReferralAndPasswordPolicyMiddleware::class,
            TrackUserPresenceMiddleware::class,
            VisitorTrackingMiddleware::class,
            \App\Http\Middleware\RemitovaLegacyRouteRedirectMiddleware::class,
        ]);
        $middleware->api(prepend: [
            NormalizeDynamicHostMiddleware::class,
            IdentifyTenantMiddleware::class,
        ]);
        $middleware->api(append: [\App\Http\Middleware\RemitovaLegacyRouteRedirectMiddleware::class]);

        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('admin') || $request->is('admin/*')) {
                return route('admin.login');
            }
            if ($request->is('support/portal') || $request->is('support/portal/*')) {
                return route('support.login');
            }

            return route('login');
        });

        $middleware->redirectUsersTo(function (Request $request) {
            $user = $request->user();
            if ($user && method_exists($user, 'dashboardRouteName')) {
                try {
                    return route($user->dashboardRouteName());
                } catch (\Throwable) {
                }
            }

            return route('home');
        });

        $middleware->validateCsrfTokens(except: [
            'api.php',
            'api/v1/mpesa/callback',
            'api/v1/payments/*/webhook',
            'api/v1/gateways/*/webhook',
            'api/v1/tenants/*/gateways/*/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // On auth forms, gracefully refresh expired CSRF tokens (e.g. after domain switch or tab sleep)
        // instead of stranding administrators or users on a raw 419 screen.
        $redirectStaleAuthCsrf = static function (Request $request) {
            if ($request->expectsJson()) {
                return null;
            }
            $authPaths = ['admin/login', 'support/login', 'login', 'register', 'forgot-password', 'reset-password'];
            if (! $request->is(...$authPaths)) {
                return null;
            }
            if ($request->hasSession()) {
                $request->session()->regenerateToken();
            }

            return redirect('/'.ltrim($request->path(), '/'))
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Your security session expired. Please try signing in again.']);
        };

        // Friendly error whenever a file/photo upload exceeds PHP post_max_size (instead of a raw 413 crash/hang)
        $exceptions->render(static function (PostTooLargeException $e, Request $request) {
            $limit = (string) (ini_get('post_max_size') ?: '32M');
            $msg = "Your upload is larger than the server limit ({$limit}). Please upload fewer or smaller photos at a time.";
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 413);
            }

            return back()->with('error', $msg)->withErrors(['avatar' => $msg, 'photos' => $msg]);
        });

        $exceptions->render(static function (TokenMismatchException $e, Request $request) use ($redirectStaleAuthCsrf) {
            return $redirectStaleAuthCsrf($request);
        });

        $exceptions->render(static function (HttpException $e, Request $request) use ($redirectStaleAuthCsrf) {
            if ($e->getStatusCode() === 419) {
                return $redirectStaleAuthCsrf($request);
            }

            return null;
        });
    })->create();
