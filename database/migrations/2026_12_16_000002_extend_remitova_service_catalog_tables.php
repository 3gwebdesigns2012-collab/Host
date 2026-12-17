<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('services')) {
            Schema::table('services', function (Blueprint $table): void {
                if (! Schema::hasColumn('services', 'regional_prices')) $table->json('regional_prices')->nullable();
                if (! Schema::hasColumn('services', 'image_path')) $table->string('image_path', 255)->nullable();
                if (! Schema::hasColumn('services', 'images')) $table->json('images')->nullable();
                if (! Schema::hasColumn('services', 'is_featured')) $table->boolean('is_featured')->default(false);
                if (! Schema::hasColumn('services', 'sort_order')) $table->unsignedInteger('sort_order')->default(0);
            });
        }

        if (Schema::hasTable('service_packages')) {
            Schema::table('service_packages', function (Blueprint $table): void {
                if (! Schema::hasColumn('service_packages', 'description')) $table->text('description')->nullable();
                if (! Schema::hasColumn('service_packages', 'image_path')) $table->string('image_path', 255)->nullable();
                if (! Schema::hasColumn('service_packages', 'is_featured')) $table->boolean('is_featured')->default(false);
                if (! Schema::hasColumn('service_packages', 'sort_order')) $table->unsignedInteger('sort_order')->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach (['services' => ['regional_prices', 'image_path', 'images', 'is_featured', 'sort_order'], 'service_packages' => ['description', 'image_path', 'is_featured', 'sort_order']] as $tableName => $columns) {
            if (! Schema::hasTable($tableName)) continue;
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $columns): void {
                $present = array_values(array_filter($columns, static fn (string $column): bool => Schema::hasColumn($tableName, $column)));
                if ($present !== []) $table->dropColumn($present);
            });
        }
    }
};
