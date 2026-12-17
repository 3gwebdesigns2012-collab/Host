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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Throttled online-user heartbeat middleware.
 * Updates users.last_seen_at at most once every 120 seconds per user to keep MySQL fast.
 */
class TrackUserPresenceMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $user = Auth::user();
            if ($user && ! $request->is('livewire/*', 'up', 't/*')) {
                $cacheKey = 'kad_user_presence_'.$user->id;
                if ($user->last_seen_at === null || ! Cache::has($cacheKey)) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update([
                            'last_seen_at' => now(),
                            'last_seen_path' => substr('/'.ltrim($request->path(), '/'), 0, 180),
                            'last_seen_user_agent' => substr((string) $request->userAgent(), 0, 191),
                        ]);
                    Cache::put($cacheKey, 1, 120);
                }
            }
        } catch (Throwable) {
            // Never disrupt user requests if column is pre-migration
        }

        return $response;
    }
}
