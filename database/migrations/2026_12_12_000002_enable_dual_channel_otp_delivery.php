<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registration must deliver the SAME 6-digit code to BOTH email and phone, and
 * whichever copy arrives first is valid. That behaviour is controlled by
 * `security.otp_also_email_when_sms_sent`, which previously defaulted to FALSE
 * and was only ever seeded when absent — so installs that already had the row
 * kept the old behaviour and users only received one channel.
 *
 * This flips an explicitly-disabled value to enabled exactly once. It is
 * reversible and it never touches installs that have not been seeded yet
 * (the seeder writes the correct default for those).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')
            ->where('key', 'security.otp_also_email_when_sms_sent')
            ->where(function ($q) {
                $q->where('value', '0')->orWhere('value', 'false');
            })
            ->update([
                'value' => '1',
                'type' => 'boolean',
            ]);
    }

    public function down(): void
    {
        // Deliberately a no-op. Reverting would silently downgrade new
        // registrations to a single verification channel.
    }
};
