<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 124 — Part 12: Social Sharing & UTM Attribution Defaults.
 */
class VideoSharingSettingsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $defaults = [
            'video_studio.share_utm_medium' => 'agent_video',
            'video_studio.share_cookie_days' => '30',
            'video_studio.share_platforms' => 'whatsapp,tiktok,instagram,facebook,youtube,twitter,linkedin,telegram',
            'video_studio.auto_qr_overlay' => '1',
        ];
        foreach ($defaults as $k => $v) {
            if (Setting::getValue($k) === null) {
                Setting::setValue($k, $v, 'video_studio', 'string');
            }
        }
    }
}
