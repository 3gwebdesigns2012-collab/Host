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
