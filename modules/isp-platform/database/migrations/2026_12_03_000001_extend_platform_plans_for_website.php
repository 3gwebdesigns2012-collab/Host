<?php

use App\Support\BillingPackageCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Billing packages (platform_plans) become editable marketing content: slug, icon, headline,
 * summary, feature bullets, featured flag, website visibility and ordering. Existing rows are
 * back-filled from the catalogue so the public packages page renders immediately after deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_plans', function (Blueprint $t) {
            $t->string('slug', 60)->nullable()->unique()->after('code');
            $t->string('icon', 8)->nullable()->after('name');
            $t->string('headline', 160)->nullable()->after('icon');
            $t->text('summary')->nullable()->after('headline');
            $t->json('features')->nullable()->after('summary');
            $t->boolean('featured')->default(false)->after('enabled');
            $t->boolean('show_on_website')->default(true)->after('featured');
            $t->unsignedSmallInteger('sort_order')->default(0)->after('show_on_website');
        });
        BillingPackageCatalog::seed(true);
    }

    public function down(): void
    {
        Schema::table('platform_plans', function (Blueprint $t) {
            $t->dropUnique(['slug']);
            $t->dropColumn(['slug', 'icon', 'headline', 'summary', 'features', 'featured', 'show_on_website', 'sort_order']);
        });
    }
};
