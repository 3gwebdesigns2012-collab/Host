<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isRestricted()) {
            $reason = $user->suspension_reason
                ? ' Reason: '.$user->suspension_reason
                : ' Please contact support at '.(\App\Support\BrandingConfig::site()['email_support'] ?: \App\Support\SiteUrl::email('info')).'.';

            $msg = $user->is_banned || $user->status === 'banned'
                ? 'Your account has been permanently banned.'.$reason
                : 'Your account is currently suspended.'.$reason;

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 403);
            }

            return redirect()->route('login')->withErrors(['email' => $msg]);
        }

        return $next($request);
    }
}
