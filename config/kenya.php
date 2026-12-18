<?php
/*
 * Kenya-region defaults for the Remitova digital-services platform.
 * USD remains the catalog/base currency; the .co.ke storefront presents prices in KES.
 */

return [
    'base_currency' => 'USD',
    'display_currency' => 'KES',
    // Fallback KES per USD for legacy reports only; active catalog conversion uses the currency tables.
    'usd_exchange_rate' => (float) env('KENYA_USD_EXCHANGE_RATE', 130),
    'support_phone' => env('REMITOVA_SUPPORT_PHONE', ''),
    'support_whatsapp' => env('REMITOVA_SUPPORT_WHATSAPP', ''),
    'support_email' => env('MAIL_SUPPORT_ADDRESS', ''),
    'address' => env('REMITOVA_ADDRESS', 'Nairobi, Kenya'),
    'default_county' => env('KENYA_DEFAULT_COUNTY', 'Nairobi'),

    'counties' => [
        'Baringo', 'Bomet', 'Bungoma', 'Busia', 'Elgeyo-Marakwet', 'Embu',
        'Garissa', 'Homa Bay', 'Isiolo', 'Kajiado', 'Kakamega', 'Kericho',
        'Kiambu', 'Kilifi', 'Kirinyaga', 'Kisii', 'Kisumu', 'Kitui',
        'Kwale', 'Laikipia', 'Lamu', 'Machakos', 'Makueni', 'Mandera',
        'Marsabit', 'Meru', 'Migori', 'Mombasa', 'Murang\'a', 'Nairobi',
        'Nakuru', 'Nandi', 'Narok', 'Nyamira', 'Nyandarua', 'Nyeri',
        'Samburu', 'Siaya', 'Taita-Taveta', 'Tana River', 'Tharaka-Nithi',
        'Trans Nzoia', 'Turkana', 'Uasin Gishu', 'Vihiga', 'Wajir', 'West Pokot',
    ],

    // Retained as empty compatibility keys for retired modules. Current Remitova service
    // packages and service pricing are sourced from the USD-base database catalog.
    'bank_rates' => [],
    'subscription_plans' => [],
    'promotion_packages' => [],
    'crsp_presets' => [],
    'kra_max_age_years' => 0,
    'insurance' => [],
];
