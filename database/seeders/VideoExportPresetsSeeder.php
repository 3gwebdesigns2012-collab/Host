<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 122 — Part 12: 10 Social Platform Video Export Presets.
 */
class VideoExportPresetsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('video_export_presets')) {
            return;
        }
        $now = now();
        $presets = [
            ['whatsapp-status', 'WhatsApp Status', 'whatsapp', '9:16', 720, 1280, 30, 1800, 30, 'mp4', 1],
            ['tiktok-hd', 'TikTok Vertical HD', 'tiktok', '9:16', 1080, 1920, 30, 3500, 60, 'mp4', 2],
            ['instagram-reels', 'Instagram Reels', 'instagram', '9:16', 1080, 1920, 30, 3500, 60, 'mp4', 3],
            ['instagram-feed-sq', 'Instagram Square Feed', 'instagram', '1:1', 1080, 1080, 30, 2800, 60, 'mp4', 4],
            ['instagram-portrait', 'Instagram Portrait 4:5', 'instagram', '4:5', 1080, 1350, 30, 3000, 60, 'mp4', 5],
            ['facebook-feed', 'Facebook Feed Video', 'facebook', '16:9', 1280, 720, 30, 2800, 60, 'mp4', 6],
            ['youtube-shorts', 'YouTube Shorts', 'youtube', '9:16', 1080, 1920, 30, 4000, 60, 'mp4', 7],
            ['youtube-widescreen', 'YouTube / Broadcast HD', 'youtube', '16:9', 1280, 720, 30, 4000, 60, 'mp4', 8],
            ['x-twitter', 'X (Twitter) Promo', 'twitter', '16:9', 1280, 720, 30, 2500, 45, 'mp4', 9],
            ['linkedin-b2b', 'LinkedIn Business Technology', 'linkedin', '16:9', 1280, 720, 30, 3000, 60, 'webm', 10],
        ];
        foreach ($presets as $p) {
            DB::table('video_export_presets')->updateOrInsert(
                ['slug' => $p[0]],
                [
                    'label' => $p[1], 'platform' => $p[2], 'aspect_ratio' => $p[3],
                    'width' => $p[4], 'height' => $p[5], 'fps' => $p[6], 'video_bitrate_bps' => $p[7] * 1000,
                    'max_size_mb' => $p[8], 'recommended_format' => $p[9], 'sort_order' => $p[10],
                    'created_at' => $now, 'updated_at' => $now,
                ]
            );
        }
    }
}
