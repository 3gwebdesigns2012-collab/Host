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

class TenantCurrency extends Model
{
    protected $fillable = [
        'tenant_id', 'currency_code', 'currency_name', 'symbol', 'exchange_rate_to_usd',
        'exchange_rate_source', 'is_rate_overridden', 'decimal_places', 'symbol_position',
        'is_default', 'is_active', 'last_synced_at', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate_to_usd' => 'decimal:4',
            'is_rate_overridden' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (TenantCurrency $c) => Cache::forget("tenant:{$c->tenant_id}:currencies"));
        static::deleted(fn (TenantCurrency $c) => Cache::forget("tenant:{$c->tenant_id}:currencies"));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
