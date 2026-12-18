<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds performance observability (X-Response-Time-Ms) and edge-friendly
 * Cache-Control / Vary headers for public GET responses (Pillars U & W).
 */
class HttpCacheHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $elapsedMs = round((microtime(true) - $start) * 1000, 2);
        $response->headers->set('X-Response-Time-Ms', (string) $elapsedMs);

        if (
            $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && ! auth()->check()
            && ($request->is('feeds/*') || $request->is('sitemap*') || $request->is('rss*') || $request->is('qr/*'))
        ) {
            $response->headers->set('Cache-Control', 'public, max-age=300, stale-while-revalidate=600');
            $content = $response->getContent();
            if (is_string($content) && $content !== '') {
                $response->setEtag(md5($content));
            }
        }

        return $response;
    }
}
