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

/**
 * Part 5 (PR #7) Enterprise Growth, Verification Gate, Advertising, Addon Domains,
 * Live Visitor Stats, Audited Impersonation, 10 Professional Portals & SEO Extensions.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Expand users.role safely on MySQL/MariaDB to allow 'professional' & staff roles
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'role')) {
            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE `users` MODIFY COLUMN `role` VARCHAR(32) NOT NULL DEFAULT 'user'");
            }
        }

        // Part 21: Dealer Verification Gate & 7-Step KYC Requirements
        if (! Schema::hasTable('verification_requirements')) {
            Schema::create('verification_requirements', function (Blueprint $table) {
                $table->id();
                $table->string('code', 80)->unique();
                $table->string('title', 160);
                $table->text('description')->nullable();
                $table->unsignedTinyInteger('wizard_step')->default(3);
                $table->string('applies_to', 30)->default('all'); // all|individual|company|importer
                $table->boolean('is_required')->default(true);
                $table->string('accepted_mimes', 120)->default('pdf,jpg,jpeg,png,webp');
                $table->unsignedInteger('max_size_kb')->default(5120);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dealer_verifications')) {
            Schema::create('dealer_verifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('account_type', 30)->default('company'); // individual|company|importer
                $table->unsignedTinyInteger('current_step')->default(1);
                $table->string('status', 30)->default('draft')->index(); // draft|submitted|under_review|approved|rejected|needs_info
                $table->string('business_name', 160)->nullable();
                $table->string('registration_number', 80)->nullable();
                $table->string('kra_pin', 40)->nullable();
                $table->string('director_name', 140)->nullable();
                $table->string('director_id_number', 40)->nullable();
                $table->string('county', 80)->nullable();
                $table->string('town', 100)->nullable();
                $table->string('physical_address', 240)->nullable();
                $table->string('bank_name', 100)->nullable();
                $table->string('bank_account_name', 140)->nullable();
                $table->string('bank_account_number', 80)->nullable();
                $table->string('mpesa_paybill_till', 40)->nullable();
                $table->json('documents_json')->nullable();
                $table->json('showroom_photos_json')->nullable();
                $table->json('references_json')->nullable();
                $table->text('admin_notes')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->unique('user_id');
            });
        }

        // Part 22: Advertising Slots & Custom Code Snippets
        if (! Schema::hasTable('advertisements')) {
            Schema::create('advertisements', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('slug', 120)->unique();
                $table->string('slot', 60)->index(); // home_hero_below|home_mid|search_top|search_inline|listing_sidebar|blog_sidebar|footer_above
                $table->string('ad_type', 30)->default('banner'); // banner|adsense|html|house
                $table->string('image_path', 255)->nullable();
                $table->string('headline', 180)->nullable();
                $table->string('cta_text', 60)->nullable();
                $table->string('target_url', 500)->nullable();
                $table->boolean('open_in_new_tab')->default(true);
                $table->longText('code_snippet')->nullable();
                $table->string('device_scope', 20)->default('all'); // all|desktop|mobile
                $table->string('page_scope', 40)->default('all');
                $table->unsignedInteger('priority')->default(10);
                $table->unsignedBigInteger('impressions')->default(0);
                $table->unsignedBigInteger('clicks')->default(0);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('custom_code_snippets')) {
            Schema::create('custom_code_snippets', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('name', 150);
                $table->string('provider_template', 50)->default('custom'); // ga4|gtm|meta_pixel|tiktok|x_pixel|hotjar|clarity|crisp|tawk|custom
                $table->string('placement', 30)->default('head')->index(); // head|body_start|body_end|footer
                $table->string('page_scope', 60)->default('all'); // all|home|listings|import|checkout|blog
                $table->longText('code')->nullable();
                $table->json('history_json')->nullable();
                $table->unsignedInteger('sort_order')->default(10);
                $table->boolean('is_active')->default(false)->index();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // Part 23: Addon Domains & White-Label Showrooms
        if (! Schema::hasTable('addon_settings')) {
            Schema::create('addon_settings', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('name', 150);
                $table->text('description')->nullable();
                $table->decimal('price_monthly_kes', 12, 2)->default(5000);
                $table->decimal('price_yearly_kes', 12, 2)->default(50000);
                $table->boolean('is_enabled')->default(true);
                $table->boolean('requires_verified_dealer')->default(true);
                $table->string('base_domain', 120)->default('kenyaautodeals.co.ke');
                $table->string('server_ip', 60)->default('185.201.10.10');
                $table->json('features_json')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dealer_themes')) {
            Schema::create('dealer_themes', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('name', 120);
                $table->string('category', 60)->default('general');
                $table->text('description')->nullable();
                $table->string('primary_color', 20)->default('#0b1325');
                $table->string('accent_color', 20)->default('#dc2626');
                $table->string('background_color', 20)->default('#f8fafc');
                $table->string('card_style', 30)->default('rounded'); // rounded|sharp|glass|dark
                $table->string('hero_style', 30)->default('split'); // split|fullbleed|minimal|dark
                $table->string('font_family', 80)->default('Plus Jakarta Sans');
                $table->string('preview_image_path', 255)->nullable();
                $table->boolean('is_premium')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dealer_domains')) {
            Schema::create('dealer_domains', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('theme_id')->nullable()->constrained('dealer_themes')->nullOnDelete();
                $table->string('mode', 20)->default('subdomain'); // subdomain|custom
                $table->string('subdomain', 80)->unique();
                $table->string('custom_domain', 160)->nullable()->unique();
                $table->string('dns_verification_token', 80);
                $table->string('dns_status', 30)->default('pending'); // pending|verified|failed
                $table->string('ssl_status', 30)->default('pending'); // pending|provisioning|active|failed
                $table->string('status', 30)->default('draft')->index(); // draft|pending_payment|pending_approval|active|suspended
                $table->string('billing_cycle', 20)->default('monthly'); // monthly|yearly
                $table->decimal('amount_kes', 12, 2)->default(5000);
                $table->unsignedTinyInteger('current_step')->default(1);
                $table->string('store_name', 160)->nullable();
                $table->string('tagline', 200)->nullable();
                $table->string('logo_path', 255)->nullable();
                $table->string('favicon_path', 255)->nullable();
                $table->string('hero_banner_path', 255)->nullable();
                $table->string('primary_color', 20)->nullable();
                $table->string('accent_color', 20)->nullable();
                $table->string('contact_phone', 60)->nullable();
                $table->string('contact_whatsapp', 60)->nullable();
                $table->string('contact_email', 160)->nullable();
                $table->string('office_address', 220)->nullable();
                $table->string('meta_title', 180)->nullable();
                $table->string('meta_description', 320)->nullable();
                $table->timestamp('dns_checked_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }

        // Part 26: Live Visitor Stats (KDPA-anonymized IP hashes, bot-filtered)
        if (! Schema::hasTable('visitor_sessions')) {
            Schema::create('visitor_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('visitor_hash', 64);
                $table->date('visit_date')->index();
                $table->string('last_path', 190)->default('/');
                $table->unsignedInteger('page_views')->default(1);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('device_type', 20)->default('desktop');
                $table->timestamp('first_seen_at');
                $table->timestamp('last_seen_at')->index();
                $table->timestamps();
                $table->unique(['visitor_hash', 'visit_date'], 'uniq_visitor_day');
            });
        }

        // Part 27: Audited Admin Impersonation Logs
        if (! Schema::hasTable('impersonation_logs')) {
            Schema::create('impersonation_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('target_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('reason', 300);
                $table->boolean('is_read_only')->default(true);
                $table->string('ip_address', 64)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('started_at');
                $table->timestamp('expires_at');
                $table->timestamp('ended_at')->nullable();
                $table->string('ended_reason', 60)->nullable(); // manual|expired|logout
                $table->timestamps();
                $table->index(['admin_id', 'started_at']);
            });
        }

        // Part 28: 10 Professional Portals + KYC + Trust Badges + 10-Step Resume Wizard
        if (! Schema::hasTable('professional_portal_types')) {
            Schema::create('professional_portal_types', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('name', 120);
                $table->string('icon', 20)->default('🔧');
                $table->string('tagline', 200)->nullable();
                $table->text('description')->nullable();
                $table->decimal('commission_percent', 5, 2)->default(7.50);
                $table->decimal('listing_fee_kes', 10, 2)->default(0);
                $table->boolean('requires_kyc')->default(true);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('professional_kyc_requirements')) {
            Schema::create('professional_kyc_requirements', function (Blueprint $table) {
                $table->id();
                $table->string('code', 80)->unique();
                $table->string('portal_type_slug', 80)->default('all')->index(); // all or specific portal slug
                $table->string('title', 160);
                $table->text('description')->nullable();
                $table->boolean('is_required')->default(true);
                $table->string('accepted_mimes', 120)->default('pdf,jpg,jpeg,png,webp');
                $table->unsignedInteger('max_size_kb')->default(5120);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('trust_badge_tiers')) {
            Schema::create('trust_badge_tiers', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 40)->unique();
                $table->string('name', 60);
                $table->string('icon', 20)->default('🥉');
                $table->string('color_hex', 20)->default('#b45309');
                $table->unsignedInteger('min_points')->default(100);
                $table->decimal('commission_discount_percent', 5, 2)->default(0);
                $table->string('perks', 300)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('professional_profiles')) {
            Schema::create('professional_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('portal_type_id')->constrained('professional_portal_types')->cascadeOnDelete();
                $table->string('slug', 140)->unique();
                $table->string('full_name', 150);
                $table->string('headline', 190)->nullable();
                $table->string('company_or_garage', 160)->nullable();
                $table->string('photo_path', 255)->nullable();
                $table->string('cover_path', 255)->nullable();
                $table->string('email', 160)->nullable();
                $table->string('phone', 60)->nullable();
                $table->string('whatsapp', 60)->nullable();
                $table->string('county', 80)->default('Nairobi')->index();
                $table->string('town', 100)->nullable();
                $table->string('address', 220)->nullable();
                $table->json('coverage_counties_json')->nullable();
                $table->unsignedSmallInteger('years_experience')->default(0);
                $table->decimal('hourly_rate_kes', 10, 2)->nullable();
                $table->text('summary')->nullable();
                $table->json('experience_json')->nullable();
                $table->json('education_json')->nullable();
                $table->json('certifications_json')->nullable();
                $table->json('skills_json')->nullable();
                $table->json('services_json')->nullable();
                $table->json('portfolio_photos_json')->nullable();
                $table->json('languages_json')->nullable();
                $table->unsignedTinyInteger('wizard_step')->default(1);
                $table->unsignedTinyInteger('completeness_percent')->default(10);
                $table->unsignedInteger('points')->default(0)->index();
                $table->string('badge_tier_slug', 40)->nullable();
                $table->string('kyc_status', 30)->default('draft')->index(); // draft|pending|verified|rejected
                $table->boolean('is_published')->default(false)->index();
                $table->boolean('is_featured')->default(false);
                $table->unsignedInteger('profile_views')->default(0);
                $table->string('verification_code', 60)->nullable();
                $table->text('admin_notes')->nullable();
                $table->timestamps();
                $table->unique('user_id');
            });
        }

        if (! Schema::hasTable('professional_kyc_submissions')) {
            Schema::create('professional_kyc_submissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('profile_id')->constrained('professional_profiles')->cascadeOnDelete();
                $table->string('requirement_code', 80);
                $table->string('file_path', 255);
                $table->string('original_name', 190)->nullable();
                $table->string('status', 30)->default('pending'); // pending|approved|rejected
                $table->string('reviewer_note', 255)->nullable();
                $table->timestamps();
                $table->index(['profile_id', 'requirement_code'], 'idx_pro_kyc_req');
            });
        }

        if (! Schema::hasTable('professional_point_logs')) {
            Schema::create('professional_point_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('profile_id')->constrained('professional_profiles')->cascadeOnDelete();
                $table->integer('points_delta');
                $table->string('reason', 200);
                $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        // Part 29: Extend existing seo_settings table with OG/Twitter/Schema columns
        if (Schema::hasTable('seo_settings')) {
            Schema::table('seo_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('seo_settings', 'og_title')) {
                    $table->string('og_title', 190)->nullable()->after('meta_keywords');
                }
                if (! Schema::hasColumn('seo_settings', 'og_description')) {
                    $table->string('og_description', 320)->nullable()->after('og_title');
                }
                if (! Schema::hasColumn('seo_settings', 'twitter_card')) {
                    $table->string('twitter_card', 40)->default('summary_large_image')->after('og_image');
                }
                if (! Schema::hasColumn('seo_settings', 'schema_type')) {
                    $table->string('schema_type', 60)->default('WebPage')->after('robots');
                }
                if (! Schema::hasColumn('seo_settings', 'schema_json')) {
                    $table->longText('schema_json')->nullable()->after('schema_type');
                }
                if (! Schema::hasColumn('seo_settings', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('schema_json');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_point_logs');
        Schema::dropIfExists('professional_kyc_submissions');
        Schema::dropIfExists('professional_profiles');
        Schema::dropIfExists('trust_badge_tiers');
        Schema::dropIfExists('professional_kyc_requirements');
        Schema::dropIfExists('professional_portal_types');
        Schema::dropIfExists('impersonation_logs');
        Schema::dropIfExists('visitor_sessions');
        Schema::dropIfExists('dealer_domains');
        Schema::dropIfExists('dealer_themes');
        Schema::dropIfExists('addon_settings');
        Schema::dropIfExists('custom_code_snippets');
        Schema::dropIfExists('advertisements');
        Schema::dropIfExists('dealer_verifications');
        Schema::dropIfExists('verification_requirements');
    }
};
