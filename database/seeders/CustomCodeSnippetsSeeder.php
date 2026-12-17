<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\CustomCodeSnippet;
use Illuminate\Database\Seeder;

/** Seeder 28: Ready-to-Enable Analytics, Pixel & Chat Custom Code Snippet Templates */
class CustomCodeSnippetsSeeder extends Seeder
{
    public function run(): void
    {
        $snippets = [
            ['ga4', 'Google Analytics 4 (GA4)', 'ga4', 'head', 'all', "<!-- Replace G-XXXXXXXXXX with your GA4 Measurement ID and toggle Active -->\n<!-- <script async src=\"https://www.googletagmanager.com/gtag/js?id=G-XXXXXXXXXX\"></script> -->", 1],
            ['gtm-head', 'Google Tag Manager (Head)', 'gtm', 'head', 'all', '<!-- Paste GTM-XXXXXXX head script here and toggle Active -->', 2],
            ['meta-pixel', 'Meta / Facebook Pixel', 'meta_pixel', 'head', 'all', '<!-- Paste Meta Pixel base code here and toggle Active -->', 3],
            ['tiktok-pixel', 'TikTok Ads Pixel', 'tiktok', 'head', 'all', '<!-- Paste TikTok Pixel snippet here and toggle Active -->', 4],
            ['x-pixel', 'X (Twitter) Conversion Pixel', 'x_pixel', 'head', 'all', '<!-- Paste X Universal Website Tag here and toggle Active -->', 5],
            ['hotjar', 'Hotjar Heatmaps & Recordings', 'hotjar', 'head', 'all', '<!-- Paste Hotjar tracking code here and toggle Active -->', 6],
            ['clarity', 'Microsoft Clarity Analytics', 'clarity', 'head', 'all', '<!-- Paste Microsoft Clarity project snippet here and toggle Active -->', 7],
            ['crisp-chat', 'Crisp Live Support Chat', 'crisp', 'body_end', 'all', '<!-- Paste Crisp website chat script here and toggle Active -->', 8],
            ['tawk-chat', 'Tawk.to Live Chat Widget', 'tawk', 'body_end', 'all', '<!-- Paste Tawk.to embed widget here and toggle Active -->', 9],
        ];

        foreach ($snippets as [$slug, $name, $tpl, $placement, $scope, $code, $order]) {
            CustomCodeSnippet::withoutGlobalScopes()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'provider_template' => $tpl,
                    'placement' => $placement,
                    'page_scope' => $scope,
                    'code' => $code,
                    'history_json' => [],
                    'sort_order' => $order,
                    'is_active' => false,
                ]
            );
        }

        // Reuse harmless tracking snippets on current IT surfaces, but prevent legacy
        // marketplace code from being rendered or re-enabled in the new product.
        $legacyCopy = '/\\b(?:automotive|vehicles?|cars?|dealers?|dealerships?|auctions?|mechanics?|trade[ -]?ins?|test[ -]?drives?|salvage|odometer|VIN|spare parts|motorcycles?|importers?|showrooms?|NTSA|KRA import)\\b/i';
        foreach (CustomCodeSnippet::withoutGlobalScopes()->get() as $snippet) {
            $scope = strtolower(trim((string) $snippet->page_scope));
            $copy = implode(' ', [(string) $snippet->name, (string) $snippet->provider_template, (string) $snippet->code]);
            if (preg_match($legacyCopy, $copy)) {
                $snippet->forceFill([
                    'name' => 'Archived legacy code snippet',
                    'provider_template' => 'custom',
                    'page_scope' => $scope === 'import' ? 'projects' : 'services',
                    'code' => '<!-- Disabled: legacy marketplace code retired during the Remitova IT-services transformation. -->',
                    'is_active' => false,
                ])->save();
                continue;
            }

            $adaptedScope = match ($scope) {
                'listings', 'listing', 'cars', 'vehicles' => 'services',
                'import', 'imports' => 'projects',
                'sell', 'pricing' => 'packages',
                default => null,
            };
            if ($adaptedScope !== null) {
                $snippet->forceFill(['page_scope' => $adaptedScope])->save();
            }
        }
    }
}
