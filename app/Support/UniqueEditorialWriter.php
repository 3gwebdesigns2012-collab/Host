<?php

namespace App\Support;

/** Compatibility writer for legacy editorial tools; generated material is Remitova IT guidance only. */
class UniqueEditorialWriter
{
    /**
     * Keep the former call signature for old migrations/tests while generating non-automotive
     * technology guidance. Legacy vehicle titles, tags and branding are deliberately not echoed.
     *
     * @param array<int, string> $tags
     */
    public static function composeForTopic(
        string $title,
        string $category,
        array $tags = [],
        int $seed = 1,
        string $brand = 'Remitova',
        string $country = 'Kenya',
        string $capital = 'Nairobi',
        string $currency = 'USD',
        string $taxAuthority = '',
        string $transportAuthority = '',
        string $mainPort = '',
        string $driveSide = '',
        int $maxAgeYears = 0
    ): string {
        $legacyTerms = '/automotive|vehicles?|\\bcars?\\b|dealership|showroom|NTSA|KRA import|auction|spare parts|mechanic|salvage|voitures|kenya auto deals/i';
        $category = preg_match($legacyTerms, $category) ? 'Technology Planning' : trim($category);
        $brand = preg_match($legacyTerms, $brand) ? 'Remitova' : trim($brand);
        $country = trim($country) ?: 'your region';
        $safeTagPattern = '/\\b(software|cloud|hosting|security|cybersecurity|web|digital|IT|data|analytics|support|API|automation|design|technology|privacy|SEO|mobile|network|project|business)\\b/i';
        $safeTags = array_values(array_filter($tags, static fn ($tag): bool => is_string($tag) && preg_match($safeTagPattern, $tag) === 1 && ! preg_match($legacyTerms, $tag)));
        $tagText = $safeTags !== [] ? implode(', ', array_slice($safeTags, 0, 4)) : 'software, cloud and digital operations';
        $contexts = [
            'customer onboarding and service delivery',
            'secure collaboration across business teams',
            'reliable data and reporting workflows',
            'clearer access and account management',
            'hosting, recovery and operational support',
            'accessible digital products for real users',
            'integrations between trusted business systems',
            'measurable improvements to everyday processes',
        ];
        $focus = $contexts[abs($seed) % count($contexts)];
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $eCategory = $escape($category ?: 'Technology Planning');
        $eBrand = $escape($brand ?: 'Remitova');
        $eCountry = $escape($country);
        $eTags = $escape($tagText);
        $eFocus = $escape($focus);

        return '<p>Useful technology work begins with a clear outcome, an accountable owner and a shared understanding of the people who will use the result. For teams in '.$eCountry.', planning '.$eFocus.' is easier when assumptions, constraints and decisions are written down before implementation starts.</p>'
            .'<h2>Define the work before selecting tools</h2><p>Describe the current process, the users involved and the result that would make the work worthwhile. Identify essential functions, expected volumes, accessibility needs, integrations and any data that must be protected. Separate launch requirements from later enhancements so the first delivery remains achievable and testable.</p>'
            .'<h2>Make scope and ownership explicit</h2><p>A practical '.$eCategory.' plan names the people who can approve decisions, the systems that may change and the dependencies that could affect delivery. Agree what is included, what is out of scope, how changes are reviewed and which party provides access or content. Record milestones and acceptance checks in plain language rather than relying on informal assumptions.</p>'
            .'<h2>Build security and continuity into the plan</h2><p>Use least-privilege access, protect credentials, keep configuration records and assign an owner for ongoing maintenance. If personal or confidential data is involved, review access, retention, backups and applicable privacy obligations before connecting external providers. Test recovery procedures and permission boundaries; a successful deployment message alone does not prove that a service can be restored safely.</p>'
            .'<h2>Measure whether the result is useful</h2><ul><li>Choose a small number of outcomes that matter to users or operations.</li><li>Test representative tasks on the devices and networks people actually use.</li><li>Document defects, decisions and changes so teams can reproduce the result.</li><li>Review support needs, monitoring and ownership after launch.</li></ul>'
            .'<h2>Plan a responsible handover</h2><p>Before work is accepted, confirm deliverables, timeline, payment currency, third-party costs and support arrangements in a written proposal or order. A useful handover includes system documentation, authorized access, recovery information and a clear channel for questions. Avoid sharing passwords, private keys or production secrets in briefs or general email.</p>'
            .'<p>Topics such as '.$eTags.' often connect to wider operational choices. Start with the problem, compare options against user needs and make one decision at a time. A short discovery session or technical review can reveal assumptions before they become costly changes.</p>'
            .'<p>'.$eBrand.' helps organizations scope and deliver software, web, cloud, security, hosting and managed IT work through clear milestones and practical support. Catalogue information is indicative; availability, scope, timing and final pricing are confirmed in writing before work begins.</p>';
    }
}
