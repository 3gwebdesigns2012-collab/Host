<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_pages')) {
            throw new RuntimeException('Cannot expand the public CMS before the base site_pages table exists. Run the base CMS migration first.');
        }

        Schema::table('site_pages', function (Blueprint $table) {
            if (! Schema::hasColumn('site_pages', 'category')) {
                $table->string('category', 80)->nullable();
            }
            if (! Schema::hasColumn('site_pages', 'seo_keywords')) {
                $table->string('seo_keywords', 600)->nullable();
            }
            if (! Schema::hasIndex('site_pages', 'site_pages_category_public_idx')) {
                $table->index(['published', 'category', 'is_blog_post'], 'site_pages_category_public_idx');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('site_pages')) {
            return;
        }

        Schema::table('site_pages', function (Blueprint $table) {
            if (Schema::hasIndex('site_pages', 'site_pages_category_public_idx')) {
                $table->dropIndex('site_pages_category_public_idx');
            }
            $columns = array_values(array_filter(
                ['category', 'seo_keywords'],
                static fn (string $column): bool => Schema::hasColumn('site_pages', $column),
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
