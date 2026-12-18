<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payment_statement_imports', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('provider')->default('mpesa'); $t->string('filename')->nullable();
            $t->unsignedInteger('rows_total')->default(0); $t->unsignedInteger('matched_count')->default(0); $t->unsignedInteger('duplicate_count')->default(0); $t->unsignedInteger('unmatched_count')->default(0);
            $t->json('summary')->nullable(); $t->timestamps(); $t->index(['reseller_id', 'created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('payment_statement_imports'); }
};
