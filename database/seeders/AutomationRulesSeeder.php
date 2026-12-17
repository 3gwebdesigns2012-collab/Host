<?php

namespace Database\Seeders;

use App\Models\AutomationRule;
use Illuminate\Database\Seeder;

/** Seeds lifecycle automation for Remitova services, accounts, projects and support. */
class AutomationRulesSeeder extends Seeder
{
    public function run(): void
    {
        $retired = [
            'auto-wishlist-nurture', 'auto-flag-underpriced', 'auto-stale-price-nudge', 'auto-dealer-churn-save',
            'auto-kyc-fast-track', 'auto-etims-on-payment', 'auto-import-milestone-sms', 'auto-pro-package-expiry',
            'auto-seo-on-publish', 'auto-sla-breach-escalate',
        ];
        AutomationRule::query()->whereIn('slug', $retired)->update(['is_active' => false]);

        // Older installs can contain custom/renamed automotive rules not covered by the
        // original slug list. Retire and scrub them while preserving execution history.
        $legacyCopy = '/\\b(?:automotive|vehicles?|cars?|dealers?|dealerships?|auctions?|mechanics?|trade[ -]?ins?|test[ -]?drives?|salvage|odometer|VIN|spare parts|motorcycles?|importers?|listings?|underpriced)\\b/i';
        foreach (AutomationRule::query()->get() as $rule) {
            $copy = implode(' ', [
                (string) $rule->slug,
                (string) $rule->name,
                (string) $rule->trigger_event,
                json_encode($rule->conditions_json ?? []),
                json_encode($rule->actions_json ?? []),
                (string) $rule->agent_slug,
            ]);
            if (in_array((string) $rule->slug, $retired, true) || preg_match($legacyCopy, $copy)) {
                $rule->forceFill([
                    'slug' => 'retired-legacy-automation-'.$rule->getKey(),
                    'name' => 'Retired legacy automation',
                    'trigger_event' => 'legacy_workflow_retired',
                    'conditions_json' => [],
                    'actions_json' => [],
                    'agent_slug' => null,
                    'is_active' => false,
                ])->save();
            }
        }

        $rules = [
            ['client-project-brief-follow-up', 'Project Brief Follow-Up', 'project_brief_received', ['contact_verified' => true], ['send_email', 'send_sms', 'enroll_journey:client-project-brief-follow-up'], 'lead-qualifier', 1],
            ['service-order-risk-review', 'Service Order Risk Review', 'service_order_received', ['requires_manual_review' => true], ['hold_for_review', 'create_operations_alert', 'notify_admin'], 'service-risk-sentinel', 2],
            ['service-delivery-progress-check', 'Service Delivery Progress Check-In', 'service_order_updated', ['status_in' => ['in_progress', 'blocked']], ['send_client_update', 'assign_account_manager'], 'support-sla-triage', 3],
            ['client-account-retention', 'Client Account Retention Check-In', 'subscription_expiring', ['active_service' => true], ['send_checkin_email', 'create_follow_up_task'], 'client-retention-predictor', 4],
            ['verification-approved-follow-up', 'Verified Partner Onboarding Follow-Up', 'kyc_approved', ['documents_complete' => true], ['send_verified_partner_email', 'update_account_status'], 'kyc-doc-verifier', 5],
            ['payment-confirmation-follow-up', 'Payment Confirmation and Invoice Update', 'payment_received', ['invoice_id_present' => true], ['update_invoice_status', 'send_receipt'], 'etims-validator', 6],
            ['project-milestone-update', 'Project Milestone Client Update', 'service_order_updated', ['status_changed' => true], ['send_email', 'update_project_timeline'], 'project-delivery-tracker', 7],
            ['service-plan-renewal-reminder', 'Service Plan Renewal Reminder', 'package_expiry_reminder', ['auto_renew' => false], ['send_email', 'send_whatsapp', 'offer_renewal_options'], 'client-retention-predictor', 8],
            ['service-catalog-publish-seo', 'Service Catalog SEO Readiness', 'service_published', ['meta_title_empty' => true], ['generate_meta_title', 'generate_meta_description', 'ping_sitemap'], 'seo-meta-writer', 9],
            ['support-ticket-sla-escalation', 'Support Ticket SLA Escalation', 'ticket_sla_warning', ['priority_in' => ['high', 'urgent']], ['escalate_to_supervisor', 'send_admin_alert'], 'support-sla-triage', 10],
        ];

        foreach ($rules as [$slug, $name, $trigger, $conditions, $actions, $agent, $priority]) {
            AutomationRule::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'trigger_event' => $trigger,
                    'conditions_json' => $conditions,
                    'actions_json' => $actions,
                    'agent_slug' => $agent,
                    'priority' => $priority,
                    'is_active' => true,
                ]
            );
        }
    }
}
