<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_hosting_account_inventory')) return;

        Schema::create('remitova_hosting_account_inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('remitova_servers')->cascadeOnDelete();
            $table->string('provider_account_id', 120);
            $table->string('domain', 253)->nullable();
            $table->string('username', 120)->nullable();
            $table->string('package_name', 120)->nullable();
            $table->string('provider_status', 40)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedBigInteger('linked_service_instance_id')->nullable();
            $table->foreign('linked_service_instance_id', 'hiai_linked_inst_fk')
                ->references('id')->on('remitova_service_instances')->nullOnDelete();
            $table->timestamps();
            $table->unique(['server_id', 'provider_account_id'], 'hosting_account_server_provider_unique');
            $table->index(['server_id', 'linked_service_instance_id'], 'hiai_server_inst_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_hosting_account_inventory');
    }
};
