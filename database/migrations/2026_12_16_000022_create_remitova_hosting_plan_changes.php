<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remitova_hosting_plan_changes')) return;

        Schema::create('remitova_hosting_plan_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_instance_id')->constrained('remitova_service_instances')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('from_package_id')->nullable()->constrained('service_packages')->nullOnDelete();
            $table->foreignId('to_package_id')->constrained('service_packages')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('remitova_invoices')->nullOnDelete();
            $table->string('status', 24)->default('pending_payment');
            $table->decimal('amount_due', 14, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->timestamp('effective_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->text('failure_message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['service_instance_id', 'status']);
            $table->index(['status', 'effective_at']);
            $table->unique('invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_hosting_plan_changes');
    }
};
