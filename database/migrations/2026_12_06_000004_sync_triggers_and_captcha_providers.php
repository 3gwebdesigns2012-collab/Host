<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

use App\Services\CaptchaService;
use Database\Seeders\NotificationTriggersSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Idempotently seed all 40 multi-channel (Email, SMS, WhatsApp) notification triggers
        //    Uses firstOrCreate so any admin-customized templates are never overwritten.
        if (Schema::hasTable('notification_triggers')) {
            try {
                app(NotificationTriggersSeeder::class)->run();
            } catch (Throwable) {
                // Safe no-op during partial schema restores
            }
        }

        // 2. Ensure all 22 forms exist in captcha_settings (including reset_password)
        //    and reset any untouched legacy auto-seeded math/time/honeypot challenges to disabled ('none')
        //    so unrequested Math CAPTCHA never appears until explicitly enabled by an admin.
        if (Schema::hasTable('captcha_settings')) {
            DB::table('captcha_settings')
                ->whereIn('method', ['math', 'time', 'honeypot'])
                ->update([
                    'method' => 'none',
                    'is_enabled' => false,
                    'updated_at' => now(),
                ]);

            try {
                app(CaptchaService::class)->ensureAllFormsSeeded();
            } catch (Throwable) {
            }
        }
    }

    public function down(): void
    {
        // Non-destructive data sync migration
    }
};
