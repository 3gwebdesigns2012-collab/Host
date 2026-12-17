<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 126 — Part 12: Sales Agent Video Studio Global Feature Flags.
 */
class SalesAgentVideoSettingsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $defaults = [
            'video_studio.enabled' => '1',
            'video_studio.auto_enhance_video' => '1',
            'video_studio.auto_enhance_voice' => '1',
            'video_studio.auto_bg_removal' => '1',
            'video_studio.referral_safe_zone' => 'left',
            'video_studio.max_upload_mb' => '32',
        ];
        foreach ($defaults as $k => $v) {
            if (Setting::getValue($k) === null) {
                Setting::setValue($k, $v, 'video_studio', 'string');
            }
        }
    }
}
