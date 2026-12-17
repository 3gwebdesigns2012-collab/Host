<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_pages')) {
            throw new RuntimeException('Cannot add Admin CMS indexes before the base site_pages table exists. Run the base CMS migration first.');
        }

        Schema::table('site_pages', function (Blueprint $table) {
            // The SQL recovery path creates the final schema up front. Avoid adding the
            // same indexes again when Laravel records its pending migrations afterward.
            if (! Schema::hasIndex('site_pages', 'site_pages_admin_kind_id_idx')) {
                $table->index(['is_blog_post', 'id'], 'site_pages_admin_kind_id_idx');
            }
            if (! Schema::hasIndex('site_pages', 'site_pages_admin_kind_status_id_idx')) {
                $table->index(['is_blog_post', 'published', 'id'], 'site_pages_admin_kind_status_id_idx');
            }
            if (! Schema::hasIndex('site_pages', 'site_pages_admin_category_id_idx')) {
                $table->index(['category', 'id'], 'site_pages_admin_category_id_idx');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('site_pages')) {
            return;
        }

        Schema::table('site_pages', function (Blueprint $table) {
            foreach ([
                'site_pages_admin_category_id_idx',
                'site_pages_admin_kind_status_id_idx',
                'site_pages_admin_kind_id_idx',
            ] as $index) {
                if (Schema::hasIndex('site_pages', $index)) {
                    $table->dropIndex($index);
                }
            }
        });
    }
};
