<?php

namespace Database\Seeders;

use App\Models\SalesAgentBannerTemplate;
use Illuminate\Database\Seeder;

/** Remitova referral creatives for technology and digital-services content. */
class BannerTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $banners = [
            ['fb-feed-services', 'Facebook Feed — Remitova Services', 'digital_services', 'facebook', '1200x630', 1200, 630, 'Move Your Digital Work Forward', 'Explore Remitova digital services and request a project discussion.', 'Explore services', '#0b1325', '#1e293b', '#15803d'],
            ['fb-square-technology', 'Facebook Square — Technology', 'technology', 'facebook', '1080x1080', 1080, 1080, 'Build What’s Next', 'Share your goals with Remitova and find a clear next step.', 'Start a project brief', '#0f172a', '#1e3a8a', '#15803d'],
            ['fb-story-digital', 'Facebook Story — Digital Services', 'digital_services', 'facebook', '1080x1920', 1080, 1920, 'Technology, With a Plan', 'Tell us what you are building and what support you need.', 'Talk to Remitova', '#111827', '#134e4a', '#22c55e'],
            ['ig-square-services', 'Instagram Post — Digital Services', 'digital_services', 'instagram', '1080x1080', 1080, 1080, 'Make Technology Work for You', 'Explore the Remitova catalogue and request a scoped proposal.', 'Explore services', '#18181b', '#3f3f46', '#22c55e'],
            ['ig-portrait-growth', 'Instagram Portrait — Digital Growth', 'digital_growth', 'instagram', '1080x1350', 1080, 1350, 'A Clearer Digital Roadmap', 'Start with your goals, users and the outcome you need.', 'Start a project brief', '#0b1325', '#1e1b4b', '#15803d'],
            ['wa-status-remitova', 'WhatsApp Status — Remitova', 'digital_services', 'whatsapp', '1080x1920', 1080, 1920, 'Need a Digital Services Partner?', 'Share your goals with Remitova and discuss a practical next step.', 'Visit {link}', '#064e3b', '#022c22', '#22c55e'],
            ['wa-share-technology', 'WhatsApp Share Card — Technology', 'technology', 'whatsapp', '800x800', 800, 800, 'Digital Services by Remitova', 'Technology, infrastructure and digital operations for organizations.', 'Explore {link}', '#065f46', '#0b1325', '#10b981'],
            ['tt-digital-explainer', 'TikTok — Digital Services Explainer', 'digital_services', 'tiktok', '1080x1920', 1080, 1920, 'Build with Clarity', 'Share the problem you want technology to solve.', 'Learn more', '#000000', '#1e293b', '#25f4ee'],
            ['li-growth-b2b', 'LinkedIn — Business Technology', 'business_technology', 'linkedin', '1200x627', 1200, 627, 'Practical Technology for Business', 'Discuss your digital goals and define a clear scope before delivery.', 'Start a conversation', '#0b1325', '#1e3a8a', '#0ea5e9'],
            ['li-cover-services', 'LinkedIn Banner — Remitova', 'digital_services', 'linkedin', '1584x396', 1584, 396, 'Innovate. Develop. Dominate.', 'Digital services and operations—planned around your goals.', 'Visit {link}', '#0f172a', '#312e81', '#6366f1'],
            ['yt-tech-guide', 'YouTube Thumbnail — Technology', 'technology', 'youtube', '1280x720', '1280', '720', 'A Better Digital Roadmap', 'Practical ideas for software, infrastructure and digital operations.', 'Watch and learn', '#18181b', '#134e4a', '#22c55e'],
            ['web-service-leaderboard', 'Web Leaderboard — Remitova Services', 'digital_services', 'web', '728x90', 728, 90, 'Remitova Digital Services', 'Explore the catalogue and request a project conversation.', 'Learn more', '#0b1325', '#1e293b', '#15803d'],
            ['web-business-card', 'Web Medium Rectangle — Business IT', 'business_technology', 'web', '300x250', 300, 250, 'Technology for Your Next Step', 'Tell us what you need to achieve.', 'Start a project brief', '#0b1325', '#334155', '#15803d'],
            ['email-services-header', 'Email Header — Remitova', 'digital_services', 'email', '600x200', 600, 200, 'Digital Services, Clearly Scoped', 'Remitova — Innovate. Develop. Dominate.', 'Visit {link}', '#0b1325', '#1e293b', '#15803d'],
            ['print-business-tech', 'Printable Flyer — Digital Services', 'business_technology', 'print', '1240x1754', 1240, 1754, 'Have a Digital Project in Mind?', 'Share your goals, constraints and preferred timeline with Remitova.', 'Start at {link}', '#0b1325', '#1e293b', '#15803d'],
        ];

        $order = 1;
        foreach ($banners as $banner) {
            SalesAgentBannerTemplate::updateOrCreate(
                ['slug' => $banner[0]],
                [
                    'name' => $banner[1], 'theme' => $banner[2], 'platform' => $banner[3], 'size_key' => $banner[4],
                    'width' => (int) $banner[5], 'height' => (int) $banner[6], 'headline' => $banner[7],
                    'subheadline' => $banner[8], 'cta_text' => $banner[9], 'bg_primary' => $banner[10],
                    'bg_secondary' => $banner[11], 'accent_color' => $banner[12],
                    'suggested_caption' => "{$banner[7]} — {$banner[8]} Share your Remitova referral link {link}; referral code: {code}.",
                    'suggested_caption_sw' => "Remitova: {$banner[7]}. Shiriki kiungo chako cha rufaa {link}; msimbo: {code}.",
                    'hashtags' => '#Remitova #DigitalServices #Technology #BusinessIT',
                    'is_active' => true, 'sort_order' => $order++,
                ]
            );
        }

        SalesAgentBannerTemplate::query()
            ->whereIn('slug', [
                'fb-feed-dealers','fb-square-deals','fb-story-pro','fb-cover-brand','ig-square-cars','ig-portrait-yard','ig-story-reel',
                'wa-status-dealers','wa-share-card','wa-mechanic-card','tt-vertical-video','tt-dealer-promo','x-post-wide','x-header-banner',
                'li-feed-b2b','li-cover-pro','yt-thumb-hd','web-leaderboard','web-medium-rect','web-skyscraper','email-header','print-a4-flyer',
            ])->get()->each(static function (SalesAgentBannerTemplate $template): void {
                $template->update([
                    'slug' => 'retired-legacy-banner-'.$template->getKey(),
                    'name' => 'Archived Digital Services Creative',
                    'theme' => 'digital_services',
                    'headline' => 'Digital Services for Your Team',
                    'subheadline' => 'Share your goals and request a clear project scope.',
                    'cta_text' => 'Explore Remitova services',
                    'suggested_caption' => 'Explore software, hosting, cloud and cybersecurity services with Remitova. Start a project brief to discuss scope and timing.',
                    'suggested_caption_sw' => 'Jadili programu, hosting, cloud na usalama wa mtandao na Remitova. Tuma maelezo ya mradi ili kujadili upeo na muda.',
                    'hashtags' => '#Remitova #DigitalServices #Technology',
                    'is_active' => false,
                    'updated_at' => now(),
                ]);
            });
    }
}
