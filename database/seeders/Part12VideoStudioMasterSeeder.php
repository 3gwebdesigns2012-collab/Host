<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Master orchestrator for Seeders 118–127 (Part 12 AI Video Studio).
 */
class Part12VideoStudioMasterSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            VideoTemplateCategoriesSeeder::class,
            VideoTemplatesSeeder::class,
            VideoMusicLibrarySeeder::class,
            AIVoiceLibrarySeeder::class,
            VideoExportPresetsSeeder::class,
            VideoScriptTemplatesSeeder::class,
            VideoSharingSettingsSeeder::class,
            SalesAgentVideoSettingsSeeder::class,
            TenantVideoBrandingSeeder::class,
            VideoDemoSeeder::class,
        ]);
    }
}
