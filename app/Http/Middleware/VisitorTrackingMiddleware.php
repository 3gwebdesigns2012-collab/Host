<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Services\DeploymentUpgradeService;
use App\Services\VisitorStatsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Part 26: Lightweight bot-filtered, IP-anonymized visitor session tracker for public GET pages.
 */
class VisitorTrackingMiddleware
{
    public function __construct(
        protected VisitorStatsService $stats,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (
            $request->isMethod('GET')
            && ! $request->expectsJson()
            && ! $request->ajax()
            && ! $request->is('admin/*', 'api/*', 'install*', 'up', 'robots.txt', 'sitemap*', 'livewire/*', '_debugbar/*')
            && $response->getStatusCode() < 400
            && DeploymentUpgradeService::isInstalled()
        ) {
            $this->stats->recordVisit($request);
        }

        return $response;
    }
}
