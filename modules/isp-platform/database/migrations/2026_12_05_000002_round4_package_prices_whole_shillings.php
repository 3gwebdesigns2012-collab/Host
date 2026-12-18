<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Round 4 (price display): the console's bundle price field was labelled "minor units" but operators typed whole
 * shillings (20, 500, 1000), so the portal showed and charged a hundredth of the intended price. The console now
 * takes shillings and stores shillings × 100; this one-time step converts the bundles that exist at deploy time to
 * the same scale. Nothing to do on a fresh database (CI); on the live site it touches internet_packages only —
 * payments, invoices and vouchers keep the amounts they were recorded with.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('internet_packages')->update(['price_minor' => DB::raw('price_minor * 100')]);
    }

    public function down(): void
    {
        // Intentionally a no-op: bundles priced after this release are already in minor units and must not be divided.
    }
};
