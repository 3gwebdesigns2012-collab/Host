<?php
namespace App\Http\Middleware;

use App\Services\Platform\PlatformSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the main-admin API group (/api/admin/*).
 *
 * The platform owner signs in through /admin/login (never the shared /login). When
 * Settings → Auth → "Require administrator two-factor" is on, every main-admin API call additionally
 * requires enrolled two-factor authentication; by default two-factor is the owner's own choice.
 */
final class EnsureMainAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || $user->role !== 'main_admin') {
            return response()->json(['message' => 'Platform administrator access is required.'], 403);
        }
        // Main-site SSO is issued only after Remitova's own administrator authentication and policy checks.
        $token = $user->currentAccessToken();
        $mainSiteSso = $token && ($token->name ?? null) === 'remitova-main-admin';
        if (!$mainSiteSso && !$user->two_factor_enabled && PlatformSettings::admin2faRequired()) {
            return response()->json(['message' => 'Enrol two-factor authentication before using the platform console.', 'two_factor_required' => true], 403);
        }
        return $next($request);
    }
}
