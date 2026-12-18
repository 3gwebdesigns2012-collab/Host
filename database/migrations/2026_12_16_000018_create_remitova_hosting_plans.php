<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remitova_hosting_plans')) {
            Schema::create('remitova_hosting_plans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('server_id')->constrained('remitova_servers')->cascadeOnDelete();
                $table->string('provider_plan_id', 120);
                $table->string('name', 191);
                $table->json('limits')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();
                $table->unique(['server_id', 'provider_plan_id']);
                $table->index(['server_id', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_hosting_plans');
    }
};
