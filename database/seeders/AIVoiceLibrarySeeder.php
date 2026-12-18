<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 121 — Part 12: 24 Multi-Language AI Voice-Over Profiles (Web Speech API + External TTS Ready).
 */
class AIVoiceLibrarySeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('ai_voice_profiles')) {
            return;
        }
        $now = now();
        $voices = [
            ['en-ke-david', 'David (Kenyan News Anchor)', 'en', 'en-KE', 'male', 'authoritative', 1.02, 0.94],
            ['en-ke-amina', 'Amina (Warm Kenyan Host)', 'en', 'en-KE', 'female', 'friendly', 1.00, 1.04],
            ['en-ke-brian', 'Brian (Energetic Promo)', 'en', 'en-KE', 'male', 'energetic', 1.08, 1.02],
            ['en-ke-grace', 'Grace (Executive Luxury)', 'en', 'en-KE', 'female', 'luxury', 0.96, 0.98],
            ['sw-ke-juma', 'Juma (Mtangazaji Habari)', 'sw', 'sw-KE', 'male', 'authoritative', 1.00, 0.95],
            ['sw-ke-zainab', 'Zainab (Kiswahili Sanifu)', 'sw', 'sw-KE', 'female', 'friendly', 0.99, 1.05],
            ['sw-tz-hassan', 'Hassan (Tanzania Promo)', 'sw', 'sw-TZ', 'male', 'energetic', 1.05, 1.00],
            ['sw-tz-fatuma', 'Fatuma (Warm East Africa)', 'sw', 'sw-TZ', 'female', 'professional', 0.98, 1.02],
            ['en-ng-chidi', 'Chidi (Lagos Broadcast)', 'en', 'en-NG', 'male', 'energetic', 1.06, 0.96],
            ['en-ng-ada', 'Ada (West Africa Luxury)', 'en', 'en-NG', 'female', 'luxury', 0.98, 1.03],
            ['en-za-thabo', 'Thabo (South Africa Anchor)', 'en', 'en-ZA', 'male', 'authoritative', 1.00, 0.94],
            ['en-za-lerato', 'Lerato (Warm Studio)', 'en', 'en-ZA', 'female', 'friendly', 1.00, 1.04],
            ['en-gb-oliver', 'Oliver (UK Prestige)', 'en', 'en-GB', 'male', 'luxury', 0.96, 0.95],
            ['en-gb-sophie', 'Sophie (UK Executive)', 'en', 'en-GB', 'female', 'professional', 1.00, 1.02],
            ['en-us-marcus', 'Marcus (Urgent Breaking)', 'en', 'en-US', 'male', 'urgent', 1.10, 0.92],
            ['en-us-maya', 'Maya (Conversational Social)', 'en', 'en-US', 'female', 'playful', 1.04, 1.06],
            ['fr-sn-mamadou', 'Mamadou (Afrique Francophone)', 'fr', 'fr-FR', 'male', 'authoritative', 1.00, 0.95],
            ['fr-ci-claire', 'Claire (Présentation Auto)', 'fr', 'fr-FR', 'female', 'professional', 0.99, 1.03],
            ['fr-ma-karim', 'Karim (Maghreb News)', 'fr', 'fr-FR', 'male', 'energetic', 1.05, 0.98],
            ['ar-eg-omar', 'Omar (Arabic Anchor)', 'ar', 'ar-EG', 'male', 'authoritative', 0.98, 0.95],
            ['ar-eg-layla', 'Layla (Arabic Friendly)', 'ar', 'ar-EG', 'female', 'friendly', 0.98, 1.04],
            ['pt-ao-tiago', 'Tiago (Angola / Mozambique)', 'pt', 'pt-PT', 'male', 'professional', 1.00, 0.96],
            ['pt-mz-ines', 'Inês (Lusophone Promo)', 'pt', 'pt-PT', 'female', 'energetic', 1.04, 1.03],
            ['lg-ug-sarah', 'Sarah (Uganda Bilingual)', 'lg', 'en-UG', 'female', 'friendly', 1.00, 1.04],
        ];
        $rows = array_map(static fn ($v) => [
            'slug' => $v[0], 'name' => $v[1], 'language_code' => $v[2], 'accent_label' => $v[3],
            'browser_lang_hint' => $v[3], 'gender' => $v[4], 'default_emotion' => $v[5],
            'default_rate' => $v[6], 'default_pitch' => $v[7],
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $voices);
        DB::table('ai_voice_profiles')->insertOrIgnore($rows);
        DB::table('ai_voice_profiles')->where('slug', 'en-za-lerato')->update(['name' => 'Lerato (Warm Business Host)', 'updated_at' => $now]);
        DB::table('ai_voice_profiles')->where('slug', 'fr-ci-claire')->update(['name' => 'Claire (Présentation numérique)', 'updated_at' => $now]);
    }
}
