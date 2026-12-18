<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Full CMS pages editable by admin with TinyMCE + SEO meta tags
        Schema::create('cms_pages', function (Blueprint $table) {
            $table->id();
            $table->string('page_key', 120)->unique(); // e.g. home, about-us, privacy-policy, ntsa-transfer-guide
            $table->string('title');
            $table->string('slug', 160)->unique();
            $table->string('route_path', 191)->nullable()->index();
            $table->string('subtitle', 500)->nullable();
            $table->string('hero_image')->nullable();
            $table->longText('content')->nullable();
            $table->json('sections')->nullable(); // structured editable blocks (hero, highlights, CTAs)
            $table->string('template', 64)->default('default');
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('meta_keywords', 500)->nullable();
            $table->string('og_title')->nullable();
            $table->string('og_description', 320)->nullable();
            $table->string('og_image')->nullable();
            $table->string('canonical_url')->nullable();
            $table->string('robots', 64)->default('index, follow');
            $table->json('schema_json')->nullable();
            $table->boolean('is_published')->default(true)->index();
            $table->boolean('is_system')->default(false);
            $table->boolean('show_in_header')->default(false);
            $table->boolean('show_in_footer')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('category', 48)->index(); // buying, selling, financing, inspection, ntsa, general
            $table->string('question', 500);
            $table->longText('answer');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_published')->default(true)->index();
            $table->unsignedInteger('helpful_count')->default(0);
            $table->timestamps();
        });

        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('role_or_city', 150)->nullable();
            $table->string('vehicle_purchased', 150)->nullable();
            $table->string('avatar')->nullable();
            $table->text('quote');
            $table->unsignedTinyInteger('rating')->default(5);
            $table->boolean('is_featured')->default(true);
            $table->boolean('is_published')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('careers', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug', 160)->unique();
            $table->string('department', 80);
            $table->string('location', 120)->default('Nairobi, Kenya');
            $table->string('employment_type', 48)->default('Full-time');
            $table->string('salary_range', 120)->nullable();
            $table->text('summary')->nullable();
            $table->longText('description');
            $table->longText('requirements')->nullable();
            $table->date('closes_at')->nullable();
            $table->boolean('is_published')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('source_path', 191)->unique();
            $table->string('target_url', 500);
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->unsignedBigInteger('hits')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('redirects');
        Schema::dropIfExists('careers');
        Schema::dropIfExists('testimonials');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('cms_pages');
    }
};
