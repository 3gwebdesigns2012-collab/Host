<?php

namespace Database\Seeders;

use App\Models\SupportTemplate;
use Illuminate\Database\Seeder;

/** Seed service, account, billing and technical-support response templates. */
class SupportTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['tpl-mpesa-pending', 'billing', 'M-Pesa Payment Pending', 'We are checking your payment', 'Thank you for contacting Remitova. Your payment is not yet confirmed. Please share the transaction reference through your secure account so our billing team can reconcile it.', 4],
            ['tpl-receipt-bilingual', 'billing', 'Receipt Download Help', 'Download your payment receipt', 'Open Billing in your Remitova workspace, select the transaction and download the available receipt. Contact us if the payment appears in your account but no receipt is available.', 12],
            ['tpl-refund-review', 'billing', 'Refund Request Received', 'Your refund request is under review', 'We received your refund request and assigned it to our billing team. We will confirm eligibility and the expected processing time before any refund is issued.', 24],
            ['tpl-etims-setup', 'billing', 'Tax Invoice Setup Guidance', 'Help with tax invoice details', 'Please confirm the legal business name, tax registration details and invoice reference through your secure account. Remitova support can help review invoice settings; never send passwords or secret keys by email.', 24],
            ['tpl-kyc-approved', 'account', 'Account Verification Approved', 'Your account verification is approved', 'Your account verification is approved. Sign in to continue setting up your Remitova workspace and request the digital services you need.', 12],
            ['tpl-kyc-blurry', 'account', 'Verification Document Re-Upload', 'Action required: clearer verification document', 'One of your verification files could not be reviewed. Please upload a clear, complete document through your secure account. Do not send identity files in a public message.', 12],
            ['tpl-account-profile', 'account', 'Profile Details Help', 'Updating your account details', 'You can update your account profile from the Remitova workspace. If a required field is unavailable, tell support which field you need help with; never share your password or one-time code.', 12],
            ['tpl-service-catalog-published', 'services', 'Service Catalogue Update', 'Your service information is available', 'The service information you submitted has been reviewed and is available in the Remitova catalogue. Review the description, availability and scope before sharing it with clients.', 8],
            ['tpl-project-file-upload', 'projects', 'Project File Upload Help', 'Uploading project files', 'Upload project files through the secure project workspace using the supported file types and size limits shown on the form. Avoid including passwords, API secrets or unnecessary personal data.', 12],
            ['tpl-domain-dns-setup', 'domains', 'Domain and DNS Setup Help', 'Preparing your domain settings', 'Check that you control the domain registrar account and can edit DNS records before requesting a change. Keep a copy of current records and allow time for DNS updates to propagate.', 12],
            ['tpl-service-scope-clarification', 'services', 'Service Scope Clarification', 'Clarifying your service requirements', 'Tell us the outcome you need, the systems involved, key constraints and preferred timeline. We will help clarify the scope and confirm availability before work is scheduled.', 12],
            ['tpl-pro-package-activate', 'billing', 'Service Package Activation', 'Your service package is being activated', 'Once payment and scope are confirmed, your Remitova service package will appear in your account. Review the order and invoice for the agreed deliverables and next steps.', 6],
            ['tpl-hosting-migration-plan', 'hosting', 'Hosting Migration Planning', 'Planning your hosting migration', 'Before migration, confirm domain ownership, application requirements, data size, access permissions and acceptable downtime. Our team will review dependencies and agree a migration plan with you.', 12],
            ['tpl-hosting-provisioning', 'hosting', 'Hosting Provisioning Update', 'Update on your hosting setup', 'We are reviewing the hosting setup request. We will share a status update and any required configuration details through your secure Remitova workspace.', 12],
            ['tpl-fraud-alert', 'security', 'Suspicious Message or Payment Request', 'Thank you — your security report is with our team', 'Thank you for reporting this. Do not share passwords, one-time codes, API keys or make an off-platform payment in response to an unexpected message. Our security team will review the report.', 2],
            ['tpl-account-recovery', 'account', 'Account Recovery Support', 'Securing and recovering your account', 'For your protection, verify ownership using the secure recovery flow. Remitova staff will never ask you to disclose your password, one-time code or private integration credentials.', 4],
            ['tpl-draft-autosave', 'projects', 'Project Brief Draft Recovery', 'Recovering your saved project brief', 'Sign in with the same account and reopen Projects to check for a saved brief. If it is not there, send the approximate submission time and project title so we can investigate.', 12],
            ['tpl-dsar-ack', 'privacy', 'Privacy Request Acknowledgement', 'Your privacy request has been received', 'We have received your data access or privacy request and will process it under applicable data-protection requirements. We may contact you to verify your identity before releasing account data.', 24],
            ['tpl-service-order-review', 'hosting', 'Service Order Status', 'Your service order is being reviewed', 'Your service order is in the review queue. We will confirm scope, prerequisites and delivery timing in your Remitova workspace before provisioning begins.', 6],
            ['tpl-integration-setup', 'integrations', 'Integration Setup Guidance', 'Connecting a third-party integration', 'Use the supported integration settings in your Remitova workspace. Grant only the permissions required, store credentials in the protected secrets field and test the connection before enabling live operations.', 6],
        ];

        foreach ($items as [$slug, $category, $title, $subject, $body, $sla]) {
            SupportTemplate::query()->updateOrCreate(
                ['slug' => $slug],
                ['category' => $category, 'title' => $title, 'subject_line' => $subject, 'body' => $body, 'default_sla_hours' => $sla, 'is_active' => true]
            );
        }

        // Retire both known legacy replies and stale database rows from older installations.
        // Replace their stored copy as well as disabling them, so accidental reactivation cannot
        // send marketplace instructions to Remitova clients.
        SupportTemplate::query()
            ->whereNotIn('slug', array_column($items, 0))
            ->where(function ($query): void {
                $query->whereIn('category', ['listings', 'imports', 'rentals', 'auctions', 'dealers', 'vehicle', 'automotive'])
                    ->orWhere(function ($legacy): void {
                        foreach (['tpl-listing-', 'tpl-vehicle-', 'tpl-car-', 'tpl-dealer-', 'tpl-import-', 'tpl-auction-', 'tpl-salvage-', 'tpl-rental-', 'tpl-parts-', 'tpl-mechanic-'] as $prefix) {
                            $legacy->orWhere('slug', 'like', $prefix.'%');
                        }
                        foreach (['%automotive%', '%vehicle%', '%vehicles%', '%dealership%', '%showroom%', '%test drive%', '%spare part%', '%import duty%', '%auction lot%', '%salvage listing%', '%NTSA%'] as $phrase) {
                            $legacy->orWhere('title', 'like', $phrase)
                                ->orWhere('subject_line', 'like', $phrase)
                                ->orWhere('body', 'like', $phrase);
                        }
                    });
            })
            ->update([
                'category' => 'archived',
                'title' => 'Retired legacy reply',
                'subject_line' => 'This reply template is retired',
                'body' => 'This legacy marketplace reply is retired. For current Remitova services or assistance, use the service workspace and approved support templates.',
                'is_active' => false,
                'updated_at' => now(),
            ]);
    }
}
