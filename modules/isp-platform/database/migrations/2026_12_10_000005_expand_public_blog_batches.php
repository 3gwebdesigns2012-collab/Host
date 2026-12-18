<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_pages')) {
            throw new RuntimeException('Cannot add blog review fields before the base site_pages table exists. Run the base CMS migration first.');
        }

        Schema::table('site_pages', function (Blueprint $table) {
            // The final CMS schema may already have been installed manually. Add only missing
            // pieces so this migration can still be recorded without duplicate-column errors.
            if (! Schema::hasColumn('site_pages', 'generation_sequence')) {
                $table->unsignedBigInteger('generation_sequence')->nullable();
            }
            if (! Schema::hasIndex('site_pages', 'site_pages_generation_sequence_unique')) {
                $table->unique('generation_sequence', 'site_pages_generation_sequence_unique');
            }
            if (! Schema::hasColumn('site_pages', 'editorial_reviewed')) {
                $table->boolean('editorial_reviewed')->default(false);
            }
            if (! Schema::hasColumn('site_pages', 'editorial_reviewed_by')) {
                $table->foreignId('editorial_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            } elseif (! $this->hasForeignKey('site_pages_editorial_reviewed_by_foreign')) {
                $table->foreign('editorial_reviewed_by', 'site_pages_editorial_reviewed_by_foreign')
                    ->references('id')->on('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('site_pages', 'editorial_reviewed_at')) {
                $table->timestamp('editorial_reviewed_at')->nullable();
            }

            if (! Schema::hasIndex('site_pages', 'site_pages_sitemap_published_id_idx')) {
                $table->index(['published', 'id'], 'site_pages_sitemap_published_id_idx');
            }
            if (! Schema::hasIndex('site_pages', 'site_pages_admin_review_idx')) {
                $table->index(['published', 'is_blog_post', 'updated_at', 'id'], 'site_pages_admin_review_idx');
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
                'site_pages_admin_review_idx',
                'site_pages_sitemap_published_id_idx',
            ] as $index) {
                if (Schema::hasIndex('site_pages', $index)) {
                    $table->dropIndex($index);
                }
            }
            if ($this->hasForeignKey('site_pages_editorial_reviewed_by_foreign')) {
                $table->dropForeign('site_pages_editorial_reviewed_by_foreign');
            }
            if (Schema::hasIndex('site_pages', 'site_pages_generation_sequence_unique')) {
                $table->dropUnique('site_pages_generation_sequence_unique');
            }
            $columns = array_values(array_filter(
                ['generation_sequence', 'editorial_reviewed', 'editorial_reviewed_by', 'editorial_reviewed_at'],
                static fn (string $column): bool => Schema::hasColumn('site_pages', $column),
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    private function hasForeignKey(string $name): bool
    {
        foreach (Schema::getForeignKeys('site_pages') as $foreignKey) {
            if (strcasecmp((string) ($foreignKey['name'] ?? ''), $name) === 0) {
                return true;
            }
        }

        return false;
    }
};
