<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\DocumentRequirementRule;
use App\Models\NotificationTemplate;
use App\Models\WorkflowStage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds Remitova service operations, billing integrations, communications, currencies,
 * project workflows and document rules. Existing legacy marketplace settings are retired.
 */
class AdminSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = [
            // Core service operations and customer communications.
            ['fee_schedules', 'fees.project_discovery_usd', '0', 'string', false, false, 'Project Discovery Fee (USD)', 'Optional paid discovery; quote project-specific work through the service catalog.'],
            ['fee_schedules', 'fees.domain_setup_usd', '15', 'string', false, false, 'Domain Setup Fee (USD)', 'Default one-time domain setup allowance; verify final registrar price before checkout.'],
            ['fee_schedules', 'fees.cloud_migration_hourly_usd', '85', 'string', false, false, 'Cloud Migration Hourly Rate (USD)', 'Reference hourly rate for scoped cloud migration work.'],
            ['fee_schedules', 'fees.support_hourly_usd', '65', 'string', false, false, 'Technical Support Hourly Rate (USD)', 'Reference hourly rate for support work outside an active package.'],
            ['commission_rates', 'fees.professional_referral_percent', '7.5', 'string', false, false, 'Specialist Referral Commission (%)', 'Default referral commission for approved digital specialists and delivery partners.'],
            ['notification_templates', 'notifications.respect_user_preferences', '1', 'boolean', false, false, 'Enforce User Channel Preferences', 'Honor email, SMS and WhatsApp preferences for non-essential service notifications.'],
            ['notification_templates', 'notifications.default_digest_mode', 'instant', 'string', false, false, 'Default Notification Frequency', 'instant, daily, weekly or monthly service activity summaries.'],
            ['document_requirements', 'docs.default_max_size_mb', '10', 'integer', false, true, 'Default Project File Limit (MB)', 'Maximum upload size for project briefs and support attachments.'],
            ['document_requirements', 'docs.default_allowed_formats', 'pdf,doc,docx,jpg,jpeg,png,webp,txt', 'string', false, true, 'Allowed Project File Formats', 'Extensions accepted for project briefs and support attachments.'],
            ['document_requirements', 'docs.default_retention_years', '7', 'integer', false, false, 'Document Retention Period (Years)', 'Default retention period for business records, subject to applicable law and customer agreements.'],
            ['api_credentials', 'api.mpesa_env', 'sandbox', 'string', false, false, 'M-Pesa Daraja Environment', 'sandbox or production.'],
            ['api_credentials', 'api.mpesa_shortcode', '', 'string', false, false, 'M-Pesa Paybill / Shortcode', 'Safaricom business shortcode used for supported KES payments.'],
            ['api_credentials', 'api.mpesa_consumer_key', '', 'string', true, false, 'M-Pesa Consumer Key', 'Encrypted Safaricom Daraja consumer key.'],
            ['api_credentials', 'api.mpesa_consumer_secret', '', 'string', true, false, 'M-Pesa Consumer Secret', 'Encrypted Safaricom Daraja consumer secret.'],
            ['api_credentials', 'api.mpesa_passkey', '', 'string', true, false, 'M-Pesa Lipa Na M-Pesa Passkey', 'Encrypted Daraja online passkey.'],
            ['api_credentials', 'api.stripe_public_key', '', 'string', false, false, 'Stripe Publishable Key', 'Public Stripe key for card payments.'],
            ['api_credentials', 'api.stripe_secret_key', '', 'string', true, false, 'Stripe Secret Key', 'Encrypted Stripe secret key.'],
            ['api_credentials', 'api.stripe_webhook_secret', '', 'string', true, false, 'Stripe Webhook Signing Secret', 'Encrypted Stripe webhook signing secret.'],
            ['api_credentials', 'api.postmark_server_token', '', 'string', true, false, 'Transactional Email API Token', 'Optional encrypted email provider token; SMTP may be used instead.'],
            ['api_credentials', 'api.openai_model', 'gpt-4o-mini', 'string', false, false, 'AI Model Selection', 'Default model for enabled Remitova digital-service assistance.'],
            ['api_credentials', 'api.openai_max_tokens', '600', 'integer', false, false, 'AI Response Token Limit', 'Hard safety cap for AI completion requests.'],
            ['api_credentials', 'api.fx_api_endpoint', '', 'string', false, false, 'FX Exchange Rate API URL', 'Optional JSON feed for exchange-rate synchronization.'],
            ['feature_toggles', 'features.software_development_enabled', '1', 'boolean', false, true, 'Software Development & Integrations', 'Web applications, custom software and API integrations.'],
            ['feature_toggles', 'features.cloud_hosting_enabled', '1', 'boolean', false, true, 'Cloud Hosting & Infrastructure', 'Hosting, cloud infrastructure and managed environments.'],
            ['feature_toggles', 'features.cybersecurity_enabled', '1', 'boolean', false, true, 'Cybersecurity & Managed IT', 'Security reviews, maintenance and managed technical support.'],
            ['feature_toggles', 'features.digital_growth_enabled', '1', 'boolean', false, true, 'Digital Growth & SEO', 'Search, analytics and digital-growth services.'],
            ['feature_toggles', 'features.client_projects_enabled', '1', 'boolean', false, true, 'Client Projects & Service Delivery', 'Project briefs, service orders and delivery workflows.'],
            ['feature_toggles', 'features.domain_services_enabled', '1', 'boolean', false, true, 'Domain & DNS Services', 'Domain search requests, DNS operations and renewals.'],
            ['feature_toggles', 'features.support_desk_enabled', '1', 'boolean', false, true, 'Technical Support Desk', 'Customer support requests and service updates.'],
            ['feature_toggles', 'notifications.service_updates_enabled', '1', 'boolean', false, true, 'Service Notifications', 'Email, SMS and WhatsApp updates for project and support activity.'],
        ];

        $payload = [];
        foreach ($rows as [$group, $key, $value, $type, $enc, $pub, $label, $desc]) {
            $payload[] = [
                'group' => $group,
                'key' => $key,
                'value' => $value,
                'type' => $type,
                'is_encrypted' => $enc,
                'is_public' => $pub,
                'label' => $label,
                'description' => $desc,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('settings')->insertOrIgnore($payload);

        // Blank and privatize old automotive integrations and feature switches so a
        // historical database cannot keep publishing marketplace features after upgrade.
        DB::table('settings')->where(function ($query) {
            foreach ([
                'fees.vehicle_%', 'fees.parts_%', 'fees.auction_%', 'fees.mechanic_%',
                'fees.inspection_%', 'fees.lcl_%', 'fees.air_freight_%', 'fees.default_inspection_%',
                'fees.professional_lead_%', 'fees.default_dealer_%', 'auctions.%', 'parts.%', 'mechanics.%', 'inspection.%',
                'docs.kyc_required_global', 'api.thecarapi_%', 'api.peleza_%',
                'features.auctions_%', 'features.international_dealers_%', 'features.parts_%',
                'features.mechanics_%', 'features.inspections_%', 'features.insurance_%',
                'features.financing_%', 'features.trade_in_%', 'features.escrow_%',
                'features.dealer_%', 'features.ai_assistant_enabled', 'maintenance.auctions', 'maintenance.parts',
                'maintenance.mechanics', 'beta.ai_underpriced_%', 'notifications.booking_reminder_%',
            ] as $pattern) {
                $query->orWhere('key', 'like', $pattern);
            }
        })->update([
            'value' => '',
            'is_public' => false,
            'label' => 'Archived marketplace setting',
            'description' => 'Disabled during the Remitova IT-services transition.',
            'updated_at' => $now,
        ]);

        foreach ([
            ['features.software_development_enabled', 'Software development & integrations', '1'],
            ['features.cloud_hosting_enabled', 'Cloud hosting & infrastructure', '1'],
            ['features.cybersecurity_enabled', 'Cybersecurity & managed IT', '1'],
            ['features.digital_growth_enabled', 'Digital growth & SEO', '1'],
            ['features.client_projects_enabled', 'Client projects & service delivery', '1'],
            ['notifications.service_updates_enabled', 'Service order and project updates', '1'],
        ] as [$key, $label, $value]) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                ['group' => 'feature_toggles', 'value' => $value, 'type' => 'boolean', 'is_encrypted' => false,
                    'is_public' => true, 'label' => $label,
                    'description' => 'Remitova digital services feature flag.', 'updated_at' => $now, 'created_at' => $now]
            );
        }

        // Currency rates are expressed as KES per unit; USD is the canonical base price currency.
        Currency::query()->where('is_base', true)->update(['is_base' => false]);
        foreach ([
            ['KES', 'Kenyan Shilling', 'KSh', 1.000000, 'manual', false, true, true, 0],
            ['USD', 'US Dollar', '$', 129.000000, 'manual', true, true, true, 2],
            ['JPY', 'Japanese Yen', '¥', 0.860000, 'manual', false, true, true, 0],
            ['GBP', 'British Pound', '£', 163.291139, 'manual', false, true, true, 2],
            ['EUR', 'Euro', '€', 141.000000, 'manual', false, true, true, 2],
            ['AED', 'UAE Dirham', 'AED', 35.149864, 'manual', false, true, true, 2],
        ] as [$code, $name, $sym, $rate, $src, $base, $active, $show, $dec]) {
            Currency::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'symbol' => $sym,
                    'rate_to_kes' => $rate,
                    'rate_source' => $src,
                    'is_base' => $base,
                    'is_active' => $active,
                    'show_to_buyers' => $show,
                    'decimal_places' => $dec,
                    'last_synced_at' => $now,
                ]
            );
        }
        Currency::clearCache();

        // Optional business verification records; project files are handled by the project brief uploader.
        foreach ([
            ['individual', 'identity_document', 'Identity document (only where legally required)', false, 10, 'pdf,jpg,jpeg,png,webp', 7, 1],
            ['company', 'registration_document', 'Company registration document (optional)', false, 10, 'pdf,jpg,jpeg,png', 7, 1],
            ['company', 'tax_registration', 'Business tax registration (optional)', false, 10, 'pdf,jpg,jpeg,png', 7, 2],
            ['diaspora', 'identity_document', 'Identity document (only where legally required)', false, 10, 'pdf,jpg,jpeg,png,webp', 7, 1],
        ] as [$scope, $key, $label, $req, $mb, $fmt, $ret, $ord]) {
            DocumentRequirementRule::query()->firstOrCreate(
                ['scope' => $scope, 'document_key' => $key],
                [
                    'label' => $label,
                    'is_required' => $req,
                    'is_active' => true,
                    'max_size_mb' => $mb,
                    'allowed_formats' => $fmt,
                    'retention_years' => $ret,
                    'sort_order' => $ord,
                ]
            );
        }
        DocumentRequirementRule::query()->whereIn('document_key', [
            'national_id', 'kra_pin_cert', 'passport_photo', 'proof_of_address', 'proof_of_funds',
            'certificate_of_incorporation', 'cr12', 'company_kra_pin', 'board_resolution',
            'passport_bio', 'residence_permit', 'part_photo', 'trade_certificate',
        ])->update(['is_active' => false]);
        DocumentRequirementRule::query()->whereIn('scope', ['parts_import', 'mechanic_kyc'])->update(['is_active' => false]);

        // Service-delivery workflows replace automotive import, parts and mechanic stages.
        WorkflowStage::query()->whereIn('workflow_type', [
            'vehicle_import', 'parts_import', 'inspection', 'mechanic_booking',
        ])->update(['is_active' => false]);

        $workflows = [
            'software_project' => [
                [1, 'discovery', 'Discovery & requirements', 'Discovery', 3],
                [2, 'scope-approved', 'Scope and estimate approved', 'Scope', 2],
                [3, 'design', 'Design and architecture', 'Design', 5],
                [4, 'development', 'Development and integration', 'Build', 14],
                [5, 'quality-assurance', 'Quality assurance', 'QA', 5],
                [6, 'client-review', 'Client review', 'Review', 3],
                [7, 'launch', 'Launch and handover', 'Launch', 2],
                [8, 'support', 'Support and optimization', 'Support', 30],
            ],
            'cloud_onboarding' => [
                [1, 'requirements', 'Infrastructure requirements', 'Requirements', 2],
                [2, 'provisioning', 'Secure environment provisioning', 'Provisioning', 2],
                [3, 'migration', 'Configuration and migration', 'Migration', 5],
                [4, 'verification', 'Security and availability checks', 'Verification', 2],
                [5, 'handover', 'Access handover and monitoring', 'Handover', 1],
            ],
            'support_request' => [
                [1, 'received', 'Request received', 'Received', 1],
                [2, 'triaged', 'Triage and assignment', 'Triaged', 1],
                [3, 'in_progress', 'Work in progress', 'In progress', 2],
                [4, 'resolved', 'Resolution shared', 'Resolved', 2],
                [5, 'closed', 'Customer confirmed', 'Closed', 1],
            ],
        ];
        foreach ($workflows as $type => $stages) {
            foreach ($stages as [$num, $slug, $name, $short, $days]) {
                WorkflowStage::query()->updateOrCreate(
                    ['workflow_type' => $type, 'step_number' => $num],
                    [
                        'slug' => $slug,
                        'name' => $name,
                        'short_label' => $short,
                        'expected_days' => $days,
                        'auto_notify' => true,
                        'color' => $num === count($stages) ? 'emerald' : 'slate',
                        'is_active' => true,
                    ]
                );
            }
        }

        // Replace stored automotive templates, not just their defaults, and seed service notifications.
        NotificationTemplate::query()->where(function ($query) {
            foreach ([
                'import%', 'auction%', 'parts%', 'mechanic%', 'inspection%', 'listing%', 'vehicle%',
                'car.%', 'dealer%', 'buyer%', 'rental%', 'salvage%', 'test_drive%', 'saved_search%',
                'wishlist%', 'trade_in%', 'escrow%', 'financing%', 'insurance%',
            ] as $pattern) {
                $query->orWhere('event_key', 'like', $pattern)->orWhere('module', 'like', $pattern);
            }
            $query->orWhereRaw('LEFT(event_key, 4) = ?', ['car_'])->orWhere('module', '=', 'car');
            $query->orWhere(function ($copy): void {
                foreach (['%automotive%', '%vehicle%', '%dealership%', '%showroom%', '%test drive%', '%car import%', '%auction%', '%spare part%', '%NTSA%'] as $phrase) {
                    $copy->orWhere('name', 'like', $phrase)->orWhere('subject', 'like', $phrase)->orWhere('body', 'like', $phrase);
                }
            });
        })->update([
            'name' => 'Retired legacy workflow notification',
            'subject' => 'Legacy workflow retired — Remitova',
            'body' => 'This legacy marketplace workflow has been retired. Contact Remitova support for current services or help with an existing request.',
            'is_active' => false,
        ]);

        $templates = [
            ['service_order.received', 'services', 'email', 'Service Order Received', 'We received your Remitova service order {{order_number}}', 'Hello {{customer_name}}, we received your order for {{service_name}}. Reference: {{order_number}}. Review your order and invoice: {{url}}', ['customer_name', 'service_name', 'order_number', 'url']],
            ['service_order.received', 'services', 'sms', 'Service Order Received SMS', null, 'Remitova: Order {{order_number}} received for {{service_name}}. Review: {{url}}', ['service_name', 'order_number', 'url']],
            ['service_order.received', 'services', 'whatsapp', 'Service Order Received WhatsApp', null, '✅ *Remitova service order received*
Service: {{service_name}}
Reference: {{order_number}}
Review details: {{url}}', ['service_name', 'order_number', 'url']],
            ['project_brief.received', 'projects', 'email', 'Project Brief Received', 'We received your project brief {{reference}}', 'Hello {{customer_name}}, thank you for sharing your {{project_type}} brief. Our team will review the requirements and contact you. Track updates: {{url}}', ['customer_name', 'project_type', 'reference', 'url']],
            ['project_brief.received', 'projects', 'sms', 'Project Brief Received SMS', null, 'Remitova: Project brief {{reference}} received. Our team will review and follow up. {{url}}', ['reference', 'url']],
            ['project_brief.received', 'projects', 'whatsapp', 'Project Brief Received WhatsApp', null, '📝 We received your *{{project_type}}* project brief. Ref: {{reference}}. Our team will follow up after review. {{url}}', ['project_type', 'reference', 'url']],
            ['service_order.updated', 'services', 'email', 'Service Order Update', 'Update on your Remitova service order {{order_number}}', 'Hello {{customer_name}}, your {{service_name}} order is now {{status}}. Details: {{details}}. View the latest update: {{url}}', ['customer_name', 'service_name', 'order_number', 'status', 'details', 'url']],
            ['service_order.updated', 'services', 'sms', 'Service Order Update SMS', null, 'Remitova: Order {{order_number}} for {{service_name}} is {{status}}. Details: {{url}}', ['service_name', 'order_number', 'status', 'url']],
            ['service_order.updated', 'services', 'whatsapp', 'Service Order Update WhatsApp', null, '📦 *{{service_name}}* order {{order_number}} is now *{{status}}*. Details: {{details}}
{{url}}', ['service_name', 'order_number', 'status', 'details', 'url']],
            ['support.ticket.received', 'support', 'email', 'Support Request Received', 'Remitova support request {{ticket_number}} received', 'Hello {{customer_name}}, your support request {{ticket_number}} is in our queue. Follow up securely from your workspace: {{url}}', ['customer_name', 'ticket_number', 'url']],
            ['support.ticket.received', 'support', 'sms', 'Support Request Received SMS', null, 'Remitova support request {{ticket_number}} received. Track updates: {{url}}', ['ticket_number', 'url']],
            ['support.ticket.received', 'support', 'whatsapp', 'Support Request Received WhatsApp', null, '🎧 We received support request *{{ticket_number}}*. Follow updates in your workspace: {{url}}', ['ticket_number', 'url']],
        ];
        foreach ($templates as [$event, $module, $channel, $name, $subject, $body, $placeholders]) {
            NotificationTemplate::query()->updateOrCreate(
                ['event_key' => $event, 'channel' => $channel],
                [
                    'module' => $module,
                    'name' => $name,
                    'subject' => $subject,
                    'body' => $body,
                    'placeholders' => $placeholders,
                    'is_active' => true,
                    'digest_mode' => 'instant',
                ]
            );
        }
    }
}
