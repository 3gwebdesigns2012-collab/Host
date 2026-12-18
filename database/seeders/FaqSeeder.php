<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Seeds Remitova customer knowledge and retires stale automotive FAQ copy. */
class FaqSeeder extends Seeder
{
    public function run(): void
    {
        $sets = [
            'services' => [
                ['What digital services does Remitova provide?', 'Remitova provides software and website development, hosting, domains, cloud and DevOps, cybersecurity, AI, analytics, design, digital marketing, and managed IT support.'],
                ['How do I choose the right service?', 'Browse the service catalog or send a project brief with your goals, current systems, constraints, timeline, and budget. Our team can recommend a suitable scope.'],
                ['Can Remitova work with an existing website or application?', 'Yes. Share the platform, access constraints, current issues, and desired outcomes. We will review compatibility and agree on safe access before work begins.'],
                ['Are services available outside Kenya?', 'Remitova supports clients across regions. Availability, delivery hours, applicable taxes, and payment options are confirmed for each project.'],
                ['Can I request a service that is not listed?', 'Yes. Submit a project brief describing the outcome you need. The team will assess fit, dependencies, and a suitable delivery plan.'],
            ],
            'packages' => [
                ['What is included in a service package?', 'Each package lists its included features, billing cycle, and limits. Confirm assumptions and exclusions with Remitova before placing an order.'],
                ['Can a package be customized?', 'Yes. Submit a project brief or contact the team to discuss requirements that differ from the published package. Any revised scope and price will be confirmed before work starts.'],
                ['Are package prices displayed in USD?', 'USD is the catalog base currency. Where a supported local currency is selected for your location or tenant, the site converts the displayed price.'],
                ['How do recurring service plans renew?', 'Recurring plans show their billing cycle at checkout. Renewal invoices are generated for active services; review each invoice for the amount, currency, taxes, and due date.'],
                ['Can I change or cancel a package?', 'Contact support with your account and order details. The team will explain any timing, billing, or service-continuity implications before processing a change.'],
            ],
            'payments' => [
                ['Which payment methods are available?', 'Available methods depend on invoice currency and enabled providers. The invoice checkout page lists the current options for your account.'],
                ['When is an order considered paid?', 'An order is considered paid only after the payment provider confirms the transaction and the invoice reflects the verified payment.'],
                ['Can I pay an invoice in a different currency?', 'Checkout methods are restricted to currencies supported by the invoice and payment provider. Contact support if you need an alternative arrangement.'],
                ['Where can I download a receipt or invoice?', 'Sign in to your Remitova portal and open Invoices. Issued invoices and recorded payment information are available there.'],
                ['Why might a payment fail?', 'A payment can fail because of provider availability, unsupported currency, bank authorization, or incomplete checkout. Review the invoice and retry using an available method.'],
            ],
            'hosting' => [
                ['What hosting services are available?', 'The catalog includes shared, reseller, VPS, dedicated, and managed hosting options where published. Confirm resource limits, backups, and support coverage before ordering.'],
                ['Can Remitova migrate my website or server?', 'Migration support may be available after a technical review. Provide the source platform, data size, access method, DNS constraints, and preferred maintenance window.'],
                ['Are backups included with hosting?', 'Backup frequency and retention vary by plan. Check the package features and confirm recovery objectives with the team before relying on a backup policy.'],
                ['Can I use my existing domain with hosting?', 'Yes. You can request DNS guidance for an existing domain. Do not change nameservers until you have confirmed the required records and timing.'],
                ['How do I access hosting credentials?', 'After a service is provisioned, sign in to your portal and use the service credentials action. Sensitive credentials are revealed only to the authenticated account holder.'],
            ],
            'domains' => [
                ['Does a domain search guarantee registration?', 'No. Search results are indicative only. Availability, final price, and registration are confirmed by the registrar during the actual registration process.'],
                ['Can Remitova register a .co.ke domain?', 'You can submit a domain request for supported extensions, including .co.ke. The team will confirm registrar availability, requirements, and final pricing.'],
                ['Can I transfer a domain to Remitova?', 'Submit a domain request with the extension and current registrar. Transfer eligibility, authorization codes, and renewal timing will be reviewed before proceeding.'],
                ['How are domain renewals handled?', 'Renewal dates and prices depend on the extension and registrar. Keep contact details current and review renewal notices and invoices in your account.'],
                ['Can I manage DNS records?', 'DNS management is available for supported domain services. Changes can affect email and website availability, so confirm the required records before applying them.'],
            ],
            'projects' => [
                ['How do I request a custom project?', 'Submit a project brief with the outcome, audience, required features, integrations, timeline, budget range, and any relevant references or files.'],
                ['What happens after I submit a project brief?', 'The Remitova team reviews the brief, may request clarification, and follows up with a proposed scope, assumptions, milestones, and pricing. Submission is not an order or acceptance of work.'],
                ['Can I upload project files?', 'The project brief form accepts supported documents and images within its stated file-size and file-type limits. Do not upload secrets or credentials.'],
                ['How can I track project progress?', 'Sign in to your portal and open Projects to review available status updates and messages from the Remitova team.'],
                ['Can a project include multiple services?', 'Yes. A project can combine software, hosting, domains, security, design, data, or support work. Dependencies and deliverables are confirmed in the agreed scope.'],
            ],
            'security' => [
                ['How does Remitova protect account access?', 'Use a unique password and verification codes only on the official site. Remitova staff will not ask you to disclose a one-time code or password.'],
                ['How should I share technical credentials for a project?', 'Do not place passwords, API keys, or private keys in a public brief or email. Ask the team to agree on an approved secure transfer method.'],
                ['Can Remitova help with a security review?', 'Security services may include vulnerability assessment, hardening, monitoring, and compliance readiness. The exact tests and authorization boundaries are agreed before assessment.'],
                ['How do I report a security issue?', 'Contact Remitova support with a concise description and safe reproduction steps. Do not access, alter, or disclose data that is not yours.'],
                ['How can I request access to or correction of my personal data?', 'Contact the Remitova privacy team through the published support channel and include enough information to verify your account safely.'],
            ],
            'support' => [
                ['How do I contact Remitova support?', 'Submit a support request through the portal with a clear subject, affected service, expected behavior, and steps to reproduce the issue.'],
                ['What should I include in a technical support request?', 'Include the order or service reference, impact, approximate time, browser or system details, and a sanitized error message. Never include passwords or full payment credentials.'],
                ['Can I update an existing support request?', 'Sign in to your portal, open Support, and reply to the existing request so the conversation remains connected to its ticket number.'],
                ['How will I receive service updates?', 'Important account, order, invoice, project, and support updates may be sent through the enabled email, SMS, or WhatsApp channels and shown in your portal.'],
                ['What if my issue is urgent?', 'Mark the request urgent where that option is available and explain the business impact. The team will review it under the support terms for your service.'],
            ],
            'accounts' => [
                ['How do I create a Remitova account?', 'Register with an email address you control, complete the requested verification, and use your portal to manage services, projects, invoices, and support.'],
                ['How do I reset my password?', 'Use the password-reset link on the sign-in page. If you did not request a reset, do not follow an unexpected link; contact support through the official site.'],
                ['Can my organization have multiple users?', 'Organization access and team roles depend on the enabled account features. Contact the account administrator or support to request the appropriate access.'],
                ['How can I update my contact details?', 'Sign in and review your profile settings. Keep your email and phone number current so you can receive account and service notifications.'],
                ['Can I close my account?', 'Contact support to request account closure. The team will explain any active service, invoice, record-retention, or legal requirements that may apply.'],
            ],
        ];

        $now = now();
        $order = 1;
        foreach ($sets as $category => $items) {
            foreach ($items as $index => [$question, $answer]) {
                DB::table('faqs')->updateOrInsert(
                    ['question' => $question],
                    [
                        'category' => $category,
                        'answer' => $answer,
                        'sort_order' => $order++,
                        'is_featured' => $index < 2,
                        'is_published' => true,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }

        // Preserve old FAQ records for audit while removing retired automotive copy from customer/admin views.
        $legacy = DB::table('faqs')->where(function ($query) {
            $query->whereIn(DB::raw('LOWER(category)'), ['automotive', 'automotive services', 'marketplace', 'vehicles', 'dealers', 'imports', 'auctions', 'escrow', 'buying', 'buying guides', 'selling', 'financing', 'cars'])
                ->orWhere(function ($copy) {
                    foreach (['automotive', 'dealership', 'vehicle', 'cars ', 'car ', 'auction', 'NTSA', 'logbook', 'KRA Import', 'test drive', 'spare wheel', 'mechanical inspection', 'dealer badge', 'voitures', 'Kenya Auto Deals', 'Votara'] as $term) {
                        $copy->orWhere('question', 'like', '%'.$term.'%')->orWhere('answer', 'like', '%'.$term.'%');
                    }
                });
        })->get(['id']);
        foreach ($legacy as $row) {
            DB::table('faqs')->where('id', $row->id)->update([
                'category' => 'retired',
                'question' => 'Archived legacy FAQ '.$row->id,
                'answer' => 'This legacy marketplace FAQ has been retired. For current Remitova digital services, visit the service catalog or contact support.',
                'is_published' => false,
                'is_featured' => false,
                'updated_at' => $now,
            ]);
        }

        $this->command?->info('FaqSeeder: Remitova service knowledge synced; legacy automotive FAQ records archived.');
    }
}
