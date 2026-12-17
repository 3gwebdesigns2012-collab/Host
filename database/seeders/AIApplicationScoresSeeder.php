<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\JobApplication;
use App\Services\AiApplicationSortingService;
use Illuminate\Database\Seeder;

/**
 * Seeder 110 — Populate Bias-Mitigated AI Resume Parses & Fit Scores on Demo Applications.
 */
class AIApplicationScoresSeeder extends Seeder
{
    public function run(): void
    {
        $sorter = app(AiApplicationSortingService::class);
        $unscored = JobApplication::withoutGlobalScopes()
            ->whereNull('ai_sort_score')
            ->limit(25)
            ->get();

        foreach ($unscored as $app) {
            $sorter->scoreApplication($app);
        }
    }
}
