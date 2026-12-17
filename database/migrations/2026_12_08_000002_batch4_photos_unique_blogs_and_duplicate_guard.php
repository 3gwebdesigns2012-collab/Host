<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use App\Support\BlogDuplicateDetector;
use App\Support\SeoMetaResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PR #50 (Batch 4):
 * 1. Adds indexed duplicate-detection columns (`content_hash`, `intro_hash`, `content_simhash`, `duplicate_of_id`)
 *    to `blog_posts` so duplicate or near-duplicate blog articles can NEVER be published automatically.
 * 2. Cleans existing blog articles outside unit tests, rewrites repetitive boilerplate while preserving URLs,
 *    unpublishes duplicates, and backfills content hashes for published rows.
 * 3. Flushes blog category, SEO, sitemap, and Blade view caches.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blog_posts')) {
            Schema::table('blog_posts', function (Blueprint $table): void {
                if (! Schema::hasColumn('blog_posts', 'content_hash')) {
                    $table->string('content_hash', 64)->nullable()->index('blog_posts_content_hash_idx');
                }
                if (! Schema::hasColumn('blog_posts', 'intro_hash')) {
                    $table->string('intro_hash', 64)->nullable()->index('blog_posts_intro_hash_idx');
                }
                if (! Schema::hasColumn('blog_posts', 'content_simhash')) {
                    $table->string('content_simhash', 16)->nullable()->index('blog_posts_content_simhash_idx');
                }
                if (! Schema::hasColumn('blog_posts', 'duplicate_of_id')) {
                    $table->unsignedBigInteger('duplicate_of_id')->nullable()->index('blog_posts_duplicate_of_id_idx');
                }
            });
            BlogDuplicateDetector::resetSchemaCache();
        }

        // Rewrite legacy repetitive boilerplate & unpublish any already-posted duplicate blogs on live/staging DBs
        if (! app()->runningUnitTests() && Schema::hasTable('blog_posts')) {
            try {
                BlogDuplicateDetector::cleanDuplicates(
                    tenantId: null,
                    rewriteLegacy: true,
                    dryRun: false,
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        try {
            SeoMetaResolver::flushCache();
            Cache::forget('seo.sitemap.xml');
            if (Schema::hasTable('tenants')) {
                foreach (DB::table('tenants')->pluck('id') as $tid) {
                    Cache::forget('blog.categories.t'.(int) $tid);
                }
            } else {
                Cache::forget('blog.categories.t1');
            }
            if (! app()->runningUnitTests()) {
                Artisan::call('view:clear');
            }
        } catch (\Throwable) {
            // Best-effort cache clear
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('blog_posts')) {
            Schema::table('blog_posts', function (Blueprint $table): void {
                foreach (['duplicate_of_id', 'content_simhash', 'intro_hash', 'content_hash'] as $col) {
                    if (Schema::hasColumn('blog_posts', $col)) {
                        $table->dropIndex("blog_posts_{$col}_idx");
                        $table->dropColumn($col);
                    }
                }
            });
            BlogDuplicateDetector::resetSchemaCache();
        }
    }
};
