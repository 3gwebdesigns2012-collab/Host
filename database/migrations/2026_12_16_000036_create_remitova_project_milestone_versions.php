<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_project_milestone_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->foreignId('milestone_id')->constrained('remitova_project_milestones')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('status', 20);
            $table->date('due_at')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['milestone_id', 'revision']);
            $table->index(['tenant_id', 'project_brief_id', 'milestone_id'], 'rpmv_tenant_brief_milestone_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_milestone_versions');
    }
};
