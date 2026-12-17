<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models\Scopes;

use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Automatic single-database tenant_id isolation scope.
 * Bypassed ONLY when super-admin is explicitly in Global ("All Tenants") view
 * or a query uses ->withoutGlobalScope(TenantScope::class).
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! app()->bound(TenantManager::class)) {
            return;
        }

        /** @var TenantManager $manager */
        $manager = app(TenantManager::class);

        if (! $manager->shouldApplyScope()) {
            return;
        }

        $tenantId = $manager->id();
        if ($tenantId <= 0) {
            return;
        }

        $table = $model->getTable();
        if (! $manager->tableHasTenantColumn($table)) {
            return;
        }

        $builder->where($table.'.tenant_id', $tenantId);
    }
}
