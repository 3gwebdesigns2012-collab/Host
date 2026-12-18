<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\FeatureFlag;
use App\Models\MobileAppConfig;
use Illuminate\Database\Seeder;

/**
 * Seeder 45 (Part 44): Mobile App Config (iOS, Android, Shared deep linking)
 * + Part 7 Global Feature Flags & Emergency Kill Switches.
 */
class MobileAppConfigSeeder extends Seeder
{
    public function run(): void
    {
        $configs = [
            [
                'platform' => 'ios',
                'app_name' => 'Remitova',
                'bundle_id' => 'com.remitova.app',
                'latest_version' => '1.0.0',
                'min_supported_version' => '1.0.0',
                'force_update' => false,
                'store_url' => '',
                'deep_link_scheme' => 'remitova',
                'apple_team_id' => null,
                'android_sha256_cert' => null,
                'release_notes' => 'Initial iOS starter configuration (configure Apple Team ID & Store URL in Admin).',
                'push_topics_json' => ['service_updates', 'project_updates', 'new_messages', 'support_replies'],
                'bottom_nav_json' => [
                    ['key' => 'home', 'label' => 'Home', 'path' => '/'],
                    ['key' => 'services', 'label' => 'Services', 'path' => '/services'],
                    ['key' => 'packages', 'label' => 'Packages', 'path' => '/packages'],
                    ['key' => 'support', 'label' => 'Support', 'path' => '/support'],
                    ['key' => 'account', 'label' => 'Account', 'path' => '/portal'],
                ],
                'feature_toggles_json' => [
                    'voice_search' => true,
                    'project_tracking' => true,
                    'biometric_login' => false,
                    'offline_browse' => true,
                    'service_catalog' => true,
                ],
                'offline_cache_ttl_minutes' => 60,
                'is_active' => false,
            ],
            [
                'platform' => 'android',
                'app_name' => 'Remitova',
                'bundle_id' => 'com.remitova.app',
                'latest_version' => '1.0.0',
                'min_supported_version' => '1.0.0',
                'force_update' => false,
                'store_url' => '',
                'deep_link_scheme' => 'remitova',
                'apple_team_id' => null,
                'android_sha256_cert' => null,
                'release_notes' => 'Initial Android starter configuration (configure SHA-256 signing cert & Play URL in Admin).',
                'push_topics_json' => ['service_updates', 'project_updates', 'new_messages', 'support_replies'],
                'bottom_nav_json' => [
                    ['key' => 'home', 'label' => 'Home', 'path' => '/'],
                    ['key' => 'services', 'label' => 'Services', 'path' => '/services'],
                    ['key' => 'packages', 'label' => 'Packages', 'path' => '/packages'],
                    ['key' => 'support', 'label' => 'Support', 'path' => '/support'],
                    ['key' => 'account', 'label' => 'Account', 'path' => '/portal'],
                ],
                'feature_toggles_json' => [
                    'voice_search' => true,
                    'project_tracking' => true,
                    'biometric_login' => false,
                    'offline_browse' => true,
                    'mpesa_stk_native' => true,
                ],
                'offline_cache_ttl_minutes' => 60,
                'is_active' => false,
            ],
            [
                'platform' => 'shared',
                'app_name' => 'Remitova',
                'bundle_id' => 'com.remitova.app',
                'latest_version' => '1.0.0',
                'min_supported_version' => '1.0.0',
                'force_update' => false,
                'store_url' => '',
                'deep_link_scheme' => 'remitova',
                'apple_team_id' => null,
                'android_sha256_cert' => null,
                'release_notes' => 'Shared REST API v1/mobile bootstrap config and universal link paths.',
                'push_topics_json' => ['general_announcements', 'security_alerts'],
                'bottom_nav_json' => ['/services/*', '/packages/*', '/projects/*', '/support/*', '/portal/*'],
                'feature_toggles_json' => [
                    'universal_links' => true,
                    'app_links' => true,
                    'smart_app_banner' => false,
                    'guest_browsing' => true,
                ],
                'offline_cache_ttl_minutes' => 120,
                'is_active' => false,
            ],
        ];

        foreach ($configs as $cfg) {
            $existing = MobileAppConfig::query()->where('platform', $cfg['platform'])->first();
            if (! $existing) {
                MobileAppConfig::query()->create($cfg);
                continue;
            }

            $storedSurface = strtolower(implode(' ', [
                (string) $existing->app_name,
                (string) $existing->release_notes,
                (string) $existing->deep_link_scheme,
                json_encode($existing->push_topics_json ?? []),
                json_encode($existing->bottom_nav_json ?? []),
                json_encode($existing->feature_toggles_json ?? []),
            ]));
            $legacySurface = preg_match('/automotive|auto deals|voitures|vehicles?|\\bcars?\\b|listing[_ -]?(updates?|published|sold|pending|expired)|dealers?|auctions?|rentals?|vehicle imports?|\\/cars|\\/dealers|\\/live-auctions|\\/rentals|\\/import/i', $storedSurface) === 1;
            if ($legacySurface) {
                foreach (['store_url', 'apple_team_id', 'android_sha256_cert', 'is_active'] as $preserved) {
                    $cfg[$preserved] = $existing->{$preserved};
                }
                $existing->fill($cfg)->save();
                continue;
            }

            // Remove obvious demo credentials from already-seeded Remitova rows without
            // overwriting real store links, signing fingerprints, or administrator settings.
            $cleanPlaceholders = [];
            if (in_array((string) $existing->apple_team_id, ['TEAMID0000', 'TEAMID1234'], true)) {
                $cleanPlaceholders['apple_team_id'] = null;
            }
            if (preg_match('/^(?:00:){31}00$/i', (string) $existing->android_sha256_cert)) {
                $cleanPlaceholders['android_sha256_cert'] = null;
            }
            if ($cleanPlaceholders !== []) {
                $existing->fill($cleanPlaceholders)->save();
            }
        }

        // Part 7 Global Feature Flags + Emergency Kill Switches (all optional domains OFF by default)
        $flags = [
            ['services.catalog', 'IT', 'Digital Services Catalog', 'Browse published software, cloud, hosting and IT support services.', true, false],
            ['services.hosting', 'IT', 'Hosting and Cloud Services', 'Enable Remitova hosting and cloud service workflows.', true, false],
            ['services.domains', 'IT', 'Domain Service Requests', 'Allow authenticated clients to submit domain service requests.', true, false],
            ['projects.briefs', 'IT', 'Digital Project Briefs', 'Collect requirements, integrations, constraints and delivery goals.', true, false],
            ['projects.delivery', 'IT', 'Project Delivery Tracking', 'Share milestones and approved progress updates in the client workspace.', true, false],
            ['billing.local_currency', 'IT', 'Regional Currency Display', 'Display converted prices in supported local currencies while keeping USD as the base.', true, false],
            ['security.account_protection', 'IT', 'Account Security Controls', 'Enable account verification and security notifications.', true, false],
            ['support.sla_escalation', 'IT', 'Support SLA Escalation', 'Escalate high-priority support requests nearing their response target.', true, false],
            ['search.synonyms_expansion', 'IT', 'Service Catalog Search Synonyms', 'Expand relevant terms when searching software and technology services.', true, false],
            ['search.fuzzy_tolerance', 'IT', 'Service Catalog Typo Tolerance', 'Offer typo-tolerant search for published services and packages.', true, false],
            ['search.voice_mode', 'IT', 'Voice Search', 'Allow supported mobile clients to dictate catalog searches.', true, false],
            ['search.analytics_tracker', 'IT', 'Search Analytics', 'Measure catalog searches and zero-result queries for service improvements.', true, false],
            ['admin.session_manager', 'OPS', 'Active Session Revocation', 'Inspect and revoke active user and administrator sessions.', true, false],
            ['admin.queue_cron_console', 'OPS', 'Queue and Scheduled Task Health', 'Monitor failed jobs, scheduled tasks and cache status.', true, false],
            ['emergency.kill_switch', 'OPS', 'Emergency Maintenance Kill Switch', 'Show maintenance response to non-administrator requests.', false, true],
            ['emergency.read_only_mode', 'OPS', 'Emergency Read-Only Mode', 'Block public data mutations except approved authentication and admin actions.', false, true],
            ['emergency.pause_registrations', 'OPS', 'Pause New Registrations', 'Temporarily suspend new account signups.', false, true],
            ['emergency.pause_checkout', 'OPS', 'Pause Payment Checkouts', 'Temporarily pause new invoice payments.', false, true],
            ['mobile_app.enabled', 'MOBILE', 'Mobile App API and Smart Banner', 'Enable the Remitova mobile bootstrap and deep-link support.', false, false],
            ['mobile_app.push_tokens', 'MOBILE', 'Mobile Push Device Registration', 'Accept iOS and Android push tokens from configured clients.', false, false],
            ['integrations.hub_enabled', 'IT', 'External Integrations Hub', 'Allow administrator-approved software and business integrations to sync.', false, false],
            ['ai.deep_routing_enabled', 'IT', 'AI Provider Routing', 'Route approved support and service tasks through configured AI providers.', false, false],
        ];

        $activeKeys = array_column($flags, 0);
        FeatureFlag::query()->whereNotIn('key', $activeKeys)->where(function ($query): void {
            foreach (['listing.%', 'dealer.%', 'buyer.%', 'marketplace.%', 'vertical.%', 'finance.%', 'web3.%'] as $pattern) {
                $query->orWhere('key', 'like', $pattern);
            }
            $query->orWhereIn('key', ['search.plate_vin_chassis', 'dashboard.dealer_deep_tools', 'dashboard.buyer_deep_tools']);
        })->update([
            'name' => 'Retired legacy marketplace feature',
            'description' => 'This marketplace feature was retired during the Remitova digital-services transition.',
            'is_enabled' => false,
        ]);

        foreach ($flags as [$key, $pillar, $name, $desc, $enabled, $kill]) {
            $flag = FeatureFlag::query()->firstOrNew(['key' => $key]);
            $isNew = ! $flag->exists;
            $flag->fill(['pillar' => $pillar, 'name' => $name, 'description' => $desc, 'is_kill_switch' => $kill, 'rollout_percent' => 100]);
            if ($isNew) $flag->is_enabled = $enabled;
            $flag->save();
        }

        FeatureFlag::clearCache();
    }
}
