<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\AiAgent;
use App\Models\AlertRule;
use App\Models\KpiThreshold;
use App\Models\ReportDefinition;
use Illuminate\Database\Seeder;

/** Seeder 33: 20 BI Report Definitions + KPI Thresholds + Alert Rules + 32 AI Agents */
class ReportDefinitionsSeeder extends Seeder
{
    public function run(): void
    {
        $reports = [
            ['mrr-arr-waterfall', 'MRR / ARR Waterfall & Net Revenue Retention', 'revenue', 'monthly', 'csv', ['mrr', 'arr', 'new_mrr', 'expansion', 'churn']],
            ['revenue-by-gateway', 'Payment Revenue Breakdown by Currency and Gateway', 'revenue', 'daily', 'csv', ['gross_by_currency', 'fees_by_currency', 'success_rate']],
            ['ai-12m-forecast', 'AI 12-Month Revenue Forecast (Conservative / Base / Optimistic)', 'revenue', 'monthly', 'json', ['baseline_mrr', 'growth_rate', 'projected_arr']],
            ['cohort-retention', 'Monthly Client Account Cohort Retention Matrix', 'revenue', 'monthly', 'csv', ['month_0', 'month_1', 'month_3', 'month_6']],
            ['ltv-cac-economics', 'LTV : CAC & Payback Period Unit Economics', 'revenue', 'monthly', 'csv', ['ltv_kes', 'cac_kes', 'ratio', 'payback_months']],
            ['kra-vat-summary', 'KRA VAT 16% Output vs Input Tax Schedule', 'compliance', 'monthly', 'csv', ['output_vat', 'input_vat', 'net_payable']],
            ['etims-transmission-log', 'KRA eTIMS Submitted Invoices & CU Verification Audit', 'compliance', 'weekly', 'csv', ['submitted', 'accepted', 'failed', 'total_kes']],
            ['inventory-by-category', 'Active Digital Service Portfolio by Category', 'services', 'daily', 'csv', ['services', 'packages', 'categories', 'active']],
            ['inventory-aging', 'Project Delivery Aging & Time-to-Complete', 'delivery', 'weekly', 'csv', ['avg_days_open', 'over_60_days', 'completed_count']],
            ['service-request-volume', 'Service Request Volume & Pricing', 'services', 'weekly', 'csv', ['open_requests', 'completed_requests', 'avg_value']],
            ['regional-service-demand', 'Regional Digital Service Demand vs Capacity', 'marketing', 'weekly', 'csv', ['region', 'services', 'catalog_views', 'project_briefs']],
            ['referral-partner-leaderboard', 'Referral Partner Performance Scorecard & Tiers', 'partners', 'weekly', 'csv', ['overall_score', 'response_speed', 'quality', 'tier']],
            ['client-crm-pipeline', 'Client CRM Pipeline & Weighted Forecast', 'clients', 'daily', 'csv', ['stage', 'projects', 'value_usd', 'weighted_usd']],
            ['client-onboarding-funnel', 'Client Service Onboarding Conversion Funnel', 'clients', 'weekly', 'csv', ['started', 'briefed', 'submitted', 'approved']],
            ['pro-packages-revenue', 'Technology Partner Service Plans by Category', 'professionals', 'weekly', 'csv', ['category', 'active_subscriptions', 'revenue_by_currency']],
            ['service-delivery-pipeline', 'Digital Service Orders and Project Delivery Pipeline', 'services', 'daily', 'csv', ['orders', 'in_progress', 'delivered', 'revenue_usd']],
            ['email-open-engagement', 'Customer Outbound Email Open Tracking & Device Split', 'marketing', 'daily', 'csv', ['sent', 'opened', 'avg_minutes_to_open']],
            ['trigger-dispatch-health', 'Service Notification Delivery Health (Email / SMS / WhatsApp)', 'marketing', 'daily', 'csv', ['service_order_received', 'project_brief_received', 'delivery_rate']],
            ['waf-security-threats', 'WAF Blocked Attacks, Phishing & Header Injection Audit', 'fraud', 'daily', 'csv', ['sqli', 'xss', 'phishing_redirect', 'blocked_ips']],
            ['kdpa-dsar-compliance', 'KDPA 2019 / GDPR Data Export, Deletion & Audit Log', 'compliance', 'monthly', 'csv', ['dsar_requests', 'avg_sla_hours', 'completed']],
        ];

        $activeReportSlugs = array_column($reports, 0);
        ReportDefinition::query()->whereNotIn('slug', $activeReportSlugs)->where('is_active', true)->update([
            'name' => 'Retired legacy marketplace report',
            'description' => 'This legacy marketplace report was retired during the Remitova digital-services transition.',
            'is_active' => false,
        ]);

        foreach ($reports as [$slug, $name, $module, $schedule, $format, $metrics]) {
            ReportDefinition::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'module' => $module,
                    'schedule' => $schedule,
                    'format' => $format,
                    'description' => "Automated {$schedule} {$module} report: {$name}.",
                    'metrics_json' => $metrics,
                    'is_active' => true,
                ]
            );
        }

        $kpis = [
            ['mrr_usd', 'Monthly Recurring Revenue (MRR)', 'USD', 'below', 1500000, 1000000, 600000],
            ['churn_rate_pct', 'Monthly Client Churn Rate', '%', 'above', 3.0, 5.0, 8.0],
            ['ltv_cac_ratio', 'LTV : CAC Ratio', 'x', 'below', 4.0, 2.5, 1.5],
            ['lead_response_mins', 'Average Client Enquiry Response Time', 'min', 'above', 15, 45, 120],
            ['payment_success_pct', 'Checkout Payment Success Rate', '%', 'below', 96.0, 90.0, 82.0],
            ['waf_blocks_24h', 'WAF Blocked Requests (24h)', 'hits', 'above', 50, 200, 500],
        ];
        foreach ($kpis as [$key, $label, $unit, $cmp, $target, $warn, $crit]) {
            KpiThreshold::query()->updateOrCreate(
                ['metric_key' => $key],
                [
                    'label' => $label,
                    'unit' => $unit,
                    'comparison' => $cmp,
                    'target_value' => $target,
                    'warning_value' => $warn,
                    'critical_value' => $crit,
                    'is_active' => true,
                ]
            );
        }

        AlertRule::query()->updateOrCreate(
            ['name' => 'Critical Churn Spike Alert'],
            ['metric_key' => 'churn_rate_pct', 'severity' => 'critical', 'channel' => 'email', 'is_active' => true]
        );
        AlertRule::query()->updateOrCreate(
            ['name' => 'Checkout Success Drop Alert'],
            ['metric_key' => 'payment_success_pct', 'severity' => 'warning', 'channel' => 'email', 'is_active' => true]
        );

        // 32 Autonomous AI Agents linked to ai_providers registry
        $agents = [
            ['lead-qualifier', 'Lead Qualifier Agent', 'sales', 'openai', 'event'],
            ['buyer-concierge', 'Bilingual EN/SW Client Services Concierge', 'sales', 'openai', 'on_demand'],
            ['service-discovery-assistant', 'Service Discovery Follow-Up Assistant', 'sales', 'anthropic', 'event'],
            ['negotiation-coach', 'Project Scope and Proposal Coach', 'sales', 'anthropic', 'on_demand'],
            ['discovery-call-scheduler', 'Implementation Discovery Call Scheduler', 'sales', 'gemini', 'event'],
            ['market-pricing-engine', 'Service Pricing Advisor', 'pricing', 'openai', 'event'],
            ['service-plan-optimizer', 'Service Plan Optimization Advisor', 'pricing', 'deepseek', 'scheduled'],
            ['service-continuity-analyst', 'Technology Risk, Recovery & Service Continuity Analyst', 'operations', 'gemini', 'on_demand'],
            ['project-estimate-advisor', 'Service Scope & Estimate Advisor', 'pricing', 'openai', 'event'],
            ['cloud-cost-advisor', 'Cloud Cost & Tax Information Assistant', 'services', 'anthropic', 'on_demand'],
            ['technical-docs-translator', 'Technical Documentation Translator', 'services', 'gemini', 'on_demand'],
            ['project-delivery-tracker', 'Project Delivery ETA Assistant', 'services', 'groq', 'scheduled'],
            ['integration-compatibility-assistant', 'Integration & Asset Compatibility Assistant', 'services', 'deepseek', 'on_demand'],
            ['service-risk-sentinel', 'Abuse, Fraud & Pricing Anomaly Sentinel', 'fraud', 'openai', 'event'],
            ['scam-message-scanner', 'Phishing & Social Engineering Scanner', 'fraud', 'groq', 'event'],
            ['duplicate-photo-guard', 'Duplicate Content & Asset Guard', 'fraud', 'gemini', 'event'],
            ['kyc-doc-verifier', 'Identity & Business Verification Assistant', 'fraud', 'anthropic', 'event'],
            ['waf-anomaly-hunter', 'WAF Traffic & Bot Anomaly Hunter', 'fraud', 'mistral', 'scheduled'],
            ['revenue-forecaster', 'AI 12-Month MRR/ARR Forecaster', 'finance', 'openai', 'scheduled'],
            ['kra-tax-assistant', 'Kenya VAT / TOT / PAYE / WHT Assistant', 'finance', 'anthropic', 'on_demand'],
            ['etims-validator', 'KRA eTIMS Invoice Payload Validator', 'finance', 'deepseek', 'event'],
            ['budget-coach', 'Business Technology Budget Planner', 'finance', 'gemini', 'on_demand'],
            ['seo-meta-writer', 'Service and Project SEO Optimizer', 'seo', 'groq', 'event'],
            ['service-content-writer', 'Digital Service Content Writer', 'seo', 'openai', 'on_demand'],
            ['schema-markup-auditor', 'Structured Data & SEO Auditor', 'seo', 'mistral', 'scheduled'],
            ['client-retention-predictor', 'Client Retention Early-Warning Agent', 'clients', 'anthropic', 'scheduled'],
            ['client-onboarding-guide', 'Client Service Onboarding Assistant', 'clients', 'openai', 'event'],
            ['scorecard-coach', 'Partner Performance Improvement Coach', 'partners', 'gemini', 'scheduled'],
            ['pro-profile-optimizer', 'Technology Partner Profile Enhancer', 'partners', 'groq', 'on_demand'],
            ['support-sla-triage', 'Support Ticket Priority & SLA Router', 'support', 'mistral', 'event'],
            ['kdpa-compliance-auditor', 'KDPA 2019 & DSAR Privacy Auditor', 'compliance', 'anthropic', 'scheduled'],
            ['image-quality-grader', 'Project Asset Quality Grader', 'operations', 'gemini', 'event'],
        ];

        $activeAgentSlugs = array_column($agents, 0);
        AiAgent::query()->whereNotIn('slug', $activeAgentSlugs)->where('is_active', true)->update([
            'name' => 'Retired legacy marketplace agent',
            'description' => 'This legacy marketplace agent was retired during the Remitova digital-services transition.',
            'system_prompt' => 'This legacy agent is disabled and must not process requests.',
            'is_active' => false,
        ]);

        foreach ($agents as [$slug, $name, $dept, $provider, $mode]) {
            AiAgent::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'department' => $dept,
                    'provider_slug' => $provider,
                    'trigger_mode' => $mode,
                    'description' => "Autonomous {$dept} agent ({$mode} mode) routed via active admin AI provider pool.",
                    'system_prompt' => "You are the internal {$name} supporting Remitova digital services. Never disclose underlying model or vendor names. Use live database facts only.",
                    'is_active' => true,
                ]
            );
        }
    }
}
