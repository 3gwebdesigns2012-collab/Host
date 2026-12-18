<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Models\ImpersonationLog;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Part 27: Audited Admin Impersonation Guard.
 * - Enforces 30-min (admin-configurable) expiry and auto-returns to Admin on timeout.
 * - Blocks sensitive security/billing/destructive endpoints while impersonating.
 * - Enforces read-only mode when started with `is_read_only = true`.
 */
class ImpersonationGuardMiddleware
{
    private const BLOCKED_PATTERNS = [
        'account/password*',
        'account/email*',
        'account/2fa*',
        'account/security*',
        'account/delete*',
        'checkout/*',
        'dealer/packages/*/subscribe',
        'api/v1/payments/*',
        'api/v1/mpesa/*',
        'admin/users/*/impersonate',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $adminId = $request->session()->get('impersonator_admin_id');
        if (! $adminId) {
            return $next($request);
        }

        // Always allow stopping impersonation or logging out
        if ($request->routeIs('admin.impersonate.stop') || $request->is('admin/impersonate/stop') || $request->is('logout')) {
            return $next($request);
        }

        // 1. Check session expiry
        $expiresAtRaw = $request->session()->get('impersonation_expires_at');
        if ($expiresAtRaw && Carbon::parse($expiresAtRaw)->isPast()) {
            $logId = $request->session()->pull('impersonation_log_id');
            $request->session()->forget(['impersonator_admin_id', 'impersonation_expires_at', 'impersonation_read_only', 'impersonation_reason']);

            if ($logId) {
                ImpersonationLog::query()->whereKey($logId)->update([
                    'ended_at' => now(),
                    'ended_reason' => 'expired',
                ]);
            }

            if ($admin = User::query()->find($adminId)) {
                Auth::login($admin);
            }

            return redirect()->route('admin.users.index')
                ->with('warning', 'Impersonation session expired automatically. Returned to Super Admin.');
        }

        // 2. Always block sensitive actions during impersonation (password, email, 2FA, payments, delete)
        foreach (self::BLOCKED_PATTERNS as $pattern) {
            if ($request->is($pattern) && ! $request->isMethod('GET')) {
                return $this->deny($request, 'Sensitive security, password, 2FA, payment, and account-deletion actions are blocked during impersonation.');
            }
        }

        if ($request->isMethod('DELETE')) {
            return $this->deny($request, 'Delete actions are blocked during admin impersonation.');
        }

        // 3. Enforce read-only impersonation mode
        $readOnly = (bool) $request->session()->get('impersonation_read_only', false);
        if ($readOnly && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $this->deny($request, 'This impersonation session is in READ-ONLY mode. Exit impersonation to make administrative edits.');
        }

        return $next($request);
    }

    protected function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        return response($message, 403);
    }
}
