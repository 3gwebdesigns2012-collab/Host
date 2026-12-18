<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_inbox', function (Blueprint $table): void {
            $table->foreignId('billing_payment_id')->nullable()->constrained('billing_payments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('webhook_inbox', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('billing_payment_id');
        });
    }
};
