<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Seeds inactive, unconfigured integrations for Remitova's digital-services stack. */
class IntegrationClientsSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            'payments' => ['kenya', 'api_key', [
                'Safaricom M-Pesa Daraja C2B/STK', 'Safaricom M-Pesa B2C Payouts', 'Safaricom M-Pesa B2B Paybill',
                'Airtel Money Kenya', 'PesaLink IPSL Kenya', 'Pesapal API', 'Flutterwave Africa', 'Paystack Kenya',
                'IntaSend Kenya', 'DPO Group PayGate', 'Cellulant Tingg', 'JamboPay Kenya', 'KopoKopo STK',
                'SnapCashPay Kenya', 'Stripe Global Cards', 'PayPal Checkout REST', 'Wise Business Transfers', 'Adyen Enterprise',
            ]],
            'communications' => ['kenya', 'api_key', [
                'Vertext SMS Gateway', 'Africa Talking SMS', 'Advanta SMS Kenya', 'Celcom Africa SMS', 'Onfon Media SMS',
                'HostPinnacle SMS', 'Meta WhatsApp Cloud API', 'Twilio Programmable SMS', 'Twilio WhatsApp Business',
                'Vonage Communications API', 'Infobip Omnichannel', '360dialog WhatsApp', 'WATI WhatsApp CRM', 'Telegram Bot API',
            ]],
            'email' => ['global', 'api_key', [
                'Postmark Transactional', 'SendGrid Email API', 'Mailgun SMTP/API', 'Amazon SES', 'Brevo Email API',
                'Resend Email API', 'SparkPost Email API', 'ZeptoMail', 'Mailchimp Campaigns', 'MailerLite Newsletters',
                'ActiveCampaign Email', 'Constant Contact',
            ]],
            'crm' => ['global', 'oauth2', [
                'HubSpot CRM', 'Salesforce Sales Cloud', 'Zoho CRM Plus', 'Pipedrive CRM', 'Freshsales CRM',
                'Bitrix24 CRM', 'Monday Sales CRM', 'Close CRM', 'Odoo CRM Sync', 'GoHighLevel CRM',
                'Microsoft Dynamics 365', 'Copper CRM',
            ]],
            'accounting' => ['global', 'api_key', [
                'KRA eTIMS OSCU', 'KRA eTIMS VSCU', 'QuickBooks Online', 'Xero Accounting', 'Zoho Books',
                'Sage Business Cloud', 'TallyPrime Bridge', 'Wave Accounting', 'FreshBooks Invoicing', 'Stripe Tax',
            ]],
            'marketing' => ['global', 'oauth2', [
                'Meta Marketing API', 'Meta Conversions API', 'Instagram Graph API', 'Google Ads API',
                'Google Merchant Center', 'TikTok For Business', 'TikTok Lead Generation', 'X Ads API',
                'LinkedIn Marketing API', 'YouTube Data API', 'Pinterest API', 'Reddit Ads API',
            ]],
            'analytics' => ['global', 'api_key', [
                'Google Analytics 4', 'Google Tag Manager Server', 'Google Search Console API', 'Bing Webmaster API',
                'Matomo Analytics', 'Plausible Analytics', 'PostHog Product Analytics', 'Mixpanel Events',
                'Microsoft Clarity', 'Hotjar Insights',
            ]],
            'hosting_platforms' => ['global', 'api_key', [
                'cPanel & WHM', 'Plesk Server Management', 'Hostinger API', 'Cloudflare DNS & CDN',
                'DigitalOcean Cloud', 'Linode Cloud Manager', 'Vultr Cloud Compute', 'Hetzner Cloud',
                'AWS Lightsail', 'AWS Route 53', 'Azure App Service', 'Google Cloud Run',
                'Vercel Deployments', 'Netlify Deployments', 'Render Cloud Hosting', 'Fly.io Applications',
            ]],
            'cloud_devops' => ['global', 'api_key', [
                'Amazon Web Services', 'Microsoft Azure', 'Google Cloud Platform', 'Docker Hub', 'Kubernetes API',
                'Terraform Cloud', 'Pulumi Cloud', 'GitHub Actions', 'GitLab CI/CD', 'Bitbucket Pipelines',
                'Jenkins Automation', 'Ansible Automation', 'Cloudflare Workers', 'AWS Lambda', 'Azure Functions',
                'Google Cloud Functions',
            ]],
            'identity_security' => ['global', 'oauth2', [
                'Auth0 Identity Platform', 'Okta Workforce Identity', 'Microsoft Entra ID', 'Google Identity Services',
                'Keycloak Identity Provider', 'IPRS National ID Verification', 'Smile Identity Africa KYC',
                'Persona Identity Verification', 'Onfido Document Verification', 'Sumsub Compliance KYC',
                '1Password Secrets Automation', 'Doppler Secrets Manager',
            ]],
            'software_engineering' => ['global', 'oauth2', [
                'GitHub Repositories and Issues', 'GitLab Projects and Issues', 'Bitbucket Repositories',
                'Atlassian Jira Cloud', 'Atlassian Confluence', 'Linear Project Tracking', 'Sentry Error Monitoring',
                'SonarCloud Code Quality', 'Snyk Application Security', 'Dependabot Alerts',
                'Postman API Workspaces', 'SwaggerHub API Catalog', 'Figma Design Collaboration',
                'Storybook Component Catalog', 'LaunchDarkly Feature Flags',
            ]],
            'maps_geolocation' => ['global', 'api_key', [
                'Google Maps Places API', 'Mapbox Geocoding', 'OpenStreetMap Nominatim', 'HERE Routing and Geocoding',
                'What3Words Address Lookup', 'IPinfo Geolocation',
            ]],
            'storage_cdn' => ['global', 'api_key', [
                'Amazon S3 Object Storage', 'Cloudflare R2 Storage', 'Backblaze B2 Backup', 'DigitalOcean Spaces',
                'BunnyCDN Edge Storage', 'Cloudinary Media API', 'Google Drive Workspace', 'Microsoft OneDrive',
                'Wasabi Cloud Storage', 'MinIO Object Storage',
            ]],
            'monitoring_observability' => ['global', 'api_key', [
                'Sentry Error Tracking', 'Datadog Infrastructure Monitoring', 'New Relic APM',
                'Grafana Cloud Metrics', 'Prometheus Metrics', 'UptimeRobot Monitoring',
                'Better Stack Uptime', 'Pingdom Synthetic Monitoring', 'Statuspage Incident Updates',
                'OpenTelemetry Collector',
            ]],
            'automation_collaboration' => ['global', 'webhook', [
                'Zapier Webhook Bridge', 'Make Workflow Scenarios', 'n8n Self-Hosted Workflows', 'Pabbly Connect',
                'Slack Workspace Alerts', 'Microsoft Teams Notifications', 'Discord Operations Webhook',
                'Notion Workspace Sync', 'Airtable Business Data Sync', 'Google Sheets Export',
                'Jira Issue Escalation', 'Zendesk Support Bridge', 'Freshdesk Ticket Sync',
                'Intercom Messenger', 'Tawk.to Chat Webhook', 'Calendly Scheduling', 'DocuSign eSignature',
                'Adobe Sign eSignature',
            ]],
        ];

        $now = now();
        $rows = [];
        $order = 1;
        foreach ($catalog as $category => [$region, $authType, $names]) {
            foreach ($names as $name) {
                $slug = substr(Str::slug($category.'-'.$name), 0, 78);
                $rows[] = [
                    'slug' => $slug,
                    'name' => $name,
                    'category' => $category,
                    'auth_type' => $authType,
                    'region' => $region,
                    'base_url' => null,
                    'docs_url' => null,
                    'description' => "Optional {$name} connector for Remitova {$category} workflows. Inactive until configured and enabled by an administrator.",
                    'credentials_encrypted' => null,
                    'config_json' => json_encode(['auto_retry' => true, 'timeout_sec' => 15]),
                    'webhook_url' => null,
                    'is_active' => false,
                    'is_sandbox' => true,
                    'health_status' => 'unconfigured',
                    'last_synced_at' => null,
                    'sort_order' => $order++,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 50) as $chunk) {
            DB::table('integration_clients')->insertOrIgnore($chunk);
        }

        // Archive connectors for retired marketplace verticals; keep credentials for audit but remove them from the IT catalog.
        if (Schema::hasTable('integration_clients')) {
            $legacyCategories = ['auction_feeds', 'shipping_customs', 'kyc_ntsa', 'valuation', 'insurance', 'banking_finance', 'fleet_telematics'];
            DB::table('integration_clients')->whereIn('category', $legacyCategories)->update([
                'category' => 'legacy_archived', 'is_active' => false, 'health_status' => 'retired',
                'description' => 'This legacy connector has been retired from the Remitova IT services catalog.', 'updated_at' => $now,
            ]);
            DB::table('integration_clients')->where(function ($query) {
                foreach (['%automotive%', '%vehicle%', '%car %', '%cars%', '%showroom%', '%auction%', '%dealer%', '%parts%', '%NTSA%'] as $term) {
                    $query->orWhere('name', 'like', $term)->orWhere('description', 'like', $term);
                }
            })->update([
                'category' => 'legacy_archived', 'is_active' => false, 'health_status' => 'retired',
                'description' => 'This legacy marketplace connector has been retired from the Remitova IT services catalog.', 'updated_at' => $now,
            ]);
        }
    }
}
