<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $now = now();

        // Tighten legacy 50 MB video upload defaults down to 10 MB to prevent server storage waste
        foreach (['packages.max_video_size_mb', 'media.video_max_mb'] as $sizeKey) {
            $existing = DB::table('settings')->where('key', $sizeKey)->first();
            if ($existing) {
                if ((int) $existing->value === 50) {
                    DB::table('settings')->where('key', $sizeKey)->update([
                        'value' => '10',
                        'updated_at' => $now,
                    ]);
                }
            } else {
                DB::table('settings')->insert([
                    'key' => $sizeKey,
                    'value' => '10',
                    'group' => str_starts_with($sizeKey, 'media.') ? 'media' : 'packages',
                    'type' => 'integer',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Ensure 3-minute (180s) max video duration & 24-hour SOLD auto-delete defaults exist
        $defaults = [
            ['packages.max_video_duration_seconds', '180', 'packages', 'integer'],
            ['sold.auto_delete_hours', '24', 'packages', 'integer'],
        ];

        foreach ($defaults as [$key, $val, $group, $type]) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $val,
                    'group' => $group,
                    'type' => $type,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive settings migration
    }
};
