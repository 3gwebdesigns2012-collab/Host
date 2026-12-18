<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_seo_projects') && ! Schema::hasColumn('remitova_seo_projects', 'tenant_id')) {
            Schema::table('remitova_seo_projects', function (Blueprint $table) {
                $table->foreignId('tenant_id')->nullable()->after('user_id')->constrained('tenants')->nullOnDelete();
                $table->index(['tenant_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('remitova_seo_projects') && Schema::hasColumn('remitova_seo_projects', 'tenant_id')) {
            Schema::table('remitova_seo_projects', function (Blueprint $table) {
                $table->dropForeign(['tenant_id']);
                $table->dropIndex(['tenant_id', 'user_id']);
                $table->dropColumn('tenant_id');
            });
        }
    }
};
