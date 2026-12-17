<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** IT-services API scopes; known marketplace scopes are archived during synchronization. */
class APIKeysSeeder extends Seeder
{
    public function run(): void
    {
        $scopes = [
            ['services:read', 'services', 'Read Service Catalog', 'Read published software, hosting, cloud, security and digital-growth services.', 'low', 120, false],
            ['projects:read', 'projects', 'Read Project Status', 'Read project briefs and authorized delivery status.', 'medium', 60, false],
            ['projects:write', 'projects', 'Submit Project Briefs', 'Create a project brief for an authorized client account.', 'high', 20, true],
            ['orders:read', 'orders', 'Read Service Orders', 'Read service-order status for an authorized client account.', 'medium', 60, false],
            ['invoices:read', 'billing', 'Read Invoices', 'Read invoices and balances for an authorized client account.', 'high', 40, true],
            ['billing:read', 'billing', 'Read Billing History', 'Read payment status and billing history for an authorized client.', 'high', 40, true],
            ['domains:read', 'domains', 'Read Domain Services', 'Read domain requests and domain-service status for an authorized account.', 'medium', 60, false],
            ['hosting:read', 'hosting', 'Read Hosting Services', 'Read hosting-service status and non-secret account metadata.', 'high', 40, true],
            ['support:write', 'support', 'Create Support Requests', 'Submit support requests on behalf of an authorized account.', 'high', 20, true],
            ['integrations:read', 'integrations', 'Read Integration Catalog', 'Read supported software, cloud and business integrations.', 'low', 120, false],
            ['webhooks:manage', 'integrations', 'Manage Webhook Endpoints', 'Create, test and rotate authorized webhook subscriptions.', 'high', 20, true],
            ['account:profile', 'account', 'Read Account Profile', 'Read approved profile fields for the authenticated account.', 'medium', 60, false],
            ['analytics:read', 'analytics', 'Read Service Analytics', 'Read authorized service-usage and delivery metrics.', 'medium', 30, true],
            ['security:report', 'security', 'Submit Security Report', 'Submit a responsible security disclosure for review.', 'medium', 10, false],
            ['documents:verify', 'documents', 'Verify Service Documents', 'Verify authenticity seals for supported Remitova documents.', 'low', 120, false],
            ['clients:read', 'clients', 'Read Client Records', 'Read authorized client account details.', 'high', 40, true],
            ['transactions:read', 'billing', 'Read Transaction History', 'Read authorized transaction records and payment status.', 'high', 40, true],
            ['orders:write', 'orders', 'Create Service Orders', 'Create authorized service orders and invoices.', 'high', 20, true],
            ['tickets:write', 'support', 'Create Support Tickets', 'Open support tickets for an authorized client account.', 'high', 20, true],
            ['emails:write', 'communications', 'Send Transactional Email', 'Send approved transactional email for authorized service workflows.', 'high', 10, true],
            ['mobile:config', 'mobile', 'Read Mobile App Configuration', 'Read app version gates, navigation and IT-service feature flags.', 'low', 240, false],
        ];

        $retiredScopes = [
            'listings:read', 'listings:write', 'listings:delete', 'listings:versions', 'listings:price-history',
            'listings:bulk', 'listings:qa', 'listings:brochure', 'search:vin-plate', 'salvages:read',
            'rentals:read', 'rentals:book', 'auctions:read', 'auctions:bid', 'parts:read', 'mechanics:read',
            'professionals:read', 'duty:calc', 'import:track', 'import:create', 'dealers:read', 'dealers:domains',
            'leads:read', 'leads:write', 'financing:partners', 'financing:apply', 'mobile:sync',
            'web3:verify', 'web3:append', 'web3:wallets',
        ];

        $now = now();
        DB::table('api_scopes')->whereIn('scope', $retiredScopes)->update([
            'group_name' => 'legacy_archived',
            'label' => 'Retired legacy marketplace API scope',
            'description' => 'This legacy marketplace scope is retired and is no longer available in the Remitova services API.',
            'is_active' => false,
            'updated_at' => $now,
        ]);

        foreach ($scopes as [$scope, $group, $label, $description, $risk, $rate, $approval]) {
            DB::table('api_scopes')->updateOrInsert(
                ['scope' => $scope],
                [
                    'group_name' => $group,
                    'label' => $label,
                    'description' => $description,
                    'risk_level' => $risk,
                    'default_rate_limit' => $rate,
                    'is_active' => true,
                    'requires_admin_approval' => $approval,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }
    }
}
