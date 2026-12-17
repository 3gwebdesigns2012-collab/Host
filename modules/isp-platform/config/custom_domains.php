<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Add-on domains
    |--------------------------------------------------------------------------
    |
    | A reseller attaches their own domain; once the DNS TXT record proves ownership and the domain
    | points at the platform (CNAME, or an address of the platform), the reseller's portal is served
    | from the root of that domain and their sign-in page, console and legal pages are branded for it.
    |
    */

    // Where a reseller points their CNAME. Defaults to the host in APP_URL.
    'cname_target' => env('CUSTOM_DOMAIN_CNAME') ?: (string) parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST),

    // How many domains one reseller may attach.
    'max_per_reseller' => (int) env('CUSTOM_DOMAIN_MAX', 5),

    // How long a host → reseller lookup is cached (seconds). Changes made in the console clear it at once.
    'cache_seconds' => (int) env('CUSTOM_DOMAIN_CACHE_SECONDS', 60),

    // Serve the reseller console (/login, /dashboard, /reseller/*) from a custom domain as well as the portal.
    'console' => (bool) env('CUSTOM_DOMAIN_CONSOLE', true),

    // Plans that include add-on domains when the plan row carries no explicit "custom_domain" limit.
    'plans' => ['growth', 'growth_annual', 'enterprise', 'enterprise_annual'],

    // Shared secret for the TLS helpers (ACME challenge registration and the on-demand TLS ask endpoint).
    // Leave empty to keep them switched off.
    'tls_secret' => env('CUSTOM_DOMAIN_TLS_SECRET'),
];
