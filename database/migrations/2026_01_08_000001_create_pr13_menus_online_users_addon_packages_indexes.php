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
        // 1. User online presence & last-seen metadata (for Admin Online Users & Users List)
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'last_seen_at')) {
                    $table->timestamp('last_seen_at')->nullable()->index('idx_users_last_seen_at');
                }
                if (! Schema::hasColumn('users', 'last_seen_path')) {
                    $table->string('last_seen_path', 180)->nullable();
                }
                if (! Schema::hasColumn('users', 'last_seen_user_agent')) {
                    $table->string('last_seen_user_agent', 191)->nullable();
                }
            });
            $this->addIndexIfMissing('users', 'idx_users_role_status', ['role', 'status']);
            $this->addIndexIfMissing('users', 'idx_users_last_login_at', ['last_login_at']);
        }

        // 2. Dealer packages: Addon Domain bundling + standalone addon fee metadata
        if (Schema::hasTable('subscription_packages')) {
            Schema::table('subscription_packages', function (Blueprint $table) {
                if (! Schema::hasColumn('subscription_packages', 'includes_addon_domain')) {
                    $table->boolean('includes_addon_domain')->default(false)->index('idx_pkg_includes_addon');
                }
                if (! Schema::hasColumn('subscription_packages', 'addon_domain_fee_kes')) {
                    $table->decimal('addon_domain_fee_kes', 12, 2)->default(0);
                }
                if (! Schema::hasColumn('subscription_packages', 'base_package_slug')) {
                    $table->string('base_package_slug', 80)->nullable();
                }
                if (! Schema::hasColumn('subscription_packages', 'addon_domain_billing')) {
                    $table->string('addon_domain_billing', 24)->nullable(); // bundled|monthly|yearly
                }
            });
        }

        // 3. Admin-editable Header & Left Drawer Navigation Menus
        if (! Schema::hasTable('navigation_menu_items')) {
            Schema::create('navigation_menu_items', function (Blueprint $table) {
                $table->id();
                $table->string('location', 24)->default('header')->index(); // header|drawer
                $table->string('group_label', 64)->nullable();
                $table->string('label', 80);
                $table->string('icon', 24)->nullable();
                $table->string('url', 255);
                $table->string('route_name', 100)->nullable();
                $table->string('badge', 24)->nullable();
                $table->string('badge_color', 32)->default('emerald');
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->boolean('open_in_new_tab')->default(false);
                $table->string('visibility', 20)->default('all'); // all|guest|auth|dealer|admin
                $table->timestamps();
            });
        }

        // 4. Cron Job Execution Logs & Heartbeats (for /admin/cron-jobs)
        if (! Schema::hasTable('cron_job_logs')) {
            Schema::create('cron_job_logs', function (Blueprint $table) {
                $table->id();
                $table->string('job_key', 80)->unique();
                $table->string('command', 191);
                $table->timestamp('last_run_at')->nullable()->index();
                $table->string('last_status', 24)->default('never'); // success|failed|never
                $table->unsignedInteger('duration_ms')->default(0);
                $table->text('output_excerpt')->nullable();
                $table->unsignedInteger('runs_count')->default(0);
                $table->timestamps();
            });
        }

        // 5. High-impact MySQL/MariaDB composite indexes to cut query scans
        $this->addIndexIfMissing('listings', 'idx_listings_status_created', ['status', 'created_at']);
        $this->addIndexIfMissing('listings', 'idx_listings_user_status', ['user_id', 'status']);
        $this->addIndexIfMissing('leads', 'idx_leads_listing_status', ['listing_id', 'status']);
        $this->addIndexIfMissing('payments', 'idx_payments_status_created', ['status', 'created_at']);
    }

    public function down(): void
    {
        Schema::dropIfExists('cron_job_logs');
        Schema::dropIfExists('navigation_menu_items');

        if (Schema::hasTable('subscription_packages')) {
            Schema::table('subscription_packages', function (Blueprint $table) {
                foreach (['includes_addon_domain', 'addon_domain_fee_kes', 'base_package_slug', 'addon_domain_billing'] as $col) {
                    if (Schema::hasColumn('subscription_packages', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                foreach (['last_seen_at', 'last_seen_path', 'last_seen_user_agent'] as $col) {
                    if (Schema::hasColumn('users', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }

    private function addIndexIfMissing(string $table, string $indexName, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $col) {
            if (! Schema::hasColumn($table, $col)) {
                return;
            }
        }
        try {
            $exists = DB::select(
                'SELECT COUNT(1) AS cnt FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
                [$table, $indexName]
            );
            if (((int) ($exists[0]->cnt ?? 0)) === 0) {
                Schema::table($table, static function (Blueprint $bp) use ($columns, $indexName): void {
                    $bp->index($columns, $indexName);
                });
            }
        } catch (\Throwable) {
            // Safe skip if index creation is unsupported
        }
    }
};
