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
 * Part 5 (Batch 1): Smart OTP metadata, Verified Document Registry (QR + Barcode),
 * Dealer Subscription Packages & Boosts, Listing Sold/Limit columns,
 * Unified Multi-Gateway Payments (M-Pesa, SnapCashPay, IntaSend, Paystack),
 * and Security WAF/Blocklist tables.
 * MySQL 8.0+ / MariaDB 10.6+ InnoDB utf8mb4_unicode_ci (indexed strings <= 191).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('account_verification_codes')) {
            Schema::table('account_verification_codes', function (Blueprint $table) {
                if (! Schema::hasColumn('account_verification_codes', 'primary_channel')) {
                    $table->string('primary_channel', 30)->default('sms')->after('sms_provider');
                }
                if (! Schema::hasColumn('account_verification_codes', 'fallback_reason')) {
                    $table->string('fallback_reason', 120)->nullable()->after('primary_channel');
                }
                if (! Schema::hasColumn('account_verification_codes', 'sms_balance_snapshot')) {
                    $table->string('sms_balance_snapshot', 80)->nullable()->after('fallback_reason');
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'email_unsubscribed_at')) {
                    $table->timestamp('email_unsubscribed_at')->nullable();
                }
                if (! Schema::hasColumn('users', 'unsubscribe_token')) {
                    $table->string('unsubscribe_token', 80)->nullable()->index('idx_users_unsub_token');
                }
                if (! Schema::hasColumn('users', 'is_vip_buyer')) {
                    $table->boolean('is_vip_buyer')->default(false);
                }
                if (! Schema::hasColumn('users', 'trial_used_at')) {
                    $table->timestamp('trial_used_at')->nullable();
                }
                if (! Schema::hasColumn('users', 'package_override_max_listings')) {
                    $table->unsignedInteger('package_override_max_listings')->nullable();
                }
                if (! Schema::hasColumn('users', 'package_override_max_images')) {
                    $table->unsignedInteger('package_override_max_images')->nullable();
                }
                if (! Schema::hasColumn('users', 'package_override_max_videos')) {
                    $table->unsignedInteger('package_override_max_videos')->nullable();
                }
                if (! Schema::hasColumn('users', 'contacts_gated_override')) {
                    $table->string('contacts_gated_override', 20)->nullable(); // null|show|hide
                }
            });
        }

        if (Schema::hasTable('listings')) {
            Schema::table('listings', function (Blueprint $table) {
                if (! Schema::hasColumn('listings', 'sold_at')) {
                    $table->timestamp('sold_at')->nullable()->index('idx_listings_sold_at');
                }
                if (! Schema::hasColumn('listings', 'sold_to_buyer_id')) {
                    $table->unsignedBigInteger('sold_to_buyer_id')->nullable();
                }
                if (! Schema::hasColumn('listings', 'sold_price')) {
                    $table->decimal('sold_price', 14, 2)->nullable();
                }
                if (! Schema::hasColumn('listings', 'sold_archived_at')) {
                    $table->timestamp('sold_archived_at')->nullable();
                }
                if (! Schema::hasColumn('listings', 'sold_watermark_applied')) {
                    $table->boolean('sold_watermark_applied')->default(false);
                }
                if (! Schema::hasColumn('listings', 'boost_type')) {
                    $table->string('boost_type', 40)->nullable();
                }
                if (! Schema::hasColumn('listings', 'boost_expires_at')) {
                    $table->timestamp('boost_expires_at')->nullable();
                }
                if (! Schema::hasColumn('listings', 'bumped_at')) {
                    $table->timestamp('bumped_at')->nullable();
                }
                if (! Schema::hasColumn('listings', 'highlight_border')) {
                    $table->boolean('highlight_border')->default(false);
                }
                if (! Schema::hasColumn('listings', 'quality_score')) {
                    $table->unsignedTinyInteger('quality_score')->default(60);
                }
                if (! Schema::hasColumn('listings', 'contacts_gated_override')) {
                    $table->string('contacts_gated_override', 20)->nullable();
                }
            });
        }

        if (! Schema::hasTable('verified_documents')) {
            Schema::create('verified_documents', function (Blueprint $table) {
                $table->id();
                $table->string('verification_code', 64)->unique();
                $table->string('barcode_value', 64)->index('idx_vdocs_barcode');
                $table->string('document_type', 60)->index('idx_vdocs_type'); // import_contract|parts_contract|payment_receipt|inspection_report|professional_cv|listing_sheet|invoice
                $table->string('title', 191);
                $table->string('reference_number', 100)->index('idx_vdocs_ref');
                $table->string('holder_name', 160)->nullable();
                $table->string('holder_email', 160)->nullable();
                $table->string('holder_phone', 40)->nullable();
                $table->decimal('amount_kes', 14, 2)->nullable();
                $table->string('currency', 10)->default('KES');
                $table->string('sha256_hash', 64)->index('idx_vdocs_hash');
                $table->string('status', 30)->default('valid'); // valid|revoked|superseded|expired
                $table->string('signatory_name', 120)->nullable();
                $table->string('signatory_title', 120)->nullable();
                $table->unsignedBigInteger('issued_by')->nullable();
                $table->string('subject_type', 120)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->json('metadata_json')->nullable();
                $table->unsignedInteger('scan_count')->default(0);
                $table->timestamp('last_scanned_at')->nullable();
                $table->timestamp('issued_at')->useCurrent();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('subscription_packages')) {
            Schema::create('subscription_packages', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 80)->unique();
                $table->string('package_type', 30)->default('subscription'); // subscription|trial|boost
                $table->decimal('price_kes', 12, 2)->default(0);
                $table->unsignedInteger('duration_days')->default(30);
                $table->unsignedInteger('max_listings')->default(3);
                $table->unsignedInteger('max_images_per_listing')->default(10);
                $table->unsignedInteger('max_videos_per_listing')->default(2);
                $table->unsignedInteger('featured_listings_included')->default(0);
                $table->boolean('can_feature_extra')->default(true);
                $table->decimal('price_per_featured_boost_kes', 12, 2)->default(1000);
                $table->unsignedInteger('trial_days')->default(0);
                $table->boolean('is_trial_package')->default(false);
                $table->boolean('is_popular')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->string('badge_color', 40)->default('#0b1325');
                $table->text('description')->nullable();
                $table->json('features_json')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dealer_subscriptions')) {
            Schema::create('dealer_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('package_id')->constrained('subscription_packages')->cascadeOnDelete();
                $table->string('status', 30)->default('active')->index('idx_dsub_status'); // active|trial|grace|expired|cancelled|pending_downgrade
                $table->decimal('amount_paid_kes', 12, 2)->default(0);
                $table->decimal('prorated_credit_kes', 12, 2)->default(0);
                $table->boolean('is_trial')->default(false);
                $table->boolean('is_gifted')->default(false);
                $table->boolean('auto_renew')->default(false);
                $table->unsignedInteger('featured_slots_used')->default(0);
                $table->unsignedBigInteger('downgrade_to_package_id')->nullable();
                $table->string('payment_reference', 100)->nullable();
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->text('admin_notes')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable()->index('idx_dsub_ends');
                $table->timestamp('grace_ends_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('listing_boosts')) {
            Schema::create('listing_boosts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('boost_type', 40)->index('idx_lboost_type'); // featured|bump|highlight|spotlight|category_featured
                $table->decimal('amount_kes', 12, 2)->default(0);
                $table->string('status', 30)->default('active'); // pending|active|expired|refunded
                $table->string('payment_reference', 100)->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_gateways')) {
            Schema::create('payment_gateways', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 60)->unique();
                $table->string('provider', 60)->index('idx_pg_provider'); // mpesa|snapcashpay|intasend|paystack|stripe|paypal|bank
                $table->string('environment', 20)->default('sandbox'); // sandbox|production
                $table->boolean('is_active')->default(false);
                $table->boolean('is_default')->default(false);
                $table->longText('credentials_json')->nullable(); // encrypted JSON via Crypt::encryptString
                $table->json('supported_currencies')->nullable();
                $table->decimal('min_amount', 12, 2)->default(10);
                $table->decimal('max_amount', 14, 2)->default(10000000);
                $table->decimal('fee_percent', 6, 3)->default(0);
                $table->decimal('fee_fixed_kes', 10, 2)->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('icon_path', 191)->nullable();
                $table->string('docs_url', 191)->nullable();
                $table->string('description', 255)->nullable();
                $table->timestamp('last_success_at')->nullable();
                $table->timestamp('last_error_at')->nullable();
                $table->string('last_error_message', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('transactions')) {
            Schema::create('transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('gateway', 60)->index('idx_tx_gateway');
                $table->string('purpose', 60)->default('general')->index('idx_tx_purpose'); // subscription|boost|import_fee|parts_fee|inspection|escrow|addon_domain|manual
                $table->decimal('amount', 14, 2);
                $table->decimal('fee_amount', 12, 2)->default(0);
                $table->decimal('refunded_amount', 14, 2)->default(0);
                $table->string('currency', 10)->default('KES');
                $table->string('reference', 100)->unique();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->string('gateway_reference', 140)->nullable()->index('idx_tx_gw_ref');
                $table->string('status', 30)->default('pending')->index('idx_tx_status'); // pending|success|failed|refunded|partially_refunded
                $table->string('payer_phone', 40)->nullable();
                $table->string('payer_email', 160)->nullable();
                $table->string('payer_name', 160)->nullable();
                $table->unsignedTinyInteger('retry_count')->default(0);
                $table->boolean('is_test')->default(false);
                $table->boolean('is_manual')->default(false);
                $table->string('verification_code', 64)->nullable();
                $table->string('etims_invoice_no', 80)->nullable();
                $table->json('metadata_json')->nullable();
                $table->json('webhook_payload_json')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('refunded_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_webhook_logs')) {
            Schema::create('payment_webhook_logs', function (Blueprint $table) {
                $table->id();
                $table->string('gateway', 60)->index('idx_pwl_gateway');
                $table->string('reference', 100)->nullable()->index('idx_pwl_ref');
                $table->boolean('signature_valid')->default(false);
                $table->string('status', 30)->default('received'); // received|processed|failed|ignored
                $table->string('ip_address', 45)->nullable();
                $table->json('headers_json')->nullable();
                $table->longText('payload_raw')->nullable();
                $table->string('error_message', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('security_blocked_ips')) {
            Schema::create('security_blocked_ips', function (Blueprint $table) {
                $table->id();
                $table->string('ip_address', 45)->unique();
                $table->string('reason', 191)->nullable();
                $table->unsignedBigInteger('blocked_by')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('security_waf_logs')) {
            Schema::create('security_waf_logs', function (Blueprint $table) {
                $table->id();
                $table->string('rule', 80)->index('idx_waf_rule');
                $table->string('severity', 20)->default('medium');
                $table->string('ip_address', 45)->index('idx_waf_ip');
                $table->string('method', 12)->default('GET');
                $table->string('path', 191);
                $table->string('user_agent', 255)->nullable();
                $table->text('sample')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('security_waf_logs');
        Schema::dropIfExists('security_blocked_ips');
        Schema::dropIfExists('payment_webhook_logs');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('payment_gateways');
        Schema::dropIfExists('listing_boosts');
        Schema::dropIfExists('dealer_subscriptions');
        Schema::dropIfExists('subscription_packages');
        Schema::dropIfExists('verified_documents');
    }
};
