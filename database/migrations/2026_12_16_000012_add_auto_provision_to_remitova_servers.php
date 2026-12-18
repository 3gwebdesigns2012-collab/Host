<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_servers') && ! Schema::hasColumn('remitova_servers', 'auto_provision')) {
            Schema::table('remitova_servers', function (Blueprint $table) {
                $table->boolean('auto_provision')->default(false)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('remitova_servers') && Schema::hasColumn('remitova_servers', 'auto_provision')) {
            Schema::table('remitova_servers', function (Blueprint $table) {
                $table->dropColumn('auto_provision');
            });
        }
    }
};
