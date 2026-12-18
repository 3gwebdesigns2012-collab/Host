<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models\Concerns;

use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (Model $model) {
            if (! empty($model->getAttribute('tenant_id'))) {
                return;
            }
            try {
                /** @var TenantManager $manager */
                $manager = app(TenantManager::class);
                if ($manager->tableHasTenantColumn($model->getTable())) {
                    $model->setAttribute('tenant_id', $manager->id());
                }
            } catch (\Throwable) {
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function scopeForTenant(Builder $query, int|Tenant $tenant): Builder
    {
        $id = $tenant instanceof Tenant ? (int) $tenant->id : $tenant;

        return $query->withoutGlobalScope(TenantScope::class)
            ->where($this->getTable().'.tenant_id', $id);
    }

    public function scopeAcrossAllTenants(Builder $query): Builder
    {
        return $query->withoutGlobalScope(TenantScope::class);
    }
}
