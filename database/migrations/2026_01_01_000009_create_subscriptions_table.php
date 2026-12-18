<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('plan_id'); // free, pro_dealer, enterprise
            $table->string('plan_name');
            $table->decimal('amount', 10, 2);
            $table->string('currency')->default('KES');
            $table->string('mpesa_receipt_number')->nullable();
            $table->string('mpesa_phone')->nullable();
            $table->enum('status', ['pending', 'active', 'expired', 'cancelled'])->default('active');
            $table->unsignedInteger('listing_limit')->default(10);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
