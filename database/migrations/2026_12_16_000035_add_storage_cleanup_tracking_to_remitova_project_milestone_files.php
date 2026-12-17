<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remitova_project_milestone_files', function (Blueprint $table) {
            $table->timestamp('storage_deleted_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('remitova_project_milestone_files', function (Blueprint $table) {
            $table->dropIndex(['storage_deleted_at']);
            $table->dropColumn('storage_deleted_at');
        });
    }
};
