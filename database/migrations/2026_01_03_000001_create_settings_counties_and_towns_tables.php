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
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 64)->default('general')->index();
            $table->string('key', 128)->unique();
            $table->longText('value')->nullable();
            $table->string('type', 32)->default('string'); // string, text, boolean, integer, json, secret, html
            $table->boolean('is_encrypted')->default(false);
            $table->boolean('is_public')->default(false);
            $table->string('label')->nullable();
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('counties', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique(); // 001..047
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->string('capital', 100);
            $table->string('region', 80)->index();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestamps();
        });

        Schema::create('towns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('county_id')->constrained('counties')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 150);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->boolean('is_major_town')->default(false)->index();
            $table->timestamps();

            $table->unique(['county_id', 'slug']);
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('towns');
        Schema::dropIfExists('counties');
        Schema::dropIfExists('settings');
    }
};
