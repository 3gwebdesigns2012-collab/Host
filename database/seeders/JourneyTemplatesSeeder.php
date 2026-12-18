<?php

namespace Database\Seeders;

use App\Models\JourneyTemplate;
use Illuminate\Database\Seeder;

/** Seeds lifecycle messaging journeys for Remitova clients and technology partners. */
class JourneyTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $journeys = [
            [
                'slug' => 'client-welcome-to-first-service-order',
                'name' => 'Client Welcome to First Service Order',
                'audience' => 'clients',
                'entry_trigger' => 'user_registered',
                'supported_triggers_json' => ['user_registered', 'account_otp_verification', 'project_brief_received', 'service_order_received'],
                'steps_json' => [
                    ['delay_hours' => 0, 'channel' => 'email', 'action' => 'Welcome guide to the Remitova service catalog and client workspace'],
                    ['delay_hours' => 24, 'channel' => 'email', 'action' => 'Explain how to create a project brief with goals, systems, scope and timeline'],
                    ['delay_hours' => 72, 'channel' => 'email', 'action' => 'Share relevant software, cloud, hosting and support service options'],
                    ['delay_hours' => 168, 'channel' => 'whatsapp', 'action' => 'Offer help clarifying requirements or choosing a service'],
                ],
                'goal_metric' => 'service_order_received',
            ],
            [
                'slug' => 'client-project-brief-follow-up',
                'name' => 'Project Brief and Service Enquiry Follow-Up',
                'audience' => 'clients',
                'entry_trigger' => 'project_brief_received',
                'supported_triggers_json' => ['project_brief_received', 'inquiry_received', 'service_order_received', 'service_order_updated'],
                'steps_json' => [
                    ['delay_hours' => 0, 'channel' => 'email+sms+whatsapp', 'action' => 'Confirm the brief or enquiry and provide its reference'],
                    ['delay_hours' => 12, 'channel' => 'email', 'action' => 'Request missing requirements, integrations or access constraints'],
                    ['delay_hours' => 48, 'channel' => 'whatsapp', 'action' => 'Offer a discovery conversation with the Remitova team'],
                    ['delay_hours' => 96, 'channel' => 'push', 'action' => 'Notify the client when the brief or service order status changes'],
                ],
                'goal_metric' => 'service_order_received',
            ],
            [
                'slug' => 'business-client-workspace-onboarding',
                'name' => 'Business Client Workspace Onboarding',
                'audience' => 'business_clients',
                'entry_trigger' => 'user_registered',
                'supported_triggers_json' => ['user_registered', 'kyc_submitted', 'kyc_approved', 'service_order_received'],
                'steps_json' => [
                    ['delay_hours' => 0, 'channel' => 'email', 'action' => 'Welcome the organization and explain portal access and account roles'],
                    ['delay_hours' => 18, 'channel' => 'sms', 'action' => 'Prompt the account owner to complete organization verification if required'],
                    ['delay_hours' => 48, 'channel' => 'email', 'action' => 'Explain service discovery, proposal review and order tracking'],
                    ['delay_hours' => 120, 'channel' => 'whatsapp', 'action' => 'Offer a short onboarding session for the client workspace'],
                ],
                'goal_metric' => 'service_order_received',
            ],
            [
                'slug' => 'custom-project-discovery-and-delivery',
                'name' => 'Custom Project Discovery and Delivery Journey',
                'audience' => 'project_clients',
                'entry_trigger' => 'project_brief_received',
                'supported_triggers_json' => ['project_brief_received', 'service_order_received', 'payment_received', 'service_order_updated'],
                'steps_json' => [
                    ['delay_hours' => 0, 'channel' => 'email', 'action' => 'Confirm project goals, scope references and next steps'],
                    ['delay_hours' => 24, 'channel' => 'whatsapp', 'action' => 'Coordinate discovery and technical requirements review'],
                    ['delay_hours' => 72, 'channel' => 'email', 'action' => 'Share proposal, milestones, responsibilities and handover expectations'],
                ],
                'goal_metric' => 'project_delivered',
            ],
            [
                'slug' => 'technology-partner-onboarding-and-renewal',
                'name' => 'Technology Partner Onboarding and Renewal',
                'audience' => 'technology_partners',
                'entry_trigger' => 'kyc_submitted',
                'supported_triggers_json' => ['kyc_submitted', 'kyc_approved', 'package_upgraded', 'package_expiry_reminder'],
                'steps_json' => [
                    ['delay_hours' => 0, 'channel' => 'email', 'action' => 'Complete your technology partner profile and service capabilities'],
                    ['delay_hours' => 48, 'channel' => 'whatsapp', 'action' => 'Share your approved Remitova partner profile and referral link'],
                    ['delay_hours' => 552, 'channel' => 'email+sms', 'action' => 'Send service-plan renewal notice with account options'],
                ],
                'goal_metric' => 'subscription_renewed',
            ],
        ];

        foreach ($journeys as $row) {
            JourneyTemplate::query()->updateOrCreate(
                ['slug' => $row['slug']],
                array_merge($row, ['is_active' => true])
            );
        }

        JourneyTemplate::query()->whereIn('slug', [
            'buyer-welcome-to-purchase', 'buyer-hot-lead', 'dealer-onboarding-activation',
            'direct-importer-escrow', 'pro-portal-retention',
        ])->get()->each(static function (JourneyTemplate $journey): void {
            $journey->forceFill([
                'slug' => 'retired-legacy-journey-'.$journey->getKey(),
                'name' => 'Retired legacy journey',
                'audience' => 'retired',
                'entry_trigger' => 'legacy_workflow_retired',
                'supported_triggers_json' => [],
                'steps_json' => [],
                'goal_metric' => 'retired',
                'is_active' => false,
            ])->save();
        });

        // Existing deployments may contain journey slugs beyond the original known list.
        // Retire and neutralize any stored automotive journey copy without deleting audit counts.
        $legacyCopy = '/\\b(?:automotive|vehicles?|cars?|dealers?|dealerships?|auctions?|mechanics?|trade[ -]?ins?|test[ -]?drives?|salvage|odometer|VIN|spare parts|motorcycles?|importers?)\\b/i';
        foreach (JourneyTemplate::query()->get() as $journey) {
            $copy = implode(' ', [
                (string) $journey->slug,
                (string) $journey->name,
                (string) $journey->audience,
                (string) $journey->entry_trigger,
                json_encode($journey->supported_triggers_json ?? []),
                json_encode($journey->steps_json ?? []),
                (string) $journey->goal_metric,
            ]);
            if (preg_match($legacyCopy, $copy)) {
                $journey->forceFill([
                    'slug' => 'retired-legacy-journey-'.$journey->getKey(),
                    'name' => 'Retired legacy journey',
                    'audience' => 'retired',
                    'entry_trigger' => 'legacy_workflow_retired',
                    'supported_triggers_json' => [],
                    'steps_json' => [],
                    'goal_metric' => 'retired',
                    'is_active' => false,
                ])->save();
            }
        }
    }
}
