<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace Database\Seeders;

use App\Models\BlogPost;
use App\Support\BlogGenerationGuard;
use App\Support\BlogTooSimilarException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Diverse service-related editorial. Every article passes through
 * BlogGenerationGuard::generateUnique so anything at/above 0.99 similarity to a
 * published post is regenerated (and rejected after the attempt budget), then
 * is created through the BlogPost model — whose 0.62 post-save detector is
 * re-checked so a silently-unpublished draft is deleted and retried.
 */
class ServiceBlogPostsSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: list<string>, 3: string, 4: list<string>}>
     *        [title, category, tags, intro, checklist]
     */
    private const TOPICS = [
        ['Choosing Between Paystack and Bank Transfers for Collections', 'Payments', ['payments', 'paystack', 'reconciliation'], 'Payment choice shapes checkout conversion, settlement speed and how much manual reconciliation your finance team performs each week.', ['Compare settlement windows and per-transaction costs honestly.', 'Plan webhook handling for timeouts, duplicates and cancellations.', 'Reconcile gateway statements to your ledger daily.']],
        ['How RADIUS Keeps ISP Subscriber Sessions Reliable', 'ISP & Network', ['RADIUS', 'PPPoE', 'ISP operations'], 'RADIUS sits between your access devices and your billing platform, authenticating every session and accounting for every minute of usage.', ['Run redundant authentication servers with rotated secrets.', 'Feed accounting records into billing in near real time.', 'Alert on authentication-failure spikes before subscribers notice.']],
        ['What to Expect During a Fiber Rollout on Your Street', 'ISP & Network', ['fiber', 'rollout', 'network planning'], 'A fiber build is mostly planning, permitting and documentation — the cable is the easy part your neighbours will ever see.', ['Ask for the route survey and splice plan behind the build.', 'Confirm how outages will be reported and resolved.', 'Check whether the provider documents as-built records.']],
        ['How to Write a Website Brief Developers Can Price', 'Web Development', ['briefs', 'requirements', 'web design'], 'A precise brief converts vague ambition into a quote you can compare — and prevents the change orders that inflate budgets later.', ['List the audiences, tasks and content you already own.', 'Name the integrations, approvals and launch date constraints.', 'Separate launch scope from the wishlist explicitly.']],
        ['When to Move From Shared Hosting to a VPS', 'Hosting', ['hosting', 'VPS', 'scaling'], 'Shared hosting is the right answer until resource contention, custom software or compliance rules make it the wrong one.', ['Watch CPU throttling and memory pressure during peaks.', 'Check whether you need root access or custom runtimes.', 'Plan the migration window before the site struggles.']],
        ['Understanding DMARC Reports Without Being a DNS Expert', 'Email & Collaboration', ['DMARC', 'email security', 'DNS'], 'DMARC aggregate reports tell you who is sending as your domain — in plain tables once you know which columns matter.', ['Start with a monitoring policy before enforcing rejection.', 'Identify legitimate senders missing SPF or DKIM alignment.', 'Move to enforcement gradually and watch the reports.']],
        ['Planning a Microsoft 365 Mailbox Migration Weekend', 'Email & Collaboration', ['Microsoft 365', 'migration', 'email'], 'A calm migration weekend is won during the week before: inventory, permissions, coexistence routing and a rehearsal.', ['Audit mailbox sizes, delegates and shared calendars first.', 'Lower DNS TTLs and test mail-flow rules in advance.', 'Pilot with a friendly cohort before the full wave.']],
        ['How We Scope a Penetration Test', 'Security', ['penetration testing', 'security', 'scope'], 'A good test starts with written rules: what is in scope, what is off limits, how evidence is handled and what success looks like.', ['Agree targets, exclusions and testing windows in writing.', 'Define the business objective the attack should prove or disprove.', 'Plan retesting so remediation can be verified.']],
        ['Why We Run Monthly Backup Restore Drills', 'Cloud & Infrastructure', ['backups', 'recovery', 'reliability'], 'Backups are measured in restored services, not completed jobs — which is why every copy gets restored on a schedule.', ['Restore into a clean environment and time the process.', 'Record who approves recovery and in what order systems return.', 'Update runbooks the moment a drill finds a gap.']],
        ['Native or Cross-Platform: Choosing Your Mobile Path', 'Mobile', ['mobile apps', 'native', 'cross-platform'], 'The right choice follows your performance profile, hardware needs and team skills — not the loudest conference talk.', ['Prototype the riskiest interaction on both paths.', 'Budget for store releases and OS updates either way.', 'Decide where platform conventions must diverge.']],
        ['Containers Without the Hype: When They Earn Their Keep', 'Cloud & Infrastructure', ['containers', 'DevOps', 'architecture'], 'Containers pay for themselves when environment drift or dense scheduling hurts — and become expensive theatre when they do not.', ['Start with one service and a repeatable build pipeline.', 'Set resource limits and health checks from day one.', 'Keep observability wired in before scaling the cluster.']],
        ['Cutting Cloud Spend Without Cutting Performance', 'Cloud & Infrastructure', ['FinOps', 'cloud cost', 'optimization'], 'Cloud waste accumulates quietly: idle instances, oversized databases and snapshots nobody owns. Evidence fixes it.', ['Rightsizing starts with usage metrics, not impressions.', 'Reserve only genuinely stable workloads.', 'Show teams their own spend so decisions carry a price.']],
        ['Captive Portals Guests Actually Complete', 'ISP & Network', ['captive portal', 'guest WiFi', 'UX'], 'A captive portal is a brand touchpoint running on constrained hardware — every extra field costs completions.', ['Keep authentication to one step wherever possible.', 'Design for congested networks and flaky upstreams.', 'Collect only the data your policy can justify.']],
        ['Structured Data Basics for Honest Rich Results', 'Technical SEO', ['structured data', 'SEO', 'schema'], 'Structured data is a labelling contract with search engines: accurate markup earns richer results, embellishment risks penalties.', ['Mark up what is genuinely visible on the page.', 'Validate every type in the search console tools.', 'Keep markup in step with template changes.']],
        ['Onboarding Checklists That Cut SaaS Chaos', 'IT Support', ['onboarding', 'process', 'enablement'], 'New tools sprawl without onboarding discipline: duplicate accounts, unknown owners and security settings nobody configured.', ['Assign an owner and cost centre per tool at purchase.', 'Standardise the access, MFA and offboarding steps.', 'Review licences quarterly against actual seats.']],
        ['Fractional CTO or Full-Time Hire: Deciding Factors', 'Consulting', ['leadership', 'hiring', 'strategy'], 'The question is not seniority — it is how many consequential technical decisions your organisation faces this quarter.', ['Count the decisions, not the available hours.', 'Plan succession so the arrangement can end well.', 'Match engagement cadence to your growth stage.']],
        ['Running a Phishing Simulation Without Blame', 'Security', ['security awareness', 'phishing', 'training'], 'Simulations should measure and improve resilience — shame-based programmes only teach people to hide mistakes.', ['Baseline reporting speed before judging anyone.', 'Coach promptly, publicly celebrating good reports.', 'Feed real incidents into the next scenario.']],
        ['Invoice Automation and Days Sales Outstanding', 'Payments', ['invoicing', 'automation', 'cash flow'], 'Late payment is often a process defect: unclear terms, manual dispatch and reminders that depend on someone remembering.', ['Send invoices the moment work is accepted.', 'Automate reminders at respectful, escalating intervals.', 'Offer payment links that survive forwarding.']],
        ['Domain Renewal Governance: Avoiding the Expensive Mistake', 'Domains & DNS', ['domains', 'renewals', 'risk'], 'A lapsed domain can hijack traffic and email for the cost of a redemption fee — the cheapest catastrophe in technology.', ['Auto-renew with funded, monitored payment methods.', 'Layer reminders at 90, 60 and 30 days.', 'Flag high-value names for dual approval before changes.']],
        ['Migration Testing: Proving the New Platform Before Cutover', 'Web Development', ['testing', 'migration', 'QA'], 'A rehearsal against real content and real integrations finds the problems that a feature checklist never will.', ['Compare record counts and samples between systems.', 'Exercise forms, checkout and scheduled jobs end to end.', 'Keep a rollback plan warm until confidence is complete.']],
        ['Choosing an SLA Your Support Desk Can Actually Meet', 'IT Support', ['SLA', 'support', 'service levels'], 'An unmeasured service level is an aspiration with a contract attached — commitments should follow staffing reality.', ['Define severity with your stakeholders, not for them.', 'Measure attainment from the ticket system both sides read.', 'Investigate breaches for causes, not excuses.']],
        ['Email Authentication for Serious Senders', 'Email & Collaboration', ['SPF', 'DKIM', 'deliverability'], 'Bulk senders live or die by authentication: aligned SPF and DKIM plus an enforced DMARC policy keep inboxes open.', ['Inventory every system that sends as your domain.', 'Publish tight SPF records and sign everything with DKIM.', 'Enforce DMARC gradually with aggregate-report review.']],
        ['Progressive Web Apps for African Markets', 'Mobile', ['PWA', 'mobile', 'offline'], 'Intermittent networks and data sensitivity make offline-capable, installable web apps a practical fit for many products.', ['Design the offline state before the online one.', 'Keep the app shell small on constrained connections.', 'Measure installs and retention, not just visits.']],
        ['NVMe, HTTP/3 and What Actually Speeds Up Your Site', 'Hosting', ['performance', 'hosting', 'HTTP/3'], 'Hosting marketing moves fast; user-perceived speed comes from a short list of measurable fundamentals.', ['Measure real-user performance on mid-range phones.', 'Fix image weight and render-blocking scripts first.', 'Re-test after every change instead of assuming.']],
        ['Data Protection Impact Assessments for Kenyan Businesses', 'Security', ['data protection', 'KDPA', 'compliance'], 'A DPIA is structured thinking on paper: what personal data you process, why, with what risk and which safeguards hold.', ['Map data flows before assessing anything.', 'Involve the people who actually operate the processes.', 'Record decisions so audits become retrieval, not research.']],
        ['Building a Content Strategy Around Sales Objections', 'Digital Growth', ['content', 'strategy', 'sales enablement'], 'The best editorial calendar is already written — in your sales calls, support tickets and the questions prospects repeat.', ['Mine call recordings for the questions buyers ask twice.', 'Map each objection to one decisive answer.', 'Measure assisted conversions, not vanity traffic.']],
        ['Observability for Small Teams', 'Cloud & Infrastructure', ['monitoring', 'observability', 'operations'], 'Small teams cannot watch everything — they need the few signals that turn a customer report into a located cause.', ['Start with the golden signals per critical service.', 'Make every page-worthy alert imply an action.', 'Link alerts to runbooks with diagnosis steps.']],
        ['Mobile Money Reconciliation Without Month-End Panic', 'Payments', ['mobile money', 'reconciliation', 'finance'], 'Daily matching between statements and your ledger keeps disputes small — and makes month-end a review, not an investigation.', ['Normalise gateway statements into one matching model.', 'Route unmatched items to owners with deadlines.', 'Approve manual adjustments with dual control.']],
        ['Twelve Questions Before You Hire a Web Agency', 'Consulting', ['procurement', 'agency', 'evaluation'], 'Better questions beat better pitches: evidence of past delivery usually reveals more than any capability deck.', ['Ask for a project with constraints like yours.', 'Check who will actually do the work day to day.', 'Agree how success will be measured before signing.']],
        ['Incident Response Tabletop Exercises in Ninety Minutes', 'Security', ['incident response', 'preparedness', 'exercise'], 'A focused tabletop builds muscle memory: who decides, who communicates and what evidence gets preserved under pressure.', ['Pick one realistic scenario and one severity.', 'Timebox decisions and observe who speaks first.', 'Write actions with owners before the room empties.']],
        ['Selling Internet Vouchers That Survive Peak Hour', 'ISP & Network', ['vouchers', 'ISP billing', 'hotspot'], 'Voucher billing fails at exactly the wrong moment if redemption, printing and redemption reporting were designed separately.', ['Generate codes with expiry and bandwidth profiles your cache can enforce.', 'Print scannable cards that survive photocopiers and rain.', 'Reconcile redeemed versus printed stock daily.']],
        ['Scaling PPPoE Access Without Dropping Sessions', 'ISP & Network', ['PPPoE', 'access servers', 'scaling'], 'Subscriber growth exposes concentrator limits long before the sales team notices — session churn is the early warning.', ['Track concurrent sessions against licensed throughput per NAS.', 'Tune keepalive and idle timeouts for your usage patterns.', 'Stage upgrades so re-authentication waves never align.']],
        ['Pricing Home Internet Packages for Kenyan Estates', 'ISP & Network', ['pricing', 'packages', 'Kenya'], 'Estate pricing is a blend of last-mile cost, shared uplink contention and the willingness-to-pay signals already in your churn data.', ['Cost per activated home before choosing a price point.', 'Offer symmetric entry tiers that reduce upgrade friction.', 'Review competitor promos on a fixed monthly cadence.']],
        ['MikroTik Queueing for Fair Bandwidth Sharing', 'ISP & Network', ['MikroTik', 'QoS', 'network'], 'A well-queued link keeps video calls alive during peak hour; an unqueued one turns one neighbour into everyone else’s outage.', ['Mark by subscriber, then queue — never by raw port alone.', 'Shape before you police so bursts do not trigger false drops.', 'Graph queue drops alongside customer complaints.']],
        ['Billing Cycles: Weekly Versus Monthly ISP Subscriptions', 'ISP & Network', ['billing cycles', 'ISP billing', 'churn'], 'The billing interval changes cash flow, support load and churn shape — pick it deliberately, not by habit.', ['Model days-of-service against collection costs per cycle.', 'Align voucher and M-Pesa reminder cadence with the cycle.', 'Measure involuntary churn from failed renewals separately.']],
        ['Hotspot Billing That Converts Walk-In Customers', 'ISP & Network', ['hotspot', 'billing', 'conversion'], 'A hotspot checkout with three taps converts; one with a manual approval step converts nobody standing in the sun.', ['Offer one-tap M-Pesa STK push with instant session start.', 'Keep captive portal weight under a second on 3G.', 'Time the first page load as a billing KPI.']],
        ['Network Monitoring for Small ISPs', 'ISP & Network', ['monitoring', 'NOC', 'operations'], 'Two engineers and forty pops need the ten alerts that predict outages — not four hundred that train people to ignore them.', ['Monitor uplink loss-of-signal before subscriber tickets arrive.', 'Correlate device reboots with power events at the same site.', 'Keep one dashboard the on-call engineer actually trusts.']],
        ['Reducing Churn With Proactive ISP Customer Portals', 'ISP & Network', ['customer portal', 'churn', 'self-service'], 'Most ISP churn is administrative: an unclear balance, a stuck upgrade, a bill nobody can explain on a phone call.', ['Show balance, expiry and usage on the first screen.', 'Let subscribers upgrade packages without opening a ticket.', 'Email expiry warnings before the session drops.']],
        ['Router Hardening: Securing the ISP Edge', 'ISP & Network', ['security', 'routers', 'hardening'], 'The edge router is both the most exposed and least monitored device in a growing ISP — hardening it is cheaper than an incident.', ['Change every default credential before the device reaches the pop.', 'Restrict management planes to a jump host on a dedicated VLAN.', 'Back up configurations off-device after every change window.']],
        ['From Order to Active: Automating ISP Onboarding', 'ISP & Network', ['automation', 'onboarding', 'provisioning'], 'Manual onboarding scales linearly with headcount; automated provisioning scales with the billing system you already run.', ['Trigger account creation from the paid-order webhook.', 'Pre-provision the PPPoE or hotspot profile in the same transaction.', 'Fail loudly into a queue humans review, never silently.']],
    ];

    /**
     * Attempt-indexed variation so retries genuinely differ.
     *
     * @var list<string>
     */
    private const ANGLES = [
        'In practice the organisations that handle this well start with a written boundary: what is in scope, who decides and how progress is reported. Everything else follows from that clarity.',
        'Teams that struggle usually skip the boring middle — documentation, rehearsal and ownership — and pay for it during the first real incident instead of a planned window.',
        'The work compounds: each documented decision makes the next one faster, and each rehearsed procedure removes a future 3 a.m. guess from someone’s calendar.',
    ];

    public function run(): void
    {
        $adminId = DB::table('users')->whereIn('role', ['admin', 'super_admin'])->value('id');
        $tradeName = \App\Support\SeoMetaResolver::safeBrandName();
        $now = now();
        $created = 0;
        $skipped = 0;
        $failed = 0;

        foreach (self::TOPICS as $i => [$title, $category, $tags, $intro, $checklist]) {
            $slug = Str::slug($title);

            if (BlogPost::query()->where('slug', $slug)->exists()) {
                $skipped++;

                continue;
            }

            $points = implode('', array_map(static fn (string $point): string => '<li>'.e($point).'</li>', $checklist));
            $post = null;
            $offset = 0;

            // Cycle 1: 0.99 gate + create. Later cycles: the 0.62 post-save
            // detector unpublished the draft, so regenerate with new variation.
            for ($cycle = 1; $cycle <= 4 && $post === null; $cycle++) {
                try {
                    $fresh = BlogGenerationGuard::generateUnique(
                        function (int $attempt) use ($title, $intro, $points, $tradeName, $offset): array {
                            $angle = self::ANGLES[($offset + $attempt - 1) % count(self::ANGLES)];

                            return [
                                'title' => $title,
                                'content' => '<p>'.e($intro).' This article explains the decisions involved and the practical checkpoints that keep the work predictable.</p>'
                                    .'<h2>Why it matters now</h2><p>Digital systems fail at the seams between tools, teams and assumptions. The cost of getting this right is a few hours of deliberate planning; the cost of getting it wrong shows up as downtime, disputes or silent data loss that surfaces weeks later.</p>'
                                    .'<h2>Practical checklist</h2><ul>'.$points.'</ul>'
                                    .'<h2>How '.$tradeName.' approaches it</h2><p>'.e($angle).'</p>'
                                    .'<h2>Make the next step explicit</h2><p>Write down the owner, the success measure and the review date before work begins. For any '.$tradeName.' engagement, scope, timing and final pricing are confirmed in a written proposal or order.</p>',
                            ];
                        },
                        null,
                        null,
                        5,
                    );
                } catch (BlogTooSimilarException $e) {
                    $this->command?->warn('Skipped (generation guard): '.$title.' — '.$e->getMessage());
                    $failed++;

                    break;
                }

                $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($fresh['content'])));
                $candidate = BlogPost::create([
                    'author_id' => $adminId,
                    'title' => $fresh['title'],
                    'slug' => $slug,
                    'excerpt' => Str::limit($intro, 195),
                    'content' => $fresh['content'],
                    'featured_image' => '/images/remitova-og.jpg',
                    'category' => $category,
                    'category_slug' => Str::slug($category),
                    'tags' => $tags,
                    'meta_title' => \App\Support\EditorialBlogMatrix::fitMetaTitle($title, $tradeName),
                    'meta_description' => Str::limit($intro.' Practical guidance from '.$tradeName.'.', 155, ''),
                    'meta_keywords' => strtolower(implode(', ', array_merge($tags, [$tradeName, $category]))),
                    'og_image' => '/images/remitova-og.jpg',
                    'is_published' => true,
                    'is_featured' => $i % 7 === 0,
                    'published_at' => $now->copy()->subDays(3 + $i * 3),
                    'views_count' => 0,
                    'reading_time_minutes' => max(1, (int) ceil(str_word_count($plain) / 180)),
                ]);

                if ($candidate->duplicateMatch === null) {
                    $post = $candidate;
                    $created++;

                    break;
                }

                // Blocked by the 0.62 detector: drop the draft, vary the copy, retry.
                $candidate->delete();
                $offset += 3;
            }
        }

        $this->command?->info(sprintf(
            'ServiceBlogPostsSeeder: created %d service articles (%d already present, %d failed guard).',
            $created,
            $skipped,
            $failed,
        ));
    }
}
