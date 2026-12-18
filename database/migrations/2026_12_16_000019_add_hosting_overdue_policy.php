<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_servers')) {
            Schema::table('remitova_servers', function (Blueprint $table) {
                if (! Schema::hasColumn('remitova_servers', 'auto_suspend_overdue')) $table->boolean('auto_suspend_overdue')->default(false);
                if (! Schema::hasColumn('remitova_servers', 'suspension_grace_days')) $table->unsignedSmallInteger('suspension_grace_days')->default(7);
                if (! Schema::hasColumn('remitova_servers', 'auto_terminate_overdue')) $table->boolean('auto_terminate_overdue')->default(false);
                if (! Schema::hasColumn('remitova_servers', 'termination_grace_days')) $table->unsignedSmallInteger('termination_grace_days')->default(30);
            });
        }
        if (Schema::hasTable('remitova_service_instances') && ! Schema::hasColumn('remitova_service_instances', 'suspension_source')) {
            Schema::table('remitova_service_instances', function (Blueprint $table) {
                $table->string('suspension_source', 40)->nullable()->after('status');
                $table->timestamp('suspended_at')->nullable()->after('suspension_source');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('remitova_service_instances') && Schema::hasColumn('remitova_service_instances', 'suspension_source')) {
            Schema::table('remitova_service_instances', fn (Blueprint $table) => $table->dropColumn(['suspension_source', 'suspended_at']));
        }
        if (Schema::hasTable('remitova_servers')) {
            $columns = array_values(array_filter(['auto_suspend_overdue', 'suspension_grace_days', 'auto_terminate_overdue', 'termination_grace_days'], fn ($column) => Schema::hasColumn('remitova_servers', $column)));
            if ($columns !== []) Schema::table('remitova_servers', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
