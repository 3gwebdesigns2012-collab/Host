<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Starter editorial for Remitova's technology and digital-services newsroom. */
class BlogPostsSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = DB::table('users')->whereIn('role', ['admin', 'super_admin'])->value('id');
        $topics = [
            ['How to Choose a Website Platform for a Growing Business', 'Web Development', ['websites', 'platform selection', 'digital strategy'], 'A platform should fit the work your organization needs to do, not just the design of its first page.', ['List the tasks and audiences the site must support.', 'Check content editing, accessibility, performance and security needs.', 'Plan for integrations, ownership and future maintenance.']],
            ['A Practical Guide to Planning a Software Project', 'Software', ['software planning', 'requirements', 'delivery'], 'Clear requirements reduce rework and make it easier to agree what successful delivery means.', ['Describe the users and their most important tasks.', 'Separate launch-critical features from later improvements.', 'Agree milestones, decision owners, testing and handover.']],
            ['What to Check Before Moving Business Email to the Cloud', 'Cloud & Infrastructure', ['business email', 'cloud migration', 'email security'], 'Email migrations affect identity, calendars, shared files and day-to-day communication, so preparation matters.', ['Inventory mailboxes, aliases, groups and shared calendars.', 'Confirm domain ownership and DNS access.', 'Schedule a test migration and communicate the change plan.']],
            ['Managed Hosting: Questions to Ask Before You Sign Up', 'Hosting', ['managed hosting', 'hosting', 'service levels'], 'Hosting plans can differ significantly in support, backups, security controls and the work left to the customer.', ['Clarify included resources and expected traffic.', 'Ask how backups are stored and how restoration is tested.', 'Confirm support hours, response targets and renewal terms.']],
            ['Domain Names, DNS and Website Hosting Explained', 'Domains & DNS', ['domains', 'DNS', 'hosting'], 'A domain name, DNS records and a hosting service work together but are separate parts of an online presence.', ['Keep registrar ownership and renewal contacts current.', 'Document DNS records before making changes.', 'Use staged changes and verify email records as well as the website.']],
            ['A Small Business Guide to Website Backups', 'Security & Reliability', ['backups', 'business continuity', 'website security'], 'A backup is useful only when it is recent, protected and can be restored within an acceptable time.', ['Set a schedule that matches how often data changes.', 'Keep a protected copy outside the production account.', 'Test restoration and record who can approve recovery.']],
            ['How to Improve Website Speed Without Guesswork', 'Web Performance', ['website speed', 'performance', 'Core Web Vitals'], 'Performance work is most effective when teams measure actual user experience and fix the largest bottlenecks first.', ['Measure representative pages on mobile and desktop.', 'Optimize oversized images and unused scripts.', 'Re-test after each meaningful change and monitor over time.']],
            ['A First-Step Guide to Cybersecurity for Small Teams', 'Cybersecurity', ['cybersecurity', 'small business', 'access control'], 'Good security starts with consistent everyday controls, clear ownership and a way to respond when something goes wrong.', ['Use unique passwords with multi-factor authentication.', 'Remove access promptly when roles change.', 'Keep software updated and practice reporting suspicious activity.']],
            ['What a Technical SEO Audit Should Cover', 'Digital Growth', ['technical SEO', 'search', 'website audit'], 'Technical search visibility depends on crawlable pages, useful content, reliable performance and clear site structure.', ['Review indexation, redirects and canonical URLs.', 'Check page titles, headings, structured data and internal links.', 'Prioritize fixes by user impact and business relevance.']],
            ['Choosing a Domain and Email Setup for a New Brand', 'Domains & DNS', ['domain names', 'business email', 'brand setup'], 'A thoughtful domain and email setup helps people find an organization and gives staff a reliable communication identity.', ['Check spelling, readability and renewal ownership.', 'Choose addresses and shared inboxes before launch.', 'Configure SPF, DKIM and DMARC with the email provider.']],
            ['A Plain-English Introduction to Cloud Backups', 'Cloud & Infrastructure', ['cloud backups', 'recovery', 'cloud'], 'Cloud backup design should account for accidental deletion, compromised credentials and service interruption.', ['Identify the data and systems that matter most.', 'Set recovery point and recovery time expectations.', 'Limit backup access and test recovery procedures.']],
            ['When Does a Business Need a Mobile App?', 'Product Strategy', ['mobile apps', 'product strategy', 'software'], 'A mobile app can be valuable when it improves a recurring task or experience beyond what a well-designed website can provide.', ['Validate the user problem before choosing a platform.', 'Compare a responsive website, progressive web app and native app.', 'Estimate ongoing support, updates and distribution work.']],
            ['How to Prepare for a Cloud Migration', 'Cloud & Infrastructure', ['cloud migration', 'planning', 'infrastructure'], 'A migration plan helps teams understand dependencies, reduce downtime and decide how success will be measured.', ['Inventory applications, data, owners and integrations.', 'Choose a pilot workload and test the rollback plan.', 'Confirm security, costs, monitoring and support after cutover.']],
            ['Simple Ways to Make a Website More Accessible', 'Web Development', ['accessibility', 'web design', 'inclusive technology'], 'Accessibility improves the experience for people using different devices, input methods and assistive technologies.', ['Use semantic headings and clearly labelled forms.', 'Check keyboard navigation, contrast and focus visibility.', 'Add useful alternative text and captions where needed.']],
            ['Understanding SSL Certificates and HTTPS', 'Security & Reliability', ['SSL', 'HTTPS', 'website security'], 'HTTPS protects data in transit and helps visitors confirm they are communicating with the intended website.', ['Use a certificate appropriate to the domain and provider.', 'Set renewal monitoring and redirect HTTP traffic to HTTPS.', 'Review mixed content and certificate expiry alerts.']],
            ['How to Make Better Use of Website Analytics', 'Digital Growth', ['analytics', 'measurement', 'digital strategy'], 'Analytics are most useful when measures answer specific questions and respect visitor privacy.', ['Define a small set of meaningful business questions.', 'Document events and conversion definitions.', 'Review access, retention and consent requirements.']],
            ['Email Deliverability Basics for Organizations', 'Email & Collaboration', ['email deliverability', 'SPF', 'DKIM', 'DMARC'], 'Reliable email depends on domain authentication, responsible sending practices and clear list management.', ['Publish SPF and DKIM records for authorized senders.', 'Set a DMARC policy and review aggregate reports.', 'Use permission-based lists and monitor bounces and complaints.']],
            ['What to Include in a Website Maintenance Plan', 'IT Support', ['website maintenance', 'support', 'reliability'], 'A maintenance plan makes routine updates, testing and incident response predictable rather than reactive.', ['Assign an owner for updates and access reviews.', 'Schedule backups, dependency checks and security fixes.', 'Define support channels, escalation and change records.']],
            ['How to Evaluate an IT Support Agreement', 'IT Support', ['IT support', 'service agreement', 'SLA'], 'A support agreement should set clear expectations about coverage, response, responsibilities and escalation.', ['Define supported systems and exclusions.', 'Clarify support hours, severity levels and response targets.', 'Review reporting, data handling and exit arrangements.']],
            ['Responsible Use of AI Tools at Work', 'AI & Automation', ['AI', 'automation', 'data protection'], 'AI tools can assist teams, but their use should be reviewed for accuracy, privacy, security and human accountability.', ['Avoid submitting confidential data to unapproved tools.', 'Check generated outputs before acting or publishing.', 'Set clear review, ownership and escalation rules.']],
        ];

        $tradeName = \App\Support\SeoMetaResolver::safeBrandName();
        $hasHash = \App\Support\BlogDuplicateDetector::hasColumn('content_hash');
        $hasIntro = \App\Support\BlogDuplicateDetector::hasColumn('intro_hash');
        $hasSim = \App\Support\BlogDuplicateDetector::hasColumn('content_simhash');
        $now = now();
        $rows = [];

        foreach ($topics as $i => [$title, $category, $tags, $intro, $checklist]) {
            $slug = Str::slug($title);
            $points = implode('', array_map(static fn (string $point): string => '<li>'.e($point).'</li>', $checklist));
            $body = '<p>'.e($intro).' This guide outlines practical questions to discuss with the people responsible for your digital systems.</p>'
                .'<h2>Start with the outcome</h2><p>Write down the problem, who experiences it and what a useful result would look like. A small, testable scope is easier to review than a broad list of features or tools.</p>'
                .'<h2>Points to consider</h2><ul>'.$points.'</ul>'
                .'<h2>Make the next step clear</h2><p>Record assumptions, access requirements, responsibilities and measures of success before work begins. Review the plan with the people who will use or support the result.</p>'
                .'<p>For any Remitova engagement, service availability, scope, timing and final pricing are confirmed in a written proposal or order.</p>';
            $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($body)));
            $row = [
                'author_id' => $adminId,
                'title' => $title,
                'slug' => $slug,
                'excerpt' => Str::limit($intro, 195),
                'content' => $body,
                'featured_image' => '/images/remitova-og.jpg',
                'category' => $category,
                'category_slug' => Str::slug($category),
                'tags' => json_encode($tags),
                'meta_title' => \App\Support\EditorialBlogMatrix::fitMetaTitle($title, $tradeName),
                'meta_description' => Str::limit($intro.' Practical guidance from '.$tradeName.'.', 155, ''),
                'meta_keywords' => strtolower(implode(', ', array_merge($tags, [$tradeName, $category]))),
                'og_image' => '/images/remitova-og.jpg',
                'is_published' => true,
                'is_featured' => $i < 4,
                'published_at' => $now->copy()->subDays($i * 5),
                'views_count' => 0,
                'reading_time_minutes' => max(1, (int) ceil(str_word_count($plain) / 180)),
                'created_at' => $now->copy()->subDays($i * 5),
                'updated_at' => $now,
            ];
            if ($hasHash || $hasIntro || $hasSim) {
                $fingerprints = \App\Support\BlogDuplicateDetector::fingerprints($body);
                if ($hasHash) $row['content_hash'] = $fingerprints['content_hash'];
                if ($hasIntro) $row['intro_hash'] = $fingerprints['intro_hash'];
                if ($hasSim) $row['content_simhash'] = $fingerprints['content_simhash'];
            }
            $rows[] = $row;
        }

        DB::table('blog_posts')->insertOrIgnore($rows);
        $this->command?->info('BlogPostsSeeder: seeded '.count($rows).' Remitova technology and digital-services articles.');
    }
}
