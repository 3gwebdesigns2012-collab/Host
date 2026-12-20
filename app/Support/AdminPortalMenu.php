<?php

namespace App\Support;

use App\Http\Middleware\SupportStaffAccessMiddleware;
use App\Models\User;

/**
 * The Admin Portal drawer/tab menu (spec §2.2). Shared by the admin layout
 * and the site drawer so an admin only ever sees admin portal tabs —
 * external/public pages are never rendered for admin accounts.
 */
class AdminPortalMenu
{
    /**
     * @return array<string, list<array{0: string, 1: string, 2: string}>>
     */
    public static function groups(?User $adminUser): array
    {
        $adminNav = self::baseGroups();

        if ($adminUser && $adminUser->isGlobalSuperAdmin()) {
            $adminNav = array_merge([
                '0. Multi-Country Tenants' => [
                    ['admin.tenants.index', 'admin.tenants.index', '🌍 All Tenants & Global Stats'],
                    ['admin.tenants.create', 'admin.tenants.create', '🚀 Launch Country (13-Step)'],
                ],
            ], $adminNav);
        }

        // Strict allowlist filter for Support Staff: customer accounts, support
        // tickets and communications only.
        if ($adminUser && $adminUser->isSupportStaff()) {
            $filteredNav = [];
            foreach ($adminNav as $grpName => $grpItems) {
                $kept = array_values(array_filter(
                    $grpItems,
                    static fn ($item) => SupportStaffAccessMiddleware::isRouteAllowedForSupport($item[0])
                ));
                if ($kept !== []) {
                    $filteredNav[$grpName] = $kept;
                }
            }
            $adminNav = $filteredNav;
        }

        // RBAC: hide groups where the user holds no permission for any tab.
        if ($adminUser) {
            $rbacFiltered = [];
            foreach ($adminNav as $grpName => $grpItems) {
                $kept = array_values(array_filter(
                    $grpItems,
                    static fn ($item) => self::tabPermitted($adminUser, $item[0])
                ));
                if ($kept !== []) {
                    $rbacFiltered[$grpName] = $kept;
                }
            }
            $adminNav = $rbacFiltered !== [] ? $rbacFiltered : $adminNav;
        }

        return $adminNav;
    }

    /**
     * Map a nav route name to a representative permission key.
     */
    private static function tabPermitted(User $user, string $routeName): bool
    {
        // Legacy full admins bypass (isAdmin() path already grants '*').
        try {
            if ($user->isFullAdmin()) {
                return true;
            }
        } catch (\Throwable) {
        }

        $map = [
            'remitova.admin' => 'admin.reports.view',
            'admin.billing' => 'admin.orders.view',
            'admin.remitova.operations' => 'admin.orders.view',
            'admin.remitova.orders' => 'admin.orders.view',
            'admin.remitova.catalog' => 'admin.products.view',
            'admin.remitova.isp' => 'admin.isp.plans.view',
            'admin.users.index' => 'admin.clients.view',
            'admin.profile' => 'client.account.view',
            'admin.settings.professionals' => 'admin.system.settings.view',
            'admin.settings.currencies' => 'admin.system.currencies.view',
            'admin.reports.index' => 'admin.reports.view',
            'admin.ops.support' => 'admin.tickets.view',
            'admin.sms.index' => 'admin.marketing.manage',
            'admin.communications.bulk' => 'admin.marketing.manage',
            'admin.communications.email-tracking' => 'admin.marketing.manage',
            'admin.settings.emails' => 'admin.system.email_templates.view',
            'admin.settings.messaging-providers' => 'admin.system.settings.view',
            'admin.settings.notifications' => 'admin.system.settings.view',
            'admin.pages.index' => 'admin.content.pages.view',
            'admin.blog.index' => 'admin.content.blog.manage',
            'admin.settings.seo' => 'admin.content.seo.edit',
            'admin.menus.index' => 'admin.content.menu.view',
            'admin.ops.affiliates' => 'admin.affiliates.view',
            'admin.settings.security' => 'admin.system.settings.view',
            'admin.roles.index' => 'admin.staff.roles.view',
            'admin.audit-logs.index' => 'admin.system.audit_log.view',
            'admin.cron.index' => 'admin.system.cron.view',
            'admin.system-health.index' => 'admin.system.view',
            'admin.tenants.index' => 'admin.system.settings.view',
        ];

        $key = $map[$routeName] ?? 'admin.'.$routeName;

        return $user->hasPermission($key);
    }

    /**
     * @return array<string, list<array{0: string, 1: string, 2: string}>>
     */
    private static function baseGroups(): array
    {
        return [
            'Remitova operations' => [
                ['remitova.admin', 'remitova.admin', '📊 Operations overview'],
                ['admin.remitova.operations', 'admin.remitova.operations*', '🧾 Orders, billing & support'],
                ['admin.remitova.orders', 'admin.remitova.orders*', '📦 Order flow & fulfillment'],
                ['admin.remitova.catalog', 'admin.remitova.catalog*', '🧩 Services & packages'],
                ['admin.remitova.isp', 'admin.remitova.isp*', '📡 ISP control centre'],
                ['admin.users.index', 'admin.users.index', '👥 Client accounts'],
                ['admin.profile', 'admin.profile*', '👤 Admin profile'],
            ],
            'Services & hosting' => [
                ['admin.remitova.catalog', 'admin.remitova.catalog*', '📚 Service catalog'],
                ['admin.remitova.operations', 'admin.remitova.operations*', '☁️ Hosting servers & instances'],
                ['admin.remitova.catalog', 'admin.remitova.catalog*', '🌐 Domain pricing & requests'],
                ['admin.remitova.catalog', 'admin.remitova.catalog*', '📦 Service packages'],
                ['admin.settings.professionals', 'admin.settings.professionals*', '👩‍💻 IT specialist directory'],
            ],
            'Billing & payments' => [
                ['admin.billing', 'admin.billing', '🧾 WHMCS billing & hosting'],
                ['admin.remitova.operations', 'admin.remitova.operations*', '🧾 Invoices & transactions'],
                ['admin.remitova.operations', 'admin.remitova.operations*', '💳 Payment gateways & invoices'],
                ['admin.settings.currencies', 'admin.settings.currencies*', '💱 Currencies & regional pricing'],
                ['admin.reports.index', 'admin.reports.*', '📈 Billing reports'],
            ],
            'Support & communications' => [
                ['admin.ops.support', 'admin.ops.support*', '🎧 Support tickets'],
                ['admin.sms.index', 'admin.sms.*', '📱 SMS center'],
                ['admin.communications.bulk', 'admin.communications.bulk*', '📣 Email & SMS campaigns'],
                ['admin.communications.email-tracking', 'admin.communications.email-tracking*', '✉️ Email activity'],
                ['admin.settings.emails', 'admin.settings.emails*', '⚙️ SMTP & email templates'],
                ['admin.settings.messaging-providers', 'admin.settings.messaging-providers*', '💬 SMS & WhatsApp providers'],
                ['admin.settings.notifications', 'admin.settings.notifications*', '🔔 Notification templates'],
            ],
            'Content, SEO & growth' => [
                ['admin.pages.index', 'admin.pages.*', '📄 CMS pages & metadata'],
                ['admin.blog.index', 'admin.blog.index', '✍️ Insights & articles'],
                ['admin.settings.seo', 'admin.settings.seo*', '🔍 SEO, sitemap & robots'],
                ['admin.menus.index', 'admin.menus.*', '🧭 Navigation menus'],
                ['admin.ops.affiliates', 'admin.ops.affiliates*', '🤝 Affiliates'],
            ],
            'Security & platform' => [
                ['admin.settings.security', 'admin.settings.security*', '🛡️ Security & 2FA'],
                ['admin.roles.index', 'admin.roles.*', '🔑 Roles & permissions'],
                ['admin.audit-logs.index', 'admin.audit-logs.*', '📜 Audit logs'],
                ['admin.remitova.operations', 'admin.remitova.operations*', '🔌 Integrations & API access'],
                ['admin.cron.index', 'admin.cron.*', '⏱️ Scheduled tasks'],
                ['admin.system-health.index', 'admin.system-health.*', '🩺 System health'],
                ['admin.tenants.index', 'admin.tenants.index', '🌍 Regional tenants'],
            ],
        ];
    }
}
