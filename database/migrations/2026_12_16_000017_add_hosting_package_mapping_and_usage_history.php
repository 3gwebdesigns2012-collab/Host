<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_packages') && ! Schema::hasColumn('service_packages', 'hosting_server_id')) {
            Schema::table('service_packages', function (Blueprint $table) {
                $table->foreignId('hosting_server_id')->nullable()->after('package_type')
                    ->constrained('remitova_servers')->nullOnDelete();
                $table->string('provisioning_plan', 120)->nullable()->after('hosting_server_id');
            });
        } elseif (Schema::hasTable('service_packages') && ! Schema::hasColumn('service_packages', 'provisioning_plan')) {
            Schema::table('service_packages', fn (Blueprint $table) => $table->string('provisioning_plan', 120)->nullable());
        }

        if (! Schema::hasTable('remitova_service_usage')) {
            Schema::create('remitova_service_usage', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_instance_id')->constrained('remitova_service_instances')->cascadeOnDelete();
                $table->foreignId('server_id')->nullable()->constrained('remitova_servers')->nullOnDelete();
                $table->string('provider', 40);
                $table->json('metrics');
                $table->timestamp('captured_at')->index();
                $table->timestamps();
                $table->index(['service_instance_id', 'captured_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_service_usage');
        if (Schema::hasTable('service_packages')) {
            if (Schema::hasColumn('service_packages', 'hosting_server_id')) {
                Schema::table('service_packages', function (Blueprint $table) {
                    $table->dropForeign(['hosting_server_id']);
                    $table->dropColumn(['hosting_server_id', 'provisioning_plan']);
                });
            } elseif (Schema::hasColumn('service_packages', 'provisioning_plan')) {
                Schema::table('service_packages', fn (Blueprint $table) => $table->dropColumn('provisioning_plan'));
            }
        }
    }
};
