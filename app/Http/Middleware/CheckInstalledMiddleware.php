<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Services\DeploymentUpgradeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hostinger Web Installer gate + Zero-Touch Subsequent Deployment Auto-Migrator.
 *
 * - Before installation: redirects all web routes to /install.
 * - After installation: locks /install completely AND automatically runs pending
 *   migrations + idempotent core seeding whenever a fresh deployment changes migrations/.
 */
class CheckInstalledMiddleware
{
    public function __construct(
        protected DeploymentUpgradeService $upgradeService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $isInstallerRoute = $request->is('install') || $request->is('install/*');
        $isHealthRoute = $request->is('up') || $request->is('offline');

        if ($isHealthRoute) {
            return $next($request);
        }

        if (! DeploymentUpgradeService::isInstalled()) {
            if ($isInstallerRoute) {
                return $next($request);
            }

            return redirect()->route('installer.index');
        }

        // Already installed: never prompt for DB details again!
        if ($isInstallerRoute) {
            return redirect()->route('home')
                ->with('info', 'Application is already installed. Manage all settings from Admin → Settings.');
        }

        // Automatically run pending migrations + core seeders once per new deployment
        $this->upgradeService->runIfNeeded();

        return $next($request);
    }
}
