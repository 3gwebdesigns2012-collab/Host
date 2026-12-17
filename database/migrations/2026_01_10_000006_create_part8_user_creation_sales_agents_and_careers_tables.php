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
        // PART 46 — USER TYPES REGISTRY
        if (! Schema::hasTable('user_types')) {
            Schema::create('user_types', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80);
                $table->string('slug', 48)->unique();
                $table->string('role', 40)->default('user');
                $table->string('description', 300)->nullable();
                $table->boolean('requires_kyc')->default(false);
                $table->boolean('has_public_profile')->default(false);
                $table->boolean('requires_verification_to_post')->default(false);
                $table->boolean('can_earn_commission')->default(false);
                $table->boolean('has_coupon')->default(false);
                $table->string('default_package_slug', 80)->nullable();
                $table->string('redirect_after_login', 120)->default('/account/dashboard');
                $table->decimal('withholding_tax_percent', 5, 2)->default(0);
                $table->unsignedInteger('inquiry_rate_limit_daily')->default(50);
                $table->string('icon', 16)->default('👤');
                $table->string('color', 20)->default('#0b1325');
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(10);
                $table->timestamps();
            });
        }

        // PART 46 — ADMIN USER CREATION SETTINGS
        if (! Schema::hasTable('admin_user_creation_settings')) {
            Schema::create('admin_user_creation_settings', function (Blueprint $table) {
                $table->id();
                $table->string('welcome_email_subject', 200)->default('Welcome to {company_name} — Your Account Login Credentials');
                $table->longText('welcome_email_template')->nullable();
                $table->longText('welcome_email_template_sw')->nullable();
                $table->boolean('default_send_welcome_email')->default(true);
                $table->boolean('default_send_welcome_sms')->default(false);
                $table->boolean('default_send_welcome_whatsapp')->default(false);
                $table->boolean('default_force_password_change')->default(true);
                $table->boolean('default_otp_bypass')->default(true);
                $table->unsignedSmallInteger('default_account_expiry_days')->default(30);
                $table->unsignedTinyInteger('password_length')->default(12);
                $table->unsignedSmallInteger('max_creations_per_hour')->default(100);
                $table->boolean('require_2fa_for_bulk')->default(false);
                $table->text('ip_allowlist_text')->nullable();
                $table->boolean('auto_generate_referral_code')->default(true);
                $table->boolean('auto_generate_agent_coupon')->default(true);
                $table->decimal('default_agent_coupon_percent', 5, 2)->default(10.00);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        // PART 46 — ADMIN USER CREATIONS AUDIT & LOG
        if (! Schema::hasTable('admin_user_creations')) {
            Schema::create('admin_user_creations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_id')->nullable()->index('idx_auc_admin');
                $table->unsignedBigInteger('user_id')->nullable()->index('idx_auc_user');
                $table->string('email', 160)->index('idx_auc_email');
                $table->string('phone', 40)->nullable();
                $table->string('full_name', 120)->nullable();
                $table->string('user_type', 48)->default('user')->index('idx_auc_type');
                $table->string('dealer_tier', 48)->nullable();
                $table->string('package_slug', 80)->nullable();
                $table->string('county', 80)->nullable();
                $table->text('notes')->nullable();
                $table->text('temporary_password_encrypted')->nullable();
                $table->string('tracking_token', 64)->nullable()->unique();
                $table->string('locale', 8)->default('en');
                $table->timestamp('welcome_email_sent_at')->nullable();
                $table->timestamp('welcome_email_opened_at')->nullable();
                $table->timestamp('welcome_sms_sent_at')->nullable();
                $table->timestamp('welcome_whatsapp_sent_at')->nullable();
                $table->timestamp('otp_verified_at')->nullable();
                $table->boolean('profile_completion_required')->default(true);
                $table->timestamp('first_login_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index('idx_auc_expires');
                $table->string('status', 24)->default('pending')->index('idx_auc_status'); // pending|active|expired|revoked
                $table->timestamps();
            });
        }

        // PART 47 — SALES AGENT SETTINGS
        if (! Schema::hasTable('sales_agent_settings')) {
            Schema::create('sales_agent_settings', function (Blueprint $table) {
                $table->id();
                $table->decimal('default_coupon_percent', 5, 2)->default(10.00);
                $table->unsignedSmallInteger('default_coupon_validity_days')->default(365);
                $table->unsignedInteger('default_coupon_max_uses')->nullable();
                $table->boolean('coupon_stackable')->default(false);
                $table->unsignedSmallInteger('cookie_duration_days')->default(90);
                $table->string('attribution_model', 20)->default('last_click'); // last_click|first_click
                $table->boolean('restrict_kenya_only')->default(false);
                $table->boolean('block_self_referral')->default(true);
                $table->boolean('block_same_ip')->default(true);
                $table->decimal('withholding_tax_percent', 5, 2)->default(5.00);
                $table->boolean('vat_enabled')->default(false);
                $table->decimal('vat_percent', 5, 2)->default(16.00);
                $table->decimal('payout_threshold_kes', 10, 2)->default(1000.00);
                $table->string('payout_frequency', 20)->default('weekly'); // weekly|biweekly|monthly
                $table->string('payout_day', 16)->default('Friday');
                $table->string('payout_gateway_primary', 32)->default('intasend'); // intasend|snapcashpay|mpesa_b2c|paystack|bank
                $table->string('payout_gateway_fallback', 32)->default('snapcashpay');
                $table->string('fee_bearer', 20)->default('platform'); // platform|agent
                $table->boolean('require_kyc_for_referral')->default(false);
                $table->boolean('require_kra_pin_for_payout')->default(false);
                $table->unsignedSmallInteger('auto_approve_days')->default(7);
                $table->unsignedInteger('silver_min_signups')->default(10);
                $table->unsignedInteger('gold_min_signups')->default(50);
                $table->unsignedInteger('platinum_min_signups')->default(200);
                $table->decimal('silver_multiplier', 5, 2)->default(1.15);
                $table->decimal('gold_multiplier', 5, 2)->default(1.30);
                $table->decimal('platinum_multiplier', 5, 2)->default(1.50);
                $table->boolean('agent_can_customize_banners')->default(true);
                $table->string('support_whatsapp', 40)->nullable();
                $table->string('support_email', 120)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        // PART 47 — COMMISSION MATRIX
        if (! Schema::hasTable('sales_agent_commission_matrices')) {
            Schema::create('sales_agent_commission_matrices', function (Blueprint $table) {
                $table->id();
                $table->string('event_key', 64)->unique();
                $table->string('label', 120);
                $table->string('description', 250)->nullable();
                $table->string('commission_type', 16)->default('fixed'); // fixed|percentage
                $table->decimal('bronze_value', 10, 2)->default(0);
                $table->decimal('silver_value', 10, 2)->default(0);
                $table->decimal('gold_value', 10, 2)->default(0);
                $table->decimal('platinum_value', 10, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(10);
                $table->timestamps();
            });
        }

        // PART 47 — SALES AGENT PROFILES (PRIVATE — NO PUBLIC DIRECTORY)
        if (! Schema::hasTable('sales_agent_profiles')) {
            Schema::create('sales_agent_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('agent_code', 32)->unique();
                $table->string('referral_code', 40)->unique();
                $table->unsignedBigInteger('coupon_id')->nullable()->index('idx_sap_coupon');
                $table->string('tier', 20)->default('bronze')->index('idx_sap_tier'); // bronze|silver|gold|platinum
                $table->decimal('commission_balance', 12, 2)->default(0);
                $table->decimal('pending_balance', 12, 2)->default(0);
                $table->decimal('lifetime_earnings', 12, 2)->default(0);
                $table->decimal('paid_to_date', 12, 2)->default(0);
                $table->unsignedInteger('total_clicks')->default(0);
                $table->unsignedInteger('total_signups')->default(0);
                $table->unsignedInteger('total_conversions')->default(0);
                $table->decimal('total_revenue_generated', 14, 2)->default(0);
                $table->string('mpesa_number', 32)->nullable();
                $table->string('mpesa_name', 120)->nullable();
                $table->string('kra_pin', 32)->nullable();
                $table->json('bank_account_json')->nullable();
                $table->string('address', 200)->nullable();
                $table->text('marketing_experience')->nullable();
                $table->string('national_id_front', 255)->nullable();
                $table->string('national_id_back', 255)->nullable();
                $table->string('selfie_path', 255)->nullable();
                $table->string('kyc_status', 24)->default('incomplete')->index('idx_sap_kyc'); // incomplete|pending|approved|rejected
                $table->string('kyc_rejection_reason', 300)->nullable();
                $table->unsignedTinyInteger('profile_completion_percent')->default(20);
                $table->timestamp('terms_accepted_at')->nullable();
                $table->timestamp('training_certified_at')->nullable();
                $table->decimal('monthly_goal_kes', 12, 2)->default(25000);
                $table->timestamp('last_payout_at')->nullable();
                $table->timestamp('next_payout_at')->nullable();
                $table->string('status', 24)->default('active')->index('idx_sap_status'); // active|suspended|terminated
                $table->unsignedBigInteger('manager_id')->nullable()->index('idx_sap_manager');
                $table->timestamp('joined_at')->nullable();
                $table->timestamps();
            });
        }

        // PART 47 — REFERRAL CLICKS
        if (! Schema::hasTable('sales_agent_clicks')) {
            Schema::create('sales_agent_clicks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agent_id')->constrained('sales_agent_profiles')->cascadeOnDelete();
                $table->string('referral_code', 40)->index('idx_sac_code');
                $table->string('ip_address', 64)->nullable();
                $table->string('user_agent', 300)->nullable();
                $table->string('device_type', 24)->default('desktop');
                $table->string('country', 16)->default('KE');
                $table->string('utm_source', 80)->nullable();
                $table->string('utm_medium', 80)->nullable();
                $table->string('utm_campaign', 80)->nullable();
                $table->string('landing_page', 255)->nullable();
                $table->timestamp('clicked_at')->useCurrent()->index('idx_sac_at');
            });
        }

        // PART 47 — REFERRALS
        if (! Schema::hasTable('sales_agent_referrals')) {
            Schema::create('sales_agent_referrals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agent_id')->constrained('sales_agent_profiles')->cascadeOnDelete();
                $table->foreignId('referred_user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('referral_code_used', 40)->index('idx_sar_code');
                $table->string('signup_ip', 64)->nullable();
                $table->string('signup_device', 40)->nullable();
                $table->string('signup_country', 16)->default('KE');
                $table->string('utm_source', 80)->nullable();
                $table->string('utm_medium', 80)->nullable();
                $table->string('utm_campaign', 80)->nullable();
                $table->string('landing_page', 255)->nullable();
                $table->timestamp('signup_at')->nullable();
                $table->timestamp('first_purchase_at')->nullable();
                $table->decimal('total_spent', 14, 2)->default(0);
                $table->string('status', 24)->default('signed_up')->index('idx_sar_status'); // signed_up|converted|inactive|flagged
                $table->text('notes')->nullable();
                $table->string('tags', 200)->nullable();
                $table->timestamps();
            });
        }

        // PART 47 — PAYOUTS
        if (! Schema::hasTable('sales_agent_payouts')) {
            Schema::create('sales_agent_payouts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agent_id')->constrained('sales_agent_profiles')->cascadeOnDelete();
                $table->string('batch_id', 64)->nullable()->index('idx_sapo_batch');
                $table->decimal('gross_amount', 12, 2)->default(0);
                $table->decimal('wht_amount', 12, 2)->default(0);
                $table->decimal('fee_amount', 10, 2)->default(0);
                $table->decimal('amount', 12, 2); // net disbursed
                $table->string('method', 32)->default('mpesa'); // mpesa|bank|bulk_mpesa
                $table->string('gateway', 32)->default('intasend'); // intasend|snapcashpay|mpesa_b2c|paystack|bank
                $table->string('destination', 120)->nullable();
                $table->string('reference', 120)->nullable()->unique();
                $table->string('status', 24)->default('queued')->index('idx_sapo_status'); // queued|processing|success|failed|cancelled
                $table->string('failure_reason', 300)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        // PART 47 — EARNINGS
        if (! Schema::hasTable('sales_agent_earnings')) {
            Schema::create('sales_agent_earnings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agent_id')->constrained('sales_agent_profiles')->cascadeOnDelete();
                $table->unsignedBigInteger('referral_id')->nullable()->index('idx_sae_ref');
                $table->string('type', 24)->default('signup')->index('idx_sae_type'); // signup|purchase|bonus|manual|sub_agent
                $table->string('event_key', 64)->nullable();
                $table->string('reference_type', 60)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->decimal('gross_amount', 12, 2)->default(0);
                $table->decimal('commission_rate', 8, 2)->default(0);
                $table->decimal('commission_amount', 12, 2)->default(0);
                $table->decimal('wht_amount', 12, 2)->default(0);
                $table->decimal('net_amount', 12, 2)->default(0);
                $table->string('status', 24)->default('pending')->index('idx_sae_status'); // pending|approved|paid|reversed
                $table->string('notes', 300)->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->unsignedBigInteger('payout_id')->nullable()->index('idx_sae_payout');
                $table->timestamps();
            });
        }

        // PART 47 — MARKETING BANNER TEMPLATES
        if (! Schema::hasTable('sales_agent_banner_templates')) {
            Schema::create('sales_agent_banner_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 100)->unique();
                $table->string('theme', 40)->default('dealers'); // car_deals|dealers|mechanics|professionals|general
                $table->string('platform', 40)->default('facebook');
                $table->string('size_key', 40)->default('1200x630');
                $table->unsignedSmallInteger('width')->default(1200);
                $table->unsignedSmallInteger('height')->default(630);
                $table->string('headline', 160);
                $table->string('subheadline', 240)->nullable();
                $table->string('cta_text', 120)->default('Use code {coupon} for 10% OFF');
                $table->string('bg_primary', 20)->default('#0b1325');
                $table->string('bg_secondary', 20)->default('#1e293b');
                $table->string('accent_color', 20)->default('#dc2626');
                $table->text('suggested_caption')->nullable();
                $table->text('suggested_caption_sw')->nullable();
                $table->string('hashtags', 300)->nullable();
                $table->string('image_path', 255)->nullable();
                $table->unsignedInteger('downloads_count')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(10);
                $table->timestamps();
            });
        }

        // PART 47 — AGENT <-> ADMIN INTERNAL MESSAGES & BROADCASTS
        if (! Schema::hasTable('sales_agent_messages')) {
            Schema::create('sales_agent_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('agent_id')->nullable()->index('idx_sam_agent'); // null = broadcast
                $table->unsignedBigInteger('sender_id')->nullable();
                $table->boolean('is_from_admin')->default(false);
                $table->boolean('is_broadcast')->default(false);
                $table->string('subject', 160)->nullable();
                $table->text('body');
                $table->string('attachment_path', 255)->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        // PART 48 — JOB POSTINGS
        if (! Schema::hasTable('job_postings')) {
            Schema::create('job_postings', function (Blueprint $table) {
                $table->id();
                $table->string('title', 160);
                $table->string('slug', 160)->unique();
                $table->string('department', 80)->default('Sales & Growth')->index('idx_jp_dept');
                $table->string('location', 120)->default('Nairobi, Kenya');
                $table->string('work_mode', 24)->default('hybrid'); // onsite|remote|hybrid
                $table->string('employment_type', 24)->default('full_time')->index('idx_jp_type'); // full_time|part_time|contract|commission|internship
                $table->string('target_user_type', 48)->nullable(); // e.g. sales_agent|support|user
                $table->longText('description');
                $table->longText('requirements')->nullable();
                $table->longText('responsibilities')->nullable();
                $table->decimal('salary_range_min', 12, 2)->nullable();
                $table->decimal('salary_range_max', 12, 2)->nullable();
                $table->boolean('is_salary_visible')->default(true);
                $table->boolean('auto_create_account')->default(false);
                $table->date('deadline')->nullable();
                $table->boolean('is_active')->default(true)->index('idx_jp_active');
                $table->boolean('is_featured')->default(false);
                $table->unsignedBigInteger('posted_by')->nullable();
                $table->unsignedInteger('views_count')->default(0);
                $table->unsignedInteger('applications_count')->default(0);
                $table->timestamps();
            });
        }

        // PART 48 — JOB APPLICATIONS
        if (! Schema::hasTable('job_applications')) {
            Schema::create('job_applications', function (Blueprint $table) {
                $table->id();
                $table->string('application_code', 32)->unique();
                $table->foreignId('job_posting_id')->constrained('job_postings')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id')->nullable()->index('idx_ja_user');
                $table->string('applicant_name', 120);
                $table->string('applicant_email', 160)->index('idx_ja_email');
                $table->string('applicant_phone', 40);
                $table->string('applicant_county', 80)->nullable();
                $table->string('resume_path', 255)->nullable();
                $table->longText('cover_letter')->nullable();
                $table->unsignedBigInteger('referred_by_agent_id')->nullable()->index('idx_ja_agent');
                $table->string('referral_code_used', 40)->nullable();
                $table->string('status', 24)->default('pending')->index('idx_ja_status'); // pending|reviewed|shortlisted|interviewed|offered|hired|rejected
                $table->timestamp('interview_at')->nullable();
                $table->string('interview_link', 255)->nullable();
                $table->decimal('offer_salary_kes', 12, 2)->nullable();
                $table->string('rejection_reason', 300)->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('applied_at')->useCurrent();
                $table->timestamps();
            });
        }

        // PART 48 — JOB APPLICATION NOTES
        if (! Schema::hasTable('job_application_notes')) {
            Schema::create('job_application_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->constrained('job_applications')->cascadeOnDelete();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->text('note');
                $table->timestamps();
            });
        }

        // PART 48 — JOB ALERTS SUBSCRIPTIONS
        if (! Schema::hasTable('job_alerts')) {
            Schema::create('job_alerts', function (Blueprint $table) {
                $table->id();
                $table->string('email', 160)->unique();
                $table->string('department', 80)->nullable();
                $table->string('employment_type', 24)->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('token', 64)->unique();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_alerts');
        Schema::dropIfExists('job_application_notes');
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_postings');
        Schema::dropIfExists('sales_agent_messages');
        Schema::dropIfExists('sales_agent_banner_templates');
        Schema::dropIfExists('sales_agent_earnings');
        Schema::dropIfExists('sales_agent_payouts');
        Schema::dropIfExists('sales_agent_referrals');
        Schema::dropIfExists('sales_agent_clicks');
        Schema::dropIfExists('sales_agent_profiles');
        Schema::dropIfExists('sales_agent_commission_matrices');
        Schema::dropIfExists('sales_agent_settings');
        Schema::dropIfExists('admin_user_creations');
        Schema::dropIfExists('admin_user_creation_settings');
        Schema::dropIfExists('user_types');
    }
};
