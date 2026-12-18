<?php

namespace Database\Seeders;

use App\Support\BlogContentSimilarity;
use App\Support\BlogDraftBatchException;
use App\Support\PublicPageCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Seeds 14 evergreen public pages and a resumable catalogue of published, topic-specific blog posts. */
final class PublicContentSeeder extends Seeder
{
    private const INSERT_CHUNK_SIZE = 250;

    public function run(): void
    {
        $now = now();
        foreach ($this->pages() as $sort => $page) {
            if (DB::table('site_pages')->where('slug', $page['slug'])->exists()) { continue; }
            DB::table('site_pages')->insert([
                'slug' => $page['slug'], 'title' => $page['title'], 'nav_label' => null,
                'summary' => $page['summary'], 'content' => $page['content'],
                'image_url' => '/og/cms/'.$page['slug'].'.svg',
                'seo_title' => $page['seo_title'], 'seo_description' => $page['seo_description'],
                'seo_keywords' => $page['seo_keywords'], 'seo_image_url' => '/og/cms/'.$page['slug'].'.svg',
                'category' => $page['category'], 'canonical_url' => null,
                'is_blog_post' => false, 'show_in_nav' => true, 'published' => true,
                'published_at' => $now, 'sort_order' => 100 + $sort,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // A CMS release adds one bounded post batch only. Repeated command runs resume by sequence;
        // generated posts are published with their topic-specific Open Graph artwork.
        $this->seedBlogBatch(PublicPageCatalog::BLOG_TARGET, PublicPageCatalog::BLOG_SEED_BATCH_SIZE);
    }

    /**
     * Insert one resumable batch of generated, published blog posts toward the target count.
     * The sequence space is a Cartesian product of topic, operating context, Kenyan location,
     * symptom and diagnostic method, so each generated candidate has a distinct brief and slug.
     *
     * @return array{before:int,after:int,created:int,published:int,sequence_from:int,sequence_to:int,target:int,duplicates_skipped:int,similarity_threshold:float}
     */
    public function seedBlogBatch(int $target = PublicPageCatalog::BLOG_TARGET, int $batchSize = PublicPageCatalog::BLOG_SEED_BATCH_SIZE): array
    {
        if ($target < 0 || $target > PublicPageCatalog::BLOG_TARGET) {
            throw new \InvalidArgumentException('The public blog target must be between zero and '.number_format(PublicPageCatalog::BLOG_TARGET).'.');
        }
        if ($batchSize < 1 || $batchSize > PublicPageCatalog::BLOG_SEED_MAX_BATCH_SIZE) {
            throw new \InvalidArgumentException('A blog seed batch must contain between 1 and '.number_format(PublicPageCatalog::BLOG_SEED_MAX_BATCH_SIZE).' posts.');
        }

        $before = (int) DB::table('site_pages')->where('is_blog_post', true)->count();
        $remaining = max(0, $target - $before);
        if ($remaining === 0) {
            return ['before' => $before, 'after' => $before, 'created' => 0, 'published' => 0, 'sequence_from' => 0, 'sequence_to' => 0, 'target' => $target, 'duplicates_skipped' => 0, 'similarity_threshold' => PublicPageCatalog::BLOG_SIMILARITY_THRESHOLD];
        }

        $topics = $this->topics();
        $scenarios = $this->scenarios();
        $locations = ['Nairobi', 'Mombasa', 'Kisumu', 'Nakuru', 'Eldoret', 'Thika', 'Machakos', 'Kakamega', 'Nyeri', 'Naivasha'];
        $conditions = $this->conditions();
        $methods = $this->methods();
        $firstCategory = array_key_first($conditions);
        $variantCapacity = count($topics) * count($scenarios) * count($locations)
            * count($conditions[$firstCategory]) * count($methods[$firstCategory]);
        $lastSequence = (int) (DB::table('site_pages')->max('generation_sequence') ?? 0);
        $sequenceFrom = max($before, $lastSequence) + 1;
        if ($sequenceFrom > $variantCapacity) {
            throw new BlogDraftBatchException('The configured blog target exceeds the distinct article-brief catalogue. Add reviewed topic variants before increasing the target.');
        }

        $attempted = min($remaining, $batchSize);
        $nowStamp = now()->format('Y-m-d H:i:s');
        $similarity = $this->recentBlogSimilarityIndex();
        $batch = [];
        $created = 0;
        $accepted = 0;
        $duplicatesSkipped = 0;
        $sequenceTo = $sequenceFrom - 1;
        for ($sequence = $sequenceFrom; $accepted < $attempted; $sequence++) {
            if ($sequence > $variantCapacity) {
                throw new BlogDraftBatchException('The distinct article-brief catalogue is exhausted before this batch can be filled. Add reviewed topic variants before retrying.');
            }

            $sequenceTo = $sequence;
            $post = $this->postForSequence($sequence, $topics, $scenarios, $locations, $conditions, $methods, $nowStamp);
            $signature = BlogContentSimilarity::fingerprint($post);
            if ($similarity->hasNearDuplicate($signature)) {
                $duplicatesSkipped++;
                continue;
            }
            $similarity->add($signature);
            $batch[] = $post;
            $accepted++;

            if (count($batch) >= self::INSERT_CHUNK_SIZE) {
                $created += DB::table('site_pages')->insertOrIgnore($batch);
                $batch = [];
            }
        }
        if ($batch !== []) { $created += DB::table('site_pages')->insertOrIgnore($batch); }

        if ($created !== $attempted) {
            throw new BlogDraftBatchException('The blog batch could not insert its full post count. No partial Admin batch was kept.');
        }
        $after = $before + $created;

        return [
            'before' => $before, 'after' => $after, 'created' => $created, 'published' => $created,
            'sequence_from' => $sequenceFrom, 'sequence_to' => $sequenceTo, 'target' => $target,
            'duplicates_skipped' => $duplicatesSkipped,
            'similarity_threshold' => PublicPageCatalog::BLOG_SIMILARITY_THRESHOLD,
        ];
    }

    /**
     * Build a bounded index from the newest blog rows by id. The generator appends posts
     * in sequence order, so the latest batch is the relevant historical window; chunked reads keep
     * article bodies out of one large PHP result set.
     */
    private function recentBlogSimilarityIndex(): BlogContentSimilarity
    {
        $index = new BlogContentSimilarity();
        $limit = PublicPageCatalog::BLOG_SIMILARITY_SCAN_LIMIT;
        $chunkSize = self::INSERT_CHUNK_SIZE;
        $offset = 0;

        while ($offset < $limit) {
            $rows = DB::table('site_pages')
                ->where('is_blog_post', true)
                ->orderByDesc('id')
                ->offset($offset)
                ->limit(min($chunkSize, $limit - $offset))
                ->get(['title', 'summary', 'content']);
            if ($rows->isEmpty()) { break; }

            foreach ($rows as $row) {
                $index->add(BlogContentSimilarity::fingerprint([
                    'title' => $row->title,
                    'summary' => $row->summary,
                    'content' => $row->content,
                ]));
            }
            $offset += $rows->count();
            if ($rows->count() < $chunkSize) { break; }
        }

        return $index;
    }

    /** Fourteen substantial public landing pages; the public blog index makes the fifteenth URL. */
    private function pages(): array
    {
        $pages = [
            ['kenya-hotspot-billing-guide', 'Kenya Hotspot Billing Guide', 'A practical overview of prepaid Wi-Fi, customer sessions, payments and support for Kenyan hotspot operators.', 'Hotspot & Wi-Fi', 'hotspot billing Kenya, prepaid Wi-Fi, M-Pesa internet payments, ISP operations', 'Plan hotspot access around clear packages, reliable authentication and transparent customer support. This guide covers the operational basics for neighbourhood networks, venues and small internet service providers.', 'Start with a simple service map: where customers connect, how they authenticate, which package they buy and how a successful payment becomes an active session. Keep payment references and session records traceable, publish clear prices, and test the customer journey on a real phone before launch.'],
            ['mikrotik-router-setup', 'MikroTik Router Setup for Small ISPs', 'Safe first steps for RouterOS configuration, backups, address plans, firewall policy and service testing.', 'Routers & MikroTik', 'MikroTik setup Kenya, RouterOS configuration, firewall, DHCP, router backup', 'A reliable MikroTik deployment starts with a documented baseline, a recoverable backup and a clear plan for addressing, routing, access control and monitoring.', 'Before changing a production router, export and save its configuration, confirm out-of-band access and record the current routes, interface roles, DHCP pools, firewall rules and DNS settings. Apply one change at a time, verify from a test client and keep a rollback path.'],
            ['diagnose-internet-outages', 'How to Diagnose an Internet Outage', 'A layer-by-layer workflow for separating Wi-Fi, router, DNS, access, fibre and upstream faults.', 'Troubleshooting', 'internet outage diagnosis, packet loss, DNS troubleshooting, Kenya ISP support', 'A calm outage investigation separates symptoms from causes: record who is affected, when it began, what changed and which network layer first fails.', 'Compare a wired test with Wi-Fi, then check local addressing, the default gateway, DNS resolution and an external destination. Capture timestamps and error messages, compare more than one customer location, and avoid a factory reset until evidence and a backup are safe.'],
            ['routing-fundamentals', 'Routing Fundamentals for Internet Operators', 'Understand next hops, route selection, return paths and basic routing checks for growing networks.', 'Routing & Networks', 'IP routing, default route, next hop, route selection, ISP networking Kenya', 'Routing determines where packets travel next. A correct route must match the destination, use a reachable next hop and have a viable return path.', 'Read the forwarding table before editing it. Confirm the selected prefix, next hop, outgoing interface and preference, then test the forward and return directions. Use a controlled test destination and compare the result from the router and a customer device.'],
            ['wifi-interference-guide', 'Wi-Fi Interference and Coverage Guide', 'Improve Wi-Fi reliability by measuring signal, airtime, channel use, placement and client density.', 'Routers & Wi-Fi', 'Wi-Fi interference Kenya, channel planning, access point placement, wireless coverage', 'A strong Wi-Fi design balances signal quality, airtime and client capacity rather than simply increasing transmit power.', 'Measure coverage at the places customers actually use the service. Check channel occupancy, channel width, signal-to-noise ratio, access-point placement and wired backhaul health; adjust one radio setting at a time and repeat the same measurement.'],
            ['mpesa-reconciliation-for-isps', 'M-Pesa Payment Reconciliation for ISPs', 'Match payment references to customer accounts and access sessions while keeping a clear audit trail.', 'ISP Operations', 'M-Pesa reconciliation, ISP billing Kenya, payment reference, hotspot session', 'Payment and access records should be easy to reconcile without exposing unnecessary customer information.', 'Compare the provider transaction reference, amount, time and service account with the billing record and resulting access session. Treat callbacks as repeatable events, identify unmatched payments for review, and never ask customers to share a PIN or one-time code.'],
            ['isp-uptime-checklist', 'ISP Uptime and Resilience Checklist', 'Build a lightweight routine for power, links, routing, DNS, authentication, payments and customer updates.', 'ISP Operations', 'ISP uptime Kenya, network resilience, monitoring checklist, outage communications', 'A useful uptime routine tests dependencies from the customer edge to upstream services and records what was observed.', 'Monitor power, link state, packet loss, latency, DNS, authentication and payment status separately. Define who receives an alert, how to confirm impact, how to communicate an update and how to review the incident after recovery.'],
            ['captive-portal-guide', 'Captive Portal Design and Troubleshooting', 'Understand the redirect, customer sign-in, payment and access steps in a hotspot portal flow.', 'Hotspot & Wi-Fi', 'captive portal Kenya, hotspot login, Wi-Fi payment, client session troubleshooting', 'A captive portal is a sequence of network and application steps: the client joins Wi-Fi, receives an address, reaches the portal and completes authentication or payment.', 'Test with a fresh client session and record each transition. Check DHCP, DNS interception, HTTPS behaviour, voucher or payment status, session authorization and the return redirect. Keep a separate test device so production customers are not disrupted.'],
            ['vlan-segmentation', 'VLAN Segmentation for Growing Networks', 'Separate management, customer, guest and backhaul traffic with an explicit VLAN plan.', 'Routing & Networks', 'VLAN segmentation, managed switches, ISP network design, guest isolation', 'VLANs are useful when their purpose, tag handling and permitted paths are documented end to end.', 'Write down the VLAN ID, subnet, gateway, tagged trunks, untagged access ports and allowed services for every segment. Validate switch and router configuration together, then test isolation and required reachability from representative clients.'],
            ['fiber-link-troubleshooting', 'Fibre Link Troubleshooting Basics', 'Check optical levels, patching, interface counters and upstream reachability before replacing equipment.', 'Troubleshooting', 'fibre internet troubleshooting Kenya, optical link, interface counters, packet loss', 'A fibre link light only confirms a limited part of the path. Service health also depends on optical quality, Ethernet negotiation, addressing and upstream routing.', 'Inspect both ends of the patch path, record optical readings where available, review interface errors and compare a local gateway test with a routed test. Follow provider safety procedures and do not look into a live fibre connector.'],
            ['pppoe-vs-hotspot', 'PPPoE vs Hotspot Access for ISPs', 'Compare per-subscriber sessions, shared venues, authentication, support and operational trade-offs.', 'ISP Operations', 'PPPoE vs hotspot, ISP access methods, subscriber authentication Kenya', 'PPPoE and hotspot access solve different operational needs; selection depends on client devices, venue layout, session management and support model.', 'Map how customers connect, how credentials are issued, how sessions are limited and how support staff revoke or restore access. Pilot the chosen method with a small group and document the customer recovery process before wider rollout.'],
            ['network-monitoring-basics', 'Network Monitoring Basics for Small ISPs', 'Choose useful checks for availability, latency, packet loss, interface health and customer-impacting services.', 'ISP Operations', 'network monitoring Kenya, latency, packet loss, router health, ISP operations', 'Monitoring is most useful when each check has an owner, an expected range and a clear action when it fails.', 'Start with a small set of independent signals: router reachability, upstream latency, loss, interface errors, DNS, authentication and payment processing. Keep timestamps aligned, avoid alert floods and review false positives after each incident.'],
            ['quality-of-service-for-small-isps', 'Quality of Service for Small ISPs', 'Plan fair bandwidth policies by understanding bottlenecks, package limits, queues and customer experience.', 'Routing & Networks', 'quality of service ISP, bandwidth management Kenya, queue policy, hotspot billing', 'Quality-of-service rules cannot create capacity; they help allocate a measured bottleneck predictably between competing uses.', 'Measure the actual constrained link, define the service policy in plain language and test under load. Compare queue counters and customer experience, preserve management traffic, and avoid stacking overlapping limits that are hard to explain.'],
            ['router-backup-and-recovery', 'Router Backup and Recovery Planning', 'Keep encrypted configuration backups, tested restore procedures and a safe change log for network devices.', 'Routers & MikroTik', 'router backup, MikroTik recovery, configuration export, change management', 'A backup only helps if it is current, protected and restorable on the intended device and software version.', 'Export a configuration before and after significant changes, store it with restricted access, label the device and version, and test recovery on a spare or maintenance window. Never publish secrets from a router export.'],
        ];
        return array_map(static function (array $row): array {
            [$slug, $title, $summary, $category, $keywords, $lead, $body] = $row;
            return [
                'slug' => $slug, 'title' => $title, 'summary' => $summary, 'category' => $category,
                'seo_title' => Str::limit($title.' | RemitOva.co.ke', 200, ''), 'seo_description' => Str::limit($summary, 158, ''),
                'seo_keywords' => $keywords,
                'content' => '<p>'.e($lead).'</p><h2>Practical workflow</h2><p>'.e($body).'</p><h2>Keep changes safe</h2><p>Record the current state, make one controlled change at a time, validate from the customer side and keep a rollback option. Protect customer data and credentials, and escalate physical or upstream faults to the responsible provider.</p><p>RemitOva.co.ke helps Kenyan hotspot and WLAN operators manage billing, customer access and day-to-day network operations.</p>',
            ];
        }, $pages);
    }

    /** One hundred focused subjects are combined with eleven service settings and ten Kenyan towns. */
    private function topics(): array
    {
        $sets = [
            'Routers & MikroTik' => [
                'MikroTik RouterOS safe upgrade planning', 'RouterOS firewall rule ordering', 'MikroTik DHCP lease conflict checks', 'RB750Gr3 CPU and connection tracking review', 'hAP ax² access-point placement and tuning', 'RB4011 routing and VLAN design', 'CCR2004 edge-router capacity checks', 'RouterOS backup exports before configuration changes', 'MikroTik NAT and hairpin access troubleshooting', 'RouterOS bridge loop prevention', 'MikroTik PPPoE profile and session limits', 'Router management-plane hardening', 'RouterOS DNS cache diagnosis', 'MikroTik queue tree validation', 'Wireless access-point channel planning', 'RouterOS interface error-counter checks', 'MikroTik hotspot session troubleshooting', 'Router failover health checks', 'VLAN-aware bridge filtering', 'Router configuration drift control',
            ],
            'Troubleshooting' => [
                'Diagnosing intermittent internet drops', 'Investigating high packet loss', 'Troubleshooting slow upload speeds', 'Finding DNS resolution failures', 'Fixing a captive portal redirect loop', 'Checking payment completed but access not active', 'Diagnosing Wi-Fi connected with no internet', 'Troubleshooting a fibre link that is up but unusable', 'Investigating high evening latency', 'Choosing safe power-cycle and protocol tests', 'Reading traceroute results without guesswork', 'Detecting an MTU black-hole symptom', 'Checking an unreachable subscriber gateway', 'Diagnosing DHCP success with no default route', 'Investigating one website failing while others work', 'Comparing speed-test results fairly', 'Finding time and certificate errors', 'Troubleshooting RADIUS authentication timeouts', 'Collecting evidence for an upstream outage', 'Narrowing an internet fault by network layer',
            ],
            'Routing & Networks' => [
                'Default route and gateway reachability checks', 'Static route review for small networks', 'Policy routing for multi-WAN links', 'BGP prefix-filter hygiene for edge routers', 'Return-path troubleshooting for asymmetric routing', 'Route preference and administrative distance checks', 'Subnet planning for customer networks', 'IPv4 and IPv6 dual-stack readiness', 'NAT boundaries and routed public addresses', 'VLAN trunk and access-port verification', 'Failover route testing without customer disruption', 'Route summarization for a growing ISP', 'Next-hop resolution across a point-to-point link', 'Firewall state and route interaction checks', 'Loop prevention for redundant layer-two paths', 'Management network isolation and routing', 'Static route documentation for field teams', 'Path MTU checks across routed links', 'Private address overlap detection', 'Routing change review and rollback planning',
            ],
            'Routers & Wi-Fi' => [
                'Choosing 2.4 GHz or 5 GHz for a hotspot', 'Wi-Fi channel width selection in a busy area', 'Measuring signal-to-noise ratio at customer locations', 'Finding co-channel interference in shared buildings', 'Access-point placement for long corridors', 'Roaming behaviour between access points', 'Guest Wi-Fi client isolation checks', 'Wi-Fi airtime fairness under peak load', 'Testing a wireless backhaul before adding users', 'PoE voltage and access-point reboot diagnosis', 'CPE alignment and line-of-sight checks', 'Separating weak signal from upstream congestion', 'Selecting a safe transmit-power baseline', 'Testing Wi-Fi performance with a wired control', 'Handling sticky clients during roaming', 'Reducing hidden-node problems on outdoor links', 'Checking wireless retries and frame loss', 'Planning access-point density for a venue', 'Securing guest and staff wireless networks', 'Making hotspot coverage maps from field tests',
            ],
            'ISP Operations' => [
                'M-Pesa payment reference reconciliation for ISPs', 'Customer session records and support hand-off', 'Outage communication for neighbourhood networks', 'Simple change-management notes for field engineers', 'Service-package wording customers can understand', 'Reducing repeat support calls with a fault checklist', 'Prepaid hotspot access and session expiry checks', 'Managing router credentials across a small team', 'Field visit notes that help the next technician', 'Monthly capacity review for a growing ISP', 'Handling duplicate payment notifications safely', 'Protecting customer data in support workflows', 'Building an ISP escalation path for upstream faults', 'Keeping a service inventory for routers and links', 'Testing a new customer onboarding journey', 'Reviewing payment-to-access activation delays', 'Planning maintenance windows for busy venues', 'Separating billing faults from network faults', 'Using incident timelines to prevent repeat outages', 'Scaling hotspot support without losing audit trails',
            ],
        ];
        $topics = [];
        foreach ($sets as $category => $titles) {
            foreach ($titles as $title) {
                $topics[] = [
                    'category' => $category,
                    'title' => $title,
                    'keyword' => $title,
                    'focus' => $this->focusFor($category),
                    'checks' => $this->checksFor($category),
                    'safe' => $this->safeFor($category),
                ];
            }
        }
        return $topics;
    }

    /** @return list<array{label:string,detail:string}> */
    private function scenarios(): array
    {
        return [
            ['label' => 'a prepaid neighbourhood hotspot', 'detail' => 'customers connect through a shared access network and may arrive in short, busy-hour bursts'],
            ['label' => 'a mixed wired and wireless office', 'detail' => 'wired and Wi-Fi clients provide useful comparison points for the same service'],
            ['label' => 'a school during busy lesson periods', 'detail' => 'demand can change sharply when classes start, end or use online learning tools'],
            ['label' => 'guest Wi-Fi at a lodging venue', 'detail' => 'guest devices are transient and should remain separated from staff and management traffic'],
            ['label' => 'a rural wireless backhaul', 'detail' => 'radio alignment, power and line-of-sight checks may sit alongside routed-path tests'],
            ['label' => 'a busy market-centre network', 'detail' => 'client density and evening demand can differ from a quiet-period baseline'],
            ['label' => 'a multi-site shop', 'detail' => 'a working branch can act as a control for a branch reporting a fault'],
            ['label' => 'a community ISP operations team', 'detail' => 'a small team benefits from repeatable checks and clear hand-offs between shifts'],
            ['label' => 'a local ISP with dual upstream links', 'detail' => 'the chosen path and return path may change during failover or policy routing'],
            ['label' => 'a shared residential building network', 'detail' => 'the affected floor, access point and shared uplink should be checked separately'],
            ['label' => 'a growing business guest network', 'detail' => 'guest access should be tested without weakening staff or management controls'],
        ];
    }

    /** Ten symptom briefs per topic family keep the generated article queue specific and reviewable. */
    private function conditions(): array
    {
        return [
            'Routers & MikroTik' => [
                ['label' => 'after a RouterOS upgrade', 'detail' => 'compare the active version, release notes and configuration behaviour before assuming the upgrade caused the fault'],
                ['label' => 'after a firewall rule change', 'detail' => 'check rule order, match counters and the intended source and destination before altering policy'],
                ['label' => 'with DHCP pool pressure', 'detail' => 'compare the available address pool with active leases and the expected client population'],
                ['label' => 'with rising CPU or connection tracking', 'detail' => 'record resource and connection counts over time and compare them with normal busy-hour values'],
                ['label' => 'when tagged VLAN traffic is missing', 'detail' => 'trace the VLAN tag from the access port through every trunk to the router interface'],
                ['label' => 'with unexpected DNS cache results', 'detail' => 'compare a client query, the router resolver and an approved external resolver without exposing private data'],
                ['label' => 'when queues miss the intended clients', 'detail' => 'verify address lists, packet marks, queue order and the actual constrained interface'],
                ['label' => 'after a management access change', 'detail' => 'confirm the management path remains restricted and that a separate recovery route still works'],
                ['label' => 'during WAN failover flaps', 'detail' => 'compare health-check reachability, route preference and link events before changing thresholds'],
                ['label' => 'when configuration exports differ', 'detail' => 'review a protected before-and-after export and identify the smallest relevant change'],
            ],
            'Troubleshooting' => [
                ['label' => 'during intermittent internet drops', 'detail' => 'record the exact start and recovery times and whether more than one client loses service'],
                ['label' => 'with high packet loss', 'detail' => 'compare loss at the local gateway, the next routed hop and an external destination'],
                ['label' => 'when upload speed is low', 'detail' => 'compare a wired control, upload direction, queue counters and the measured bottleneck'],
                ['label' => 'when DNS lookups fail', 'detail' => 'test name resolution separately from direct IP reachability and check the configured resolver'],
                ['label' => 'with a captive portal redirect loop', 'detail' => 'follow address assignment, DNS, redirect, authentication and return navigation in order'],
                ['label' => 'when payment completes but access stays inactive', 'detail' => 'match the payment reference to the account, callback result and resulting authorized session'],
                ['label' => 'when Wi-Fi connects but internet does not', 'detail' => 'check client address, gateway, DNS and upstream routing before changing radio settings'],
                ['label' => 'when fibre is up but service is unusable', 'detail' => 'review optical readings, Ethernet errors, addressing and routed reachability as separate layers'],
                ['label' => 'during high evening latency', 'detail' => 'compare quiet and busy periods using the same destination, test method and client location'],
                ['label' => 'when one application fails', 'detail' => 'compare the application hostname, DNS answer, transport path and another known-good service'],
            ],
            'Routing & Networks' => [
                ['label' => 'when a destination has no matching route', 'detail' => 'identify the most-specific prefix expected to match and confirm it is installed in the forwarding table'],
                ['label' => 'when the next hop is unreachable', 'detail' => 'verify the directly connected path and neighbour resolution before changing route preference'],
                ['label' => 'with an asymmetric return path', 'detail' => 'trace both directions and compare source address, firewall state and route selection'],
                ['label' => 'when policy routing chooses the wrong WAN', 'detail' => 'inspect routing marks, rule order, source scope and the active route for a controlled test'],
                ['label' => 'during a failed-link failover', 'detail' => 'check the health probe, route withdrawal and recovery condition without disrupting customers'],
                ['label' => 'when a BGP prefix filter rejects a route', 'detail' => 'review the advertised prefix, permitted range and peer policy against the intended routing plan'],
                ['label' => 'with overlapping customer subnets', 'detail' => 'compare address plans at both sites and identify the exact overlapping prefix'],
                ['label' => 'with partial IPv6 reachability', 'detail' => 'test address assignment, default route, DNS records and the return path independently'],
                ['label' => 'with a path MTU black hole', 'detail' => 'compare small and large packets and confirm where fragmentation or filtering changes the result'],
                ['label' => 'after a VLAN or route change', 'detail' => 'validate tag handling, gateway reachability and permitted return traffic end to end'],
            ],
            'Routers & Wi-Fi' => [
                ['label' => 'with co-channel interference', 'detail' => 'measure channel occupancy and retries at the client location before changing radio power'],
                ['label' => 'when clients stay on a distant access point', 'detail' => 'compare signal levels and roaming behaviour as a client moves through the coverage area'],
                ['label' => 'with weak signal at the coverage edge', 'detail' => 'record signal-to-noise ratio and obstructions where the customer actually uses the service'],
                ['label' => 'when an access point is overloaded', 'detail' => 'compare associated clients, airtime use, retries and wired backhaul capacity'],
                ['label' => 'with high wireless retry rates', 'detail' => 'check channel conditions, client signal, interference and access-point counters together'],
                ['label' => 'on an outdoor link with hidden nodes', 'detail' => 'compare line of sight, channel use and retransmissions at both radio endpoints'],
                ['label' => 'when wireless backhaul is congested', 'detail' => 'measure the backhaul separately from the customer access radio and wired uplink'],
                ['label' => 'after repeated PoE-powered reboots', 'detail' => 'check the approved power budget, cable path and switch or injector event log'],
                ['label' => 'with a channel-width mismatch', 'detail' => 'compare configured and observed channel width, neighbouring use and client capability'],
                ['label' => 'when guest devices can reach staff systems', 'detail' => 'test client isolation and permitted routes from representative guest and staff devices'],
            ],
            'ISP Operations' => [
                ['label' => 'when a payment reference does not match', 'detail' => 'compare the provider reference, amount, timestamp and service account without requesting a PIN'],
                ['label' => 'after a repeated payment callback', 'detail' => 'confirm duplicate notifications are handled idempotently and do not grant duplicate access'],
                ['label' => 'when access activation is delayed', 'detail' => 'trace payment, account mapping, authorization and router session timestamps in order'],
                ['label' => 'during a customer-visible outage', 'detail' => 'separate confirmed impact from suspected cause and keep customer updates time-stamped'],
                ['label' => 'near the busy-hour capacity limit', 'detail' => 'compare link utilization, queue counters and customer symptoms over the same interval'],
                ['label' => 'when credentials are shared across a team', 'detail' => 'review role separation and rotate access through the approved credential process'],
                ['label' => 'when support cases repeat', 'detail' => 'compare prior ticket notes, affected service and the last verified recovery step'],
                ['label' => 'during a field-team hand-off', 'detail' => 'record device identity, time, tests, changed values and the next safe action'],
                ['label' => 'during a new-customer onboarding test', 'detail' => 'walk a test account through package selection, payment, authentication and access expiry'],
                ['label' => 'before a planned maintenance window', 'detail' => 'identify the affected services, rollback owner, customer notice and verification checks'],
            ],
        ];
    }

    /** Ten safe diagnostic paths per topic family add meaningful variation without inventing local facts. */
    private function methods(): array
    {
        return [
            'Routers & MikroTik' => [
                ['label' => 'a read-only baseline', 'detail' => 'capture version, interface state, resource use and relevant logs before making a change'],
                ['label' => 'a protected config comparison', 'detail' => 'compare protected before-and-after exports and never publish credentials from a router backup'],
                ['label' => 'interface-counter checks', 'detail' => 'compare error, discard and traffic counters on the relevant physical and logical interfaces'],
                ['label' => 'one-client path tracing', 'detail' => 'follow one test client through address assignment, VLAN, firewall, NAT and route selection'],
                ['label' => 'a route-table review', 'detail' => 'confirm the selected prefix, next hop, outgoing interface and route preference'],
                ['label' => 'firewall counter analysis', 'detail' => 'inspect ordered rules and counters, then confirm the narrowest matching policy'],
                ['label' => 'a controlled maintenance test', 'detail' => 'test one reversible adjustment on a low-impact path before changing a shared router'],
                ['label' => 'a documented rollback check', 'detail' => 'save the prior value, confirm recovery access and state the exact rollback step'],
                ['label' => 'post-change monitoring', 'detail' => 'repeat the same client-side test and watch counters and logs for a defined interval'],
                ['label' => 'a vendor-documentation check', 'detail' => 'confirm command syntax and version-specific behaviour in the applicable RouterOS documentation'],
            ],
            'Troubleshooting' => [
                ['label' => 'layer-by-layer isolation', 'detail' => 'test client address, gateway, DNS, routed IP reachability and the failing application separately'],
                ['label' => 'a wired control test', 'detail' => 'compare a wired client with Wi-Fi using the same destination and time window'],
                ['label' => 'a known-good comparison', 'detail' => 'compare an affected client with a known-good client on the same service path'],
                ['label' => 'timestamp correlation', 'detail' => 'align client symptoms with router, access, payment and upstream event timestamps'],
                ['label' => 'DNS-versus-IP testing', 'detail' => 'compare name resolution with direct IP reachability and note any certificate or host-name dependency'],
                ['label' => 'gateway and upstream testing', 'detail' => 'test the local gateway, next hop and external destination without changing several variables'],
                ['label' => 'a fresh test-client reproduction', 'detail' => 'reproduce the issue on a controlled device and record each visible step and message'],
                ['label' => 'a route and return-path trace', 'detail' => 'check forward and return paths, source address and stateful firewall handling'],
                ['label' => 'evidence-first escalation', 'detail' => 'send the upstream provider timestamps, affected scope and repeatable test results'],
                ['label' => 'a same-test post-fix check', 'detail' => 'repeat the original test after one controlled change and confirm recovery from the customer side'],
            ],
            'Routing & Networks' => [
                ['label' => 'a destination lookup', 'detail' => 'look up the exact destination and record the selected prefix and next hop'],
                ['label' => 'a next-hop reachability test', 'detail' => 'verify the next hop on its directly connected segment before adjusting a route'],
                ['label' => 'a bidirectional path trace', 'detail' => 'trace forward and return directions and compare source address and policy'],
                ['label' => 'a routing-policy audit', 'detail' => 'review rule order, marks, administrative distance and intended source scope'],
                ['label' => 'a failover simulation', 'detail' => 'test the backup route in a controlled window and document the recovery condition'],
                ['label' => 'a prefix-filter review', 'detail' => 'compare the exact advertised prefix and allowed range with the peer policy'],
                ['label' => 'an address-plan comparison', 'detail' => 'compare subnet records at both ends and check for overlapping private ranges'],
                ['label' => 'a dual-stack control test', 'detail' => 'run equivalent IPv4 and IPv6 checks for addressing, DNS, routing and return reachability'],
                ['label' => 'a packet-size comparison', 'detail' => 'repeat a controlled test with increasing packet sizes and record where delivery changes'],
                ['label' => 'a VLAN-to-gateway trace', 'detail' => 'follow the tag across trunks and confirm the intended gateway and return route'],
            ],
            'Routers & Wi-Fi' => [
                ['label' => 'a point-of-use radio survey', 'detail' => 'record channel, width, signal, noise and retries where the client experiences the fault'],
                ['label' => 'a wired-versus-wireless baseline', 'detail' => 'compare latency and throughput over wired and wireless paths to separate radio from uplink issues'],
                ['label' => 'a channel-occupancy check', 'detail' => 'measure neighbouring channel use and compare it with client retry rates'],
                ['label' => 'a client-roaming walk test', 'detail' => 'repeat the same client movement and record the access point and signal at each point'],
                ['label' => 'an airtime and client-count review', 'detail' => 'compare airtime, client count and retransmissions during quiet and busy periods'],
                ['label' => 'an endpoint alignment check', 'detail' => 'verify line of sight, mounting and alignment at both ends using approved procedures'],
                ['label' => 'a single-radio-variable test', 'detail' => 'change one documented radio setting and repeat the same coverage measurement'],
                ['label' => 'a power-path check', 'detail' => 'verify the approved PoE source, cable path and event log before replacing equipment'],
                ['label' => 'a backhaul-only measurement', 'detail' => 'test the wireless backhaul independently from the customer access network'],
                ['label' => 'a guest-isolation test', 'detail' => 'test only approved reachability from guest and staff clients and record unexpected access'],
            ],
            'ISP Operations' => [
                ['label' => 'a payment-to-session trace', 'detail' => 'match a provider reference to the service account and resulting session without exposing customer secrets'],
                ['label' => 'an idempotency check', 'detail' => 'verify repeated events leave one correct payment and access outcome'],
                ['label' => 'a timestamped support timeline', 'detail' => 'record customer report, system event, test result, change and recovery times'],
                ['label' => 'an impact-first outage check', 'detail' => 'confirm affected services and customer scope before communicating a suspected cause'],
                ['label' => 'a link-capacity review', 'detail' => 'compare utilization, queue counters and user symptoms over a consistent time interval'],
                ['label' => 'a least-privilege review', 'detail' => 'check who needs access, remove shared credentials and use approved role-based accounts'],
                ['label' => 'a prior-ticket comparison', 'detail' => 'compare symptoms and the last verified fix while avoiding unnecessary customer data'],
                ['label' => 'a field hand-off checklist', 'detail' => 'record device, port, time, test result, changed value and named next owner'],
                ['label' => 'an end-to-end test account', 'detail' => 'use a test account to verify package, payment sandbox or approved test payment, access and expiry'],
                ['label' => 'a rollback-ready maintenance plan', 'detail' => 'document affected services, notice, change owner, rollback and customer-side verification'],
            ],
        ];
    }

    /** Build one deterministic, topic-specific post from its mixed-radix sequence. */
    private function postForSequence(int $sequence, array $topics, array $scenarios, array $locations, array $conditions, array $methods, string $nowStamp): array
    {
        $offset = $sequence - 1;
        $methodList = $methods[array_key_first($methods)];
        $conditionList = $conditions[array_key_first($conditions)];
        $methodIndex = $offset % count($methodList);
        $offset = intdiv($offset, count($methodList));
        $conditionIndex = $offset % count($conditionList);
        $offset = intdiv($offset, count($conditionList));
        $locationIndex = $offset % count($locations);
        $offset = intdiv($offset, count($locations));
        $scenarioIndex = $offset % count($scenarios);
        $offset = intdiv($offset, count($scenarios));
        $topicIndex = $offset % count($topics);

        $topic = $topics[$topicIndex];
        $scenario = $scenarios[$scenarioIndex];
        $location = $locations[$locationIndex];
        $condition = $conditions[$topic['category']][$conditionIndex];
        $method = $methods[$topic['category']][$methodIndex];
        $title = $topic['title'].' for '.Str::limit($scenario['label'], 24, '').' in '.$location.': '
            .Str::limit($condition['label'], 32, '').' — '.Str::limit($method['label'], 22, '');
        $slugBase = trim(substr(Str::slug($title), 0, 108), '-');
        $slug = $slugBase.'-g'.base_convert((string)$sequence, 10, 36);
        $summary = Str::limit(
            $topic['title'].' for '.$scenario['label'].' in '.$location.', Kenya: '.$condition['detail'].'. '.$topic['focus'].' '.$method['detail'].'.',
            480,
            '',
        );
        $keywords = implode(', ', array_unique([
            $topic['keyword'], $condition['label'], $method['label'], $scenario['label'], $location,
            $topic['category'], 'Kenya internet', 'router troubleshooting', 'RemitOva.co.ke',
        ]));
        $image = '/og/cms/'.$slug.'.svg';
        $checks = array_merge($topic['checks'], [$condition['detail'], $method['detail']]);
        $checkMarkup = array_map(static fn (string $step): string => '<li>'.e($step).'</li>', $checks);
        $content = '<p>'.e($topic['title'].' ('.$topic['category'].') for '.$scenario['label'].' in '.$location.', Kenya. '.$topic['focus']).'</p>'
            .'<h2>Identify the symptom</h2><p>'.e($condition['detail'].'. '.$scenario['detail'].'.').'</p>'
            .'<h2>Work through these checks</h2><ol>'.implode('', $checkMarkup).'</ol>'
            .'<h2>Apply a controlled fix</h2><p>'.e($topic['safe'].' '.$method['detail'].'. Change one variable at a time, retain a rollback path and repeat the same client-side test before and after the change.').'</p>'
            .'<h2>Record useful evidence</h2><p>'.e('Capture timestamps, affected scope, device and interface identifiers, test destinations and the observed result. The place name is an example service-area label, not a claim about network conditions across '.$location.'. Do not include passwords, payment PINs or unnecessary personal information in a ticket.').'</p>'
            .'<p>'.e('RemitOva.co.ke shares practical network guidance. Verify commands and device-specific behaviour against the operator\'s topology and current vendor documentation before applying changes.').'</p>';

        return [
            'slug' => $slug, 'title' => Str::limit($title, 180, ''), 'nav_label' => null,
            'summary' => $summary, 'content' => $content,
            'image_url' => $image, 'seo_title' => Str::limit($title.' | RemitOva.co.ke', 200, ''),
            'seo_description' => Str::limit($summary.' Practical checks for Kenyan network operators.', 158, ''),
            'seo_keywords' => Str::limit($keywords, 590, ''), 'seo_image_url' => $image,
            'category' => $topic['category'], 'canonical_url' => null,
            'is_blog_post' => true, 'show_in_nav' => false, 'published' => true,
            'editorial_reviewed' => false, 'editorial_reviewed_by' => null, 'editorial_reviewed_at' => null,
            'published_at' => $nowStamp, 'sort_order' => 0, 'generation_sequence' => $sequence,
            'created_at' => $nowStamp, 'updated_at' => $nowStamp,
        ];
    }

    private function focusFor(string $category): string
    {
        return match ($category) {
            'Routers & MikroTik' => 'Use RouterOS logs, interface counters and the active configuration to locate the failing component before changing a production router.',
            'Troubleshooting' => 'Separate local Wi-Fi, address assignment, gateway, DNS, routing and upstream reachability with repeatable tests from an affected and a known-good client.',
            'Routing & Networks' => 'Check the selected prefix, next hop, outgoing interface, policy, firewall path and return route from both sides of the connection.',
            'Routers & Wi-Fi' => 'Measure the radio path and airtime at the point of use, and compare wireless results with a wired baseline before changing channel or power settings.',
            default => 'Keep payment, authentication, customer-support and network evidence distinct so the team can identify the responsible system without exposing sensitive data.',
        };
    }

    private function checksFor(string $category): array
    {
        return match ($category) {
            'Routers & MikroTik' => [
                'Save a configuration export and confirm administrator access before any change.',
                'Check the relevant RouterOS log entries, interface status, error counters and resource use.',
                'Trace the client path through address assignment, bridge or VLAN, firewall, NAT and route selection.',
                'Test from one controlled client, then confirm the intended rule or service works without widening access.',
            ],
            'Troubleshooting' => [
                'Write down the start time, affected customer group, error message and whether the fault is continuous or intermittent.',
                'Compare Wi-Fi with a wired test and verify client address, gateway and DNS separately.',
                'Test the local gateway, a known external IP address, name resolution and the application that failed.',
                'Compare another location or upstream path and collect timestamps before escalating the fault.',
            ],
            'Routing & Networks' => [
                'Inspect the forwarding table for the most specific matching destination and the selected next hop.',
                'Confirm the next hop is reachable on the expected interface and check route preference or policy rules.',
                'Test the forward path, return path, firewall state and source address from the relevant network segment.',
                'Make a controlled test with a rollback plan and verify the same route from a customer-side vantage point.',
            ],
            'Routers & Wi-Fi' => [
                'Record signal level, signal-to-noise ratio, channel, channel width, retries and client count at the affected location.',
                'Check access-point power, wired backhaul, channel occupancy and physical obstructions.',
                'Run a wired speed and latency baseline, then repeat the test near and far from the access point.',
                'Change one radio variable at a time and re-check coverage, airtime and client roaming behaviour.',
            ],
            default => [
                'Match the event timestamp, service reference and customer account without requesting a PIN or password.',
                'Check the payment or authentication record, resulting session state and router-side evidence independently.',
                'Use an idempotent review path for repeated notifications and record any unmatched event for follow-up.',
                'Give the customer a plain-language status and route unresolved provider or network faults to the right owner.',
            ],
        };
    }

    private function safeFor(string $category): string
    {
        return match ($category) {
            'Routers & MikroTik' => 'Prefer a documented, minimal RouterOS change; avoid disabling the firewall or resetting the router as a first diagnostic step.',
            'Troubleshooting' => 'Do not factory-reset a customer router or repeatedly power-cycle shared equipment before collecting evidence and checking the impact on other users.',
            'Routing & Networks' => 'Avoid broad route or firewall changes; validate prefix scope, next-hop reachability and a tested rollback before applying a policy.',
            'Routers & Wi-Fi' => 'Do not solve interference by immediately maximizing transmit power; overlapping cells can worsen retries and roaming for nearby clients.',
            default => 'Do not share account secrets, payment PINs or full customer records; use references and the minimum evidence needed for the investigation.',
        };
    }
}
