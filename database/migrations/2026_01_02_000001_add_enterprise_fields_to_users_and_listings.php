<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_banned')->default(false)->after('is_verified');
            $table->string('business_reg_no')->nullable()->after('dealership_name');
            $table->string('whatsapp_number')->nullable()->after('phone');
            $table->text('bio')->nullable()->after('county');
            $table->boolean('email_alerts')->default(true)->after('is_banned');
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->unsignedSmallInteger('horsepower')->nullable()->after('engine_size');
            $table->boolean('is_inspected')->default(false)->after('is_featured');
            $table->unsignedTinyInteger('inspection_score')->nullable()->after('is_inspected');
            $table->decimal('previous_price', 15, 2)->nullable()->after('price');
            $table->decimal('latitude', 10, 7)->nullable()->after('location_town');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('meta_title')->nullable()->after('description');
            $table->string('meta_description', 320)->nullable()->after('meta_title');
            $table->text('rejection_reason')->nullable()->after('status');
            $table->timestamp('featured_until')->nullable()->after('is_featured');

            $table->index('county');
            $table->index(['body_type', 'condition']);
            $table->index(['fuel_type', 'transmission']);
            $table->index(['latitude', 'longitude']);
        });

        // Allow pending and rejected moderation states on MySQL
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE listings MODIFY COLUMN status ENUM('draft', 'pending', 'published', 'rejected', 'sold', 'archived') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE listings MODIFY COLUMN status ENUM('draft', 'published', 'sold', 'archived') NOT NULL DEFAULT 'published'");
        }

        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex(['county']);
            $table->dropIndex(['body_type', 'condition']);
            $table->dropIndex(['fuel_type', 'transmission']);
            $table->dropIndex(['latitude', 'longitude']);
            $table->dropColumn([
                'horsepower', 'is_inspected', 'inspection_score', 'previous_price',
                'latitude', 'longitude', 'meta_title', 'meta_description',
                'rejection_reason', 'featured_until',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_banned', 'business_reg_no', 'whatsapp_number', 'bio', 'email_alerts']);
        });
    }
};
