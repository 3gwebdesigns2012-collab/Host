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
    public function up(): void
    {
        Schema::create('insurance_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone');
            $table->string('vehicle_make_model');
            $table->year('vehicle_year');
            $table->decimal('vehicle_value', 15, 2);
            $table->enum('cover_type', ['comprehensive', 'third_party'])->default('comprehensive');
            $table->string('insurer_preference')->nullable();
            $table->unsignedTinyInteger('driver_age')->default(30);
            $table->decimal('estimated_premium', 12, 2)->nullable();
            $table->enum('status', ['new', 'quoted', 'bound', 'closed'])->default('new');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_quotes');
    }
};
