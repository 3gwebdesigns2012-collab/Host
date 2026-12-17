<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A production operator may have installed the full CMS schema manually. Keep the
        // migration safe to run afterward so Laravel can record the migration normally.
        if (! Schema::hasTable('site_pages')) {
            Schema::create('site_pages', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 120)->unique();
                $table->string('title', 180);
                $table->string('nav_label', 80)->nullable();
                $table->text('summary')->nullable();
                $table->longText('content');
                $table->string('image_url', 500)->nullable();
                $table->string('seo_title', 200)->nullable();
                $table->string('seo_description', 320)->nullable();
                $table->string('seo_image_url', 500)->nullable();
                $table->string('canonical_url', 500)->nullable();
                $table->boolean('is_blog_post')->default(false);
                $table->boolean('show_in_nav')->default(false);
                $table->boolean('published')->default(false);
                $table->timestamp('published_at')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['published', 'is_blog_post', 'published_at'], 'site_pages_public_blog_idx');
                $table->index(['show_in_nav', 'sort_order'], 'site_pages_nav_idx');
            });
        }

        // The manually-created recovery table may contain the complete columns but omit some
        // non-destructive indexes. Add only the missing named indexes while Laravel records
        // the base migration.
        Schema::table('site_pages', function (Blueprint $table) {
            if (! Schema::hasIndex('site_pages', ['slug'], 'unique')) {
                $table->unique('slug', 'site_pages_slug_unique');
            }
            if (! Schema::hasIndex('site_pages', ['published', 'is_blog_post', 'published_at'])) {
                $table->index(['published', 'is_blog_post', 'published_at'], 'site_pages_public_blog_idx');
            }
            if (! Schema::hasIndex('site_pages', ['show_in_nav', 'sort_order'])) {
                $table->index(['show_in_nav', 'sort_order'], 'site_pages_nav_idx');
            }
        });

        if (! Schema::hasTable('email_unsubscribes')) {
            Schema::create('email_unsubscribes', function (Blueprint $table) {
                $table->char('email_hash', 64)->primary();
                $table->timestamp('unsubscribed_at');
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_unsubscribes');
        Schema::dropIfExists('site_pages');
    }
};
