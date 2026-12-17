<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::create('mfa_challenges', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('challenge_hash',64)->unique(); $t->unsignedTinyInteger('attempts')->default(0); $t->timestamp('expires_at'); $t->timestamp('used_at')->nullable(); $t->timestamps(); $t->index(['user_id','expires_at']); }); }
    public function down(): void { Schema::dropIfExists('mfa_challenges'); }
};
