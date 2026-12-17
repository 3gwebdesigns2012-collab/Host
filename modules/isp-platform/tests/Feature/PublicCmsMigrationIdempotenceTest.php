<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PublicCmsMigrationIdempotenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_cms_migrations_can_be_applied_when_manual_final_schema_already_exists(): void
    {
        self::assertTrue(Schema::hasTable('site_pages'));
        self::assertTrue(Schema::hasColumns('site_pages', [
            'category', 'seo_keywords', 'generation_sequence', 'editorial_reviewed',
            'editorial_reviewed_by', 'editorial_reviewed_at',
        ]));

        foreach ([
            '2026_12_10_000001_public_site_and_email_unsubscribe.php',
            '2026_12_10_000003_expand_public_cms_content.php',
            '2026_12_10_000004_add_seeded_pages_to_navigation.php',
            '2026_12_10_000005_expand_public_blog_batches.php',
            '2026_12_10_000006_optimize_public_cms_admin_lists.php',
        ] as $filename) {
            $migration = require database_path('migrations/'.$filename);
            $migration->up();
        }

        self::assertTrue(Schema::hasTable('site_pages'));
        self::assertTrue(Schema::hasTable('email_unsubscribes'));
        foreach ([
            'site_pages_slug_unique',
            'site_pages_public_blog_idx',
            'site_pages_nav_idx',
            'site_pages_category_public_idx',
            'site_pages_generation_sequence_unique',
            'site_pages_sitemap_published_id_idx',
            'site_pages_admin_review_idx',
            'site_pages_admin_kind_id_idx',
            'site_pages_admin_kind_status_id_idx',
            'site_pages_admin_category_id_idx',
        ] as $index) {
            self::assertTrue(Schema::hasIndex('site_pages', $index), 'Expected CMS index '.$index.' to exist.');
        }
    }
}
