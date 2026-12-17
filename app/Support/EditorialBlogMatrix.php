<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Remitova IT-services editorial helpers and topic-aware metadata formatting. */
class EditorialBlogMatrix
{
    /** Retained for compatibility with old admin forms; bulk editorial generation is retired. */
    public const TOTAL_CAPACITY = 1_000_000;

    public const PILLARS = [
        'web_development' => 'Web Development',
        'software' => 'Software & Applications',
        'cloud' => 'Cloud & Infrastructure',
        'cybersecurity' => 'Cybersecurity & Privacy',
        'hosting' => 'Hosting & Domains',
        'digital_growth' => 'Digital Growth & SEO',
        'automation' => 'AI & Automation',
        'it_support' => 'IT Support & Reliability',
        'data' => 'Data & Analytics',
        'product' => 'Product Design & Strategy',
    ];

    /** @var array<string, array<int, string>> */
    private const TOPICS = [
        'web_development' => ['Planning a Business Website', 'Accessible Forms and Navigation', 'Website Performance Reviews', 'Content Management Workflows'],
        'software' => ['Writing Clear Software Requirements', 'Planning a Minimum Viable Product', 'API Integration Readiness', 'Testing and Release Planning'],
        'cloud' => ['Cloud Migration Readiness', 'Cloud Cost and Capacity Reviews', 'Backup and Recovery Planning', 'Infrastructure Monitoring Basics'],
        'cybersecurity' => ['Practical Access Control Reviews', 'Preparing for a Security Incident', 'A Small-Team Security Checklist', 'Safer Third-Party Integrations'],
        'hosting' => ['Choosing Managed Hosting', 'Domain and DNS Change Planning', 'Website Backup and Restore Tests', 'SSL and Renewal Monitoring'],
        'digital_growth' => ['Technical SEO Foundations', 'Planning Useful Website Analytics', 'Landing Page Conversion Reviews', 'Sustainable Content Operations'],
        'automation' => ['Mapping a Workflow Before Automating', 'Responsible AI Use at Work', 'Human Review for AI-Assisted Tasks', 'Evaluating an Automation Pilot'],
        'it_support' => ['Building a Useful IT Support Agreement', 'Planning Routine Maintenance', 'Documenting Service Incidents', 'Improving Helpdesk Handoffs'],
        'data' => ['Defining Reliable Business Metrics', 'Preparing Data for a Dashboard', 'Data Quality Review Basics', 'Planning a Secure Data Pipeline'],
        'product' => ['Interviewing Users Before a Build', 'Creating a Practical Design System', 'Prototyping a Service Workflow', 'Planning Product Handover'],
    ];

    /**
     * Generate an IT-services article for integrations that still call the former matrix helper.
     * Bulk generation is disabled in the application; this safe fallback never emits automotive copy.
     *
     * @return array<string, mixed>
     */
    public static function buildArticle(int $index, ?string $pillarOverride = null, ?string $brandName = null, ?string $countryName = null): array
    {
        $idx = max(1, min(self::TOTAL_CAPACITY, $index));
        $keys = array_keys(self::PILLARS);
        $pillar = $pillarOverride !== null && isset(self::PILLARS[$pillarOverride])
            ? $pillarOverride
            : $keys[($idx - 1) % count($keys)];
        $category = self::PILLARS[$pillar];
        $topics = self::TOPICS[$pillar];
        $topic = $topics[(intdiv($idx - 1, count($keys))) % count($topics)];
        $brand = trim($brandName ?: self::resolveBrandName()) ?: 'Remitova';
        $country = trim($countryName ?: 'your region') ?: 'your region';
        $title = $topic.' for Growing Teams — Edition '.$idx;
        $escapedBrand = e($brand);
        $escapedCountry = e($country);
        $escapedTopic = e($topic);
        $body = '<p>'.e($topic).' works best when it starts with a clear business need. Teams in '.$escapedCountry.' should identify who owns the outcome, what information or systems are involved, and how the result will be reviewed before choosing tools or committing to a delivery plan.</p>'
            .'<h2>Define the outcome and scope</h2><p>Describe the current process and the people who rely on it. Record essential requirements, constraints, dependencies and any decisions that need approval. Separate launch-critical work from useful later improvements so that stakeholders can agree what is included and what is not.</p>'
            .'<h2>Plan for security and continuity</h2><p>Use least-privilege access, protect credentials, keep a record of configuration changes and assign an owner for ongoing maintenance. Where data or third-party services are involved, review access, retention, recovery and applicable privacy obligations. Test important recovery steps rather than treating a successful backup or deployment message as proof of recoverability.</p>'
            .'<h2>Agree how success will be checked</h2><ul><li>Set a measurable result that matters to users or operations.</li><li>Choose a representative test and document the expected outcome.</li><li>Confirm responsibilities, dependencies and communication channels.</li><li>Schedule a review after launch and capture follow-up work.</li></ul>'
            .'<h2>Make the next step practical</h2><p>Start with a short discovery conversation, a small test or a documented technical review. Confirm deliverables, access needs, timing, support arrangements and pricing in writing before work begins. A careful handover should leave the team with clear ownership, useful documentation and a way to request help.</p>'
            .'<p>'.$escapedBrand.' helps organizations plan and deliver software, web, cloud, security, hosting and managed IT work with clear scope and practical milestones. Ask the team to review your requirements and recommend an appropriate next step.</p>';
        $slug = Str::slug($topic.'-'.$pillar.'-edition-'.$idx);
        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($body)));
        $description = self::fitMetaDescription($topic.' — practical planning guidance for software, cloud, security and digital-service teams from '.$brand.'.');

        return [
            'title' => Str::limit($title, 188, ''),
            'slug' => $slug,
            'category' => $category,
            'category_slug' => Str::slug($category),
            'tags' => [$category, 'IT services', 'digital operations', 'Remitova'],
            'excerpt' => Str::limit($topic.' with practical steps for defining scope, reducing delivery risk and planning support.', 280, '...'),
            'content' => $body,
            'featured_image' => '/images/remitova/service-default.svg',
            'og_image' => '/og/blog/'.$slug.'.jpg',
            'meta_title' => self::fitMetaTitle($topic, $brand),
            'meta_description' => $description,
            'meta_keywords' => Str::limit(strtolower($category.', IT services, software, cloud, cybersecurity, '.$brand), 250, ''),
            'reading_time_minutes' => max(2, (int) ceil(str_word_count($plain) / 190)),
            'word_count' => str_word_count($plain),
            'pillar' => $pillar,
        ];
    }

    public static function matchPhotoForTopic(string $title, ?string $category = null, ?string $current = null): string
    {
        if ($current && (str_starts_with($current, '/uploads/') || str_starts_with($current, '/storage/'))) {
            return $current;
        }

        return '/images/remitova/service-default.svg';
    }

    public static function fitMetaTitle(string $core, string $brand): string
    {
        $cleanCore = trim((string) preg_replace('/\s+/u', ' ', strip_tags($core)));
        $suffix = trim($brand) !== '' ? ' | '.trim($brand) : '';
        if ($suffix !== '' && mb_strlen($cleanCore.$suffix) <= 60) {
            return $cleanCore.$suffix;
        }
        if ($suffix !== '' && mb_strlen($suffix) <= 22) {
            return self::trimAtWord($cleanCore, 60 - mb_strlen($suffix)).$suffix;
        }

        return self::trimAtWord($cleanCore, 60);
    }

    public static function fitMetaDescription(string $text): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
        if (mb_strlen($clean) <= 158) {
            return $clean;
        }

        return rtrim(self::trimAtWord($clean, 155), '.,;:- ').'.';
    }

    private static function trimAtWord(string $text, int $maxLen): string
    {
        if (mb_strlen($text) <= $maxLen) {
            return $text;
        }
        $slice = mb_substr($text, 0, $maxLen);
        $lastSpace = mb_strrpos($slice, ' ');

        return rtrim(mb_substr($slice, 0, $lastSpace !== false ? $lastSpace : $maxLen), ' ,;:-–—|');
    }

    private static function resolveBrandName(): string
    {
        try {
            return SeoMetaResolver::safeBrandName(BrandingConfig::site());
        } catch (\Throwable) {
            return 'Remitova';
        }
    }
}
