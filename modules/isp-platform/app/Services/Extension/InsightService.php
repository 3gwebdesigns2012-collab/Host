<?php

namespace App\Services\Extension;

use Illuminate\Support\Str;
use Throwable;

/**
 * Registry and dispatcher for the console insights (extended feature specification, sections AK-AM and AN-AQ).
 *
 * An insight is the live document behind a console page: summary, tiles, tables, notes, the actions the page offers
 * and advisory suggestions. Every query is scoped to the asking workspace by InsightContext; nothing is cached across
 * tenants and nothing is written. An insight never blocks a workflow - when it fails it says so and the page still works.
 */
final class InsightService
{
    /** insight key => console(s) that may ask for it. Keys map to AdminInsights::{{camel}} / ResellerInsights::{{camel}}. */
    public const REGISTRY = [
        'a11y_report' => 'reseller',
        'academy_progress' => 'reseller',
        'activity_stats' => 'reseller',
        'admin_session_timeline' => 'admin',
        'affiliate_stats' => 'reseller',
        'agent_stats' => 'reseller',
        'ai_feedback' => 'admin',
        'ai_safety' => 'admin',
        'alert_rule_stats' => 'reseller',
        'anomalies' => 'both',
        'approval_inbox' => 'admin',
        'approval_steps' => 'admin',
        'bandwidth_forecast' => 'reseller',
        'bi_feeds' => 'admin',
        'briefing' => 'admin',
        'bulk_disconnect_preview' => 'reseller',
        'bulk_runs' => 'reseller',
        'capacity_forecast' => 'admin',
        'certification_stats' => 'reseller',
        'changelog_drafts' => 'admin',
        'channel_matrix' => 'reseller',
        'chatbot_stats' => 'reseller',
        'churn_explanations' => 'admin',
        'client_churn' => 'reseller',
        'client_fraud_flags' => 'reseller',
        'client_lifecycle' => 'reseller',
        'commission_stats' => 'reseller',
        'compliance_calendar' => 'admin',
        'compliance_packs' => 'admin',
        'compliance_reports' => 'admin',
        'consignment_stats' => 'reseller',
        'consolidation' => 'admin',
        'contracts_expiring' => 'admin',
        'copilot' => 'admin',
        'copy_drafts' => 'admin',
        'copy_stats' => 'reseller',
        'csat' => 'reseller',
        'dbt_models' => 'admin',
        'developer_apps' => 'admin',
        'device_cleanup_stats' => 'reseller',
        'digest' => 'admin',
        'digest_stats' => 'reseller',
        'expense_stats' => 'reseller',
        'experiment_stats' => 'both',
        'extraction_queue' => 'admin',
        'family_stats' => 'reseller',
        'faq_drafts' => 'reseller',
        'feature_adoption' => 'admin',
        'feedback_summary' => 'reseller',
        'feedback_widget' => 'reseller',
        'financing_stats' => 'reseller',
        'forecast' => 'admin',
        'forensics' => 'admin',
        'franchise_checklists' => 'reseller',
        'fraud_score' => 'admin',
        'gift_stats' => 'reseller',
        'goal_progress' => 'reseller',
        'group_buy_stats' => 'reseller',
        'growth_actions' => 'reseller',
        'health_score' => 'reseller',
        'history_stats' => 'reseller',
        'image_stats' => 'reseller',
        'import_export_stats' => 'reseller',
        'investor_metrics' => 'reseller',
        'investor_pack_data' => 'reseller',
        'journey_funnel' => 'admin',
        'legal_docs' => 'reseller',
        'locale_stats' => 'reseller',
        'loyalty_stats' => 'reseller',
        'loyalty_tiers' => 'admin',
        'macro_runs' => 'admin',
        'market_benchmarks' => 'admin',
        'marketplace_listings' => 'reseller',
        'model_usage' => 'admin',
        'nps' => 'reseller',
        'okr_progress' => 'admin',
        'onboarding_risk' => 'admin',
        'onboarding_stats' => 'reseller',
        'open_incidents' => 'admin',
        'payment_failure_explanations' => 'admin',
        'peer_benchmarks' => 'reseller',
        'peer_learning' => 'reseller',
        'plan_sections' => 'reseller',
        'playbook_progress' => 'reseller',
        'pnl' => 'admin',
        'postmortems' => 'admin',
        'prepaid_card_stats' => 'reseller',
        'price_advisor' => 'reseller',
        'pricing_advice' => 'admin',
        'promo_ideas' => 'reseller',
        'push_stats' => 'reseller',
        'quick_action_stats' => 'reseller',
        'radius_realms' => 'admin',
        'regional_currencies' => 'admin',
        'regional_outages' => 'admin',
        'regions' => 'admin',
        'report_library' => 'reseller',
        'reseller_health' => 'admin',
        'reseller_summary' => 'admin',
        'residency' => 'admin',
        'revenue_forecast' => 'reseller',
        'revenue_leaks' => 'admin',
        'reward_stats' => 'reseller',
        'saved_view_stats' => 'reseller',
        'scheduled_runs' => 'reseller',
        'scim_directories' => 'admin',
        'segment_sizes' => 'reseller',
        'session_alerts' => 'reseller',
        'session_pauses' => 'reseller',
        'sharing_flags' => 'reseller',
        'sla_credits' => 'admin',
        'staff_dashboards' => 'reseller',
        'stop_state' => 'reseller',
        'sub_reseller_stats' => 'reseller',
        'supplier_stats' => 'reseller',
        'support_copilot' => 'admin',
        'takings_today' => 'reseller',
        'tax_remittance_report' => 'admin',
        'tax_summary' => 'reseller',
        'team_performance' => 'admin',
        'template_stats' => 'reseller',
        'tenant_switch_stats' => 'reseller',
        'threat_feeds' => 'admin',
        'translation_memory' => 'admin',
        'translation_stats' => 'reseller',
        'triage' => 'admin',
        'upsell' => 'admin',
        'usage_digest_stats' => 'reseller',
        'vip_clients' => 'reseller',
        'voice_stats' => 'reseller',
        'wallet_stats' => 'reseller',
        'webauthn' => 'admin',
        'weekly_digest' => 'reseller',
        'whitelist_stats' => 'reseller',
        'widget_stats' => 'reseller',
        'winback_audience' => 'reseller',
        'workflow_runs' => 'reseller',
    ];

    public static function knows(string $key, string $portal): bool
    {
        $scope = self::REGISTRY[$key] ?? null;
        return $scope !== null && ($scope === 'both' || $scope === $portal);
    }

    /** @param array<string, mixed> $params query-string parameters (days, tenant, q, payment, ticket, reseller_id, ...) */
    public static function get(string $key, int $tenantId, string $portal, array $params = []): array
    {
        $portal = $portal === 'reseller' ? 'reseller' : 'admin';
        $ctx = new InsightContext($portal, $tenantId, $params);
        if (! self::knows($key, $portal)) {
            return $ctx->thin($key, 'There is no insight named "'.$key.'" for this console.');
        }
        $service = $portal === 'reseller' ? new ResellerInsights() : new AdminInsights();
        try {
            $doc = $service->{Str::camel($key)}($ctx);
        } catch (Throwable $e) {
            report($e);
            return $ctx->thin($key, 'The numbers behind this page could not be computed right now ('.class_basename($e).'). Nothing was changed; reopen the page in a minute.');
        }
        $doc['key'] = $key;
        $doc['portal'] = $portal;
        $doc['blocking'] = false;
        return $doc;
    }
}
