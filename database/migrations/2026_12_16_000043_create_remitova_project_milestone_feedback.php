<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_project_milestone_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->foreignId('milestone_id')->constrained('remitova_project_milestones')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('milestone_revision');
            $table->string('decision', 24);
            $table->text('note')->nullable();
            $table->string('idempotency_key', 36)->unique();
            $table->string('payload_hash', 64);
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['milestone_id', 'milestone_revision'], 'rpmfb_milestone_rev_unique');
            $table->index(['tenant_id', 'project_brief_id', 'milestone_id'], 'rpmfb_tenant_brief_milestone_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_milestone_feedback');
    }
};
