<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TenantDomain extends Model
{
    protected $fillable = [
        'tenant_id', 'domain', 'is_primary', 'ssl_status', 'ssl_expires_at',
        'dns_verified', 'dns_verified_at', 'verification_token', 'dns_target', 'status',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'dns_verified' => 'boolean',
            'ssl_expires_at' => 'datetime',
            'dns_verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TenantDomain $d) {
            if (empty($d->verification_token)) {
                $d->verification_token = 'kad-verify-'.Str::lower(Str::random(24));
            }
            $d->domain = app(\App\Services\TenantManager::class)->normalizeDomain($d->domain);
        });

        static::saved(fn () => app(\App\Services\TenantManager::class)->clearDomainCache());
        static::deleted(fn () => app(\App\Services\TenantManager::class)->clearDomainCache());
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
