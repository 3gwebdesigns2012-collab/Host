<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_project_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('idempotency_key', 36)->unique();
            $table->string('request_hash', 64);
            $table->string('currency', 3);
            $table->string('summary', 500);
            $table->json('line_items');
            $table->json('assumptions')->nullable();
            $table->json('exclusions')->nullable();
            $table->decimal('total', 14, 2);
            $table->date('valid_until');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
            $table->timestamps();
            $table->unique(['project_brief_id', 'version']);
            $table->index(['tenant_id', 'project_brief_id', 'version'], 'rpp_tenant_brief_version_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_proposals');
    }
};
