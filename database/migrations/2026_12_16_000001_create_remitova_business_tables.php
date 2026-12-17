<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $t) {
            $t->id(); $t->foreignId('parent_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $t->string('name'); $t->string('slug')->unique(); $t->string('icon',48)->nullable(); $t->text('description')->nullable();
            $t->boolean('is_active')->default(true); $t->unsignedInteger('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('services', function (Blueprint $t) {
            $t->id(); $t->foreignId('category_id')->constrained('service_categories')->cascadeOnDelete();
            $t->string('name'); $t->string('slug')->unique(); $t->string('service_type',32)->default('one_time');
            $t->text('summary')->nullable(); $t->longText('description')->nullable(); $t->decimal('starting_price',14,2)->default(0);
            $t->string('currency',3)->default('USD'); $t->json('features')->nullable(); $t->json('region_codes')->nullable();
            $t->json('custom_fields')->nullable(); $t->json('regional_prices')->nullable(); $t->string('seo_title')->nullable(); $t->text('seo_description')->nullable();
            $t->string('image_path',255)->nullable(); $t->json('images')->nullable(); $t->boolean('is_featured')->default(false);
            $t->unsignedInteger('sort_order')->default(0); $t->boolean('is_published')->default(false); $t->timestamps(); $t->index(['category_id','is_published']);
        });
        Schema::create('service_packages', function (Blueprint $t) {
            $t->id(); $t->foreignId('category_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $t->string('name'); $t->string('slug')->unique(); $t->string('package_type',48)->default('service'); $t->text('description')->nullable();
            $t->decimal('price',14,2)->default(0); $t->string('currency',3)->default('USD'); $t->string('billing_cycle',24)->default('monthly');
            $t->json('features')->nullable(); $t->json('limits')->nullable(); $t->json('regional_prices')->nullable(); $t->string('image_path',255)->nullable();
            $t->boolean('is_featured')->default(false); $t->unsignedInteger('sort_order')->default(0); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('remitova_orders', function (Blueprint $t) {
            $t->id(); $t->string('number',40)->unique(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete(); $t->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $t->foreignId('package_id')->nullable()->constrained('service_packages')->nullOnDelete(); $t->string('status',24)->default('pending');
            $t->decimal('subtotal',14,2)->default(0); $t->decimal('tax_total',14,2)->default(0); $t->decimal('total',14,2)->default(0);
            $t->string('currency',3)->default('USD'); $t->json('details')->nullable(); $t->timestamps(); $t->index(['user_id','status']);
        });
        Schema::create('remitova_invoices', function (Blueprint $t) {
            $t->id(); $t->string('number',40)->unique(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete(); $t->foreignId('order_id')->nullable()->constrained('remitova_orders')->nullOnDelete(); $t->string('status',24)->default('draft');
            $t->date('issued_at')->nullable(); $t->date('due_at')->nullable(); $t->decimal('subtotal',14,2)->default(0); $t->decimal('tax_total',14,2)->default(0);
            $t->decimal('total',14,2)->default(0); $t->decimal('amount_paid',14,2)->default(0); $t->string('currency',3)->default('USD');
            $t->json('lines')->nullable(); $t->string('immutable_hash',64)->nullable(); $t->timestamps();
        });
        Schema::create('remitova_transactions', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained('remitova_invoices')->nullOnDelete(); $t->string('gateway',60)->nullable();
            $t->string('gateway_reference',150)->nullable()->index(); $t->string('status',24)->default('pending'); $t->decimal('amount',14,2);
            $t->string('currency',3)->default('USD'); $t->json('metadata')->nullable(); $t->timestamps();
        });
        Schema::create('remitova_tickets', function (Blueprint $t) {
            $t->id(); $t->string('number',40)->unique(); $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete(); $t->string('email')->nullable(); $t->string('department',80)->default('support');
            $t->string('subject',180); $t->string('priority',20)->default('normal'); $t->string('status',24)->default('open');
            $t->json('messages')->nullable(); $t->timestamp('last_reply_at')->nullable(); $t->timestamps();
        });
        Schema::create('remitova_project_briefs', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $t->string('project_type',120); $t->string('title',180)->nullable(); $t->json('brief')->nullable(); $t->string('status',24)->default('submitted');
            $t->decimal('estimated_budget',14,2)->nullable(); $t->string('currency',3)->default('USD'); $t->timestamps();
        });
        Schema::create('remitova_gateway_settings', function (Blueprint $t) {
            $t->id(); $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete(); $t->string('driver',60); $t->string('label',100);
            $t->longText('credentials')->nullable(); $t->json('settings')->nullable(); $t->json('currencies')->nullable(); $t->boolean('sandbox')->default(true);
            $t->boolean('is_enabled')->default(false); $t->unsignedInteger('sort_order')->default(0); $t->timestamps(); $t->unique(['tenant_id','driver']);
        });
        Schema::create('remitova_integrations', function (Blueprint $t) {
            $t->id(); $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete(); $t->string('provider',60);
            $t->longText('secrets')->nullable(); $t->json('settings')->nullable(); $t->boolean('is_enabled')->default(false); $t->timestamps(); $t->unique(['tenant_id','provider']);
        });
        Schema::create('remitova_api_credentials', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete(); $t->string('identifier',64)->unique(); $t->string('secret_hash',255);
            $t->json('allowed_ips')->nullable(); $t->json('scopes')->nullable(); $t->timestamp('last_used_at')->nullable(); $t->timestamp('expires_at')->nullable();
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('remitova_audit_logs', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $t->string('action',100); $t->string('subject_type',80)->nullable(); $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('ip_address',45)->nullable(); $t->json('metadata')->nullable(); $t->timestamps();
        });
        Schema::create('remitova_domains', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete(); $t->string('domain',253)->unique(); $t->string('registrar',60)->nullable();
            $t->text('registrar_reference')->nullable(); $t->string('status',24)->default('pending'); $t->date('registered_at')->nullable(); $t->date('expires_at')->nullable();
            $t->boolean('auto_renew')->default(true); $t->boolean('locked')->default(true); $t->json('contacts')->nullable(); $t->timestamps();
        });
        Schema::create('remitova_dns_records', function (Blueprint $t) {
            $t->id(); $t->foreignId('domain_id')->constrained('remitova_domains')->cascadeOnDelete(); $t->string('type',12); $t->string('name',253); $t->text('value');
            $t->unsignedInteger('ttl')->default(3600); $t->unsignedInteger('priority')->nullable(); $t->timestamps();
        });
        Schema::create('remitova_servers', function (Blueprint $t) {
            $t->id(); $t->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete(); $t->string('name',120); $t->string('module',40);
            $t->string('hostname',190); $t->string('ip_address',45)->nullable(); $t->longText('credentials')->nullable(); $t->json('nameservers')->nullable();
            $t->json('settings')->nullable(); $t->string('status',24)->default('unverified'); $t->timestamp('last_health_check_at')->nullable(); $t->timestamps();
        });
        Schema::create('remitova_monitoring_sites', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete(); $t->string('url',2048); $t->string('label',160)->nullable();
            $t->string('status',24)->default('unknown'); $t->unsignedSmallInteger('interval_seconds')->default(300); $t->json('alert_channels')->nullable();
            $t->timestamp('last_checked_at')->nullable(); $t->timestamps();
        });
        Schema::create('remitova_seo_projects', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete(); $t->string('domain',253); $t->string('label',160)->nullable();
            $t->json('settings')->nullable(); $t->string('status',24)->default('active'); $t->timestamps();
        });
        Schema::create('remitova_smm_orders', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete(); $t->string('provider_order_id',120)->nullable()->index();
            $t->string('platform',48); $t->string('service',160); $t->text('target_url'); $t->unsignedInteger('quantity'); $t->decimal('total',14,2);
            $t->string('currency',3)->default('USD'); $t->string('status',24)->default('pending'); $t->json('provider_status')->nullable(); $t->timestamps();
        });
        Schema::create('remitova_tax_rules', function (Blueprint $t) {
            $t->id(); $t->string('country_code',2); $t->string('region_code',16)->nullable(); $t->string('name',120); $t->decimal('rate',7,4);
            $t->boolean('inclusive')->default(false); $t->boolean('is_active')->default(true); $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['remitova_tax_rules','remitova_smm_orders','remitova_seo_projects','remitova_monitoring_sites','remitova_dns_records','remitova_domains','remitova_servers','remitova_audit_logs','remitova_api_credentials','remitova_integrations','remitova_gateway_settings','remitova_project_briefs','remitova_tickets','remitova_transactions','remitova_invoices','remitova_orders','service_packages','services','service_categories'] as $table) Schema::dropIfExists($table);
    }
};
