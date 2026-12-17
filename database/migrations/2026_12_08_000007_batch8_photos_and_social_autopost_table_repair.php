<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

use App\Models\SocialAutopostSetting;
use Illuminate\Database\Migrations\Migration;

/**
 * Idempotent schema repair:
 * Ensures all three Blog Social Autopost tables exist without brittle MyISAM/engine foreign keys,
 * resolving failures on /admin/blog/social-autopost when prior deployments left missing or pending tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        SocialAutopostSetting::createSchemaTables();

    }

    public function down(): void
    {
        // Non-destructive media & schema repair
    }
};
