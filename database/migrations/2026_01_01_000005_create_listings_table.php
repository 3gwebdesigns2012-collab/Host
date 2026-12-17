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
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('make_id')->constrained('makes')->cascadeOnDelete();
            $table->foreignId('model_id')->constrained('models')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->year('year');
            $table->decimal('price', 15, 2); // KES
            $table->unsignedInteger('mileage'); // in KM
            $table->enum('transmission', ['Automatic', 'Manual', 'CVT'])->default('Automatic');
            $table->enum('fuel_type', ['Petrol', 'Diesel', 'Hybrid', 'Electric'])->default('Petrol');
            $table->string('engine_size')->nullable(); // e.g. 2800cc, 2.0L
            $table->string('color')->nullable();
            $table->string('interior_color')->nullable();
            $table->enum('body_type', ['SUV', 'Sedan', 'Hatchback', 'Pickup', 'Van', 'Coupe', 'Station Wagon'])->default('SUV');
            $table->enum('condition', ['Brand New', 'Foreign Used', 'Locally Used'])->default('Foreign Used');
            $table->text('description')->nullable();
            $table->enum('status', ['draft', 'published', 'sold', 'archived'])->default('published');
            $table->unsignedBigInteger('views_count')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->string('drive_type')->default('4WD'); // 4WD, AWD, FWD, RWD
            $table->unsignedTinyInteger('seating_capacity')->default(5);
            $table->string('county')->default('Nairobi');
            $table->string('location_town')->nullable();
            $table->timestamps();

            $table->index(['make_id', 'model_id']);
            $table->index(['price', 'year']);
            $table->index('is_featured');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
