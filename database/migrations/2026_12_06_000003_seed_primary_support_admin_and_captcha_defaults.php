<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Database\Seeders\SupportAdminSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Optionally provisions a Remitova Super Admin when SUPPORT_ADMIN_PASSWORD is configured,
 * and ensures all CAPTCHA form slots exist disabled ('none') so the administrator can
 * choose and activate whichever CAPTCHA provider they prefer in Admin -> Security.
 *
 * No known default administrator credential is installed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! class_exists(SupportAdminSeeder::class)) {
            $seederPath = database_path('seeders/SupportAdminSeeder.php');
            if (is_file($seederPath)) {
                require_once $seederPath;
            }
        }

        if (class_exists(SupportAdminSeeder::class)) {
            $seeder = new SupportAdminSeeder();
            if (app()->runningUnitTests()) {
                // Keep users table empty for isolated RefreshDatabase suites (SupportAdminSeeder is tested explicitly);
                // still seed all 18 disabled CAPTCHA form slots so Admin chooses & activates one.
                $seeder->seedCaptchaDefaults();
            } else {
                $seeder->run();
            }
        }
    }

    public function down(): void
    {
        // Non-destructive admin account & CAPTCHA slot seeding
    }
};
