<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_project_milestone_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->foreignId('milestone_id')->constrained('remitova_project_milestones')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name', 180);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->string('storage_path', 255)->unique();
            $table->timestamps();
            $table->index(['tenant_id', 'project_brief_id', 'milestone_id'], 'rpmf_tenant_brief_milestone_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_milestone_files');
    }
};
