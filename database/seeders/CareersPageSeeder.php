<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Seeds Remitova careers copy and migrates existing automotive wording in place. */
class CareersPageSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['careers.hero_badge', 'BUILDING DIGITAL SERVICES', 'careers', 'string'],
            ['careers.hero_title', 'Build the Future of Digital Services with Remitova', 'careers', 'string'],
            ['careers.hero_subtitle', 'Join our software, cloud, cybersecurity, design, customer success and digital growth teams helping organizations do more with technology.', 'careers', 'string'],
            ['careers.sales_agent_callout_title', 'Become a Remitova Services Referral Partner', 'careers', 'string'],
            ['careers.sales_agent_callout_body', 'Help businesses discover Remitova software, hosting, cloud and IT support services. Access your partner workspace, approved referral materials and eligible commissions on qualified service orders.', 'careers', 'string'],
            ['careers.culture_note', 'We value practical problem-solving, secure delivery, clear communication, collaboration and continuous learning across distributed teams.', 'careers', 'string'],
            ['careers.resume_max_mb', '5', 'careers', 'integer'],
            ['careers.contact_email', 'careers@remitova.com', 'careers', 'string'],
            ['careers.auto_create_agent_accounts', '1', 'careers', 'boolean'],
        ];
        $legacyCopy = '/automotive|dealership|vehicle|\\bcars?\\b|showroom|inspection|importer|seller/i';

        foreach ($defaults as [$key, $value, $group, $type]) {
            $setting = Setting::query()->where('key', $key)->first();
            if (! $setting) {
                Setting::setValue($key, $value, $group, $type);
                continue;
            }
            if (preg_match($legacyCopy, (string) $setting->value)) {
                Setting::setValue($key, $value, $group, $type);
            }
        }
    }
}
