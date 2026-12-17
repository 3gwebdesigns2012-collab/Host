<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_seo_products') && ! Schema::hasColumn('remitova_seo_products', 'report_type')) {
            Schema::table('remitova_seo_products', function (Blueprint $table) {
                $table->string('report_type', 40)->default('google_serp')->after('description');
            });
        }
        if (Schema::hasTable('remitova_seo_orders') && ! Schema::hasColumn('remitova_seo_orders', 'report_type')) {
            Schema::table('remitova_seo_orders', function (Blueprint $table) {
                $table->string('report_type', 40)->default('google_serp')->after('provider');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('remitova_seo_orders') && Schema::hasColumn('remitova_seo_orders', 'report_type')) {
            Schema::table('remitova_seo_orders', fn (Blueprint $table) => $table->dropColumn('report_type'));
        }
        if (Schema::hasTable('remitova_seo_products') && Schema::hasColumn('remitova_seo_products', 'report_type')) {
            Schema::table('remitova_seo_products', fn (Blueprint $table) => $table->dropColumn('report_type'));
        }
    }
};
