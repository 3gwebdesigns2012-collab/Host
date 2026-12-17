<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Models\RedirectRule;
use App\Services\DeploymentUpgradeService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Handles admin-managed 301/302 URL redirects and automatic slug-change redirects.
 */
class HandleRedirectRules
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('get') || ! DeploymentUpgradeService::isInstalled()) {
            return $next($request);
        }

        $path = '/'.ltrim($request->getPathInfo(), '/');
        if ($path === '/' || str_starts_with($path, '/admin') || str_starts_with($path, '/install') || str_starts_with($path, '/api')) {
            return $next($request);
        }

        try {
            if (Schema::hasTable('redirects')) {
                $rule = RedirectRule::query()
                    ->where('source_path', $path)
                    ->where('is_active', true)
                    ->first();

                if ($rule) {
                    $rule->increment('hits');

                    return redirect()->to($rule->target_url, in_array($rule->status_code, [301, 302, 307, 308], true) ? $rule->status_code : 301);
                }
            }
        } catch (Throwable) {
            // Do not break requests before migrations complete
        }

        return $next($request);
    }
}
