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
 * Redirects authenticated users whose unified 6-digit account verification
 * (email OR SMS same OTP) has not yet been completed to /verify-account.
 */
class EnsureAccountIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isAdmin() && ! $user->isAccountVerified()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Please verify your account using the 6-digit code sent to your email and phone.',
                    'redirect' => route('verification.notice'),
                ], 403);
            }

            return redirect()->route('verification.notice')
                ->with('warning', 'Please enter the 6-digit verification code sent to your email and phone to activate your account.');
        }

        return $next($request);
    }
}
