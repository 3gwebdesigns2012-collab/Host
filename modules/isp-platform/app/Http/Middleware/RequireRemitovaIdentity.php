<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/** Retires old standalone ISP bearer accounts; module API identities must be linked to Remitova. */
final class RequireRemitovaIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*') || ! $request->bearerToken()) {
            return $next($request);
        }

        $token = PersonalAccessToken::findToken((string) $request->bearerToken());
        if (! $token || $token->tokenable_type !== User::class) {
            // Captive-portal session tokens are not Sanctum account tokens and keep their own scoped flow.
            return $next($request);
        }

        $linked = DB::table('main_user_links')->where('isp_user_id', (int) $token->tokenable_id)->exists();
        if ($linked) {
            return $next($request);
        }

        $token->delete();
        return response()->json([
            'message' => 'ISP access is now managed through your Remitova account. Sign in on the main website.',
            'login_url' => '/login',
        ], 401);
    }
}
