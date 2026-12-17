<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

use App\Models\SocialAutopostSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uses indexed unsignedBigInteger columns instead of strict DB foreign keys
        // so shared MariaDB/MySQL hosts (even with MyISAM blog_posts) never fail with errno 150.
        SocialAutopostSetting::createSchemaTables();
    }

    public function down(): void
    {
        Schema::dropIfExists('social_autopost_logs');
        Schema::dropIfExists('social_autopost_accounts');
        Schema::dropIfExists('social_autopost_settings');
    }
};
