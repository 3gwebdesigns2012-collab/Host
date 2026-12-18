<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('security_question_key', 40)->nullable()->after('two_factor_recovery_codes');
            $table->char('security_answer_hash', 64)->nullable()->after('security_question_key');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['security_question_key', 'security_answer_hash']);
        });
    }
};
