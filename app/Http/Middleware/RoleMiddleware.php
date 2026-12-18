<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login')->with('error', 'Please log in to access this area.');
        }

        $normalizedRoles = array_map(static fn (string $r): string => strtolower(trim($r)), $roles);
        $userRole = strtolower(trim((string) ($user->role ?? '')));
        $isGlobalSuper = (bool) ($user->is_global_super_admin ?? false);
        $allowsAdmin = in_array('admin', $normalizedRoles, true) || in_array('super_admin', $normalizedRoles, true) || in_array('superadmin', $normalizedRoles, true);

        if (! in_array($userRole, $normalizedRoles, true) && ! ($isGlobalSuper && $allowsAdmin)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Forbidden. Insufficient permissions.'], 403);
            }

            abort(403, 'You do not have permission to access this dashboard.');
        }

        return $next($request);
    }
}
