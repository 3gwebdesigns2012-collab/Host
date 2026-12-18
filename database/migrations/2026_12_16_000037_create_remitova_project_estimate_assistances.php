<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_project_estimate_assistances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 36)->unique();
            $table->string('status', 24)->default('generating');
            $table->longText('recommendation_json')->nullable();
            $table->string('failure_message', 240)->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'project_brief_id', 'status'], 'rpea_tenant_brief_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_estimate_assistances');
    }
};
