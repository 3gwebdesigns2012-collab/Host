<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_project_milestone_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->foreignId('milestone_id')->constrained('remitova_project_milestones')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('due_at');
            $table->string('reminder_type', 20);
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['milestone_id', 'user_id', 'due_at', 'reminder_type'], 'project_milestone_reminder_once');
            $table->index(['tenant_id', 'due_at', 'reminder_type'], 'rpmsr_tenant_due_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_milestone_reminders');
    }
};
