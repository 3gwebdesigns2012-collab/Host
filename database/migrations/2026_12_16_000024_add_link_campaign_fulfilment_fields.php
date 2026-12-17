<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_seo_orders') && ! Schema::hasColumn('remitova_seo_orders', 'campaign_request')) {
            Schema::table('remitova_seo_orders', function (Blueprint $table) {
                $table->json('campaign_request')->nullable();
            });
        }
        if (Schema::hasTable('remitova_seo_orders') && ! Schema::hasColumn('remitova_seo_orders', 'provider_reference')) {
            Schema::table('remitova_seo_orders', function (Blueprint $table) {
                $table->string('provider_reference', 120)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('remitova_seo_orders') && Schema::hasColumn('remitova_seo_orders', 'provider_reference')) {
            Schema::table('remitova_seo_orders', fn (Blueprint $table) => $table->dropColumn('provider_reference'));
        }
        if (Schema::hasTable('remitova_seo_orders') && Schema::hasColumn('remitova_seo_orders', 'campaign_request')) {
            Schema::table('remitova_seo_orders', fn (Blueprint $table) => $table->dropColumn('campaign_request'));
        }
    }
};
