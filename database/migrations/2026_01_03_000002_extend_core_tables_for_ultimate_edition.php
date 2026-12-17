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
            $table->string('slug', 160)->nullable()->unique()->after('dealership_name');
            $table->string('status', 32)->default('active')->index()->after('is_banned'); // active, suspended, banned, pending
            $table->text('suspension_reason')->nullable()->after('status');
            $table->timestamp('suspended_at')->nullable()->after('suspension_reason');
            $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            $table->timestamp('account_verified_at')->nullable()->after('phone_verified_at');
            $table->string('verification_channel', 32)->nullable()->after('account_verified_at'); // email, sms, admin, social
            $table->string('kra_pin', 32)->nullable()->after('business_reg_no');
            $table->string('national_id_masked', 32)->nullable()->after('kra_pin');
            $table->string('kyc_status', 32)->default('unverified')->index()->after('national_id_masked'); // unverified, pending, verified, rejected
            $table->json('kyc_documents')->nullable()->after('kyc_status');
            $table->string('cover_image')->nullable()->after('avatar');
            $table->string('address')->nullable()->after('county');
            $table->string('town', 120)->nullable()->after('address');
            $table->json('business_hours')->nullable()->after('bio');
            $table->json('preferences')->nullable()->after('business_hours');
            $table->foreignId('parent_dealer_id')->nullable()->after('role')->constrained('users')->nullOnDelete();
            $table->string('oauth_provider', 32)->nullable()->after('password');
            $table->string('oauth_provider_id', 191)->nullable()->after('oauth_provider');
            $table->string('two_factor_secret')->nullable()->after('oauth_provider_id');
            $table->boolean('two_factor_enabled')->default(false)->after('two_factor_secret');
            $table->string('referral_code', 32)->nullable()->unique()->after('two_factor_enabled');
            $table->foreignId('referred_by')->nullable()->after('referral_code')->constrained('users')->nullOnDelete();
            $table->string('preferred_currency', 8)->default('KES')->after('email_alerts');
            $table->string('preferred_locale', 8)->default('en')->after('preferred_currency');
            $table->unsignedInteger('loyalty_points')->default(0)->after('preferred_locale');
            $table->decimal('wallet_balance', 12, 2)->default(0)->after('loyalty_points');
            $table->timestamp('last_login_at')->nullable()->after('wallet_balance');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->softDeletes();

            $table->index(['oauth_provider', 'oauth_provider_id']);
        });

        // Allow 'agent', 'moderator', 'support', 'analyst' roles in MySQL
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role VARCHAR(32) NOT NULL DEFAULT 'user'");
        }

        Schema::table('listings', function (Blueprint $table) {
            $table->foreignId('county_id')->nullable()->after('user_id')->constrained('counties')->nullOnDelete();
            $table->foreignId('town_id')->nullable()->after('county_id')->constrained('towns')->nullOnDelete();
            $table->foreignId('assigned_agent_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->string('vin', 64)->nullable()->unique()->after('slug');
            $table->string('registration_number', 32)->nullable()->unique()->after('vin');
            $table->boolean('is_negotiable')->default(true)->after('previous_price');
            $table->boolean('is_accident_free')->default(true)->after('condition');
            $table->boolean('has_import_history')->default(false)->after('is_accident_free');
            $table->boolean('has_service_history')->default(true)->after('has_import_history');
            $table->date('insurance_valid_until')->nullable()->after('has_service_history');
            $table->unsignedTinyInteger('trust_score')->default(75)->after('inspection_score');
            $table->unsignedInteger('inquiry_count')->default(0)->after('views_count');
            $table->boolean('is_urgent')->default(false)->after('is_featured');
            $table->boolean('is_highlighted')->default(false)->after('is_urgent');
            $table->boolean('is_ntsa_verified')->default(false)->after('is_inspected');
            $table->timestamp('ntsa_verified_at')->nullable()->after('is_ntsa_verified');
            $table->string('ntsa_logbook_path')->nullable()->after('ntsa_verified_at');
            $table->boolean('is_flagged')->default(false)->index()->after('status');
            $table->string('flag_reason')->nullable()->after('is_flagged');
            $table->string('video_url')->nullable()->after('description');
            $table->string('short_code', 16)->nullable()->unique()->after('slug');
            $table->string('meta_keywords', 500)->nullable()->after('meta_description');
            $table->string('og_image')->nullable()->after('meta_keywords');
            $table->string('deal_score', 24)->default('fair')->after('trust_score'); // great_deal, fair, overpriced
            $table->timestamp('bumped_at')->nullable()->after('featured_until');
            $table->softDeletes();

            $table->index(['county_id', 'status']);
            $table->index(['is_ntsa_verified', 'is_inspected']);
            $table->index('created_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE listings MODIFY COLUMN status VARCHAR(32) NOT NULL DEFAULT 'pending'");
        }

        Schema::table('media', function (Blueprint $table) {
            $table->string('alt_text')->nullable()->after('thumbnail_path');
            $table->string('webp_path')->nullable()->after('alt_text');
            $table->string('blurhash', 100)->nullable()->after('webp_path');
            $table->unsignedInteger('width')->nullable()->after('blurhash');
            $table->unsignedInteger('height')->nullable()->after('width');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('listing_id')->nullable()->after('dealer_id')->constrained('listings')->nullOnDelete();
            $table->boolean('is_verified_purchase')->default(false)->after('is_approved');
            $table->text('dealer_reply')->nullable()->after('comment');
            $table->timestamp('dealer_replied_at')->nullable()->after('dealer_reply');
        });

        Schema::table('blog_posts', function (Blueprint $table) {
            $table->string('category_slug', 120)->nullable()->index()->after('category');
            $table->json('tags')->nullable()->after('category_slug');
            $table->unsignedSmallInteger('reading_time_minutes')->default(4)->after('views_count');
            $table->string('meta_keywords', 500)->nullable()->after('meta_description');
            $table->string('canonical_url')->nullable()->after('meta_keywords');
            $table->string('og_image')->nullable()->after('canonical_url');
            $table->boolean('is_featured')->default(false)->after('is_published');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['category_slug', 'tags', 'reading_time_minutes', 'meta_keywords', 'canonical_url', 'og_image', 'is_featured']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('listing_id');
            $table->dropColumn(['is_verified_purchase', 'dealer_reply', 'dealer_replied_at']);
        });

        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn(['alt_text', 'webp_path', 'blurhash', 'width', 'height']);
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropConstrainedForeignId('county_id');
            $table->dropConstrainedForeignId('town_id');
            $table->dropConstrainedForeignId('assigned_agent_id');
            $table->dropColumn([
                'vin', 'registration_number', 'is_negotiable', 'is_accident_free',
                'has_import_history', 'has_service_history', 'insurance_valid_until',
                'trust_score', 'inquiry_count', 'is_urgent', 'is_highlighted',
                'is_ntsa_verified', 'ntsa_verified_at', 'ntsa_logbook_path',
                'is_flagged', 'flag_reason', 'video_url', 'short_code',
                'meta_keywords', 'og_image', 'deal_score', 'bumped_at',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropConstrainedForeignId('parent_dealer_id');
            $table->dropConstrainedForeignId('referred_by');
            $table->dropColumn([
                'slug', 'status', 'suspension_reason', 'suspended_at',
                'phone_verified_at', 'account_verified_at', 'verification_channel',
                'kra_pin', 'national_id_masked', 'kyc_status', 'kyc_documents',
                'cover_image', 'address', 'town', 'business_hours', 'preferences',
                'oauth_provider', 'oauth_provider_id', 'two_factor_secret',
                'two_factor_enabled', 'referral_code', 'preferred_currency',
                'preferred_locale', 'loyalty_points', 'wallet_balance',
                'last_login_at', 'last_login_ip',
            ]);
        });
    }
};
