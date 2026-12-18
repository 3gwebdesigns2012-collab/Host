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
        if (! Schema::hasTable('vehicle_categories')) {
            Schema::create('vehicle_categories', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 40)->unique();
                $table->string('name', 100);
                $table->string('icon', 16)->default('🚗');
                $table->string('short_label', 60)->nullable();
                $table->string('description', 255)->nullable();
                $table->boolean('requires_logbook')->default(true);
                $table->boolean('requires_engine_cc')->default(true);
                $table->boolean('requires_fuel')->default(true);
                $table->boolean('requires_transmission')->default(true);
                $table->boolean('requires_mileage')->default(true);
                $table->decimal('min_price_kes', 12, 2)->default(5000);
                $table->string('default_body_type', 60)->default('SUV');
                $table->json('body_types_json')->nullable();
                $table->json('extra_fields_json')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        // Widen legacy restrictive ENUM columns on listings so worldwide vehicle categories store cleanly
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true) && Schema::hasTable('listings')) {
            DB::statement("ALTER TABLE `listings` MODIFY `transmission` VARCHAR(60) NOT NULL DEFAULT 'Automatic'");
            DB::statement("ALTER TABLE `listings` MODIFY `fuel_type` VARCHAR(60) NOT NULL DEFAULT 'Petrol'");
            DB::statement("ALTER TABLE `listings` MODIFY `body_type` VARCHAR(60) NOT NULL DEFAULT 'SUV'");
            DB::statement("ALTER TABLE `listings` MODIFY `condition` VARCHAR(60) NOT NULL DEFAULT 'Foreign Used'");
            DB::statement("ALTER TABLE `listings` MODIFY `mileage` INT UNSIGNED NOT NULL DEFAULT 0");
            DB::statement("ALTER TABLE `listings` MODIFY `drive_type` VARCHAR(40) NOT NULL DEFAULT '2WD'");
        }

        if (Schema::hasTable('listings')) {
            Schema::table('listings', function (Blueprint $table) {
                if (! Schema::hasColumn('listings', 'vehicle_category')) {
                    $table->string('vehicle_category', 40)->default('cars')->index();
                }
                if (! Schema::hasColumn('listings', 'is_salvage')) {
                    $table->boolean('is_salvage')->default(false)->index();
                }
                if (! Schema::hasColumn('listings', 'damage_type')) {
                    $table->string('damage_type', 80)->nullable();
                }
                if (! Schema::hasColumn('listings', 'damage_severity')) {
                    $table->string('damage_severity', 32)->nullable();
                }
                if (! Schema::hasColumn('listings', 'salvage_repairable')) {
                    $table->boolean('salvage_repairable')->default(true);
                }
                if (! Schema::hasColumn('listings', 'previous_owners')) {
                    $table->unsignedTinyInteger('previous_owners')->nullable()->index();
                }
                if (! Schema::hasColumn('listings', 'has_logbook')) {
                    $table->boolean('has_logbook')->default(false);
                }
                if (! Schema::hasColumn('listings', 'logbook_number')) {
                    $table->string('logbook_number', 64)->nullable();
                }
                if (! Schema::hasColumn('listings', 'engine_hours')) {
                    $table->unsignedInteger('engine_hours')->nullable();
                }
                if (! Schema::hasColumn('listings', 'frame_size')) {
                    $table->string('frame_size', 40)->nullable();
                }
                if (! Schema::hasColumn('listings', 'axle_count')) {
                    $table->unsignedTinyInteger('axle_count')->nullable();
                }
                if (! Schema::hasColumn('listings', 'payload_tonnes')) {
                    $table->decimal('payload_tonnes', 8, 2)->nullable();
                }
                if (! Schema::hasColumn('listings', 'video_path')) {
                    $table->string('video_path', 255)->nullable();
                }
                if (! Schema::hasColumn('listings', 'video_enhanced')) {
                    $table->boolean('video_enhanced')->default(false);
                }
                if (! Schema::hasColumn('listings', 'video_watermarked')) {
                    $table->boolean('video_watermarked')->default(false);
                }
                if (! Schema::hasColumn('listings', 'video_duration_seconds')) {
                    $table->unsignedInteger('video_duration_seconds')->nullable();
                }
            });
        }

        if (! Schema::hasTable('professional_packages')) {
            Schema::create('professional_packages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('portal_type_id')->constrained('professional_portal_types')->cascadeOnDelete();
                $table->string('slug', 120)->unique();
                $table->string('tier_code', 32)->default('starter'); // starter | growth | enterprise
                $table->string('name', 140);
                $table->string('tagline', 220)->nullable();
                $table->decimal('price_kes', 12, 2)->default(1500);
                $table->unsignedInteger('duration_days')->default(30);
                $table->unsignedInteger('trust_points_bonus')->default(10);
                $table->unsignedSmallInteger('max_portfolio_photos')->default(6);
                $table->unsignedSmallInteger('max_videos')->default(1);
                $table->boolean('featured_placement')->default(false);
                $table->boolean('verified_badge_priority')->default(false);
                $table->boolean('lead_sms_alerts')->default(false);
                $table->json('features_json')->nullable();
                $table->boolean('is_popular')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['portal_type_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('professional_subscriptions')) {
            Schema::create('professional_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('profile_id')->constrained('professional_profiles')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('portal_type_id')->constrained('professional_portal_types')->cascadeOnDelete();
                $table->foreignId('package_id')->constrained('professional_packages')->cascadeOnDelete();
                $table->unsignedBigInteger('transaction_id')->nullable()->index();
                $table->string('status', 24)->default('pending')->index(); // pending|active|expired|cancelled
                $table->decimal('amount_paid_kes', 12, 2)->default(0);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->boolean('auto_renew')->default(false);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('professional_profiles')) {
            Schema::table('professional_profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('professional_profiles', 'active_package_id')) {
                    $table->unsignedBigInteger('active_package_id')->nullable()->index();
                }
                if (! Schema::hasColumn('professional_profiles', 'package_expires_at')) {
                    $table->timestamp('package_expires_at')->nullable();
                }
                if (! Schema::hasColumn('professional_profiles', 'package_status')) {
                    $table->string('package_status', 24)->default('unpaid')->index();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_subscriptions');
        Schema::dropIfExists('professional_packages');
        Schema::dropIfExists('vehicle_categories');

        if (Schema::hasTable('professional_profiles')) {
            Schema::table('professional_profiles', function (Blueprint $table) {
                foreach (['active_package_id', 'package_expires_at', 'package_status'] as $col) {
                    if (Schema::hasColumn('professional_profiles', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('listings')) {
            Schema::table('listings', function (Blueprint $table) {
                foreach ([
                    'vehicle_category', 'is_salvage', 'damage_type', 'damage_severity', 'salvage_repairable',
                    'previous_owners', 'has_logbook', 'logbook_number', 'engine_hours', 'frame_size',
                    'axle_count', 'payload_tonnes', 'video_path', 'video_enhanced', 'video_watermarked',
                    'video_duration_seconds',
                ] as $col) {
                    if (Schema::hasColumn('listings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
