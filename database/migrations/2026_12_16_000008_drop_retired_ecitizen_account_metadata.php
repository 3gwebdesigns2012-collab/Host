<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'ecitizen_verified_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('ecitizen_verified_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'ecitizen_verified_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestamp('ecitizen_verified_at')->nullable();
            });
        }
    }
};
