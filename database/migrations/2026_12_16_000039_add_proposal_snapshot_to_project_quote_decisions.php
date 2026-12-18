<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remitova_project_quote_decisions', function (Blueprint $table) {
            $table->foreignId('proposal_id')->nullable()->after('project_brief_id')
                ->constrained('remitova_project_proposals')->nullOnDelete();
            $table->unsignedSmallInteger('proposal_version')->nullable()->after('proposal_id');
            $table->json('proposal_snapshot')->nullable()->after('project_title');
        });
    }

    public function down(): void
    {
        Schema::table('remitova_project_quote_decisions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proposal_id');
            $table->dropColumn(['proposal_version', 'proposal_snapshot']);
        });
    }
};
