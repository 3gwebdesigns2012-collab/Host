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

class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.env') === 'production' && config('app.force_https', false) && ! $request->secure()) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        $response = $next($request);

        $isThreeDsCheckout = $request->is('checkout/pay/*', 'checkout/callback/*');

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $response->headers->set(
            'Cross-Origin-Opener-Policy',
            $isThreeDsCheckout ? 'unsafe-none' : 'same-origin-allow-popups'
        );
        $response->headers->set(
            'Permissions-Policy',
            $isThreeDsCheckout
                ? 'geolocation=(self), camera=(), microphone=(), payment=*, otp-credentials=*'
                : 'geolocation=(self), camera=(self), microphone=(self)'
        );

        $frameOption = config('app.security_frame_options', 'SAMEORIGIN');
        if ($frameOption) {
            $response->headers->set('X-Frame-Options', $frameOption);
        }

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
