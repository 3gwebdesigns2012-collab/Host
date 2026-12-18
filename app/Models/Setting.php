<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class Setting extends Model
{
    protected $fillable = [
        'group',
        'key',
        'value',
        'type',
        'is_encrypted',
        'is_public',
        'label',
        'description',
    ];

    protected $casts = [
        'is_encrypted' => 'boolean',
        'is_public' => 'boolean',
    ];

    protected static ?array $requestCache = null;

    protected static ?int $requestAppId = null;

    /**
     * Retrieve a typed setting value from in-request memory → cache → DB (cuts redundant lookups).
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        try {
            $appId = spl_object_id(app());
            if (self::$requestCache === null || self::$requestAppId !== $appId) {
                self::$requestCache = Cache::remember('kad_db_settings_map', 300, static function (): array {
                    $rows = self::query()->get();
                    $map = [];
                    foreach ($rows as $row) {
                        $raw = $row->value;
                        if ($row->is_encrypted && is_string($raw) && $raw !== '') {
                            try {
                                $raw = Crypt::decryptString($raw);
                            } catch (Throwable) {
                                // Keep raw value if key rotated or unencrypted legacy row
                            }
                        }
                        $map[$row->key] = match ($row->type) {
                            'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
                            'integer' => is_numeric($raw) ? (int) $raw : 0,
                            'json' => is_string($raw) ? (json_decode($raw, true) ?? []) : [],
                            default => $raw,
                        };
                    }

                    return $map;
                });
                self::$requestAppId = $appId;
            }
            $all = self::$requestCache;

            if (array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '') {
                return $all[$key];
            }
        } catch (Throwable) {
            // Installer / pre-migration safety fallback
        }

        return $default;
    }

    /**
     * Safely read a boolean setting regardless of whether it was stored with type 'boolean'
     * (cast to PHP bool by getValue) or as a legacy string ('1'/'0', 'true'/'false', 'yes'/'no').
     */
    public static function getBool(string $key, bool $default = false): bool
    {
        $val = self::getValue($key, $default);
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val) || is_float($val)) {
            return $val !== 0 && $val !== 0.0;
        }
        if (is_string($val)) {
            $parsed = filter_var(trim($val), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return $parsed ?? $default;
        }

        return (bool) $val;
    }

    /**
     * Persist a setting value cleanly into the database and flush cache.
     */
    public static function setValue(
        string $key,
        mixed $value,
        string $group = 'general',
        string $type = 'string',
        bool $encrypt = false,
        ?string $label = null,
        ?string $description = null,
        bool $isPublic = false
    ): self {
        $existing = self::query()->where('key', $key)->first();
        $effectiveType = $existing?->type ?? $type;
        $effectiveEncrypt = $existing?->is_encrypted ?? $encrypt;

        $serialized = match ($effectiveType) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            'json' => is_string($value) ? $value : json_encode($value),
            default => $value === null ? '' : (string) $value,
        };

        if ($effectiveEncrypt && $serialized !== '') {
            $serialized = Crypt::encryptString($serialized);
        }

        $record = self::query()->updateOrCreate(
            ['key' => $key],
            array_filter([
                'group' => $existing?->group ?? $group,
                'value' => $serialized,
                'type' => $effectiveType,
                'is_encrypted' => $effectiveEncrypt,
                'is_public' => $existing?->is_public ?? $isPublic,
                'label' => $label ?? $existing?->label ?? ucwords(str_replace(['.', '_'], ' ', $key)),
                'description' => $description ?? $existing?->description,
            ], static fn ($v) => $v !== null)
        );

        self::clearCache();

        return $record;
    }

    public static function getGroup(string $group): array
    {
        try {
            return self::query()->where('group', $group)->orderBy('id')->get()->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function getDecryptedValueAttribute(): ?string
    {
        if ($this->value === null || $this->value === '') {
            return '';
        }
        if ($this->is_encrypted) {
            try {
                return Crypt::decryptString($this->value);
            } catch (Throwable) {
                return '';
            }
        }

        return $this->value;
    }

    public static function clearCache(): void
    {
        self::$requestCache = null;
        self::$requestAppId = null;
        Cache::forget('kad_db_settings_map');
    }
}
