<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\JobPosting;
use Illuminate\Database\Seeder;

class JobPostingsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReceptionistJobPostingSeeder::class);

        $jobs = [
            [
                'title' => 'Digital Services Sales Associate (Kenya)',
                'slug' => 'independent-sales-agent-kenya',
                'department' => 'Sales & Growth',
                'location' => 'Nationwide (All 47 Counties)',
                'work_mode' => 'remote',
                'employment_type' => 'commission',
                'target_user_type' => 'sales_agent',
                'description' => '<p>Build relationships with Kenyan businesses, understand their technology needs and introduce Remitova software, hosting, cloud and support services. Earn performance-based commissions with onboarding guidance and approved marketing materials.</p>',
                'requirements' => "<ul><li>Kenyan National ID & active M-Pesa registered line</li><li>KRA PIN (for 5% statutory withholding tax compliance)</li><li>Smartphone with WhatsApp, Facebook, TikTok or Instagram</li><li>Strong communication skills and a network of local businesses</li></ul>",
                'responsibilities' => "<ul><li>Introduce businesses to Remitova digital services using approved referral links</li><li>Share approved Remitova service information through professional channels</li><li>Help referred clients connect with the Remitova team and understand service options</li></ul>",
                'salary_range_min' => 25000,
                'salary_range_max' => 180000,
                'is_salary_visible' => true,
                'auto_create_account' => true,
                'deadline' => now()->addMonths(6)->toDateString(),
                'is_featured' => true,
            ],
            [
                'title' => 'Regional Technology Partnerships Manager — Nairobi',
                'slug' => 'regional-technology-partnerships-nairobi',
                'department' => 'Sales & Growth',
                'location' => 'Nairobi (Kiambu Rd / Ngong Rd)',
                'work_mode' => 'hybrid',
                'employment_type' => 'full_time',
                'target_user_type' => 'support',
                'description' => '<p>Build and manage business partnerships across Nairobi, helping organisations identify suitable software development, cloud hosting and managed support solutions.</p>',
                'requirements' => "<ul><li>3+ years of B2B technology, SaaS, hosting or professional-services sales</li><li>Strong stakeholder communication and willingness to travel for client meetings when needed</li><li>Proven track record managing CRM pipelines</li></ul>",
                'responsibilities' => "<ul><li>Develop a qualified pipeline of business and technology partners</li><li>Coordinate service discovery, proposals and client onboarding with technical teams</li><li>Manage regional Sales Agents</li></ul>",
                'salary_range_min' => 95000,
                'salary_range_max' => 150000,
                'is_salary_visible' => true,
                'auto_create_account' => false,
                'deadline' => now()->addDays(60)->toDateString(),
                'is_featured' => true,
            ],
            [
                'title' => 'Coastal Region Cloud & Hosting Account Executive',
                'slug' => 'coastal-cloud-hosting-account-executive',
                'department' => 'Sales & Growth',
                'location' => 'Mombasa, Kenya',
                'work_mode' => 'onsite',
                'employment_type' => 'commission',
                'target_user_type' => 'sales_agent',
                'description' => '<p>Introduce Remitova hosting, cloud infrastructure and website services to businesses across the Coast region, coordinating discovery calls and onboarding with the Nairobi delivery team.</p>',
                'requirements' => "<ul><li>Based in Mombasa County with established local business relationships</li><li>Active M-Pesa & KRA PIN</li><li>Fluency in English and Kiswahili</li></ul>",
                'responsibilities' => "<ul><li>Identify prospective businesses and arrange service consultations</li><li>Earn agreed commissions for eligible service referrals and conversions</li></ul>",
                'salary_range_min' => 35000,
                'salary_range_max' => 200000,
                'is_salary_visible' => true,
                'auto_create_account' => true,
                'deadline' => now()->addMonths(4)->toDateString(),
                'is_featured' => true,
            ],
            [
                'title' => 'Customer Success & Service Operations Specialist',
                'slug' => 'customer-success-moderation-specialist',
                'department' => 'Operations & Trust',
                'location' => 'Nairobi, Kenya',
                'work_mode' => 'hybrid',
                'employment_type' => 'full_time',
                'target_user_type' => 'support',
                'description' => '<p>Help Remitova clients navigate service onboarding, project updates and support requests with clear, timely communication.</p>',
                'requirements' => "<ul><li>Diploma or degree in Business, IT or Communications</li><li>1+ year customer support or trust & safety experience</li><li>Eye for detail in document verification</li></ul>",
                'responsibilities' => "<ul><li>Coordinate client onboarding requests and verify required project information</li><li>Respond to client support requests and route technical issues to the right team</li></ul>",
                'salary_range_min' => 45000,
                'salary_range_max' => 65000,
                'is_salary_visible' => true,
                'auto_create_account' => false,
                'deadline' => now()->addDays(45)->toDateString(),
                'is_featured' => false,
            ],
            [
                'title' => 'Software Quality Assurance Analyst (Contract)',
                'slug' => 'software-quality-assurance-analyst',
                'department' => 'Engineering & Quality',
                'location' => 'Nairobi / Remote (Kenya)',
                'work_mode' => 'onsite',
                'employment_type' => 'contract',
                'target_user_type' => 'user',
                'description' => '<p>Test web applications and digital workflows, document defects clearly and help delivery teams verify fixes before release.</p>',
                'requirements' => "<ul><li>Diploma or equivalent experience in software testing, computer science or information technology</li><li>Experience with browser testing, issue tracking and API test tools</li><li>Clean certificate of good conduct</li></ul>",
                'responsibilities' => "<ul><li>Execute functional, regression and cross-device tests against agreed acceptance criteria</li><li>Record reproducible test results and collaborate with developers on resolutions</li></ul>",
                'salary_range_min' => 60000,
                'salary_range_max' => 110000,
                'is_salary_visible' => true,
                'auto_create_account' => false,
                'deadline' => now()->addDays(75)->toDateString(),
                'is_featured' => false,
            ],
            [
                'title' => 'Senior Laravel / Full-Stack Engineer',
                'slug' => 'senior-laravel-fullstack-engineer',
                'department' => 'Engineering & Product',
                'location' => 'Nairobi / Remote (East Africa)',
                'work_mode' => 'remote',
                'employment_type' => 'full_time',
                'target_user_type' => 'user',
                'description' => '<p>Design and maintain secure Laravel applications, APIs and business integrations for Remitova clients, with a focus on reliability, maintainability and measurable outcomes.</p>',
                'requirements' => "<ul><li>4+ years PHP 8.2+ / Laravel / MySQL performance tuning</li><li>Experience with Kenyan payment gateways (M-Pesa, IntaSend, Paystack)</li><li>Strong automated testing discipline (PHPUnit)</li></ul>",
                'responsibilities' => "<ul><li>Build and maintain customer-facing applications, APIs and integrations with automated test coverage</li><li>Contribute to code reviews, performance improvements and reliable deployment workflows</li></ul>",
                'salary_range_min' => 180000,
                'salary_range_max' => 280000,
                'is_salary_visible' => true,
                'auto_create_account' => false,
                'deadline' => now()->addDays(50)->toDateString(),
                'is_featured' => false,
            ],
            [
                'title' => 'Digital Marketing & TikTok Content Creator',
                'slug' => 'digital-marketing-tiktok-creator',
                'department' => 'Marketing & Brand',
                'location' => 'Nairobi, Kenya',
                'work_mode' => 'hybrid',
                'employment_type' => 'full_time',
                'target_user_type' => 'user',
                'description' => '<p>Plan and produce clear digital content that explains Remitova software, hosting, cloud and support services to business audiences.</p>',
                'requirements' => "<ul><li>Portfolio of high-engagement TikTok / Instagram Reels</li><li>Hands-on Meta Ads, Google Ads & SEO fundamentals</li></ul>",
                'responsibilities' => "<ul><li>Create service explainers, client education content and campaign assets</li><li>Coordinate content calendars, campaign reporting and approved client communications</li></ul>",
                'salary_range_min' => 55000,
                'salary_range_max' => 90000,
                'is_salary_visible' => true,
                'auto_create_account' => false,
                'deadline' => now()->addDays(40)->toDateString(),
                'is_featured' => false,
            ],
            [
                'title' => 'Technology Partnerships Coordinator',
                'slug' => 'technology-partnerships-coordinator',
                'department' => 'Technology Partnerships',
                'location' => 'Nairobi (Westlands)',
                'work_mode' => 'hybrid',
                'employment_type' => 'full_time',
                'target_user_type' => 'user',
                'description' => '<p>Coordinate relationships with technology vendors and business clients, supporting service proposals, implementation planning and account administration.</p>',
                'requirements' => "<ul><li>2+ years in technology partnerships, SaaS operations or B2B client services</li><li>Experience coordinating business processes, service agreements and technology projects</li></ul>",
                'responsibilities' => "<ul><li>Track partner and client enquiries through proposal and onboarding stages</li><li>Track commission reconciliation and turnaround times</li></ul>",
                'salary_range_min' => 75000,
                'salary_range_max' => 120000,
                'is_salary_visible' => true,
                'auto_create_account' => false,
                'deadline' => now()->addDays(55)->toDateString(),
                'is_featured' => false,
            ],
            [
                'title' => 'Fraud Compliance & Reconciliation Analyst',
                'slug' => 'fraud-compliance-reconciliation-analyst',
                'department' => 'Operations & Trust',
                'location' => 'Nairobi, Kenya',
                'work_mode' => 'hybrid',
                'employment_type' => 'full_time',
                'target_user_type' => 'support',
                'description' => '<p>Audit weekly M-Pesa commission batches, KRA 5% WHT filings, self-referral alerts, and payment gateway settlement logs.</p>',
                'requirements' => "<ul><li>CPA-K / CFE finalist or Bachelor in Finance / Economics</li><li>Strong Excel/SQL reconciliation skills</li></ul>",
                'responsibilities' => "<ul><li>Reconcile IntaSend, SnapCashPay, Daraja & Paystack disbursements</li><li>Investigate flagged referral patterns and chargebacks</li></ul>",
                'salary_range_min' => 85000,
                'salary_range_max' => 130000,
                'is_salary_visible' => true,
                'auto_create_account' => false,
                'deadline' => now()->addDays(60)->toDateString(),
                'is_featured' => false,
            ],
            [
                'title' => 'Campus Ambassador & Growth Intern',
                'slug' => 'campus-ambassador-growth-intern',
                'department' => 'Sales & Growth',
                'location' => 'Remote (Kenyan Universities)',
                'work_mode' => 'remote',
                'employment_type' => 'internship',
                'target_user_type' => 'sales_agent',
                'description' => '<p>Gain hands-on digital business development experience by introducing local organisations to Remitova software, hosting and IT support services.</p>',
                'requirements' => "<ul><li>Enrolled student or recent graduate in Kenya</li><li>Active on WhatsApp, Instagram, X or TikTok</li></ul>",
                'responsibilities' => "<ul><li>Share approved service information and complete Remitova product training</li><li>Monthly stipend bonus upon hitting Silver tier targets</li></ul>",
                'salary_range_min' => 15000,
                'salary_range_max' => 45000,
                'is_salary_visible' => true,
                'auto_create_account' => true,
                'deadline' => now()->addMonths(5)->toDateString(),
                'is_featured' => false,
            ],
        ];

        // Re-key pre-transformation seed rows so stale automotive slugs/content are updated in place.
        $legacySlugMap = [
            'regional-dealer-partnerships-nairobi' => 'regional-technology-partnerships-nairobi',
            'mombasa-port-importer-sales-agent' => 'coastal-cloud-hosting-account-executive',
            'certified-mobile-vehicle-inspector' => 'software-quality-assurance-analyst',
            'automotive-finance-insurance-coordinator' => 'technology-partnerships-coordinator',
        ];
        foreach ($legacySlugMap as $legacySlug => $currentSlug) {
            $legacyJob = JobPosting::query()->where('slug', $legacySlug)->first();
            if (! $legacyJob) {
                continue;
            }
            if (JobPosting::query()->where('slug', $currentSlug)->exists()) {
                $legacyJob->update(['is_active' => false]);
            } else {
                $legacyJob->update(['slug' => $currentSlug]);
            }
        }

        foreach ($jobs as $job) {
            JobPosting::updateOrCreate(
                ['slug' => $job['slug']],
                $job + ['is_active' => true]
            );
        }
    }
}
