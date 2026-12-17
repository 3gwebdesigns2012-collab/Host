<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part 4 Infrastructure & Part 12 (Pillars AM & AN):
 * Admin settings audit logs, currencies, notification templates, workflow stages,
 * document requirement rules, Japanese/international auction sources, sync logs,
 * auction lots, bid requests, and international dealer registry.
 *
 * Strictly MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4_unicode_ci, indexed strings <= 191).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_audit_logs')) {
            Schema::create('admin_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('user_name', 120)->nullable();
                $table->string('user_email', 160)->nullable();
                $table->string('group', 64)->index();
                $table->string('setting_key', 140)->index();
                $table->string('action', 64)->default('updated');
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 191)->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['group', 'created_at'], 'idx_aal_group_created');
                $table->index(['user_id', 'created_at'], 'idx_aal_user_created');
            });
        }

        if (! Schema::hasTable('currencies')) {
            Schema::create('currencies', function (Blueprint $table) {
                $table->id();
                $table->string('code', 8)->unique();
                $table->string('name', 64);
                $table->string('symbol', 12);
                $table->decimal('rate_to_kes', 14, 6)->default(1.0);
                $table->string('rate_source', 16)->default('manual'); // manual|api
                $table->boolean('is_base')->default(false);
                $table->boolean('is_active')->default(true);
                $table->boolean('show_to_buyers')->default(true);
                $table->unsignedTinyInteger('decimal_places')->default(0);
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notification_templates')) {
            Schema::create('notification_templates', function (Blueprint $table) {
                $table->id();
                $table->string('event_key', 100);
                $table->string('module', 40)->default('general')->index();
                $table->string('channel', 20); // email|sms|whatsapp|push
                $table->string('name', 140);
                $table->string('subject', 191)->nullable();
                $table->text('body');
                $table->json('placeholders')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('digest_mode', 16)->default('instant'); // instant|daily|weekly|monthly
                $table->timestamps();

                $table->unique(['event_key', 'channel'], 'uniq_nt_event_channel');
            });
        }

        if (! Schema::hasTable('workflow_stages')) {
            Schema::create('workflow_stages', function (Blueprint $table) {
                $table->id();
                $table->string('workflow_type', 40); // vehicle_import|parts_import|inspection|mechanic_booking
                $table->unsignedSmallInteger('step_number');
                $table->string('slug', 80);
                $table->string('name', 120);
                $table->string('short_label', 60);
                $table->text('description')->nullable();
                $table->unsignedSmallInteger('expected_days')->default(1);
                $table->boolean('auto_notify')->default(true);
                $table->string('color', 24)->default('slate');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['workflow_type', 'step_number'], 'uniq_ws_type_step');
                $table->index(['workflow_type', 'is_active'], 'idx_ws_type_active');
            });
        }

        if (! Schema::hasTable('document_requirement_rules')) {
            Schema::create('document_requirement_rules', function (Blueprint $table) {
                $table->id();
                $table->string('scope', 40); // individual|company|sacco|ngo|diaspora|parts_import|mechanic_kyc
                $table->string('document_key', 80);
                $table->string('label', 140);
                $table->text('description')->nullable();
                $table->boolean('is_required')->default(true);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('max_size_mb')->default(10);
                $table->string('allowed_formats', 120)->default('pdf,jpg,jpeg,png,webp');
                $table->unsignedSmallInteger('retention_years')->default(7);
                $table->unsignedSmallInteger('sort_order')->default(10);
                $table->timestamps();

                $table->unique(['scope', 'document_key'], 'uniq_drr_scope_key');
            });
        }

        if (! Schema::hasTable('auction_sources')) {
            Schema::create('auction_sources', function (Blueprint $table) {
                $table->id();
                $table->string('name', 140);
                $table->string('slug', 100)->unique();
                $table->string('country', 40)->default('japan')->index();
                $table->string('integration_type', 24)->default('aggregator'); // aggregator|direct|manual
                $table->string('api_endpoint', 191)->nullable();
                $table->text('api_key_encrypted')->nullable();
                $table->string('member_id', 80)->nullable();
                $table->string('kobutsu_license_number', 80)->nullable();
                $table->date('license_expiry_date')->nullable();
                $table->json('venue_access_list')->nullable();
                $table->json('enabled_sources')->nullable();
                $table->json('field_mapping')->nullable();
                $table->decimal('markup_percent', 5, 2)->default(15.00);
                $table->string('currency_code', 8)->default('JPY');
                $table->string('sync_frequency', 32)->default('hourly'); // 15min|hourly|daily|manual
                $table->boolean('is_active')->default(false)->index();
                $table->string('visibility', 24)->default('public'); // public|private|login_required
                $table->boolean('show_fee_breakdown')->default(true);
                $table->string('null_fuel_behavior', 24)->default('include'); // include|exclude|label_unknown
                $table->timestamp('last_sync_at')->nullable();
                $table->timestamp('last_success_at')->nullable();
                $table->text('last_error')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('auction_sync_logs')) {
            Schema::create('auction_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('auction_source_id')->constrained('auction_sources')->cascadeOnDelete();
                $table->string('status', 20)->default('success'); // success|partial|failed
                $table->unsignedInteger('records_fetched')->default(0);
                $table->unsignedInteger('records_created')->default(0);
                $table->unsignedInteger('records_updated')->default(0);
                $table->unsignedInteger('duration_ms')->default(0);
                $table->text('error_message')->nullable();
                $table->string('triggered_by', 40)->default('manual'); // manual|scheduler|csv
                $table->timestamp('next_scheduled_at')->nullable();
                $table->timestamps();

                $table->index(['auction_source_id', 'created_at'], 'idx_asl_src_created');
            });
        }

        if (! Schema::hasTable('auction_lots')) {
            Schema::create('auction_lots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('auction_source_id')->constrained('auction_sources')->cascadeOnDelete();
                $table->string('external_auction_id', 80)->index();
                $table->string('auction_house', 80)->index();
                $table->string('lot_number', 48);
                $table->string('chassis_number', 80)->nullable()->index();
                $table->string('make', 60)->index();
                $table->string('model', 80)->index();
                $table->unsignedSmallInteger('year')->index();
                $table->unsignedInteger('mileage_km')->nullable();
                $table->unsignedInteger('engine_cc')->nullable();
                $table->string('fuel_type', 32)->nullable();
                $table->string('transmission', 32)->nullable();
                $table->string('drive_side', 8)->default('RHD');
                $table->string('color', 40)->nullable();
                $table->string('auction_grade', 16)->nullable();
                $table->decimal('opening_bid_amount', 14, 2)->default(0);
                $table->string('currency_code', 8)->default('JPY');
                $table->decimal('displayed_price_kes', 14, 2)->default(0);
                $table->decimal('estimated_landed_kes', 14, 2)->default(0);
                $table->boolean('is_opening_bid_only')->default(true);
                $table->boolean('is_underpriced_flag')->default(false);
                $table->boolean('is_featured')->default(false);
                $table->string('approval_status', 20)->default('approved'); // approved|pending|rejected
                $table->string('result_status', 20)->default('live'); // live|won|lost|expired|reserved
                $table->decimal('final_price_amount', 14, 2)->nullable();
                $table->string('auction_sheet_url', 191)->nullable();
                $table->json('photos')->nullable();
                $table->timestamp('auction_ends_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['auction_source_id', 'external_auction_id'], 'uniq_al_src_ext');
                $table->index(['result_status', 'approval_status', 'year'], 'idx_al_status_year');
            });
        }

        if (! Schema::hasTable('auction_bid_requests')) {
            Schema::create('auction_bid_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('auction_lot_id')->constrained('auction_lots')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('import_booking_id')->nullable()->constrained('import_bookings')->nullOnDelete();
                $table->string('buyer_name', 120);
                $table->string('buyer_email', 150);
                $table->string('buyer_phone', 32);
                $table->decimal('max_bid_kes', 14, 2);
                $table->decimal('max_bid_source', 14, 2)->nullable();
                $table->boolean('commitment_paid')->default(false);
                $table->string('status', 24)->default('pending')->index(); // pending|approved|bidding|won|lost|cancelled|converted
                $table->json('bid_history')->nullable();
                $table->decimal('final_bid_amount', 14, 2)->nullable();
                $table->string('assigned_agent', 120)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('international_dealers')) {
            Schema::create('international_dealers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('slug', 120)->unique();
                $table->string('country', 60)->index();
                $table->string('city', 80);
                $table->string('license_number', 80)->nullable();
                $table->string('contact_name', 120)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('website', 191)->nullable();
                $table->boolean('api_available')->default(false);
                $table->string('api_endpoint', 191)->nullable();
                $table->text('api_key_encrypted')->nullable();
                $table->string('feed_url', 191)->nullable();
                $table->string('currency_code', 8)->default('USD');
                $table->decimal('commission_rate', 5, 2)->default(5.00);
                $table->decimal('markup_percent', 5, 2)->default(12.00);
                $table->string('payment_terms', 40)->default('50/50');
                $table->boolean('is_exclusive')->default(false);
                $table->boolean('is_verified')->default(true);
                $table->boolean('is_active')->default(true)->index();
                $table->string('risk_level', 16)->default('low');
                $table->string('sanctions_status', 20)->default('clear');
                $table->unsignedSmallInteger('response_hours')->default(6);
                $table->decimal('quality_score', 3, 2)->default(4.70);
                $table->decimal('dispute_rate', 5, 2)->default(0.50);
                $table->string('timezone', 48)->nullable();
                $table->unsignedSmallInteger('sync_interval_hours')->default(6);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('international_dealers');
        Schema::dropIfExists('auction_bid_requests');
        Schema::dropIfExists('auction_lots');
        Schema::dropIfExists('auction_sync_logs');
        Schema::dropIfExists('auction_sources');
        Schema::dropIfExists('document_requirement_rules');
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('admin_audit_logs');
    }
};
