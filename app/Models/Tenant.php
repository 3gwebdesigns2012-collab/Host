<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Tenant extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid', 'name', 'slug', 'country_code', 'country_name', 'primary_domain',
        'additional_domains_json', 'is_primary', 'status', 'subscription_plan',
        'subscription_expires_at', 'timezone', 'default_locale', 'default_currency',
        'cloned_from_tenant_id', 'is_pinned', 'created_by', 'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'additional_domains_json' => 'array',
            'metadata_json' => 'array',
            'is_primary' => 'boolean',
            'is_pinned' => 'boolean',
            'subscription_expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant) {
            if (empty($tenant->uuid)) {
                $tenant->uuid = (string) Str::uuid();
            }
            $tenant->slug = Str::slug($tenant->slug ?: $tenant->name);
            $tenant->country_code = strtoupper((string) $tenant->country_code);
            $tenant->primary_domain = strtolower(trim((string) preg_replace('#^https?://#', '', (string) $tenant->primary_domain), '/'));
        });

        static::saved(function (Tenant $tenant) {
            try {
                app(\App\Services\TenantManager::class)->clearDomainCache();
                Cache::forget("tenant:{$tenant->id}:currencies");
                Cache::forget("tenant:{$tenant->id}:languages");
            } catch (\Throwable) {
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function branding(): HasOne
    {
        return $this->hasOne(TenantBranding::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(TenantSetting::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    public function currencies(): HasMany
    {
        return $this->hasMany(TenantCurrency::class);
    }

    public function paymentGateways(): HasMany
    {
        return $this->hasMany(TenantPaymentGateway::class)->orderBy('priority');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(TenantLanguage::class);
    }

    public function regions(): HasMany
    {
        return $this->hasMany(TenantRegion::class)->orderBy('sort_order')->orderBy('name');
    }

    public function towns(): HasMany
    {
        return $this->hasMany(TenantTown::class)->orderByDesc('is_major')->orderBy('name');
    }

    public function featureFlags(): HasMany
    {
        return $this->hasMany(TenantFeatureFlag::class)->orderBy('group')->orderBy('label');
    }

    public function legalPages(): HasMany
    {
        return $this->hasMany(TenantLegalPage::class);
    }

    public function aiBrandSuggestions(): HasMany
    {
        return $this->hasMany(TenantAiBrandSuggestion::class)->latest();
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(TenantAuditLog::class)->latest('created_at');
    }

    public function baseUrl(): string
    {
        $configured = null;
        try {
            $configured = app(\App\Services\TenantManager::class)->getSetting('general', 'app_url', null, (int) $this->id);
        } catch (\Throwable) {
        }
        if (is_string($configured) && trim($configured) !== '') {
            if (! $this->is_primary || ! \App\Support\SiteUrl::isLegacyDomain($configured)) {
                return rtrim(trim($configured), '/');
            }
        }
        if ($this->is_primary) {
            $reqOrigin = \App\Support\SiteUrl::requestBaseUrl();
            if ($reqOrigin !== null && ! \App\Support\SiteUrl::isLocalHost($reqOrigin)) {
                return $reqOrigin;
            }
        }
        $domain = trim((string) $this->primary_domain);
        if ($domain === '') {
            return rtrim(\App\Support\SiteUrl::primaryBaseUrl(), '/');
        }
        $scheme = str_starts_with($domain, 'localhost') || str_starts_with($domain, '127.0.0.1') ? 'http' : 'https';

        return "{$scheme}://{$domain}";
    }

    /**
     * @return Collection<int, TenantCurrency>
     */
    public function cachedCurrencies(): Collection
    {
        return Cache::remember("tenant:{$this->id}:currencies", 600, fn () => $this->currencies()->where('is_active', true)->orderByDesc('is_default')->get());
    }

    /**
     * @return Collection<int, TenantLanguage>
     */
    public function cachedLanguages(): Collection
    {
        return Cache::remember("tenant:{$this->id}:languages", 600, fn () => $this->languages()->where('is_active', true)->orderByDesc('is_default')->get());
    }

    /**
     * @return array<string, string>
     */
    public function cachedTranslations(string $locale): array
    {
        return Cache::remember("tenant:{$this->id}:lang:{$locale}", 600, function () use ($locale) {
            $row = $this->languages()->where('language_code', $locale)->first();
            if (! $row || empty($row->translations_json)) {
                return [];
            }

            return (array) (json_decode((string) $row->translations_json, true) ?? []);
        });
    }

    public function featureEnabled(string $flagKey, bool $default = true): bool
    {
        try {
            $row = $this->featureFlags()->where('flag_key', $flagKey)->first();

            return $row ? (bool) $row->is_enabled : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'active' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'maintenance' => 'bg-amber-100 text-amber-800 border-amber-200',
            'coming_soon' => 'bg-sky-100 text-sky-800 border-sky-200',
            'suspended' => 'bg-red-100 text-red-800 border-red-200',
            default => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }

    public function statusDotClass(): string
    {
        return match ($this->status) {
            'active' => 'bg-emerald-500',
            'maintenance' => 'bg-amber-500',
            'coming_soon' => 'bg-sky-500',
            'suspended' => 'bg-red-500',
            default => 'bg-slate-400',
        };
    }
}
