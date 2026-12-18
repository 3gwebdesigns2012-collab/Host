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

/**
 * Enforces strict least-privilege RBAC for Support Staff inside the shared /admin portal.
 *
 * Support Staff share the Admin portal for:
 *  - Managing customer accounts and routine account-verification requests
 *  - Supporting clients through service enquiries, support tickets, FAQs and approved communications
 *  - Reviewing customer feedback and escalating sensitive account or payment issues
 *
 * Support Staff are STRICTLY DENIED (403) all:
 *  - Platform settings, branding, menus, cron, SEO, AI, security, backups, roles, Part 7 flags
 *  - Payments, transactions, subscriptions, packages, coupons, payouts, mass M-Pesa payouts,
 *    BI/finance/eTIMS, revenue exports, affiliate payouts, sales-agent commission bonuses
 *  - Multi-tenancy management (/admin/tenants*), user impersonation & permanent user deletion
 */
class SupportStaffAccessMiddleware
{
    /**
     * Explicit route-name allowlist (deny-by-default so newly added settings/payment routes never leak).
     *
     * @var list<string>
     */
    public const ALLOWED_ROUTES = [
        'admin.home',
        'admin.index',
        'admin.dashboard',
        'admin.profile',
        'admin.profile.update',
        'admin.global-search',
        'admin.users.index',
        'admin.users.online',
        'admin.users.show',
        'admin.users.update',
        'admin.users.activate',
        'admin.users.suspend',
        'admin.users.ban-account',
        'admin.users.verify-account',
        'admin.ops.support',
        'admin.ops.support.assign',
        'admin.ops.support.resolve',
        'admin.fraud.index',
        'admin.fraud.users',
        'admin.fraud.resolve',
        'admin.faqs.index',
        'admin.faqs.store',
        'admin.testimonials.index',
        'admin.sms.index',
        'admin.sms.send-single',
        'admin.communications.email-tracking',
    ];

    public static function allowsRoute(?string $routeName): bool
    {
        if (! $routeName) {
            return false;
        }

        // Belt-and-suspenders hard block on any settings / payments / finance / tenant route name
        foreach ([
            'admin.settings.',
            'admin.payments.',
            'admin.transactions.',
            'admin.subscriptions.',
            'admin.payouts.',
            'admin.sales-agents.',
            'admin.bi.',
            'admin.revenue.',
            'admin.tenants.',
            'admin.part7.',
            'admin.roles.',
            'admin.permissions.',
            'admin.backups.',
            'admin.cron.',
            'admin.menus.',
            'admin.system',
            'admin.audit-log',
            'admin.ops.affiliates',
            'admin.ops.api',
            'admin.professionals.packages',
            'admin.professionals.subscriptions',
        ] as $deniedPrefix) {
            if (str_starts_with($routeName, $deniedPrefix)) {
                return false;
            }
        }

        return in_array($routeName, self::ALLOWED_ROUTES, true);
    }

    public static function isRouteAllowedForSupport(?string $routeName): bool
    {
        return self::allowsRoute($routeName);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! method_exists($user, 'isSupportStaff') || ! $user->isSupportStaff()) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if (! self::allowsRoute($routeName)) {
            $message = 'Support Staff access is limited to client accounts, service support, and approved communications. Settings, billing, payouts, and tenant administration require an Administrator account.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }
}
