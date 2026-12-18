<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobileAppConfig extends Model
{
    protected $fillable = [
        'platform',
        'app_name',
        'bundle_id',
        'latest_version',
        'min_supported_version',
        'force_update',
        'store_url',
        'deep_link_scheme',
        'apple_team_id',
        'android_sha256_cert',
        'release_notes',
        'push_topics_json',
        'bottom_nav_json',
        'feature_toggles_json',
        'offline_cache_ttl_minutes',
        'is_active',
    ];

    protected $casts = [
        'force_update' => 'boolean',
        'push_topics_json' => 'array',
        'bottom_nav_json' => 'array',
        'feature_toggles_json' => 'array',
        'offline_cache_ttl_minutes' => 'integer',
        'is_active' => 'boolean',
    ];
}
