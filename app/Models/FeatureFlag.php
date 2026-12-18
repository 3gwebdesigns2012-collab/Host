<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

class FeatureFlag extends Model
{
    protected $fillable = [
        'key',
        'pillar',
        'name',
        'description',
        'is_enabled',
        'is_kill_switch',
        'rollout_percent',
        'config_json',
        'updated_by',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'is_kill_switch' => 'boolean',
        'rollout_percent' => 'integer',
        'config_json' => 'array',
    ];

    protected static ?array $requestMap = null;

    protected static ?int $requestAppId = null;

    public static function enabled(string $key, bool $default = false): bool
    {
        try {
            $appId = spl_object_id(app());
            if (self::$requestMap === null || self::$requestAppId !== $appId) {
                self::$requestMap = Cache::remember('kad_feature_flags_map_v1', 120, static function (): array {
                    return self::query()->pluck('is_enabled', 'key')->map(fn ($v) => (bool) $v)->all();
                });
                self::$requestAppId = $appId;
            }

            return array_key_exists($key, self::$requestMap) ? (bool) self::$requestMap[$key] : $default;
        } catch (Throwable) {
            return $default;
        }
    }

    public static function clearCache(): void
    {
        self::$requestMap = null;
        self::$requestAppId = null;
        try {
            Cache::forget('kad_feature_flags_map_v1');
        } catch (Throwable) {
            // Safe ignore
        }
    }
}
