<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('services') && ! Schema::hasColumn('services', 'regional_prices')) {
            Schema::table('services', fn (Blueprint $table) => $table->json('regional_prices')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('services') && Schema::hasColumn('services', 'regional_prices')) {
            Schema::table('services', fn (Blueprint $table) => $table->dropColumn('regional_prices'));
        }
    }
};
