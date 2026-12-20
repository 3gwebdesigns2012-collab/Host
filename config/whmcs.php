<?php

return [
    /*
    |--------------------------------------------------------------------------
    | WHMCS integration
    |--------------------------------------------------------------------------
    | WHMCS is the backend for hosting & domain products (same database as
    | Laravel, table prefix tbl). Laravel stays the front end: all user-facing
    | pages render from Laravel; WHMCS controllers are reached through the
    | proxy mounts in the root .htaccess (/hosting, /domains, /cart, ...).
    | Nothing user-facing ever links to /whmcs/... (see WHMCS-INTEGRATION.md).
    */

    // Master switch: false => catalog reads fail soft, proxies disabled.
    'enabled' => (bool) env('WHMCS_ENABLED', true),

    // Public URL of the WHMCS installation — always the SITE ROOT (SystemURL),
    // never /whmcs. Emails, invoices and gateway callbacks must be root-based.
    'system_url' => rtrim((string) env('WHMCS_SYSTEM_URL', env('APP_URL', 'https://remitova.co.ke')), '/'),

    // Absolute server path of the WHMCS install (private; never linked).
    'path' => env('WHMCS_PATH'),

    // Shared secret for Laravel -> WHMCS SSO token HMACs.
    'sso_secret' => env('WHMCS_SSO_SECRET'),

    // Admin straight-SSO: admins never navigate to a /whmcs folder.
    'admin_sso' => (bool) env('WHMCS_ADMIN_SSO', true),

    // WHMCS Local API credentials (WHMCS admin profile -> API tab).
    // Used server-to-server only; never exposed to the browser.
    'api_identifier' => env('WHMCS_API_IDENTIFIER'),
    'api_access_hash' => env('WHMCS_API_ACCESS_HASH'),

    // Browser entry points for the SSO handoff. Empty = WHMCS side not
    // deployed yet => the SSO endpoints soft-land back on Laravel with a
    // notice instead of 500/404. Both must be ROOT-based (SystemURL) —
    // never a /whmcs/... path (see WHMCS-INTEGRATION.md §2).
    'sso_entry' => rtrim((string) env('WHMCS_SSO_ENTRY', ''), '/'),
    'admin_sso_entry' => rtrim((string) env('WHMCS_ADMIN_SSO_ENTRY', ''), '/'),

    // Root-based WHMCS-side admin SSO handler (public/sso-admin.php): it
    // validates the token, performs a real WHMCS admin login server-side and
    // lands the browser on /whmadmin. Empty = handler disabled => soft-land.
    'admin_sso_handler' => rtrim((string) env('WHMCS_ADMIN_SSO_HANDLER', 'https://remitova.co.ke/sso-admin.php'), '/'),

    // Tables Laravel may read/write in the shared database (ownership map:
    // WHMCS owns clients/products/orders; Laravel owns users/auth/blog/ISP
    // billing settings). Anything else needs an explicit decision first.
    'tables' => [
        'clients' => 'tblclients',
        'products' => 'tblproducts',
        'product_groups' => 'tblproductgroups',
        'product_pricing' => 'tblpricing',
        'orders' => 'tblorders',
        'invoices' => 'tblinvoices',
        'sessions' => 'tblsessions',
    ],
];
