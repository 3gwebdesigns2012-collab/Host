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
 * PR #31 Unified Migration:
 * - Multi-provider Messaging (29 WhatsApp API + 20 Global SMS) with smart balance/country/telco routing
 * - Vehicle Escrow System & Per-Tenant Escrow Fee Settings
 * - Buyer "Get an Agent" Accompaniment Requests & Invoicing
 * - AI Assistant Vehicle Waitlist Alerts
 * - Part 11 (Parts 70–74): Immutable SHA-256 Security Audit Logs, WAF Rules, Compliance/DSAR, Per-Tenant SEO & Files (robots/llms/htaccess), Sub-1s Performance Budgets & RUM
 * - Part 12 (Parts 75–81): Sales Agent AI Video Generator, 120-Template Library, Music/Voices/Presets/Scripts, Branded Studio & Social Sharing Attribution
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 1. Multi-Provider Messaging (WhatsApp & Global SMS) ───────────────
        if (! Schema::hasTable('messaging_providers')) {
            Schema::create('messaging_providers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index('idx_mp_tenant');
                $table->string('channel', 16)->index('idx_mp_channel'); // whatsapp|sms
                $table->string('slug', 64);
                $table->string('name', 120);
                $table->string('region_focus', 80)->default('Global');
                $table->string('api_base_url', 255)->nullable();
                $table->string('auth_type', 24)->default('bearer'); // bearer|basic|header|query|oauth|custom
                $table->text('api_key_encrypted')->nullable();
                $table->text('api_secret_encrypted')->nullable();
                $table->string('account_sid', 140)->nullable();
                $table->string('sender_id', 80)->nullable(); // WhatsApp Phone Number ID or SMS Sender ID
                $table->text('webhook_secret_encrypted')->nullable();
                $table->string('balance_endpoint', 255)->nullable();
                $table->json('extra_config_json')->nullable();
                $table->boolean('is_active')->default(false)->index('idx_mp_active');
                $table->unsignedSmallInteger('priority')->default(50);
                $table->decimal('credit_balance', 14, 4)->default(0);
                $table->decimal('cost_per_message', 10, 4)->default(0.01);
                $table->string('balance_currency', 8)->default('USD');
                $table->decimal('min_balance_threshold', 12, 4)->default(0);
                $table->boolean('supports_international')->default(true);
                $table->json('supported_countries_json')->nullable(); // ["*"] or ["KE","UG","TZ"]
                $table->json('excluded_countries_json')->nullable();
                $table->json('supported_telcos_json')->nullable(); // ["*"] or ["safaricom","airtel","telkom","equitel","mtn",...]
                $table->boolean('supports_templates')->default(true);
                $table->boolean('supports_media')->default(false);
                $table->boolean('supports_otp')->default(true);
                $table->unsignedInteger('sent_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->unsignedSmallInteger('consecutive_failures')->default(0);
                $table->timestamp('last_balance_check_at')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->string('last_error', 300)->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'channel', 'slug'], 'uq_mp_tenant_ch_slug');
            });
        }

        if (! Schema::hasTable('messaging_dispatch_logs')) {
            Schema::create('messaging_dispatch_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_mdl_tenant');
                $table->unsignedBigInteger('provider_id')->nullable()->index('idx_mdl_prov');
                $table->string('channel', 16)->index('idx_mdl_ch');
                $table->string('provider_slug', 64)->nullable();
                $table->string('recipient_phone', 40)->index('idx_mdl_phone');
                $table->string('detected_country', 8)->nullable();
                $table->string('detected_telco', 40)->nullable();
                $table->string('message_type', 32)->default('transactional');
                $table->text('message_body');
                $table->string('status', 24)->default('queued')->index('idx_mdl_status'); // sent|simulated|failed|no_provider
                $table->string('provider_message_id', 160)->nullable();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->decimal('cost_charged', 10, 4)->default(0);
                $table->string('currency', 8)->default('USD');
                $table->string('routing_reason', 255)->nullable();
                $table->json('failover_chain_json')->nullable();
                $table->string('error_message', 350)->nullable();
                $table->unsignedBigInteger('sent_by')->nullable();
                $table->timestamps();
            });
        }

        // ── 2. Vehicle Escrow System ──────────────────────────────────────────
        if (! Schema::hasTable('escrow_settings')) {
            Schema::create('escrow_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->unique();
                $table->boolean('escrow_enabled')->default(true);
                $table->decimal('fee_percent', 6, 3)->default(2.500);
                $table->decimal('min_fee_amount', 12, 2)->default(1500.00);
                $table->decimal('max_fee_amount', 14, 2)->default(150000.00);
                $table->string('fee_paid_by', 16)->default('buyer'); // buyer|seller|split
                $table->decimal('min_deposit_percent', 5, 2)->default(10.00);
                $table->decimal('max_deposit_percent', 5, 2)->default(100.00);
                $table->unsignedSmallInteger('inspection_window_hours')->default(72);
                $table->boolean('require_dual_verification')->default(true);
                $table->boolean('auto_refund_on_expiry')->default(false);
                $table->string('currency', 8)->default('KES');
                $table->json('enabled_gateways_json')->nullable();
                $table->longText('terms_html')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('escrow_transactions')) {
            Schema::create('escrow_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_esc_tenant');
                $table->string('escrow_code', 32)->unique();
                $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
                $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
                $table->string('currency', 8)->default('KES');
                $table->decimal('agreed_vehicle_price', 14, 2);
                $table->decimal('deposit_amount', 14, 2);
                $table->decimal('fee_percent_applied', 6, 3)->default(2.500);
                $table->decimal('escrow_fee_amount', 12, 2)->default(0);
                $table->string('fee_paid_by', 16)->default('buyer');
                $table->decimal('buyer_fee_share', 12, 2)->default(0);
                $table->decimal('seller_fee_share', 12, 2)->default(0);
                $table->decimal('total_buyer_payable', 14, 2);
                $table->decimal('net_seller_payout', 14, 2);
                $table->string('status', 32)->default('pending_deposit')->index('idx_esc_status');
                // pending_deposit|funded|seller_accepted|meeting_scheduled|buyer_confirmed|seller_confirmed|released|disputed|refunded|cancelled
                $table->string('payment_gateway', 40)->nullable();
                $table->string('payment_reference', 120)->nullable();
                $table->unsignedBigInteger('deposit_transaction_id')->nullable();
                $table->timestamp('funded_at')->nullable();
                $table->timestamp('seller_accepted_at')->nullable();
                $table->string('seller_notes', 500)->nullable();
                $table->timestamp('meeting_at')->nullable();
                $table->string('meeting_location', 255)->nullable();
                $table->string('buyer_verification_code', 16)->nullable();
                $table->string('seller_verification_code', 16)->nullable();
                $table->timestamp('buyer_confirmed_at')->nullable();
                $table->string('buyer_signature', 160)->nullable();
                $table->string('buyer_confirm_ip', 64)->nullable();
                $table->timestamp('seller_confirmed_at')->nullable();
                $table->string('seller_signature', 160)->nullable();
                $table->string('seller_confirm_ip', 64)->nullable();
                $table->timestamp('released_at')->nullable();
                $table->string('payout_reference', 120)->nullable();
                $table->unsignedBigInteger('released_by')->nullable();
                $table->timestamp('disputed_at')->nullable();
                $table->text('dispute_reason')->nullable();
                $table->timestamp('refunded_at')->nullable();
                $table->decimal('refund_amount', 14, 2)->nullable();
                $table->string('refund_reference', 120)->nullable();
                $table->string('refund_reason', 500)->nullable();
                $table->unsignedBigInteger('refunded_by')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->text('buyer_notes')->nullable();
                $table->json('timeline_json')->nullable();
                $table->timestamps();
            });
        }

        // ── 3. Buyer "Get an Agent" Accompaniment Service ─────────────────────
        if (! Schema::hasTable('agent_accompaniment_requests')) {
            Schema::create('agent_accompaniment_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_aar_tenant');
                $table->string('request_code', 32)->unique();
                $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('listing_id')->nullable()->index('idx_aar_listing');
                $table->string('car_type', 160);
                $table->decimal('offer_value', 14, 2);
                $table->string('currency', 8)->default('KES');
                $table->string('location', 220);
                $table->string('county', 80)->nullable();
                $table->date('preferred_date');
                $table->string('preferred_time', 32)->nullable();
                $table->text('buyer_notes')->nullable();
                $table->string('status', 24)->default('pending')->index('idx_aar_status');
                // pending|invoiced|paid|agent_assigned|completed|cancelled
                $table->decimal('quoted_fee', 12, 2)->nullable();
                $table->decimal('transport_fee', 12, 2)->default(0);
                $table->decimal('total_invoice_amount', 12, 2)->nullable();
                $table->string('invoice_number', 48)->nullable()->unique();
                $table->text('staff_reply_note')->nullable();
                $table->unsignedBigInteger('quoted_by')->nullable();
                $table->timestamp('invoiced_at')->nullable();
                $table->string('payment_gateway', 40)->nullable();
                $table->string('payment_reference', 120)->nullable();
                $table->unsignedBigInteger('payment_transaction_id')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->unsignedBigInteger('assigned_agent_profile_id')->nullable();
                $table->string('assigned_agent_name', 120)->nullable();
                $table->string('assigned_agent_phone', 40)->nullable();
                $table->string('assigned_agent_whatsapp', 40)->nullable();
                $table->string('assigned_agent_email', 160)->nullable();
                $table->text('assignment_note')->nullable();
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->timestamp('assigned_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->json('timeline_json')->nullable();
                $table->timestamps();
            });
        }

        // ── 4. AI Assistant Vehicle Waitlist Alerts ───────────────────────────
        if (! Schema::hasTable('vehicle_waitlist_requests')) {
            Schema::create('vehicle_waitlist_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_vwl_tenant');
                $table->unsignedBigInteger('user_id')->nullable()->index('idx_vwl_user');
                $table->string('name', 120)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('email', 160)->nullable();
                $table->string('requested_vehicle', 220);
                $table->decimal('max_budget', 14, 2)->nullable();
                $table->string('currency', 8)->default('KES');
                $table->string('source', 32)->default('ai_assistant');
                $table->string('status', 24)->default('open')->index('idx_vwl_status');
                $table->timestamps();
            });
        }

        // ── 5. Part 11 — Fortified Security Architecture (Part 70) ────────────
        if (! Schema::hasTable('security_audit_logs')) {
            Schema::create('security_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_sal_tenant');
                $table->unsignedBigInteger('actor_id')->nullable()->index('idx_sal_actor');
                $table->string('actor_role', 32)->nullable();
                $table->string('event', 80)->index('idx_sal_event');
                $table->string('severity', 16)->default('info')->index('idx_sal_sev'); // info|warning|high|critical
                $table->string('target_type', 80)->nullable();
                $table->string('target_id', 80)->nullable();
                $table->string('ip_address', 64)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->json('old_values_json')->nullable();
                $table->json('new_values_json')->nullable();
                $table->json('meta_json')->nullable();
                $table->char('prev_hash', 64);
                $table->char('entry_hash', 64)->unique();
                $table->timestamp('created_at')->useCurrent()->index('idx_sal_created');
            });
        }

        if (! Schema::hasTable('tenant_security_policies')) {
            Schema::create('tenant_security_policies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->unique();
                $table->string('password_hash_driver', 16)->default('bcrypt'); // bcrypt|argon2id
                $table->unsignedTinyInteger('bcrypt_cost')->default(12);
                $table->boolean('password_pepper_enabled')->default(true);
                $table->boolean('hibp_breach_check')->default(true);
                $table->boolean('enforce_admin_2fa')->default(false);
                $table->boolean('require_2fa_sensitive_actions')->default(true);
                $table->unsignedSmallInteger('session_lifetime_minutes')->default(120);
                $table->boolean('session_encrypt')->default(true);
                $table->string('session_samesite', 12)->default('lax');
                $table->boolean('session_bind_ip_ua')->default(false);
                $table->unsignedTinyInteger('max_concurrent_sessions')->default(5);
                $table->unsignedTinyInteger('login_throttle_per_min')->default(5);
                $table->unsignedTinyInteger('register_throttle_per_min')->default(3);
                $table->unsignedTinyInteger('otp_throttle_per_min')->default(3);
                $table->unsignedSmallInteger('api_throttle_per_min')->default(60);
                $table->unsignedSmallInteger('search_throttle_per_min')->default(30);
                $table->unsignedTinyInteger('payment_throttle_per_min')->default(3);
                $table->unsignedTinyInteger('lockout_max_attempts')->default(10);
                $table->unsignedSmallInteger('lockout_cooldown_minutes')->default(15);
                $table->json('admin_ip_allowlist_json')->nullable();
                $table->json('blocked_countries_json')->nullable();
                $table->boolean('block_tor_exit_nodes')->default(false);
                $table->boolean('flag_vpn_proxy_admin')->default(true);
                $table->boolean('notify_new_device_login')->default(true);
                $table->boolean('strip_image_exif')->default(true);
                $table->boolean('sanitize_pdf_svg_uploads')->default(true);
                $table->boolean('escape_csv_formulas')->default(true);
                $table->boolean('ssrf_url_guard')->default(true);
                $table->string('csp_mode', 16)->default('report_only'); // off|report_only|enforce
                $table->boolean('hsts_preload')->default(true);
                $table->unsignedTinyInteger('audit_retention_years')->default(7);
                $table->boolean('pii_column_encryption')->default(false);
                $table->string('security_contact_email', 160)->nullable();
                $table->boolean('waf_enabled')->default(true);
                $table->boolean('kyc_strict_mode')->default(false);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('waf_custom_rules')) {
            Schema::create('waf_custom_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index('idx_waf_tenant');
                $table->string('code', 48);
                $table->string('name', 120);
                $table->string('category', 40)->default('owasp'); // owasp|sqli|xss|lfi|bot|ratelimit|custom
                $table->string('target_field', 32)->default('any'); // any|query|body|header|user_agent|uri
                $table->string('pattern', 350);
                $table->string('action', 16)->default('block'); // block|log|challenge
                $table->string('severity', 16)->default('high');
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('hits_count')->default(0);
                $table->timestamp('last_hit_at')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'code'], 'uq_waf_tenant_code');
            });
        }

        if (! Schema::hasTable('tenant_compliance_profiles')) {
            Schema::create('tenant_compliance_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->unique();
                $table->string('primary_law_code', 32)->default('KDPA');
                $table->string('primary_law_name', 160)->default('Kenya Data Protection Act 2019');
                $table->string('regulator_name', 160)->default('Office of the Data Protection Commissioner (ODPC)');
                $table->boolean('gdpr_enabled')->default(true);
                $table->boolean('ccpa_enabled')->default(false);
                $table->unsignedSmallInteger('dsar_sla_days')->default(30);
                $table->unsignedSmallInteger('breach_notify_hours')->default(72);
                $table->unsignedSmallInteger('data_retention_days')->default(2555);
                $table->unsignedTinyInteger('minimum_user_age')->default(18);
                $table->string('dpo_name', 120)->nullable();
                $table->string('dpo_email', 160)->nullable();
                $table->boolean('cookie_consent_required')->default(true);
                $table->boolean('ai_training_opt_out_default')->default(true);
                $table->json('subprocessors_json')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dsar_requests')) {
            Schema::create('dsar_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_dsar_tenant');
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('reference', 36)->unique();
                $table->string('request_type', 32);
                $table->text('reason')->nullable();
                $table->string('status', 24)->default('pending');
                $table->text('admin_notes')->nullable();
                $table->unsignedBigInteger('processed_by')->nullable();
                $table->timestamp('due_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        } elseif (! Schema::hasColumn('dsar_requests', 'tenant_id')) {
            Schema::table('dsar_requests', function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->default(1)->after('id')->index('idx_dsar_tenant');
            });
        }

        // ── 6. Part 11 — Per-Tenant SEO Fortification & Editable Files ────────
        if (! Schema::hasTable('tenant_seo_configs')) {
            Schema::create('tenant_seo_configs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->unique();
                $table->string('ga4_id', 64)->nullable();
                $table->string('gtm_id', 64)->nullable();
                $table->string('meta_pixel_id', 64)->nullable();
                $table->string('google_verification', 140)->nullable();
                $table->string('bing_verification', 140)->nullable();
                $table->string('yandex_verification', 140)->nullable();
                $table->string('indexnow_key', 96)->nullable();
                $table->string('geo_region', 16)->nullable();
                $table->string('geo_placename', 80)->nullable();
                $table->string('geo_icbm', 48)->nullable();
                $table->string('default_meta_title', 160)->nullable();
                $table->string('default_meta_description', 260)->nullable();
                $table->boolean('block_ai_scrapers')->default(false);
                $table->unsignedTinyInteger('crawl_delay')->default(1);
                $table->boolean('noindex_filtered_pages')->default(true);
                $table->boolean('noindex_search_results')->default(true);
                $table->boolean('noindex_sort_pages')->default(true);
                $table->boolean('enable_hreflang')->default(true);
                $table->boolean('enable_schema_jsonld')->default(true);
                $table->boolean('sitemap_auto_ping')->default(false);
                $table->longText('custom_head_code')->nullable();
                $table->longText('custom_body_start_code')->nullable();
                $table->longText('custom_body_end_code')->nullable();
                $table->timestamp('last_sitemap_generated_at')->nullable();
                $table->timestamp('last_indexnow_ping_at')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('tenant_seo_files')) {
            Schema::create('tenant_seo_files', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index('idx_tsf_tenant');
                $table->string('file_type', 24); // robots|llms|htaccess|security_txt
                $table->longText('content');
                $table->boolean('is_custom')->default(true);
                $table->json('history_json')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'file_type'], 'uq_tsf_tenant_type');
            });
        }

        if (! Schema::hasTable('seo_broken_links')) {
            Schema::create('seo_broken_links', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_sbl_tenant');
                $table->string('url_path', 350);
                $table->string('referrer', 350)->nullable();
                $table->unsignedSmallInteger('status_code')->default(404);
                $table->unsignedInteger('hits')->default(1);
                $table->string('redirect_to', 350)->nullable();
                $table->boolean('is_resolved')->default(false);
                $table->timestamp('last_seen_at')->useCurrent();
                $table->timestamps();
            });
        }

        // ── 7. Part 11 — Sub-1-Second Performance Budgets & RUM ──────────────
        if (! Schema::hasTable('tenant_performance_budgets')) {
            Schema::create('tenant_performance_budgets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->unique();
                $table->unsignedSmallInteger('target_ttfb_ms')->default(200);
                $table->unsignedSmallInteger('target_fcp_ms')->default(1000);
                $table->unsignedSmallInteger('target_lcp_ms')->default(1500);
                $table->decimal('target_cls', 4, 3)->default(0.050);
                $table->unsignedSmallInteger('target_inp_ms')->default(100);
                $table->unsignedSmallInteger('target_tbt_ms')->default(100);
                $table->unsignedSmallInteger('target_mobile_lighthouse')->default(90);
                $table->unsignedSmallInteger('target_desktop_lighthouse')->default(95);
                $table->unsignedSmallInteger('max_total_kb')->default(500);
                $table->unsignedSmallInteger('max_html_kb')->default(50);
                $table->unsignedSmallInteger('max_css_kb')->default(30);
                $table->unsignedSmallInteger('max_js_kb')->default(100);
                $table->unsignedSmallInteger('max_hero_image_kb')->default(200);
                $table->unsignedSmallInteger('max_requests')->default(30);
                $table->unsignedSmallInteger('max_db_queries')->default(20);
                $table->unsignedInteger('public_cache_ttl_seconds')->default(300);
                $table->string('cdn_provider', 32)->default('cloudflare'); // cloudflare|bunny|fastly|cloudfront|none
                $table->boolean('enable_rum_collection')->default(true);
                $table->boolean('enable_lazy_images')->default(true);
                $table->boolean('enable_early_hints')->default(true);
                $table->boolean('enable_speculation_rules')->default(true);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('performance_rum_samples')) {
            Schema::create('performance_rum_samples', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_rum_tenant');
                $table->string('path', 200)->index('idx_rum_path');
                $table->string('connection_type', 16)->nullable(); // 3g|4g|wifi|slow-2g
                $table->string('device_class', 16)->default('mobile'); // mobile|tablet|desktop
                $table->unsignedInteger('ttfb_ms')->nullable();
                $table->unsignedInteger('fcp_ms')->nullable();
                $table->unsignedInteger('lcp_ms')->nullable();
                $table->decimal('cls_score', 6, 4)->nullable();
                $table->unsignedInteger('inp_ms')->nullable();
                $table->timestamp('recorded_at')->useCurrent()->index('idx_rum_rec');
            });
        }

        // ── 8. Part 12 — Sales Agent AI Video Generator & Recording Studio ────
        if (! Schema::hasTable('video_template_categories')) {
            Schema::create('video_template_categories', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 64)->unique();
                $table->string('name', 100);
                $table->string('icon', 16)->default('🎬');
                $table->string('description', 240)->nullable();
                $table->string('badge_color', 24)->default('#dc2626');
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('video_templates')) {
            Schema::create('video_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index('idx_vt_tenant'); // null = global across all tenants
                $table->foreignId('category_id')->constrained('video_template_categories')->cascadeOnDelete();
                $table->string('slug', 100)->unique();
                $table->string('title', 160);
                $table->string('headline_template', 180);
                $table->string('subheadline_template', 220)->nullable();
                $table->string('banner_tag', 64)->default('BREAKING NEWS');
                $table->string('cta_template', 140)->default('Use code {coupon_code} for 10% OFF at {tenant_domain}');
                $table->string('style_preset', 40)->default('breaking_news'); // breaking_news|luxury_gold|showroom_glass|import_global|earnings_green|holiday_gala
                $table->string('backdrop_image', 255)->default('/images/video-templates/breaking-news-clean-studio.jpg');
                $table->string('default_tone', 24)->default('urgent'); // urgent|friendly|professional|playful|authoritative
                $table->unsignedSmallInteger('default_duration_sec')->default(30); // 15|30|60
                $table->string('default_aspect_ratio', 10)->default('16:9'); // 16:9|9:16|1:1|4:5
                $table->string('referral_badge_position', 16)->default('right'); // left|right|bottom-left|bottom-right
                $table->boolean('show_live_ticker')->default(true);
                $table->boolean('show_flag_ribbon')->default(true);
                $table->boolean('show_qr_code')->default(true);
                $table->boolean('allow_text_edit')->default(true);
                $table->boolean('is_featured')->default(false);
                $table->boolean('is_active')->default(true)->index('idx_vt_active');
                $table->json('tags_json')->nullable();
                $table->unsignedInteger('views_count')->default(0);
                $table->unsignedInteger('downloads_count')->default(0);
                $table->unsignedInteger('shares_count')->default(0);
                $table->decimal('rating_avg', 3, 2)->default(4.80);
                $table->string('version', 16)->default('1.0');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('video_music_tracks')) {
            Schema::create('video_music_tracks', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('title', 120);
                $table->string('category_slug', 64)->index('idx_vmt_cat');
                $table->string('mood', 32)->default('energetic');
                $table->unsignedSmallInteger('bpm')->default(118);
                $table->unsignedSmallInteger('duration_sec')->default(60);
                $table->string('synth_preset', 32)->default('news_pulse'); // news_pulse|corporate_warm|afro_groove|luxury_pad|promo_beat
                $table->string('license_note', 160)->default('Royalty-free commercial broadcast license included');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_voice_profiles')) {
            Schema::create('ai_voice_profiles', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 64)->unique();
                $table->string('name', 80);
                $table->string('gender', 16)->default('female'); // female|male
                $table->string('language_code', 12)->default('en');
                $table->string('accent_label', 64)->default('Kenyan English');
                $table->string('browser_lang_hint', 16)->default('en-KE');
                $table->string('provider_voice_id', 64)->default('alloy');
                $table->string('default_emotion', 24)->default('professional');
                $table->decimal('default_rate', 3, 2)->default(1.00);
                $table->decimal('default_pitch', 3, 2)->default(1.00);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('video_export_presets')) {
            Schema::create('video_export_presets', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 48)->unique();
                $table->string('platform', 48);
                $table->string('label', 96);
                $table->string('aspect_ratio', 10);
                $table->unsignedSmallInteger('width');
                $table->unsignedSmallInteger('height');
                $table->unsignedTinyInteger('fps')->default(30);
                $table->unsignedSmallInteger('max_size_mb')->default(16);
                $table->unsignedInteger('video_bitrate_bps')->default(2500000);
                $table->string('recommended_format', 12)->default('mp4');
                $table->string('safe_zone_note', 140)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('video_script_templates')) {
            Schema::create('video_script_templates', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('category_slug', 64)->index('idx_vst_cat');
                $table->string('title', 160);
                $table->string('language_code', 12)->default('en');
                $table->string('tone', 24)->default('friendly');
                $table->unsignedSmallInteger('duration_sec')->default(30);
                $table->text('body_template');
                $table->string('hashtags', 240)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agent_video_scripts')) {
            Schema::create('agent_video_scripts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_avs_tenant');
                $table->unsignedBigInteger('agent_id')->index('idx_avs_agent');
                $table->unsignedBigInteger('template_id')->nullable();
                $table->string('language_code', 12)->default('en');
                $table->string('tone', 24)->default('urgent');
                $table->unsignedSmallInteger('duration_sec')->default(30);
                $table->text('script_text');
                $table->string('caption_text', 400)->nullable();
                $table->string('hashtags', 240)->nullable();
                $table->unsignedSmallInteger('word_count')->default(0);
                $table->boolean('is_favorite')->default(false);
                $table->boolean('used_ai_provider')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agent_videos')) {
            Schema::create('agent_videos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_av_tenant');
                $table->unsignedBigInteger('agent_id')->index('idx_av_agent');
                $table->unsignedBigInteger('template_id')->nullable()->index('idx_av_tpl');
                $table->string('share_token', 28)->unique();
                $table->string('title', 180);
                $table->string('headline_text', 180);
                $table->string('subheadline_text', 220)->nullable();
                $table->string('banner_tag', 64)->default('BREAKING NEWS');
                $table->string('aspect_ratio', 10)->default('16:9');
                $table->unsignedSmallInteger('duration_sec')->default(30);
                $table->string('language_code', 12)->default('en');
                $table->string('bg_removal_mode', 24)->default('ai_auto'); // ai_auto|chroma_key|studio_frame|voice_only
                $table->boolean('video_ai_enhanced')->default(true);
                $table->boolean('voice_ai_enhanced')->default(true);
                $table->string('referral_badge_side', 16)->default('right'); // left|right|bottom-left|bottom-right
                $table->string('referral_code_shown', 64)->nullable();
                $table->string('export_format', 12)->default('webm'); // mp4|webm|gif
                $table->string('export_preset_slug', 48)->nullable();
                $table->string('video_path', 255)->nullable();
                $table->string('thumbnail_path', 255)->nullable();
                $table->text('script_text')->nullable();
                $table->string('status', 24)->default('ready'); // draft|ready|archived
                $table->boolean('is_demo')->default(false);
                $table->unsignedInteger('views_count')->default(0);
                $table->unsignedInteger('downloads_count')->default(0);
                $table->unsignedInteger('shares_count')->default(0);
                $table->unsignedInteger('clicks_count')->default(0);
                $table->unsignedInteger('conversions_count')->default(0);
                $table->decimal('attributed_revenue', 14, 2)->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('video_share_events')) {
            Schema::create('video_share_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index('idx_vse_tenant');
                $table->foreignId('agent_video_id')->constrained('agent_videos')->cascadeOnDelete();
                $table->unsignedBigInteger('agent_id')->index('idx_vse_agent');
                $table->string('platform', 32)->index('idx_vse_plat'); // whatsapp|tiktok|instagram|facebook|x|linkedin|youtube|telegram|copy|qr
                $table->string('event_type', 20)->default('share'); // share|click|signup|conversion
                $table->decimal('revenue_amount', 12, 2)->default(0);
                $table->string('ip_hash', 64)->nullable();
                $table->string('utm_campaign', 80)->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('tenant_video_brandings')) {
            Schema::create('tenant_video_brandings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->unique();
                $table->boolean('studio_enabled')->default(true);
                $table->string('primary_color', 16)->default('#0b1325');
                $table->string('secondary_color', 16)->default('#15803d');
                $table->string('accent_color', 16)->default('#dc2626');
                $table->json('flag_stripe_colors_json')->nullable(); // ["#000000","#dc2626","#ffffff","#15803d"]
                $table->string('default_banner_badge', 64)->default('BEST MOTOR SITE IN AFRICA');
                $table->string('logo_position', 20)->default('top-left');
                $table->string('default_language', 12)->default('en');
                $table->string('legal_disclaimer', 240)->nullable();
                $table->unsignedSmallInteger('monthly_video_quota')->default(50);
                $table->unsignedSmallInteger('max_duration_sec')->default(60);
                $table->unsignedSmallInteger('max_upload_mb')->default(32);
                $table->boolean('watermark_enabled')->default(true);
                $table->boolean('allow_ai_voiceover')->default(true);
                $table->boolean('allow_bg_removal')->default(true);
                $table->json('enabled_platforms_json')->nullable();
                $table->text('script_system_prompt')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        $tables = [
            'tenant_video_brandings', 'video_share_events', 'agent_videos', 'agent_video_scripts',
            'video_script_templates', 'video_export_presets', 'ai_voice_profiles', 'video_music_tracks',
            'video_templates', 'video_template_categories',
            'performance_rum_samples', 'tenant_performance_budgets',
            'seo_broken_links', 'tenant_seo_files', 'tenant_seo_configs',
            'tenant_compliance_profiles', 'waf_custom_rules', 'tenant_security_policies', 'security_audit_logs',
            'vehicle_waitlist_requests', 'agent_accompaniment_requests', 'escrow_transactions', 'escrow_settings',
            'messaging_dispatch_logs', 'messaging_providers',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }
    }
};
