<?php

/*
 * Role-Based Portal Architecture — permission catalog.
 * Permission keys follow {portal}.{module}.{action}. Roles grant wildcard
 * patterns (admin.*, admin.orders.*) and may deny exceptions (admin.staff.*).
 */

return [
    'portals' => [
        'admin' => ['label' => 'Admin Portal', 'route' => 'admin.dashboard', 'session_minutes' => 30],
        'client' => ['label' => 'Client Portal', 'route' => 'remitova.dashboard', 'session_minutes' => 120],
        'sales' => ['label' => 'Sales Agent Portal', 'route' => 'sales-agent.dashboard', 'session_minutes' => 120],
        'technician' => ['label' => 'Technician Portal', 'route' => 'portals.technician', 'session_minutes' => 60],
        'reseller' => ['label' => 'Reseller Portal', 'route' => 'portals.reseller', 'session_minutes' => 120],
        'isp' => ['label' => 'ISP Billing Portal', 'route' => 'remitova.portal.isp', 'session_minutes' => 120],
        'affiliate' => ['label' => 'Affiliate Portal', 'route' => 'portals.affiliate', 'session_minutes' => 240],
        'vendor' => ['label' => 'Vendor Portal', 'route' => 'portals.vendor', 'session_minutes' => 120],
    ],

    'modules' => [
        'admin' => ['system', 'staff', 'clients', 'orders', 'invoices', 'transactions', 'credit_notes', 'debit_notes', 'quotes', 'promotions', 'coupons', 'tax_rules', 'products', 'services', 'domains', 'tlds', 'tickets', 'knowledgebase', 'announcements', 'downloads', 'resellers', 'sales_agents', 'affiliates', 'leads', 'reports', 'marketing', 'content', 'vendors', 'marketplace', 'fraud', 'isp', 'menus', 'audit_log', 'api_keys', 'backup', 'cron', 'servers', 'registrars', 'gateways', 'currencies', 'templates', 'email_templates', 'modules_registry'],
        'client' => ['account', 'orders', 'invoices', 'transactions', 'quotes', 'credits', 'payment_methods', 'services', 'domains', 'downloads', 'licenses', 'tickets', 'knowledgebase', 'announcements', 'affiliate', 'reseller', 'isp', 'notifications'],
        'sales' => ['dashboard', 'leads', 'clients', 'quotes', 'orders', 'products', 'promotions', 'commissions', 'targets', 'team', 'reports', 'tickets', 'notes', 'activity'],
        'technician' => ['dashboard', 'tickets', 'services', 'domains', 'servers', 'clients', 'knowledgebase', 'fulfillments', 'audit_log', 'activity'],
        'reseller' => ['dashboard', 'balance', 'ledger', 'clients', 'services', 'domains', 'orders', 'invoices', 'transactions', 'products', 'pricing', 'storefront', 'tickets', 'reports', 'payouts', 'affiliates', 'staff', 'settings'],
        'isp' => ['dashboard', 'plans', 'subscriptions', 'subscribers', 'invoices', 'payments', 'usage', 'network', 'service_areas', 'equipment', 'tickets', 'reports', 'settings'],
        'affiliate' => ['dashboard', 'referrals', 'commissions', 'payouts', 'marketing', 'reports', 'profile'],
        'vendor' => ['dashboard', 'products', 'orders', 'sales', 'commissions', 'payouts', 'reviews', 'reports', 'profile'],
    ],

    'actions' => ['view', 'create', 'edit', 'delete', 'manage', 'export', 'approve', 'pay', 'refund', 'send', 'configure'],

    // Extra module-specific actions beyond the generic action list.
    'extra_actions' => [
        'admin.orders' => ['mark_paid', 'retry_fulfillment', 'force_activate', 'cancel', 'impersonate'],
        'admin.clients' => ['impersonate', 'notes', 'groups', 'custom_fields', 'credits', 'users'],
        'admin.services' => ['suspend', 'unsuspend', 'terminate', 'change_package', 'change_password', 'renew', 'upgrade', 'downgrade', 'usage'],
        'admin.domains' => ['register', 'transfer', 'renew', 'nameservers', 'dns', 'contact', 'lock', 'epp', 'sync', 'bulk_sync', 'pricing'],
        'admin.tickets' => ['reply', 'assign', 'close', 'reopen', 'merge', 'split', 'notes', 'departments', 'priorities', 'statuses', 'canned_responses', 'escalation'],
        'admin.system' => ['settings', 'modules', 'templates', 'email_templates', 'currencies', 'tax', 'gateways', 'servers', 'registrars', 'cron', 'backup', 'audit_log', 'api_keys'],
        'admin.staff' => ['roles', 'permissions', 'activity'],
        'admin.reports' => ['sales', 'revenue', 'tax', 'refunds', 'aging', 'clients', 'services', 'resellers', 'affiliates', 'custom'],
        'client.services' => ['sso', 'upgrade', 'downgrade', 'cancel', 'renew', 'password', 'usage'],
        'client.domains' => ['nameservers', 'dns', 'contact', 'lock', 'epp', 'renew', 'auto_renew'],
        'client.invoices' => ['pay', 'download'],
        'client.account' => ['password', '2fa', 'users', 'notifications'],
        'isp.subscriptions' => ['suspend', 'resume', 'terminate'],
        'isp.subscribers' => ['kyc'],
        'isp.usage' => ['import'],
        'technician.services' => ['suspend', 'unsuspend', 'terminate', 'change_password', 'change_package', 'reboot', 'usage', 'provisioning'],
        'technician.tickets' => ['reply', 'assign', 'close', 'reopen', 'escalate', 'notes', 'merge', 'split'],
        'reseller.clients' => ['create', 'edit', 'delete'],
        'reseller.storefront' => ['domain', 'branding', 'pages', 'seo'],
    ],

    /*
     * Default roles (spec §1.3). allow/deny are wildcard patterns over
     * {portal}.{module}.{action} keys. '*' matches everything below the prefix.
     */
    'roles' => [
        'super_admin' => ['name' => 'Super Admin', 'portal' => 'admin', 'description' => 'Full access, can manage admins, billing settings, modules', 'allow' => ['*'], 'deny' => []],
        'admin' => ['name' => 'Admin', 'portal' => 'admin', 'description' => 'Full operational access except admin management and system settings', 'allow' => ['admin.*'], 'deny' => ['admin.staff.*', 'admin.system.settings.*']],
        'billing_admin' => ['name' => 'Billing Admin', 'portal' => 'admin', 'description' => 'Invoices, payments, refunds, tax, reports', 'allow' => ['admin.invoices.*', 'admin.transactions.*', 'admin.credit_notes.*', 'admin.debit_notes.*', 'admin.quotes.*', 'admin.promotions.*', 'admin.coupons.*', 'admin.tax_rules.*', 'admin.reports.*', 'admin.clients.view', 'admin.clients.credits.*', 'admin.orders.view'], 'deny' => []],
        'support_admin' => ['name' => 'Support Admin', 'portal' => 'admin', 'description' => 'Tickets, clients, services (view only for billing)', 'allow' => ['admin.tickets.*', 'admin.knowledgebase.*', 'admin.announcements.*', 'admin.downloads.*', 'admin.clients.view', 'admin.clients.notes.*', 'admin.services.view', 'admin.domains.view', 'admin.orders.view', 'admin.invoices.view', 'admin.marketing.*', 'admin.content.*'], 'deny' => []],
        'sales_manager' => ['name' => 'Sales Manager', 'portal' => 'sales', 'description' => 'All sales features, team management, commission approval', 'allow' => ['sales.*', 'client.orders.create', 'client.quotes.*'], 'deny' => []],
        'sales_agent' => ['name' => 'Sales Agent', 'portal' => 'sales', 'description' => 'Own leads, quotes, orders, commissions', 'allow' => ['sales.dashboard.*', 'sales.leads.*', 'sales.clients.view', 'sales.clients.create', 'sales.quotes.*', 'sales.orders.*', 'sales.products.view', 'sales.promotions.view', 'sales.commissions.view', 'sales.targets.view', 'sales.reports.view', 'sales.tickets.*', 'sales.notes.*', 'sales.activity.view'], 'deny' => ['sales.team.*', 'sales.commissions.approve', 'sales.commissions.pay']],
        'affiliate' => ['name' => 'Affiliate', 'portal' => 'affiliate', 'description' => 'Referral tracking, commissions, payout requests', 'allow' => ['affiliate.*'], 'deny' => ['affiliate.commissions.approve']],
        'technician' => ['name' => 'Technician', 'portal' => 'technician', 'description' => 'Tickets, provisioning, service management', 'allow' => ['technician.dashboard.*', 'technician.tickets.view', 'technician.tickets.reply', 'technician.tickets.assign', 'technician.tickets.close', 'technician.tickets.reopen', 'technician.tickets.notes.*', 'technician.services.view', 'technician.services.change_password', 'technician.services.usage.*', 'technician.services.provisioning.*', 'technician.domains.view', 'technician.domains.nameservers.*', 'technician.domains.dns.*', 'technician.domains.sync', 'technician.servers.view', 'technician.clients.view', 'technician.clients.notes.*', 'technician.knowledgebase.view', 'technician.fulfillments.*', 'technician.activity.view'], 'deny' => ['technician.services.terminate']],
        'senior_technician' => ['name' => 'Senior Technician', 'portal' => 'technician', 'description' => 'Technician + server management, module configuration', 'allow' => ['technician.*', 'admin.servers.*', 'admin.registrars.view'], 'deny' => []],
        'reseller' => ['name' => 'Reseller', 'portal' => 'reseller', 'description' => 'Reseller balance, storefront, end-customer management', 'allow' => ['reseller.*'], 'deny' => ['reseller.staff.roles.*']],
        'reseller_staff' => ['name' => 'Reseller Staff', 'portal' => 'reseller', 'description' => 'Reseller-scoped client support', 'allow' => ['reseller.dashboard.view', 'reseller.clients.view', 'reseller.services.view', 'reseller.domains.view', 'reseller.invoices.view', 'reseller.transactions.view', 'reseller.tickets.*', 'reseller.reports.*'], 'deny' => ['reseller.balance.*', 'reseller.pricing.*', 'reseller.storefront.*', 'reseller.settings.*']],
        'isp_operator' => ['name' => 'ISP Operator', 'portal' => 'isp', 'description' => 'ISP billing, subscriptions, network services', 'allow' => ['isp.*'], 'deny' => []],
        'isp_billing_clerk' => ['name' => 'ISP Billing Clerk', 'portal' => 'isp', 'description' => 'ISP invoices, payments, reconciliation', 'allow' => ['isp.dashboard.view', 'isp.subscribers.view', 'isp.invoices.*', 'isp.payments.*', 'isp.reports.revenue.*', 'isp.reports.reconciliation.*'], 'deny' => ['isp.subscribers.delete']],
        'isp_technician' => ['name' => 'ISP Technician', 'portal' => 'isp', 'description' => 'ISP service provisioning, network diagnostics', 'allow' => ['isp.dashboard.view', 'isp.subscribers.view', 'isp.subscriptions.view', 'isp.subscriptions.suspend', 'isp.subscriptions.resume', 'isp.usage.view', 'isp.network.view', 'isp.equipment.*', 'isp.tickets.*'], 'deny' => []],
        'client_primary' => ['name' => 'Client Primary', 'portal' => 'client', 'description' => 'Full client account access', 'allow' => ['client.*'], 'deny' => []],
        'client_user' => ['name' => 'Client User', 'portal' => 'client', 'description' => 'Scoped client access (per permissions)', 'allow' => ['client.account.view', 'client.account.edit', 'client.orders.view', 'client.invoices.view', 'client.transactions.view', 'client.services.view', 'client.domains.view', 'client.tickets.view', 'client.tickets.create', 'client.downloads.view', 'client.knowledgebase.view', 'client.announcements.view'], 'deny' => ['client.account.password.*', 'client.account.2fa.*', 'client.account.users.*', 'client.payment_methods.*', 'client.services.cancel']],
        'vendor' => ['name' => 'Vendor', 'portal' => 'vendor', 'description' => 'Product listing, sales, payouts', 'allow' => ['vendor.*'], 'deny' => ['vendor.payouts.approve']],
        'sub_admin' => ['name' => 'Sub-Admin', 'portal' => 'admin', 'description' => 'Delegated admin with scoped permissions', 'allow' => ['admin.clients.view', 'admin.orders.view', 'admin.invoices.view', 'admin.services.view', 'admin.domains.view', 'admin.tickets.*', 'admin.reports.*'], 'deny' => ['admin.staff.*', 'admin.system.*', 'admin.fraud.*']],
    ],

    // Legacy users.role string → seeded RBAC role slug (used when no role_user rows exist).
    'legacy_role_map' => [
        'admin' => 'super_admin',
        'super_admin' => 'super_admin',
        'superadmin' => 'super_admin',
        'moderator' => 'admin',
        'editor' => 'support_admin',
        'support' => 'support_admin',
        'support_staff' => 'support_admin',
        'analyst' => 'billing_admin',
        'sales_agent' => 'sales_agent',
        'agent' => 'client_primary',
        'organization' => 'client_primary',
        'user' => 'client_primary',
    ],

    // Permission keys granted when the legacy role string has no catalog entry.
    'legacy_permission_fallback' => [
        'admin' => ['*'],
        'super_admin' => ['*'],
        'superadmin' => ['*'],
        'moderator' => ['admin.*'],
        'editor' => ['admin.content.*', 'admin.blog.*', 'admin.menus.*'],
        'support' => ['admin.tickets.*', 'admin.clients.view', 'admin.services.view', 'admin.orders.view', 'admin.invoices.view', 'admin.knowledgebase.*', 'admin.announcements.*', 'admin.downloads.*', 'admin.marketing.*', 'admin.content.*'],
        'support_staff' => ['admin.tickets.*', 'admin.clients.view', 'admin.services.view', 'admin.orders.view', 'admin.invoices.view', 'admin.knowledgebase.*', 'admin.announcements.*', 'admin.downloads.*', 'admin.marketing.*', 'admin.content.*'],
        'sales_agent' => ['sales.*'],
        'user' => ['client.*'],
        'organization' => ['client.*'],
        'agent' => ['client.*'],
    ],
];
