<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Restricts a route to bearer tokens carrying the given Sanctum ability (e.g. the 2FA enrolment token). */
final class EnsureTokenAbility
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $token = $request->user()?->currentAccessToken();
        abort_unless($token && method_exists($token, 'can') && $token->can($ability), 403, 'This session is not permitted to perform that action.');
        return $next($request);
    }
}
