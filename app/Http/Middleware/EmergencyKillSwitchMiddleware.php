<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Models\FeatureFlag;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Part 42 — Pillar CI: Emergency Kill Switch & Read-Only Mode guard.
 * Uses in-request cached FeatureFlag::enabled() (zero extra DB lookups per request).
 * Admins and auth/health routes always bypass so Admin can recover instantly.
 */
class EmergencyKillSwitchMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = ltrim($request->path(), '/');
        if (
            $path === 'up'
            || str_starts_with($path, 'admin')
            || in_array($path, ['login', 'logout', 'health', 'status'], true)
            || ($request->user() && $request->user()->isAdmin())
        ) {
            return $next($request);
        }

        if (FeatureFlag::enabled('emergency.kill_switch', false)) {
            if ($request->expectsJson() || str_starts_with($path, 'api/')) {
                return response()->json([
                    'message' => 'Platform is temporarily paused for emergency maintenance. Please try again shortly.',
                    'maintenance' => true,
                ], 503);
            }

            return response(
                '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Maintenance</title></head><body style="font-family:system-ui,sans-serif;background:#0b1325;color:#fff;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;text-align:center;"><div style="max-width:480px;"><h1 style="font-size:28px;margin-bottom:12px;">Scheduled Emergency Maintenance</h1><p style="color:#cbd5e1;line-height:1.6;">Our platform is temporarily paused while administrators complete an urgent update. We will be back online shortly.</p></div></body></html>',
                503,
                ['Content-Type' => 'text/html; charset=UTF-8', 'Retry-After' => '300']
            );
        }

        if (
            FeatureFlag::enabled('emergency.read_only_mode', false)
            && ! in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true)
        ) {
            if ($request->expectsJson() || str_starts_with($path, 'api/')) {
                return response()->json(['message' => 'Platform is currently in read-only mode.'], 503);
            }

            return back()->with('error', 'Platform is temporarily in read-only mode. Please retry shortly.');
        }

        return $next($request);
    }
}
