<?php

/**
 * MASTER FEATURE SET (Parts 1–10): every table the Admin (1–40), Reseller (41–130), Captive portal (131–170),
 * RADIUS (171–195), Payment security (196–219) and Notifications/compliance (220–240) features need.
 *
 * Conventions: tenant tables carry reseller_id (cascade on delete); platform tables have no reseller_id;
 * "lines"/"pairs" style settings are stored as JSON arrays but are only ever edited through plain fields.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- Reseller account extensions
        Schema::table('resellers', function (Blueprint $t) {
            $t->string('kyc_status', 20)->default('not_submitted')->after('settings');
            $t->timestamp('kyc_submitted_at')->nullable()->after('kyc_status');
            $t->timestamp('kyc_reviewed_at')->nullable()->after('kyc_submitted_at');
            $t->string('kyc_note', 500)->nullable()->after('kyc_reviewed_at');
            $t->json('kyc_documents')->nullable()->after('kyc_note');
            $t->boolean('require_2fa')->default(false)->after('kyc_documents');
            $t->json('ip_whitelist')->nullable()->after('require_2fa');
            $t->boolean('login_alerts')->default(true)->after('ip_whitelist');
            $t->boolean('auto_pay_enabled')->default(false)->after('login_alerts');
            $t->string('auto_pay_method', 40)->nullable()->after('auto_pay_enabled');
            $t->boolean('sandbox_mode')->default(false)->after('auto_pay_method');
            $t->string('sms_sender_id', 20)->nullable()->after('sandbox_mode');
            $t->unsignedInteger('low_balance_threshold')->default(50)->after('sms_sender_id');
            $t->string('contact_person', 120)->nullable()->after('low_balance_threshold');
            $t->string('id_number', 40)->nullable()->after('contact_person');
            $t->string('business_name', 160)->nullable()->after('id_number');
            $t->decimal('commission_rate_bps', 6, 2)->nullable()->after('business_name');
        });

        // ---------------------------------------------------------------- Admin: announcements, maintenance, flags, bans, A/B, alerts, onboarding, reports, KB, changelog, status
        Schema::create('platform_announcements', function (Blueprint $t) {
            $t->id(); $t->string('title', 160); $t->text('body'); $t->string('audience', 20)->default('resellers');
            $t->string('level', 20)->default('info'); $t->timestamp('starts_at')->nullable(); $t->timestamp('ends_at')->nullable();
            $t->boolean('published')->default(true); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
        });
        Schema::create('maintenance_windows', function (Blueprint $t) {
            $t->id(); $t->string('title', 160); $t->text('description')->nullable(); $t->timestamp('starts_at'); $t->timestamp('ends_at')->nullable();
            $t->string('status', 20)->default('planned'); $t->json('affected')->nullable(); $t->boolean('portal_banner')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
        });
        Schema::create('feature_flags', function (Blueprint $t) {
            $t->id(); $t->string('key', 80)->unique(); $t->string('label', 120); $t->string('description', 500)->nullable();
            $t->boolean('enabled')->default(false); $t->json('plan_scope')->nullable(); $t->json('reseller_overrides')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
        });
        Schema::create('ip_bans', function (Blueprint $t) {
            $t->id(); $t->string('ip_address', 45)->unique(); $t->string('reason', 500)->nullable(); $t->string('source', 20)->default('manual');
            $t->foreignId('banned_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('expires_at')->nullable(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('ab_tests', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); $t->string('name', 120); $t->string('subject_type', 30)->default('package');
            $t->unsignedBigInteger('subject_id')->nullable(); $t->json('variants'); $t->unsignedTinyInteger('traffic_split')->default(50); $t->string('status', 20)->default('draft');
            $t->string('winner_variant', 40)->nullable(); $t->json('results')->nullable(); $t->timestamp('started_at')->nullable(); $t->timestamp('ended_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
        });
        Schema::create('ab_exposures', function (Blueprint $t) {
            $t->id(); $t->foreignId('ab_test_id')->constrained()->cascadeOnDelete(); $t->string('variant', 40); $t->string('visitor', 64)->nullable();
            $t->boolean('converted')->default(false); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('alert_rules', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); $t->string('metric', 60); $t->string('operator', 4)->default('>=');
            $t->decimal('threshold', 14, 2); $t->string('channel', 20)->default('email'); $t->string('recipients', 500)->nullable(); $t->boolean('enabled')->default(true);
            $t->string('last_value', 40)->nullable(); $t->timestamp('last_fired_at')->nullable(); $t->timestamps();
        });
        Schema::create('onboarding_steps', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('step_key', 60); $t->timestamp('completed_at')->useCurrent();
            $t->unique(['reseller_id', 'step_key']);
        });
        Schema::create('report_schedules', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); $t->string('report', 60); $t->string('frequency', 10)->default('daily');
            $t->string('format', 10)->default('csv'); $t->string('channel', 20)->default('email'); $t->string('recipients', 500); $t->boolean('enabled')->default(true);
            $t->timestamp('next_run_at')->nullable(); $t->timestamp('last_run_at')->nullable(); $t->string('last_status', 20)->nullable(); $t->timestamps();
        });
        Schema::create('report_runs', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); $t->foreignId('report_schedule_id')->nullable()->constrained()->nullOnDelete();
            $t->string('report', 60); $t->string('format', 10)->default('csv'); $t->string('status', 20)->default('done'); $t->unsignedInteger('rows')->default(0);
            $t->string('file_path', 255)->nullable(); $t->text('summary')->nullable(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('kb_articles', function (Blueprint $t) {
            $t->id(); $t->string('slug', 120)->unique(); $t->string('title', 160); $t->longText('body'); $t->string('category', 60)->default('general');
            $t->string('audience', 20)->default('public'); $t->boolean('published')->default(true); $t->unsignedSmallInteger('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('changelog_entries', function (Blueprint $t) {
            $t->id(); $t->string('version', 30); $t->string('title', 160); $t->longText('body'); $t->boolean('published')->default(true); $t->timestamp('published_at')->nullable(); $t->timestamps();
        });
        Schema::create('status_services', function (Blueprint $t) {
            $t->id(); $t->string('name', 80); $t->string('status', 20)->default('operational'); $t->string('description', 255)->nullable(); $t->unsignedSmallInteger('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('status_incidents', function (Blueprint $t) {
            $t->id(); $t->string('title', 160); $t->string('status', 20)->default('investigating'); $t->string('severity', 20)->default('minor'); $t->string('service', 80)->nullable();
            $t->timestamp('started_at')->useCurrent(); $t->timestamp('resolved_at')->nullable(); $t->json('updates')->nullable(); $t->timestamps();
        });

        // ---------------------------------------------------------------- Admin: money — commissions, ledger, refunds, SMS credits, currency, tax
        Schema::create('platform_commissions', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('platform_invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('rate_bps')->default(0); $t->unsignedBigInteger('amount_minor')->default(0); $t->string('status', 20)->default('pending');
            $t->string('note', 500)->nullable(); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('paid_at')->nullable(); $t->timestamps();
        });
        Schema::create('platform_ledger_entries', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('kind', 30); $t->bigInteger('amount_minor'); $t->string('currency', 3)->default('KES');
            $t->string('reference', 120)->nullable(); $t->string('note', 500)->nullable(); $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('sms_credit_ledger', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->bigInteger('delta_minor'); $t->string('reason', 120); $t->string('reference', 120)->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('currency_rates', function (Blueprint $t) {
            $t->id(); $t->string('base', 3); $t->string('quote', 3); $t->decimal('rate', 18, 6); $t->boolean('enabled')->default(true); $t->timestamps(); $t->unique(['base', 'quote']);
        });
        Schema::create('tax_rules', function (Blueprint $t) {
            $t->id(); $t->string('name', 80); $t->unsignedInteger('rate_bps')->default(0); $t->string('applies_to', 20)->default('both'); $t->boolean('enabled')->default(true); $t->timestamps();
        });

        // ---------------------------------------------------------------- Admin: API keys, sessions, login alerts, lockouts, e-mail previews, webhook subscriptions, bulk ops
        Schema::create('api_keys', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); $t->string('name', 80);
            $t->string('prefix', 16); $t->string('token_hash', 64)->unique(); $t->json('abilities'); $t->unsignedInteger('rate_limit')->default(120);
            $t->timestamp('last_used_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamp('revoked_at')->nullable(); $t->timestamps();
        });
        Schema::create('user_sessions', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->unsignedBigInteger('token_id')->nullable(); $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 255)->nullable(); $t->string('kind', 20)->default('reseller'); $t->timestamp('last_active_at')->nullable(); $t->timestamp('revoked_at')->nullable(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('login_events', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); $t->foreignId('reseller_id')->nullable()->constrained()->nullOnDelete(); $t->string('identifier', 190)->nullable();
            $t->string('event', 20); $t->string('ip_address', 45)->nullable(); $t->string('user_agent', 255)->nullable(); $t->boolean('alert_sent')->default(false); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('login_lockouts', function (Blueprint $t) {
            $t->id(); $t->string('identifier', 190); $t->string('ip_address', 45)->nullable(); $t->unsignedSmallInteger('attempts')->default(0); $t->timestamp('locked_until')->nullable(); $t->timestamp('created_at')->useCurrent();
            $t->unique(['identifier', 'ip_address']);
        });
        Schema::create('email_previews', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); $t->string('recipient', 190); $t->string('subject', 190); $t->longText('body');
            $t->string('provider', 40)->default('log'); $t->string('status', 20)->default('draft'); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('sent_at')->nullable(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('webhook_subscriptions', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); $t->string('url', 500); $t->json('events'); $t->string('secret', 80)->nullable(); $t->boolean('enabled')->default(true);
            $t->string('description', 160)->nullable(); $t->timestamp('last_delivery_at')->nullable(); $t->string('last_status', 20)->nullable(); $t->timestamps();
        });
        Schema::create('bulk_operations', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); $t->string('action', 60);
            $t->string('target_type', 40); $t->unsignedInteger('target_count')->default(0); $t->unsignedInteger('succeeded')->default(0); $t->unsignedInteger('failed')->default(0);
            $t->json('summary')->nullable(); $t->timestamp('created_at')->useCurrent();
        });

        // ---------------------------------------------------------------- Reseller: routers, packages, coupons, payments, themes, portal, account
        Schema::table('isp_routers', function (Blueprint $t) {
            $t->string('router_type', 20)->default('mikrotik')->after('vendor'); $t->unsignedBigInteger('failover_router_id')->nullable()->after('router_type');
            $t->string('firmware_version', 40)->nullable()->after('failover_router_id'); $t->string('shaping_profile', 60)->nullable()->after('firmware_version');
            $t->json('autodetect_payload')->nullable()->after('shaping_profile'); $t->string('routeros_version', 40)->nullable()->after('autodetect_payload');
            $t->string('access_mode', 20)->default('api')->after('routeros_version');
        });
        Schema::create('router_remote_commands', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('isp_router_id')->constrained()->cascadeOnDelete(); $t->string('command', 500);
            $t->string('status', 20)->default('queued'); $t->text('output')->nullable(); $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('router_sync_runs', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('isp_router_id')->nullable()->constrained()->cascadeOnDelete(); $t->string('kind', 30);
            $t->string('status', 20)->default('done'); $t->unsignedInteger('created_count')->default(0); $t->unsignedInteger('updated_count')->default(0); $t->unsignedInteger('removed_count')->default(0);
            $t->unsignedInteger('duration_ms')->default(0); $t->text('message')->nullable(); $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('shaping_profiles', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('name', 80); $t->string('kind', 20)->default('simple'); $t->unsignedInteger('download_kbps'); $t->unsignedInteger('upload_kbps');
            $t->unsignedInteger('burst_download_kbps')->nullable(); $t->unsignedInteger('burst_upload_kbps')->nullable(); $t->unsignedInteger('priority')->default(8)->nullable();
            $t->boolean('enabled')->default(true); $t->timestamps();
        });

        Schema::table('internet_packages', function (Blueprint $t) {
            $t->string('package_type', 20)->default('time')->after('category'); $t->unsignedInteger('speed_up_mbps')->nullable()->after('package_type');
            $t->unsignedSmallInteger('device_limit')->nullable()->after('speed_up_mbps'); $t->unsignedInteger('cir_mbps')->nullable()->after('device_limit'); $t->unsignedInteger('mir_mbps')->nullable()->after('cir_mbps');
            $t->timestamp('visible_from')->nullable()->after('mir_mbps'); $t->timestamp('visible_until')->nullable()->after('visible_from'); $t->boolean('auto_renew')->default(false)->after('visible_until');
            $t->unsignedBigInteger('trial_convert_package_id')->nullable()->after('auto_renew'); $t->unsignedSmallInteger('simultaneous_use')->nullable()->after('trial_convert_package_id');
            $t->string('billing_period', 20)->nullable()->after('simultaneous_use'); $t->unsignedInteger('validity_days')->nullable()->after('billing_period');
        });
        Schema::create('coupon_codes', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('code', 40); $t->string('kind', 10)->default('percent'); $t->unsignedInteger('value');
            $t->unsignedInteger('max_uses')->nullable(); $t->unsignedInteger('used_count')->default(0); $t->unsignedInteger('per_client_limit')->nullable(); $t->json('package_ids')->nullable();
            $t->timestamp('starts_at')->nullable(); $t->timestamp('ends_at')->nullable(); $t->boolean('enabled')->default(true); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
            $t->unique(['reseller_id', 'code']);
        });
        Schema::create('coupon_redemptions', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('coupon_code_id')->constrained()->cascadeOnDelete(); $t->foreignId('isp_client_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('billing_payment_id')->nullable(); $t->unsignedBigInteger('amount_minor')->default(0); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('package_payment_methods', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('internet_package_id')->constrained()->cascadeOnDelete(); $t->string('method_code', 40);
            $t->boolean('enabled')->default(true); $t->unsignedSmallInteger('priority')->default(100); $t->string('currency', 3)->nullable(); $t->timestamps();
            $t->unique(['internet_package_id', 'method_code'], 'ppm_pkg_method_unique');
        });
        Schema::create('receipt_templates', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('channel', 20); $t->string('name', 80); $t->string('subject', 190)->nullable(); $t->text('body');
            $t->boolean('enabled')->default(true); $t->timestamps(); $t->unique(['reseller_id', 'channel']);
        });
        Schema::create('refunds', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('billing_payment_id')->constrained()->cascadeOnDelete(); $t->unsignedBigInteger('amount_minor');
            $t->string('reason', 500)->nullable(); $t->string('status', 20)->default('requested'); $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete(); $t->string('provider_reference', 120)->nullable(); $t->timestamp('processed_at')->nullable(); $t->timestamps();
        });
        Schema::create('payment_retries', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('billing_payment_id')->constrained()->cascadeOnDelete(); $t->unsignedTinyInteger('attempt')->default(1);
            $t->string('status', 20)->default('pending'); $t->timestamp('next_attempt_at')->nullable(); $t->string('last_error', 500)->nullable(); $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('theme_versions', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('sales_point_id')->nullable()->constrained()->nullOnDelete(); $t->unsignedInteger('version')->default(1);
            $t->string('layout', 40); $t->string('skin', 40); $t->text('custom_css')->nullable(); $t->json('strings')->nullable(); $t->json('snapshot')->nullable();
            $t->string('note', 190)->nullable(); $t->boolean('active')->default(false); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('walled_garden_pages', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('sales_point_id')->nullable()->constrained()->nullOnDelete(); $t->string('slug', 80); $t->string('title', 160);
            $t->longText('body_html'); $t->boolean('enabled')->default(true); $t->timestamps(); $t->unique(['reseller_id', 'slug']);
        });
        Schema::create('portal_page_views', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('sales_point_id')->nullable()->constrained()->nullOnDelete(); $t->string('path', 190);
            $t->string('device', 20)->nullable(); $t->string('language', 10)->nullable(); $t->string('variant', 40)->nullable(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('custom_kpis', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('name', 80); $t->string('expression', 190); $t->string('unit', 20)->nullable(); $t->timestamps();
        });
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('channel', 20); $t->string('event', 60); $t->boolean('enabled')->default(true); $t->timestamp('created_at')->useCurrent();
            $t->unique(['user_id', 'channel', 'event']);
        });
        Schema::create('digest_settings', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('frequency', 10)->default('daily'); $t->string('channel', 20)->default('email'); $t->boolean('enabled')->default(false);
            $t->timestamp('last_sent_at')->nullable(); $t->timestamp('created_at')->useCurrent(); $t->unique(['user_id']);
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); $t->foreignId('reseller_id')->nullable()->constrained()->cascadeOnDelete(); $t->string('audience', 20)->default('reseller');
            $t->string('title', 160); $t->text('body')->nullable(); $t->string('link', 255)->nullable(); $t->string('level', 20)->default('info'); $t->timestamp('read_at')->nullable(); $t->timestamp('created_at')->useCurrent();
        });

        // ---------------------------------------------------------------- Captive portal: speed test, guest passes, announcements reads, portal consent
        Schema::create('speed_tests', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('isp_client_id')->nullable()->constrained()->nullOnDelete(); $t->foreignId('sales_point_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('download_kbps')->default(0); $t->unsignedInteger('upload_kbps')->default(0); $t->unsignedInteger('latency_ms')->nullable(); $t->unsignedInteger('jitter_ms')->nullable();
            $t->string('device', 40)->nullable(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('guest_passes', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('sales_point_id')->nullable()->constrained()->nullOnDelete(); $t->string('code_hash', 64)->unique();
            $t->string('code_suffix', 4); $t->unsignedInteger('minutes'); $t->unsignedSmallInteger('device_limit')->default(1); $t->unsignedInteger('max_uses')->default(1); $t->unsignedInteger('used_count')->default(0);
            $t->string('guest_name', 120)->nullable(); $t->timestamp('expires_at')->nullable(); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('cookie_consents', function (Blueprint $t) {
            $t->id(); $t->string('session_id', 64)->index(); $t->string('ip_hash', 64); $t->json('categories'); $t->string('user_agent', 255)->nullable(); $t->timestamp('created_at')->useCurrent();
        });

        // ---------------------------------------------------------------- RADIUS: FreeRADIUS SQL tables, MAC allow-list, reconciliation, anti-sharing
        Schema::create('radcheck', function (Blueprint $t) { $t->id(); $t->string('username', 64)->index(); $t->string('attribute', 64); $t->string('op', 2); $t->string('value', 253); $t->timestamps(); });
        Schema::create('radreply', function (Blueprint $t) { $t->id(); $t->string('username', 64)->index(); $t->string('attribute', 64); $t->string('op', 2); $t->string('value', 253); $t->timestamps(); });
        Schema::create('radusergroup', function (Blueprint $t) { $t->id(); $t->string('username', 64)->index(); $t->string('groupname', 64); $t->unsignedSmallInteger('priority')->default(1); $t->timestamps(); });
        Schema::create('mac_allowlist', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('sales_point_id')->nullable()->constrained()->nullOnDelete(); $t->string('mac_address', 17); $t->string('note', 190)->nullable();
            $t->boolean('enabled')->default(true); $t->timestamp('created_at')->useCurrent(); $t->unique(['reseller_id', 'mac_address']);
        });
        Schema::create('radius_sync_runs', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('kind', 30)->default('sql_sync'); $t->string('status', 20)->default('done'); $t->unsignedInteger('created_count')->default(0);
            $t->unsignedInteger('updated_count')->default(0); $t->unsignedInteger('removed_count')->default(0); $t->unsignedInteger('duration_ms')->default(0); $t->text('message')->nullable(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::table('client_sessions', function (Blueprint $t) {
            $t->string('device_fingerprint', 64)->nullable()->after('ip_address'); $t->unsignedSmallInteger('simultaneous_use')->default(1)->nullable()->after('device_fingerprint');
            $t->timestamp('last_interim_at')->nullable()->after('last_accounting_at'); $t->unsignedInteger('interim_interval')->default(300)->nullable()->after('last_interim_at');
        });
        Schema::table('isp_clients', function (Blueprint $t) {
            $t->unsignedSmallInteger('max_devices')->default(1)->nullable()->after('mac_address'); $t->string('preferred_language', 10)->nullable()->after('max_devices');
            $t->boolean('marketing_opt_in')->default(false)->after('preferred_language'); $t->unsignedBigInteger('account_credit_minor')->default(0)->after('marketing_opt_in');
        });
        Schema::table('support_tickets', function (Blueprint $t) {
            $t->unsignedInteger('sla_hours')->nullable()->after('priority'); $t->timestamp('sla_due_at')->nullable()->after('sla_hours'); $t->timestamp('first_response_at')->nullable()->after('sla_due_at');
            $t->boolean('sla_breached')->default(false)->after('first_response_at'); $t->unsignedTinyInteger('satisfaction')->nullable()->after('sla_breached');
        });

        // ---------------------------------------------------------------- Compliance: audit hash chain, referrals, custom domains, sandbox
        Schema::table('audit_events', function (Blueprint $t) { $t->string('prev_hash', 64)->nullable()->after('ip_address'); $t->string('entry_hash', 64)->nullable()->after('prev_hash'); });
        Schema::create('referral_links', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('code', 24); $t->foreignId('referrer_client_id')->nullable()->constrained('isp_clients')->nullOnDelete();
            $t->unsignedBigInteger('reward_minor')->default(0); $t->unsignedInteger('reward_minutes')->nullable(); $t->string('status', 20)->default('active'); $t->unsignedInteger('uses')->default(0); $t->timestamps(); $t->unique(['reseller_id', 'code']);
        });
        Schema::create('referral_rewards', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('referral_link_id')->constrained()->cascadeOnDelete(); $t->foreignId('referee_client_id')->constrained('isp_clients')->cascadeOnDelete();
            $t->unsignedBigInteger('reward_minor')->default(0); $t->unsignedInteger('reward_minutes')->nullable(); $t->unsignedBigInteger('billing_payment_id')->nullable(); $t->string('status', 20)->default('pending'); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('custom_domains', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('domain', 190); $t->string('verification_token', 64); $t->timestamp('verified_at')->nullable();
            $t->string('ssl_status', 20)->default('pending'); $t->boolean('primary')->default(false); $t->timestamps(); $t->unique(['reseller_id', 'domain']);
        });
        Schema::create('sandbox_transactions', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->string('provider', 40); $t->string('reference', 120); $t->unsignedBigInteger('amount_minor')->default(0);
            $t->string('status', 20)->default('succeeded'); $t->json('metadata')->nullable(); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('theme_publications', function (Blueprint $t) {
            $t->id(); $t->string('template', 80)->unique(); $t->string('name', 120); $t->boolean('enabled')->default(true); $t->boolean('featured')->default(false);
            $t->string('notes', 500)->nullable(); $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('published_at')->nullable(); $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['theme_publications','sandbox_transactions','custom_domains','referral_rewards','referral_links','support_tickets','isp_clients','client_sessions','radius_sync_runs','mac_allowlist','radusergroup','radreply','radcheck','cookie_consents','guest_passes','speed_tests','notifications','digest_settings','notification_preferences','custom_kpis','portal_page_views','walled_garden_pages','theme_versions','payment_retries','refunds','receipt_templates','package_payment_methods','coupon_redemptions','coupon_codes','internet_packages','shaping_profiles','router_sync_runs','router_remote_commands','isp_routers','bulk_operations','webhook_subscriptions','email_previews','login_lockouts','login_events','user_sessions','api_keys','tax_rules','currency_rates','sms_credit_ledger','platform_ledger_entries','platform_commissions','status_incidents','status_services','changelog_entries','kb_articles','report_runs','report_schedules','onboarding_steps','alert_rules','ab_exposures','ab_tests','ip_bans','feature_flags','maintenance_windows','platform_announcements','resellers','audit_events'] as $table) {
            if ($table === 'isp_routers' || $table === 'internet_packages' || $table === 'support_tickets' || $table === 'isp_clients' || $table === 'client_sessions' || $table === 'resellers' || $table === 'audit_events') { continue; }
            Schema::dropIfExists($table);
        }
        Schema::table('resellers', fn (Blueprint $t) => $t->dropColumn(['kyc_status','kyc_submitted_at','kyc_reviewed_at','kyc_note','kyc_documents','require_2fa','ip_whitelist','login_alerts','auto_pay_enabled','auto_pay_method','sandbox_mode','sms_sender_id','low_balance_threshold','contact_person','id_number','business_name','commission_rate_bps']));
        Schema::table('isp_routers', fn (Blueprint $t) => $t->dropColumn(['router_type','failover_router_id','firmware_version','shaping_profile','autodetect_payload','routeros_version','access_mode']));
        Schema::table('internet_packages', fn (Blueprint $t) => $t->dropColumn(['package_type','speed_up_mbps','device_limit','cir_mbps','mir_mbps','visible_from','visible_until','auto_renew','trial_convert_package_id','simultaneous_use','billing_period','validity_days']));
        Schema::table('client_sessions', fn (Blueprint $t) => $t->dropColumn(['device_fingerprint','simultaneous_use','last_interim_at','interim_interval']));
        Schema::table('isp_clients', fn (Blueprint $t) => $t->dropColumn(['max_devices','preferred_language','marketing_opt_in','account_credit_minor']));
        Schema::table('support_tickets', fn (Blueprint $t) => $t->dropColumn(['sla_hours','sla_due_at','first_response_at','sla_breached','satisfaction']));
        Schema::table('audit_events', fn (Blueprint $t) => $t->dropColumn(['prev_hash','entry_hash']));
    }
};
