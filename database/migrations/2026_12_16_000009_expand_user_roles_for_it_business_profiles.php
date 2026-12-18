<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * New business roles (organization, technical specialist, and partners) must be
     * storable on fresh installs as well as upgraded databases. The original enum
     * was limited to the retired marketplace roles and silently rejected these.
     */
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('role', 40)->default('user')->change();
            });

            DB::table('users')->whereNull('role')->update(['role' => 'user']);
        }
    }

    /**
     * Revert to the historical storage constraint, mapping newer roles to user first.
     */
    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'role')) {
            return;
        }

        DB::table('users')->whereNotIn('role', ['admin', 'dealer', 'user'])->update(['role' => 'user']);

        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', ['admin', 'dealer', 'user'])->default('user')->change();
        });
    }
};
