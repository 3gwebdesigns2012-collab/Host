<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds the WHMCS-style action API credentials (`/api.php` identifier + secret).
 *
 * Idempotent: credentials are generated once and never rotated by deploys —
 * operators rotate them from Admin → Settings → API Credentials Vault.
 */
class ActionApiSeeder extends Seeder
{
    public function run(): void
    {
        if (Setting::getValue('api.action_identifier', '') === '') {
            Setting::setValue(
                'api.action_identifier',
                'rmt_'.Str::lower(Str::random(14)),
                'api_credentials',
                'string',
                false,
                'Action API Identifier (/api.php)',
                'Identifier sent with every /api.php action request.',
            );
        }

        if (Setting::getValue('api.action_secret', '') === '') {
            Setting::setValue(
                'api.action_secret',
                Str::random(48),
                'api_credentials',
                'string',
                false,
                'Action API Secret (/api.php)',
                'Shared secret sent with every /api.php action request. Rotate to invalidate old integrations.',
            );
        }

        if (Setting::getValue('api.action_ip_allowlist', null) === null) {
            Setting::setValue(
                'api.action_ip_allowlist',
                '',
                'api_credentials',
                'string',
                false,
                'Action API IP Allowlist',
                'Comma-separated IP addresses allowed to call /api.php. Empty = allow all.',
            );
        }
    }
}
