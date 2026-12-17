<?php
namespace App\Http\Middleware;

use App\Services\Platform\SchedulerSelfTick;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Keeps the scheduler alive on a shared host whose control-panel cron has not been set up yet: the first request of
 * each minute starts one pass of the scheduled work in the background. It never delays the response, and it is a
 * no-op once the cron entry exists or PLATFORM_SELF_TICK=false.
 */
class RunSchedulerIfDue
{
    public function __construct(private readonly SchedulerSelfTick $tick)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        // The scheduler endpoint is the fallback's own loopback target; it must not start another pass.
        if (! $request->is('api/system/scheduler')) {
            try {
                $this->tick->fireIfDue();
            } catch (\Throwable $e) {
                Log::debug('scheduler.self_tick.failed', ['error' => $e->getMessage()]);
            }
        }
        return $response;
    }
}
