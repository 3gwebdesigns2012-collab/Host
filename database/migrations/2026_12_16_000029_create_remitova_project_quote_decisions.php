<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remitova_project_quote_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('project_brief_id')->constrained('remitova_project_briefs')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('decision', 12);
            $table->decimal('quoted_amount', 14, 2);
            $table->string('currency', 3);
            $table->string('project_title', 180)->nullable();
            $table->text('customer_note')->nullable();
            $table->string('idempotency_key', 36)->unique();
            $table->timestamp('decided_at');
            $table->timestamps();
            $table->unique('project_brief_id');
            $table->index(['tenant_id', 'decided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_project_quote_decisions');
    }
};
