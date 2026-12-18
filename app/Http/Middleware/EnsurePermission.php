<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side permission gate: middleware('perm:admin.orders.view').
 * Multiple keys may be passed (comma-separated = OR). Denied attempts are
 * logged to audit_log with event_type 'access.denied' (spec §11.4).
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissionKeys): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login')->with('error', 'Please log in to access this area.');
        }

        $keys = [];
        foreach ($permissionKeys as $raw) {
            foreach (explode(',', $raw) as $key) {
                $key = trim($key);
                if ($key !== '') {
                    $keys[] = $key;
                }
            }
        }

        if ($keys === [] || $user->hasAnyPermission($keys)) {
            return $next($request);
        }

        try {
            AuditLog::record(
                'access.denied',
                'Denied permission: '.implode(', ', $keys),
                null,
                null,
                ['required_permission' => $keys[0], 'path' => $request->path()]
            );
        } catch (\Throwable) {
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Forbidden. Insufficient permissions.',
                'error_code' => 'PERMISSION_DENIED',
                'required_permission' => $keys[0] ?? null,
            ], 403);
        }

        abort(403, 'You do not have permission to access this area ('.($keys[0] ?? 'permission').').');
    }
}
