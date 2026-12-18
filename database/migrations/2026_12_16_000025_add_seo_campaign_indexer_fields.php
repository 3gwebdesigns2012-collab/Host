<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_seo_products') && ! Schema::hasColumn('remitova_seo_products', 'indexer_provider')) {
            Schema::table('remitova_seo_products', function (Blueprint $table) {
                $table->string('indexer_provider', 40)->nullable();
            });
        }
        if (Schema::hasTable('remitova_seo_orders')) {
            Schema::table('remitova_seo_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('remitova_seo_orders', 'indexer_provider')) {
                    $table->string('indexer_provider', 40)->nullable();
                }
                if (! Schema::hasColumn('remitova_seo_orders', 'indexer_status')) {
                    $table->string('indexer_status', 24)->nullable();
                }
                if (! Schema::hasColumn('remitova_seo_orders', 'indexer_task_id')) {
                    $table->string('indexer_task_id', 120)->nullable();
                }
                if (! Schema::hasColumn('remitova_seo_orders', 'indexer_result')) {
                    $table->json('indexer_result')->nullable();
                }
                if (! Schema::hasColumn('remitova_seo_orders', 'indexer_submitted_at')) {
                    $table->timestamp('indexer_submitted_at')->nullable();
                }
                if (! Schema::hasColumn('remitova_seo_orders', 'indexer_checked_at')) {
                    $table->timestamp('indexer_checked_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['indexer_checked_at', 'indexer_submitted_at', 'indexer_result', 'indexer_task_id', 'indexer_status', 'indexer_provider'] as $column) {
            if (Schema::hasTable('remitova_seo_orders') && Schema::hasColumn('remitova_seo_orders', $column)) {
                Schema::table('remitova_seo_orders', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        if (Schema::hasTable('remitova_seo_products') && Schema::hasColumn('remitova_seo_products', 'indexer_provider')) {
            Schema::table('remitova_seo_products', fn (Blueprint $table) => $table->dropColumn('indexer_provider'));
        }
    }
};
