<?php

namespace App\Services\Whmcs;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Read-only access to the WHMCS product catalogue in the shared database.
 *
 * Schema note: tblproducts / tblproductgroups / tblpricing are stable across
 * WHMCS 8.x and 9.x (the Nexus cart reuses the same tables). All reads fail
 * soft (empty catalogue) when WHMCS is disabled or the tables are absent, so
 * Laravel keeps working before/without the WHMCS install.
 */
class WhmcsCatalog
{
    /**
     * Sellable product groups (hosting plans, domain tlds groups, ...).
     *
     * @return array<int, array<string, mixed>>
     */
    public function groups(): array
    {
        if (! $this->available()) {
            return [];
        }

        return DB::table('tblproductgroups')
            ->where('hidden', '!=', 'on')
            ->orderBy('order')
            ->get(['id', 'name', 'tag', 'hidden', 'order'])
            ->toArray();
    }

    /**
     * Products of a group with monthly/one-time pricing from tblpricing.
     *
     * @return array<int, array<string, mixed>>
     */
    public function products(?int $groupId = null): array
    {
        if (! $this->available()) {
            return [];
        }

        $query = DB::table('tblproducts')
            ->where('server', '>=', 0)
            ->orderBy('order')
            ->join('tblpricing', 'tblpricing.id', '=', 'tblproducts.id')
            ->where('tblpricing.type', 'product')
            ->select(
                'tblproducts.id',
                'tblproducts.name',
                'tblproducts.description',
                'tblproducts.gid',
                'tblproducts.stockcontrol',
                'tblproducts.stocklevel',
                'tblpricing.monthly',
                'tblpricing.quarterly',
                'tblpricing.semiannual',
                'tblpricing.annual',
                'tblpricing.biennial',
                'tblpricing.triennial',
                'tblpricing.onetime',
                'tblpricing.setup',
            );

        if ($groupId !== null) {
            $query->where('tblproducts.gid', $groupId);
        }

        return $query->get()->toArray();
    }

    /**
     * WHMCS cart deep-link for a group — used by Laravel's hosting pages so
     * the browser lands in the proxied /hosting (never /whmcs/cart.php).
     */
    public function cartUrl(?int $groupId = null): string
    {
        $base = rtrim((string) config('whmcs.system_url'), '/');

        return $groupId === null
            ? $base.'/cart.php'
            : $base.'/cart.php?gid='.$groupId;
    }

    private function available(): bool
    {
        if (! config('whmcs.enabled', false)) {
            return false;
        }

        try {
            return DB::getSchemaBuilder()->hasTable('tblproductgroups');
        } catch (\Throwable) {
            return false;
        }
    }
}
