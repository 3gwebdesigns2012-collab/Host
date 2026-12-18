<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('services')) {
            foreach ([
                'image_path' => static fn (Blueprint $table) => $table->string('image_path', 512)->nullable(),
                'images' => static fn (Blueprint $table) => $table->json('images')->nullable(),
                'is_featured' => static fn (Blueprint $table) => $table->boolean('is_featured')->default(false)->index(),
                'sort_order' => static fn (Blueprint $table) => $table->unsignedInteger('sort_order')->default(0)->index(),
            ] as $column => $definition) {
                if (! Schema::hasColumn('services', $column)) {
                    Schema::table('services', $definition);
                }
            }
        }

        if (Schema::hasTable('service_packages')) {
            foreach ([
                'description' => static fn (Blueprint $table) => $table->text('description')->nullable(),
                'image_path' => static fn (Blueprint $table) => $table->string('image_path', 512)->nullable(),
                'is_featured' => static fn (Blueprint $table) => $table->boolean('is_featured')->default(false)->index(),
                'sort_order' => static fn (Blueprint $table) => $table->unsignedInteger('sort_order')->default(0)->index(),
            ] as $column => $definition) {
                if (! Schema::hasColumn('service_packages', $column)) {
                    Schema::table('service_packages', $definition);
                }
            }
        }

        // The copied CMS already provides structured sections; add the tenant key used by
        // its model and by Remitova's region-specific home pages only when missing.
        if (Schema::hasTable('cms_pages') && ! Schema::hasColumn('cms_pages', 'tenant_id')) {
            Schema::table('cms_pages', function (Blueprint $table) {
                $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('remitova_domain_searches')) {
            Schema::create('remitova_domain_searches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('domain', 253)->index();
                $table->string('status', 24)->default('unknown')->index();
                $table->string('provider', 60)->default('rdap');
                $table->timestamp('checked_at')->nullable();
                $table->json('result')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('remitova_domain_requests')) {
            Schema::create('remitova_domain_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('domain', 253)->index();
                $table->string('status', 24)->default('pending')->index();
                $table->text('customer_note')->nullable();
                $table->text('admin_note')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_domain_requests');
        Schema::dropIfExists('remitova_domain_searches');

        if (Schema::hasColumn('cms_pages', 'tenant_id')) {
            Schema::table('cms_pages', function (Blueprint $table) {
                $table->dropForeign(['tenant_id']);
                $table->dropColumn('tenant_id');
            });
        }

        foreach (['image_path', 'images', 'is_featured', 'sort_order'] as $column) {
            if (Schema::hasColumn('services', $column)) {
                Schema::table('services', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        foreach (['description', 'image_path', 'is_featured', 'sort_order'] as $column) {
            if (Schema::hasColumn('service_packages', $column)) {
                Schema::table('service_packages', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
