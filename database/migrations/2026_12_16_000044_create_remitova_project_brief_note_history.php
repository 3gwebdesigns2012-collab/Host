<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_project_brief_note_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 20);
            $table->text('note')->nullable();
            $table->char('note_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'project_brief_id', 'created_at'], 'project_brief_note_history_scope_idx');
        });

        DB::table('remitova_project_briefs')->whereNotNull('admin_notes')->orderBy('id')->chunk(200, function ($briefs) {
            foreach ($briefs as $brief) {
                $note = trim((string) $brief->admin_notes);
                if ($note === '') continue;
                DB::table('remitova_project_brief_note_history')->insert([
                    'tenant_id' => $brief->tenant_id,
                    'project_brief_id' => $brief->id,
                    'changed_by' => null,
                    'event_type' => 'note_set',
                    'note' => $note,
                    'note_hash' => hash('sha256', $note),
                    'created_at' => $brief->updated_at ?: now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_brief_note_history');
    }
};
