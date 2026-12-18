<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per-portal session idle timeout (spec §1.4). The active portal is tracked
 * in session; when its configured window elapses the portal session is
 * invalidated and the user is sent back to login. Disabled while testing.
 */
class PortalSessionGuard
{
    public function handle(Request $request, Closure $next, ?string $portal = null): Response
    {
        if (app()->environment('testing')) {
            return $next($request);
        }

        $portal = $portal
            ?: (string) ($request->route() instanceof \Illuminate\Routing\Route && $request->route()->parameter('portal') ? $request->route()->parameter('portal') : '')
            ?: (string) $request->session()->get('active_portal', 'admin');
        $minutes = (int) (config("permissions.portals.{$portal}.session_minutes", 0) ?? 0);
        if ($minutes <= 0 || ! $request->hasSession()) {
            return $next($request);
        }

        $now = time();
        $last = (int) $request->session()->get("portal_activity.{$portal}", 0);
        if ($last > 0 && ($now - $last) > ($minutes * 60)) {
            $request->session()->forget(["portal_activity.{$portal}", 'active_portal']);
            auth()->logout();

            return redirect()->route('login')->with('error', 'Your '.$portal.' portal session expired after '.$minutes.' minutes of inactivity. Please sign in again.');
        }

        $request->session()->put("portal_activity.{$portal}", $now);
        $request->session()->put('active_portal', $portal);

        return $next($request);
    }
}
