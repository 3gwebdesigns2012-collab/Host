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
        if (Schema::hasTable('listings')) {
            Schema::table('listings', function (Blueprint $table) {
                if (! Schema::hasColumn('listings', 'sold_archived_at')) {
                    $table->timestamp('sold_archived_at')->nullable();
                }
                if (! Schema::hasColumn('listings', 'archived_from_user_at')) {
                    $table->timestamp('archived_from_user_at')->nullable()->index('idx_listings_archived_user');
                }
                if (! Schema::hasColumn('listings', 'admin_purge_after_at')) {
                    $table->timestamp('admin_purge_after_at')->nullable()->index('idx_listings_admin_purge');
                }
            });
        }

        if (Schema::hasTable('professional_profiles')) {
            Schema::table('professional_profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('professional_profiles', 'visibility')) {
                    $table->string('visibility', 20)->default('public')->index('idx_pro_visibility');
                }
                if (! Schema::hasColumn('professional_profiles', 'private_since')) {
                    $table->timestamp('private_since')->nullable();
                }
            });

            // Sync existing unpublished/expired profiles to private
            DB::table('professional_profiles')
                ->where('is_published', false)
                ->where('visibility', 'public')
                ->update(['visibility' => 'private']);
        }

        if (Schema::hasTable('users')) {
            // Ensure role column can store sales_agent / mechanic / consultant / valuer / insurance_agent / support
            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE `users` MODIFY COLUMN `role` VARCHAR(40) NOT NULL DEFAULT 'user'");
            }

            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'subscription_tier')) {
                    $table->string('subscription_tier', 60)->nullable();
                }
                if (! Schema::hasColumn('users', 'created_by_admin_id')) {
                    $table->unsignedBigInteger('created_by_admin_id')->nullable()->index('idx_users_created_admin');
                }
                if (! Schema::hasColumn('users', 'is_admin_created')) {
                    $table->boolean('is_admin_created')->default(false)->index('idx_users_is_admin_created');
                }
                if (! Schema::hasColumn('users', 'otp_verified_at')) {
                    $table->timestamp('otp_verified_at')->nullable();
                }
                if (! Schema::hasColumn('users', 'phone_verified_at')) {
                    $table->timestamp('phone_verified_at')->nullable();
                }
                if (! Schema::hasColumn('users', 'profile_completion_status')) {
                    $table->string('profile_completion_status', 24)->default('complete');
                }
                if (! Schema::hasColumn('users', 'welcome_email_token')) {
                    $table->string('welcome_email_token', 80)->nullable()->index('idx_users_welcome_token');
                }
                if (! Schema::hasColumn('users', 'must_change_password')) {
                    $table->boolean('must_change_password')->default(false);
                }
                if (! Schema::hasColumn('users', 'referred_by_agent_id')) {
                    $table->unsignedBigInteger('referred_by_agent_id')->nullable()->index('idx_users_ref_agent');
                }
                if (! Schema::hasColumn('users', 'marketing_opt_in')) {
                    $table->boolean('marketing_opt_in')->default(false);
                }
                if (! Schema::hasColumn('users', 'consent_accepted_at')) {
                    $table->timestamp('consent_accepted_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('coupons')) {
            Schema::table('coupons', function (Blueprint $table) {
                if (! Schema::hasColumn('coupons', 'agent_id')) {
                    $table->unsignedBigInteger('agent_id')->nullable()->index('idx_coupons_agent');
                }
                if (! Schema::hasColumn('coupons', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable();
                }
                if (! Schema::hasColumn('coupons', 'is_stackable')) {
                    $table->boolean('is_stackable')->default(false);
                }
            });
        }

        if (Schema::hasTable('settings')) {
            $now = now();
            if (! DB::table('settings')->where('key', 'sold.admin_retention_days')->exists()) {
                DB::table('settings')->insert([
                    'key' => 'sold.admin_retention_days',
                    'value' => '20',
                    'group' => 'packages',
                    'type' => 'integer',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive upgrade migration
    }
};
