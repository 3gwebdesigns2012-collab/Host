<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class TenantLanguage extends Model
{
    protected $fillable = [
        'tenant_id', 'language_code', 'language_name', 'native_name', 'is_rtl',
        'is_default', 'is_active', 'translation_completion_percent', 'translations_json',
    ];

    protected function casts(): array
    {
        return [
            'is_rtl' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (TenantLanguage $l) {
            Cache::forget("tenant:{$l->tenant_id}:languages");
            Cache::forget("tenant:{$l->tenant_id}:lang:{$l->language_code}");
        });
        static::deleted(function (TenantLanguage $l) {
            Cache::forget("tenant:{$l->tenant_id}:languages");
            Cache::forget("tenant:{$l->tenant_id}:lang:{$l->language_code}");
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return array<string, string>
     */
    public function translationsArray(): array
    {
        if (empty($this->translations_json)) {
            return [];
        }
        $decoded = json_decode((string) $this->translations_json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
