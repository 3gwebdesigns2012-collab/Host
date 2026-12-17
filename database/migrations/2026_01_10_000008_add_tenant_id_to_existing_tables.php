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
 * Adds tenant_id (default = 1 Kenya primary tenant) + composite indexes + FK ON DELETE CASCADE
 * across existing domain tables, plus is_global_super_admin flag on users.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'users',
        'listings',
        'counties',
        'towns',
        'subscription_packages',
        'dealer_subscriptions',
        'professional_packages',
        'professional_profiles',
        'professional_subscriptions',
        'payments',
        'transactions',
        'coupons',
        'payouts',
        'reviews',
        'messages',
        'user_notifications',
        'support_tickets',
        'support_templates',
        'advertisements',
        'custom_code_snippets',
        'ai_providers',
        'seo_settings',
        'redirect_rules',
        'blog_posts',
        'cms_pages',
        'faqs',
        'testimonials',
        'mechanics',
        'import_bookings',
        'parts_listings',
        'marketplace_auctions',
        'rental_listings',
        'financing_partners',
        'navigation_menu_items',
        'notification_triggers',
        'trigger_dispatch_logs',
        'fraud_reports',
        'admin_user_creations',
        'sales_agent_profiles',
        'sales_agent_clicks',
        'sales_agent_referrals',
        'sales_agent_earnings',
        'sales_agent_payouts',
        'sales_agent_banner_templates',
        'sales_agent_messages',
        'job_postings',
        'job_applications',
        'job_alerts',
        'inquiries',
        'leads',
        'newsletter_subscribers',
        'addon_domains',
        'dealer_verifications',
        'audit_logs',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('tenants')) {
            return;
        }

        $primaryId = (int) (DB::table('tenants')->where('is_primary', true)->value('id') ?: 1);

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'is_global_super_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_global_super_admin')->default(false)->after('role');
            });
            DB::table('users')->where('role', 'admin')->update(['is_global_super_admin' => true]);
        }

        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'tenant_id')) {
                continue;
            }

            $hasStatus = Schema::hasColumn($tableName, 'status');
            $hasCreatedAt = Schema::hasColumn($tableName, 'created_at');

            Schema::table($tableName, function (Blueprint $table) use ($tableName, $primaryId, $hasStatus, $hasCreatedAt) {
                $table->unsignedBigInteger('tenant_id')->default($primaryId)->after('id');
                $table->index('tenant_id', "{$tableName}_tenant_id_idx");
                if ($hasStatus) {
                    $table->index(['tenant_id', 'status'], "{$tableName}_tenant_status_idx");
                }
                if ($hasCreatedAt) {
                    $table->index(['tenant_id', 'created_at'], "{$tableName}_tenant_created_idx");
                }
            });

            DB::table($tableName)->whereNull('tenant_id')->update(['tenant_id' => $primaryId]);

            try {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $table->foreign('tenant_id', "{$tableName}_tenant_fk")
                        ->references('id')
                        ->on('tenants')
                        ->onDelete('cascade');
                });
            } catch (\Throwable) {
                // Keep indexed column even on legacy MyISAM or constrained tables
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'tenant_id')) {
                continue;
            }
            try {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $table->dropForeign("{$tableName}_tenant_fk");
                });
            } catch (\Throwable) {
            }
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('tenant_id');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_global_super_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_global_super_admin');
            });
        }
    }
};
