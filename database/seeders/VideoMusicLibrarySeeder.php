<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Seeder 120 — Part 12: 50 Royalty-Free Web Audio Synthesized Background Music Tracks (Zero External Assets).
 */
class VideoMusicLibrarySeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('video_music_tracks')) {
            return;
        }
        $now = now();
        $genres = [
            ['Breaking News Pulse', 'broadcast', 'urgent', 128, 'pulse_news'],
            ['Corporate Horizon', 'corporate', 'professional', 110, 'warm_corp'],
            ['Afrobeats Drive', 'afrobeats', 'energetic', 108, 'afro_groove'],
            ['Digital Product Lounge', 'ambient', 'professional', 92, 'luxe_pad'],
            ['Fast Deal Countdown', 'electronic', 'urgent', 132, 'pulse_news'],
            ['Nairobi Sunrise Vibe', 'afrobeats', 'uplifting', 106, 'afro_groove'],
            ['Lagos Prestige Beat', 'afrobeats', 'confident', 112, 'afro_groove'],
            ['Cape Town Breeze', 'house', 'chill', 118, 'luxe_pad'],
            ['Kigali Tech Minimal', 'corporate', 'modern', 116, 'warm_corp'],
            ['Accra Gold Groove', 'afrobeats', 'joyful', 105, 'afro_groove'],
        ];
        $variants = ['Intro Cut', 'Full Groove', 'Light Bed', 'Punchy Mix', 'Broadcast Edit'];
        $rows = [];
        $n = 1;
        foreach ($genres as $g) {
            foreach ($variants as $vi => $vLabel) {
                $title = "{$g[0]} — {$vLabel}";
                $rows[] = [
                    'slug' => sprintf('trk-%02d-%s', $n, Str::slug($title)),
                    'title' => $title,
                    'category_slug' => $g[1],
                    'mood' => $g[2],
                    'bpm' => $g[3] + ($vi * 2),
                    'duration_sec' => 30 + (($vi % 3) * 15),
                    'synth_preset' => $g[4],
                    'license_note' => 'Royalty-free synthesized Web Audio bed — cleared for commercial social media use (auto-ducks -14 dB).',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $n++;
            }
        }
        // Rename legacy showroom music in place so its existing library entry remains usable.
        $legacyTracks = DB::table('video_music_tracks')->where('title', 'like', 'Luxury Showroom Lounge — %')->get(['id','title','slug']);
        foreach ($legacyTracks as $track) {
            DB::table('video_music_tracks')->where('id', $track->id)->update([
                'title' => str_replace('Luxury Showroom Lounge', 'Digital Product Lounge', (string) $track->title),
                'slug' => str_replace('luxury-showroom-lounge', 'digital-product-lounge', (string) $track->slug),
                'updated_at' => $now,
            ]);
        }
        DB::table('video_music_tracks')->insertOrIgnore($rows);
    }
}
