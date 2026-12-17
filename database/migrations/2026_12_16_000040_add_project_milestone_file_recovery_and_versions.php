<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remitova_project_milestone_files', function (Blueprint $table) {
            $table->unsignedSmallInteger('version')->default(1)->after('size_bytes');
            $table->foreignId('replaces_file_id')->nullable()->after('version')
                ->constrained('remitova_project_milestone_files')->nullOnDelete();
            $table->timestamp('cleanup_claimed_at')->nullable()->after('storage_deleted_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('remitova_project_milestone_files', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaces_file_id');
            $table->dropIndex(['cleanup_claimed_at']);
            $table->dropColumn(['version', 'cleanup_claimed_at']);
        });
    }
};
