<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email')->unique(); $t->timestamp('email_verified_at')->nullable(); $t->timestamp('verified_at')->nullable(); $t->string('phone',32)->nullable(); $t->string('role')->default('reseller'); $t->string('password'); $t->text('two_factor_secret')->nullable(); $t->boolean('two_factor_enabled')->default(false); $t->json('two_factor_recovery_codes')->nullable(); $t->rememberToken(); $t->timestamps(); });
        Schema::create('resellers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug')->unique(); $t->string('status')->default('trial'); $t->timestamp('subscription_ends_at')->nullable(); $t->json('settings')->nullable(); $t->timestamps(); });
        Schema::create('reseller_members', function (Blueprint $t) { $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('role')->default('owner'); $t->json('permissions')->nullable(); $t->timestamps(); $t->unique(['reseller_id','user_id']); });
        Schema::create('isp_clients', function (Blueprint $t) { $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('name')->nullable(); $t->string('phone',32); $t->string('email')->nullable(); $t->string('status')->default('pending'); $t->string('mac_address',17)->nullable(); $t->timestamps(); $t->index(['reseller_id','phone']); });
        Schema::create('internet_packages', function (Blueprint $t) { $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('name'); $t->unsignedInteger('speed_mbps'); $t->unsignedBigInteger('price_minor'); $t->string('currency',3)->default('KES'); $t->unsignedInteger('validity_minutes'); $t->unsignedBigInteger('data_cap_mb')->nullable(); $t->boolean('enabled')->default(true); $t->timestamps(); });
        Schema::create('billing_payments', function (Blueprint $t) { $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('isp_client_id')->constrained()->cascadeOnDelete(); $t->string('provider'); $t->string('reference')->unique(); $t->string('provider_reference')->nullable()->unique(); $t->string('idempotency_key')->nullable()->unique(); $t->foreignId('internet_package_id')->nullable()->constrained('internet_packages')->nullOnDelete(); $t->unsignedBigInteger('amount_minor'); $t->string('currency',3)->default('KES'); $t->string('status')->default('pending'); $t->json('provider_metadata')->nullable(); $t->timestamps(); $t->index(['reseller_id','status']); });
        Schema::create('webhook_events', function (Blueprint $t) { $t->id(); $t->string('provider'); $t->string('event_id')->nullable(); $t->string('scope')->nullable(); $t->boolean('signature_valid')->default(false); $t->json('headers')->nullable(); $t->longText('payload'); $t->timestamp('processed_at')->nullable(); $t->timestamps(); $t->unique(['provider','event_id']); });
    }
    public function down(): void { Schema::dropIfExists('webhook_events'); Schema::dropIfExists('billing_payments'); Schema::dropIfExists('internet_packages'); Schema::dropIfExists('isp_clients'); Schema::dropIfExists('reseller_members'); Schema::dropIfExists('resellers'); Schema::dropIfExists('users'); }
};
