<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remitova_project_briefs')) return;
        Schema::table('remitova_project_briefs', function (Blueprint $table) {
            if (! Schema::hasColumn('remitova_project_briefs', 'admin_notes')) $table->text('admin_notes')->nullable();
            if (! Schema::hasColumn('remitova_project_briefs', 'assigned_to')) $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            if (! Schema::hasColumn('remitova_project_briefs', 'reviewed_at')) $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('remitova_project_briefs')) return;
        Schema::table('remitova_project_briefs', function (Blueprint $table) {
            if (Schema::hasColumn('remitova_project_briefs', 'assigned_to')) {
                $table->dropForeign(['assigned_to']);
                $table->dropColumn('assigned_to');
            }
            foreach (['admin_notes', 'reviewed_at'] as $column) {
                if (Schema::hasColumn('remitova_project_briefs', $column)) $table->dropColumn($column);
            }
        });
    }
};
