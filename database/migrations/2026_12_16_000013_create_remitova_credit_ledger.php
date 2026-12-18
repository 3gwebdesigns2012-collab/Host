<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remitova_credit_accounts')) {
            Schema::create('remitova_credit_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('currency', 3);
                $table->decimal('balance', 14, 2)->default(0);
                $table->timestamps();
                $table->unique(['user_id', 'currency']);
            });
        }

        if (! Schema::hasTable('remitova_credit_ledger')) {
            Schema::create('remitova_credit_ledger', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('remitova_invoices')->nullOnDelete();
                $table->string('direction', 8);
                $table->decimal('amount', 14, 2);
                $table->string('currency', 3);
                $table->string('reference', 80)->unique();
                $table->string('reason', 500);
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'currency', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_credit_ledger');
        Schema::dropIfExists('remitova_credit_accounts');
    }
};
