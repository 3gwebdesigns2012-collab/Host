<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\ComplianceDocument;
use Illuminate\Database\Seeder;

/** Seeder 42: KDPA 2019 & GDPR Compliance Governance Documents */
class ComplianceDocumentsSeeder extends Seeder
{
    public function run(): void
    {
        $docs = [
            ['kdpa-privacy-policy', 'KDPA 2019', 'Data Protection & Privacy Policy (ODPC Aligned)', '2.1', 'Outlines lawful bases, consent collection, minimization, cross-border safeguards, and data subject rights under the Kenya Data Protection Act, 2019 (Sections 25–40).'],
            ['ropa-register', 'KDPA 2019', 'Record of Processing Activities (RoPA)', '1.4', 'Documents personal data categories processed (identity, National ID/Passport, KRA PIN, contacts, transaction logs, optional eTIMS payloads, push tokens) and encryption controls.'],
            ['data-retention-schedule', 'GDPR', 'Data Retention & Secure Erasure Schedule', '1.2', 'Specifies retention periods: KRA tax/eTIMS invoices (7 years statutory), active user accounts (lifetime + 30d grace), KYC documents (5 years AML), form auto-save drafts (24h–7d).'],
            ['breach-response-sop', 'KDPA 2019', '72-Hour Data Breach Incident Response SOP', '1.3', 'Defines detection, containment, forensic preservation, ODPC notification within 72 hours (Section 43 KDPA 2019), and affected data-subject alerts.'],
            ['dpo-charter', 'KDPA 2019', 'Data Protection Officer (DPO) Charter & DSAR SLA', '1.1', 'Guarantees response to DSAR export, rectification, objection & erasure requests within statutory timelines (7–14 days for access, 30 days max).'],
            ['anti-fraud-aml-policy', 'Platform Security', 'Anti-Fraud, Account Security & Service Verification Policy', '1.5', 'Defines secure account verification, provider authorization, invoice validation, incident escalation and safeguards against impersonation, credential theft and unauthorized access.'],
        ];

        $activeSlugs = array_column($docs, 0);
        ComplianceDocument::query()->whereNotIn('slug', $activeSlugs)->where('is_published', true)->update([
            'title' => 'Retired legacy marketplace compliance document',
            'content' => 'This legacy marketplace compliance document was retired during the Remitova digital-services transition. Consult the current Remitova security and privacy policies.',
            'is_published' => false,
        ]);

        foreach ($docs as [$slug, $fw, $title, $ver, $content]) {
            ComplianceDocument::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'framework' => $fw,
                    'title' => $title,
                    'version' => $ver,
                    'content' => $content,
                    'is_published' => true,
                    'effective_date' => '2026-01-01',
                    'next_review_date' => '2027-01-01',
                ]
            );
        }
    }
}
