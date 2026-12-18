<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

return [
    'name' => env('APP_NAME', 'Remitova'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'seed_profile' => env('SEED_PROFILE', 'quick'),
    'remitova_primary_domain' => env('REMITOVA_PRIMARY_DOMAIN', 'remitova.co.ke'),
    'url' => env('APP_URL', 'http://localhost'),
    'asset_url' => env('ASSET_URL'),
    'timezone' => env('APP_TIMEZONE', 'Africa/Nairobi'),
    'locale' => env('APP_LOCALE', 'en'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),
    'faker_locale' => 'en_US',
    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],
    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
    ],
    'installed' => (bool) env('APP_INSTALLED', false),
    'force_https' => (bool) env('FORCE_HTTPS', false),
    'security_frame_options' => env('SECURITY_FRAME_OPTIONS', 'SAMEORIGIN'),
];
