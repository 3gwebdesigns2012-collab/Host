<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remitova_servers')) return;

        Schema::table('remitova_servers', function (Blueprint $table) {
            if (! Schema::hasColumn('remitova_servers', 'last_health_status')) {
                $table->string('last_health_status', 20)->nullable();
            }
            if (! Schema::hasColumn('remitova_servers', 'last_health_message')) {
                $table->text('last_health_message')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('remitova_servers')) return;
        $columns = array_values(array_filter(
            ['last_health_status', 'last_health_message'],
            fn ($column) => Schema::hasColumn('remitova_servers', $column)
        ));
        if ($columns !== []) Schema::table('remitova_servers', fn (Blueprint $table) => $table->dropColumn($columns));
    }
};
