<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tokens issued by /api/admin/login for first-time 2FA enrolment carry ONLY the "2fa:enrol" ability.
 * They may call the two-factor endpoints and nothing else, so a stolen enrolment token cannot
 * change passwords, manage sessions or touch console data until 2FA is confirmed.
 */
final class BlockEnrolmentOnlyTokens
{
    private const ALLOW = ['api/auth/2fa/setup', 'api/auth/2fa/confirm', 'api/auth/2fa/disable', 'api/admin/2fa/enrol', 'api/logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();
        if ($token && method_exists($token, 'can') && !$token->can('*') && $token->can('2fa:enrol') && !in_array($request->route()?->getName() ?? '', self::ALLOW, true)) {
            $path = trim($request->getPathInfo(), '/');
            if (!in_array($path, self::ALLOW, true)) {
                return response()->json(['message' => 'Finish two-factor enrolment before continuing.', 'two_factor_required' => true], 403);
            }
        }
        return $next($request);
    }
}
