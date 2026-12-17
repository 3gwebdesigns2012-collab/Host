<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shop_products') || ! Schema::hasColumn('shop_products', 'markup_minor')) {
            return;
        }

        Schema::table('shop_products', function (Blueprint $table): void {
            // A seller may set a price below the current reference, so the saved difference can be negative.
            $table->bigInteger('markup_minor')->default(100000)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('shop_products') || ! Schema::hasColumn('shop_products', 'markup_minor')) {
            return;
        }

        // The old unsigned schema could not represent below-reference prices; clamp those differences on rollback.
        DB::table('shop_products')->where('markup_minor', '<', 0)->update(['markup_minor' => 0]);
        Schema::table('shop_products', function (Blueprint $table): void {
            $table->unsignedBigInteger('markup_minor')->default(100000)->change();
        });
    }
};
