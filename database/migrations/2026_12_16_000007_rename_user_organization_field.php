<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (! Schema::hasColumn('users', 'organization_name')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('organization_name', 160)->nullable();
            });
        }

        if (Schema::hasColumn('users', 'dealership_name')) {
            DB::table('users')
                ->whereNull('organization_name')
                ->whereNotNull('dealership_name')
                ->update(['organization_name' => DB::raw('dealership_name')]);
        }
    }

    public function down(): void
    {
        // Keep the original field and copied organization data to avoid destructive rollback.
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'organization_name')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('organization_name');
            });
        }
    }
};
