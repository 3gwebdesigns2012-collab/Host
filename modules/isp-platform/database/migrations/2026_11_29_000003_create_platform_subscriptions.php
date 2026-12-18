<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('platform_plans', function (Blueprint $t) { $t->id(); $t->string('code')->unique(); $t->string('name'); $t->unsignedBigInteger('price_minor'); $t->string('currency',3)->default('KES'); $t->string('billing_period')->default('monthly'); $t->json('limits')->nullable(); $t->boolean('enabled')->default(true); $t->timestamps(); });
        Schema::create('platform_subscriptions', function (Blueprint $t) { $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('platform_plan_id')->constrained()->restrictOnDelete(); $t->string('status')->default('trial'); $t->timestamp('starts_at'); $t->timestamp('ends_at')->nullable(); $t->timestamp('trial_ends_at')->nullable(); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps(); $t->index(['reseller_id','status','ends_at']); });
        Schema::create('platform_invoices', function (Blueprint $t) { $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('platform_subscription_id')->nullable()->constrained()->nullOnDelete(); $t->string('reference')->unique(); $t->unsignedBigInteger('amount_minor'); $t->string('currency',3)->default('KES'); $t->string('status')->default('pending'); $t->timestamp('due_at')->nullable(); $t->timestamp('paid_at')->nullable(); $t->timestamps(); $t->index(['reseller_id','status']); });
    }
    public function down(): void { Schema::dropIfExists('platform_invoices'); Schema::dropIfExists('platform_subscriptions'); Schema::dropIfExists('platform_plans'); }
};
