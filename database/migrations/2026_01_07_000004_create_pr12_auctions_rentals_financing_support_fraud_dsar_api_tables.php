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
        // Part 37A: Live / Timed Auctions & Bidding (separate from external import auction_lots)
        if (! Schema::hasTable('marketplace_auctions')) {
            Schema::create('marketplace_auctions', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 140)->unique();
                $table->unsignedBigInteger('listing_id')->nullable()->index();
                $table->unsignedBigInteger('seller_id')->nullable()->index();
                $table->string('title', 180);
                $table->string('vehicle_category', 40)->default('cars');
                $table->unsignedSmallInteger('year')->default(2020);
                $table->string('county', 80)->default('Nairobi')->index();
                $table->string('auction_type', 20)->default('timed'); // live | timed
                $table->decimal('starting_bid_kes', 14, 2);
                $table->decimal('reserve_price_kes', 14, 2)->nullable();
                $table->decimal('buy_now_price_kes', 14, 2)->nullable();
                $table->decimal('bid_increment_kes', 12, 2)->default(25000);
                $table->decimal('current_bid_kes', 14, 2)->default(0);
                $table->unsignedBigInteger('highest_bidder_id')->nullable()->index();
                $table->unsignedInteger('bids_count')->default(0);
                $table->string('image_path', 255)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(false)->index(); // Seeded INACTIVE by default!
                $table->string('status', 24)->default('inactive')->index(); // inactive|scheduled|live|ended|sold|cancelled
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('marketplace_auction_bids')) {
            Schema::create('marketplace_auction_bids', function (Blueprint $table) {
                $table->id();
                $table->foreignId('auction_id')->constrained('marketplace_auctions')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->decimal('amount_kes', 14, 2);
                $table->decimal('max_auto_bid_kes', 14, 2)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->boolean('is_winning')->default(false)->index();
                $table->timestamps();
            });
        }

        // Part 37B: Rental & Leasing Marketplace
        if (! Schema::hasTable('rental_listings')) {
            Schema::create('rental_listings', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 140)->unique();
                $table->unsignedBigInteger('owner_id')->nullable()->index();
                $table->string('title', 180);
                $table->string('category', 48)->default('SUV')->index(); // Economy|Sedan|SUV|4x4 Safari|Van|Executive|Commercial|Lease
                $table->string('rental_mode', 24)->default('both'); // daily|lease|both
                $table->unsignedSmallInteger('year')->default(2021);
                $table->string('transmission', 40)->default('Automatic');
                $table->string('fuel_type', 40)->default('Petrol');
                $table->unsignedTinyInteger('seats')->default(5);
                $table->string('county', 80)->default('Nairobi')->index();
                $table->decimal('daily_rate_kes', 12, 2);
                $table->decimal('weekly_rate_kes', 12, 2)->nullable();
                $table->decimal('monthly_lease_kes', 14, 2)->nullable();
                $table->decimal('security_deposit_kes', 12, 2)->default(15000);
                $table->boolean('chauffeur_available')->default(true);
                $table->boolean('self_drive_allowed')->default(true);
                $table->string('image_path', 255)->nullable();
                $table->string('description', 500)->nullable();
                $table->boolean('is_available')->default(true)->index();
                $table->boolean('is_featured')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('rental_bookings')) {
            Schema::create('rental_bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_code', 32)->unique();
                $table->foreignId('rental_listing_id')->constrained('rental_listings')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('renter_name', 140);
                $table->string('renter_phone', 40);
                $table->string('renter_email', 160)->nullable();
                $table->string('id_or_passport', 64)->nullable();
                $table->date('start_date');
                $table->date('end_date');
                $table->unsignedSmallInteger('total_days')->default(1);
                $table->boolean('with_chauffeur')->default(false);
                $table->decimal('total_kes', 14, 2);
                $table->string('status', 24)->default('pending')->index(); // pending|confirmed|active|completed|cancelled
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        // Part 37C: Multi-Lender Vehicle Financing
        if (! Schema::hasTable('financing_partners')) {
            Schema::create('financing_partners', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('name', 140);
                $table->string('partner_type', 40)->default('bank'); // bank|sacco|microfinance|asset_finance
                $table->decimal('interest_rate_min', 5, 2)->default(13.50);
                $table->decimal('interest_rate_max', 5, 2)->default(18.50);
                $table->unsignedTinyInteger('max_ltv_percent')->default(80);
                $table->unsignedSmallInteger('max_tenure_months')->default(60);
                $table->decimal('min_loan_kes', 14, 2)->default(300000);
                $table->decimal('max_loan_kes', 14, 2)->default(25000000);
                $table->unsignedTinyInteger('max_vehicle_age_years')->default(10);
                $table->string('turnaround_hours', 40)->default('24–48 hrs');
                $table->string('badge_label', 60)->nullable();
                $table->json('requirements_json')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('multi_lender_applications')) {
            Schema::create('multi_lender_applications', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 40)->unique();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->unsignedBigInteger('listing_id')->nullable()->index();
                $table->foreignId('partner_id')->constrained('financing_partners')->cascadeOnDelete();
                $table->string('applicant_name', 140);
                $table->string('applicant_email', 160);
                $table->string('applicant_phone', 40);
                $table->string('id_number', 64)->nullable();
                $table->string('employment_type', 40)->default('employed'); // employed|business|diaspora|fleet
                $table->decimal('monthly_income_kes', 14, 2)->default(0);
                $table->decimal('vehicle_price_kes', 14, 2);
                $table->decimal('deposit_kes', 14, 2);
                $table->decimal('loan_amount_kes', 14, 2);
                $table->unsignedSmallInteger('tenure_months')->default(48);
                $table->decimal('estimated_monthly_kes', 14, 2)->default(0);
                $table->string('status', 24)->default('submitted')->index(); // submitted|pre_approved|reviewing|approved|declined
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        // Part 38A: Support Ticketing & SLA + 20 Templates
        if (! Schema::hasTable('support_templates')) {
            Schema::create('support_templates', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('category', 60)->index(); // billing|kyc|listings|imports|fraud|technical|rentals|auctions
                $table->string('title', 150);
                $table->string('subject_line', 180)->nullable();
                $table->text('body');
                $table->unsignedSmallInteger('default_sla_hours')->default(24);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_tickets')) {
            Schema::create('support_tickets', function (Blueprint $table) {
                $table->id();
                $table->string('ticket_no', 32)->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('assigned_admin_id')->nullable()->index();
                $table->string('category', 60)->default('general')->index();
                $table->string('priority', 20)->default('normal')->index(); // low|normal|high|urgent
                $table->string('subject', 190);
                $table->text('message');
                $table->string('status', 24)->default('open')->index(); // open|in_progress|waiting_user|resolved|closed
                $table->unsignedSmallInteger('sla_hours')->default(24);
                $table->timestamp('sla_due_at')->nullable()->index();
                $table->timestamp('first_responded_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->json('replies_json')->nullable();
                $table->timestamps();
            });
        }

        // Part 38B: Fraud Ops, Rules & Risk Lists
        if (! Schema::hasTable('fraud_rules')) {
            Schema::create('fraud_rules', function (Blueprint $table) {
                $table->id();
                $table->string('code', 64)->unique();
                $table->string('name', 150);
                $table->string('target_type', 40)->default('message'); // message|listing|user|payment
                $table->string('pattern', 255);
                $table->unsignedTinyInteger('risk_weight')->default(25); // 1..100
                $table->string('action', 32)->default('flag'); // flag|hold_review|block|alert_admin
                $table->string('description', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('hits_count')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('fraud_risk_lists')) {
            Schema::create('fraud_risk_lists', function (Blueprint $table) {
                $table->id();
                $table->string('list_type', 24)->default('blacklist')->index(); // blacklist|watchlist|whitelist
                $table->string('entity_type', 32)->index(); // phone|email|ip|plate|vin|id_number
                $table->string('entity_value', 160)->index();
                $table->string('reason', 255)->nullable();
                $table->unsignedBigInteger('added_by')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        // Part 38C: KDPA / GDPR Compliance Docs & DSAR Export / Deletion Queue
        if (! Schema::hasTable('compliance_documents')) {
            Schema::create('compliance_documents', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('framework', 40)->default('KDPA 2019')->index(); // KDPA 2019|GDPR|NTSA|KRA
                $table->string('title', 170);
                $table->string('version', 24)->default('1.0');
                $table->longText('content');
                $table->boolean('is_published')->default(true)->index();
                $table->date('effective_date')->nullable();
                $table->date('next_review_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dsar_requests')) {
            Schema::create('dsar_requests', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 40)->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('request_type', 24)->index(); // export|deletion|rectification|restriction
                $table->string('status', 24)->default('pending')->index(); // pending|in_review|completed|rejected
                $table->text('reason')->nullable();
                $table->text('admin_notes')->nullable();
                $table->unsignedBigInteger('processed_by')->nullable();
                $table->timestamp('due_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        // Part 39A: Referral / Affiliate Program Tiers & Payouts
        if (! Schema::hasTable('referral_tiers')) {
            Schema::create('referral_tiers', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('name', 100);
                $table->string('icon', 16)->default('🥉');
                $table->unsignedInteger('min_referrals')->default(0);
                $table->decimal('commission_percent', 5, 2)->default(5.00);
                $table->decimal('signup_bonus_kes', 10, 2)->default(250);
                $table->decimal('min_payout_kes', 10, 2)->default(1000);
                $table->string('color_hex', 20)->default('#b45309');
                $table->string('perks', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('referral_payouts')) {
            Schema::create('referral_payouts', function (Blueprint $table) {
                $table->id();
                $table->string('reference', 40)->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->decimal('amount_kes', 12, 2);
                $table->string('method', 32)->default('mpesa'); // mpesa|bank
                $table->string('destination', 120);
                $table->string('status', 24)->default('pending')->index(); // pending|approved|paid|rejected
                $table->string('external_ref', 80)->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        // Part 39B: Partner Public API Clients (Scoped Keys, Rate Limits, Webhooks)
        if (! Schema::hasTable('api_clients')) {
            Schema::create('api_clients', function (Blueprint $table) {
                $table->id();
                $table->string('name', 140);
                $table->string('partner_email', 160)->nullable();
                $table->string('key_prefix', 16)->index();
                $table->string('api_key_hash', 128)->unique();
                $table->json('scopes_json')->nullable(); // listings:read, salvages:read, rentals:read, auctions:read, duty:calc
                $table->unsignedInteger('rate_limit_per_min')->default(60);
                $table->string('webhook_url', 255)->nullable();
                $table->string('webhook_secret', 120)->nullable();
                $table->json('webhook_events_json')->nullable();
                $table->boolean('is_active')->default(false)->index();
                $table->unsignedBigInteger('requests_count')->default(0);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_clients');
        Schema::dropIfExists('referral_payouts');
        Schema::dropIfExists('referral_tiers');
        Schema::dropIfExists('dsar_requests');
        Schema::dropIfExists('compliance_documents');
        Schema::dropIfExists('fraud_risk_lists');
        Schema::dropIfExists('fraud_rules');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('support_templates');
        Schema::dropIfExists('multi_lender_applications');
        Schema::dropIfExists('financing_partners');
        Schema::dropIfExists('rental_bookings');
        Schema::dropIfExists('rental_listings');
        Schema::dropIfExists('marketplace_auction_bids');
        Schema::dropIfExists('marketplace_auctions');
    }
};
