<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_seo_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('name', 140);
            $table->text('description')->nullable();
            $table->decimal('provider_cost_estimate', 12, 4)->default(0);
            $table->decimal('markup_percent', 7, 2)->default(0);
            $table->decimal('retail_price', 12, 2);
            $table->string('currency', 3)->default('USD');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('remitova_seo_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seo_project_id')->constrained('remitova_seo_projects')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('remitova_seo_products')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('remitova_invoices')->nullOnDelete();
            $table->string('provider', 40)->default('dataforseo');
            $table->string('status', 24)->default('awaiting_payment');
            $table->string('keyword', 120);
            $table->string('location', 80)->default('Kenya');
            $table->string('currency', 3)->default('USD');
            $table->decimal('retail_price', 12, 2);
            $table->json('result')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_seo_orders');
        Schema::dropIfExists('remitova_seo_products');
    }
};
