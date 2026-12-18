<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\SchedulerTick;
use Illuminate\Http\Request;

/**
 * HTTP entry point for the scheduler on shared hosts that cannot run `php artisan schedule:run`.
 * Protected by the same CRON_TOKEN as detect.php; never exposes command output beyond exit codes and timing.
 */
final class SystemSchedulerController extends Controller
{
    public function __invoke(Request $request, SchedulerTick $tick)
    {
        $token=(string)config('platform.cron_token','');
        abort_if(strlen($token)<32,404);
        $given=(string)$request->bearerToken();
        abort_if($given==='' || !hash_equals($token,$given),401);
        return response()->json($tick->run($request->boolean('backup'),$request->boolean('snapshots')));
    }
}
