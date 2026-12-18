"""EXTENDED ADMIN (super admin) feature set — table spec.

One compact definition per table; generate.py turns it into the Laravel migration and the RecordCatalog entries so the
database, the API and the console pages never drift apart. Re-run `python3 scripts/extended_admin/generate.py` after
editing this file.

Column tokens (name:kind[:len][=default]):
  s  string      t  text (nullable)      j  json (nullable)      b  boolean (=default)   i  integer (nullable)
  ui unsigned int   ub unsigned bigint (money / counters)   d  decimal(16,4)   ts timestamp (nullable)   dt timestamps()
  rid  reseller_id (nullable FK, null on delete)   uid  created_by (nullable FK users)   name:fid:table  nullable FK
  uniq:a,b | idx:a,b  trailing modifiers (no leading name)
"""

TABLES = {
    # ---------------------------------------------------------------- G. Reseller lifecycle & governance
    'reseller_applications': ['rid', 'status:s20=pending', 'uid:reviewer_id', 'ts:sla_due_at', 'ts:decided_at', 'reason_code:s40', 'note:t', 'source:s40', 'dt', 'idx:status', 'uniq:reseller_id'],
    'kyc_documents': ['rid', 'kind:s40', 'file_name:s190', 'reference:s80', 'ocr_data:j', 'status:s20=pending', 'ts:expires_at', 'uid:reviewer_id', 'checklist:j', 'note:t', 'dt', 'idx:status'],
    'reseller_risk_scores': ['rid', 'score:i', 'band:s12', 'factors:j', 'status:s20=flagged', 'uid:reviewed_by', 'review_note:t', 'ts:reviewed_at', 'dt', 'uniq:reseller_id'],
    'reseller_lifecycle_events': ['rid', 'type:s40', 'actor_id:ui', 'meta:j', 'note:t', 'ts:created_at', 'idx:type', 'idx:reseller_id'],
    'suspension_reasons': ['code:s40', 'title:s120', 'template:t', 'grace_days:ui=0', 'notify:b=1', 'active:b=1', 'dt', 'uniq:code'],
    'tier_change_requests': ['rid', 'from_plan_id:fid:platform_plans', 'to_plan_id:fid:platform_plans', 'status:s20=requested', 'proration_amount_minor:ub', 'invoice_id:ui', 'uid:decided_by', 'ts:decided_at', 'note:t', 'dt', 'idx:status'],
    'reactivation_appeals': ['rid', 'reason:t', 'status:s20=open', 'penalty_minor:ub', 'uid:decided_by', 'ts:decided_at', 'note:t', 'dt', 'idx:status'],
    'reseller_deletions': ['rid', 'uid:requested_by', 'ts:soft_deleted_at', 'ts:export_until', 'ts:purge_at', 'ts:purged_at', 'reason:t', 'dt', 'uniq:reseller_id'],
    'reseller_notes': ['rid', 'uid:author_id', 'kind:s20=support', 'body:t', 'dt', 'idx:reseller_id'],
    'reseller_tags': ['name:s60', 'color:s20=#0754e8', 'description:s190', 'dt', 'uniq:name'],
    'reseller_tag_links': ['rid', 'tag_id:fid:reseller_tags', 'dt', 'uniq:reseller_id,tag_id'],
    'success_managers': ['name:s120', 'email:s190', 'phone:s32', 'team:s60', 'active:b=1', 'dt'],
    'reseller_referrals': ['referrer_reseller_id:rid', 'referred_reseller_id:rid', 'commission_bps:ui', 'status:s20=pending', 'dt', 'uniq:referred_reseller_id'],
    'reseller_hierarchy': ['parent_reseller_id:rid', 'child_reseller_id:rid', 'enabled:b=1', 'split_bps:ui', 'dt', 'uniq:child_reseller_id'],
    'whitelabel_licenses': ['rid', 'custom_domain:s190', 'sender_domain:s190', 'badge_removed:b=0', 'status:s20=active', 'ts:issued_at', 'ts:expires_at', 'dt', 'uniq:reseller_id'],
    'tos_versions': ['version:s20', 'title:s160', 'body:t', 'forced:b=0', 'ts:published_at', 'active:b=1', 'dt', 'uniq:version'],
    'tos_acceptances': ['rid', 'version_id:fid:tos_versions', 'accepted_by:s190', 'ip:s45', 'ts:accepted_at', 'idx:reseller_id'],
    # ---------------------------------------------------------------- H. Licensing, packages & monetization
    'license_addons': ['code:s60', 'name:s120', 'description:t', 'price_minor:ub', 'currency:s8=KES', 'billing_period:s20=monthly', 'active:b=1', 'sort:ui=100', 'dt', 'uniq:code'],
    'reseller_addon_subscriptions': ['rid', 'addon_id:fid:license_addons', 'status:s20=active', 'quantity:ui=1', 'ts:starts_at', 'ts:ends_at', 'invoice_id:ui', 'dt', 'idx:reseller_id'],
    'usage_meter_events': ['rid', 'metric:s40', 'quantity:d', 'period:s20', 'unit_price_minor:ub', 'amount_minor:ub', 'invoice_id:ui', 'dt', 'idx:metric', 'idx:reseller_id'],
    'trial_extensions': ['rid', 'days:ui', 'reason:t', 'actor_id:ui', 'dt', 'idx:reseller_id'],
    'license_promos': ['code:s40', 'description:t', 'kind:s30=percent', 'value:d', 'plan_scope:j', 'ts:starts_at', 'ts:ends_at', 'active:b=1', 'uses:ui=0', 'max_uses:ui', 'dt', 'uniq:code'],
    'reseller_wallets': ['rid', 'balance_minor:ub=0', 'currency:s8=KES', 'auto_recharge:b=0', 'threshold_minor:ub', 'amount_minor:ub', 'method:s40', 'dt', 'uniq:reseller_id'],
    'wallet_transactions': ['rid', 'kind:s20=topup', 'amount_minor:ub', 'balance_after:ub', 'currency:s8=KES', 'reference:s80', 'method:s40', 'note:t', 'actor_id:ui', 'ts:created_at', 'idx:reseller_id'],
    'invoice_templates': ['name:s120', 'locale:s10=en', 'subject:s190', 'body:t', 'tax_label:s80', 'footer:t', 'is_default:b=0', 'dt'],
    'dunning_schedules': ['name:s120', 'steps:j', 'escalate_suspend:b=0', 'active:b=1', 'dt'],
    'dunning_runs': ['rid', 'invoice_id:ui', 'step:ui', 'channel:s20=email', 'ts:sent_at', 'note:t', 'idx:reseller_id'],
    'credit_notes': ['rid', 'invoice_id:ui', 'amount_minor:ub', 'currency:s8=KES', 'reason:t', 'status:s20=issued', 'actor_id:ui', 'dt', 'idx:reseller_id'],
    'enterprise_quotes': ['rid', 'title:s160', 'amount_minor:ub', 'currency:s8=KES', 'period:s20=monthly', 'items:j', 'status:s20=draft', 'approved_by:ui', 'ts:valid_until', 'note:t', 'dt', 'idx:status'],
    'contracts': ['rid', 'title:s160', 'file_name:s190', 'ts:signed_at', 'ts:renews_at', 'value_minor:ub', 'status:s20=active', 'note:t', 'dt', 'idx:reseller_id'],
    # ---------------------------------------------------------------- I. Payment & financial operations
    'gateway_status_checks': ['provider:s40', 'status:s20=up', 'latency_ms:ui', 'note:t', 'ts:checked_at', 'idx:provider'],
    'payouts': ['rid', 'amount_minor:ub', 'currency:s8=KES', 'method:s40', 'status:s20=requested', 'requested_by:ui', 'approved_by:ui', 'second_approved_by:ui', 'reference:s80', 'note:t', 'ts:paid_at', 'dt', 'idx:status'],
    'disputes': ['rid', 'billing_payment_id:ui', 'gateway:s40', 'reason:t', 'status:s20=open', 'amount_minor:ub', 'evidence:j', 'note:t', 'ts:opened_at', 'ts:resolved_at', 'dt', 'idx:status'],
    'manual_credit_entries': ['rid', 'amount_minor:ub', 'currency:s8=KES', 'reason:t', 'actor_id:ui', 'reference:s80', 'two_factor_at:ts', 'dt', 'idx:reseller_id'],
    'fee_policies': ['gateway:s40', 'tier_scope:j', 'bearer:s20=platform', 'percent:d', 'fixed_minor:ub', 'active:b=1', 'dt'],
    'fx_overrides': ['base:s3', 'quote:s3', 'rate:d', 'markup_bps:ui=0', 'provider:s40', 'ts:synced_at', 'active:b=1', 'dt', 'uniq:base,quote'],
    'tax_remittances': ['period:s20', 'country:s4', 'tax_type:s20', 'collected_minor:ub', 'filed_minor:ub', 'status:s20=due', 'ts:filed_at', 'reference:s80', 'dt'],
    'balance_statements': ['rid', 'period:s20', 'opening_minor:ub', 'closing_minor:ub', 'file_name:s190', 'ts:generated_at', 'dt', 'idx:reseller_id'],
    'settlement_reports': ['rid', 'period:s20', 'gross_minor:ub', 'fees_minor:ub', 'net_minor:ub', 'status:s20=generated', 'ts:generated_at', 'dt', 'idx:reseller_id'],
    'escrow_holds': ['rid', 'billing_payment_id:ui', 'amount_minor:ub', 'ts:held_until', 'ts:released_at', 'status:s20=held', 'note:t', 'dt', 'idx:status'],
    'anomaly_flags': ['rid', 'kind:s40', 'severity:s20=medium', 'subject_type:s40', 'subject_id:s80', 'description:t', 'meta:j', 'status:s20=open', 'ts:created_at', 'idx:status'],
    # ---------------------------------------------------------------- J. Support operations
    'support_inbox_items': ['rid', 'source:s20=ticket', 'reference:s80', 'subject:s190', 'assignee_id:ui', 'priority:s20=normal', 'status:s20=open', 'ts:sla_due_at', 'meta:j', 'dt', 'idx:status', 'idx:reference'],
    'assignment_rules': ['name:s120', 'topic:s60', 'tier_scope:j', 'language:s10', 'max_load:ui', 'assign_to_role:s60', 'priority:ui=100', 'active:b=1', 'dt'],
    'sla_policies': ['tier_scope:j', 'first_response_minutes:ui', 'resolution_minutes:ui', 'breach_alert:b=1', 'escalate_to:s120', 'active:b=1', 'dt'],
    'canned_responses': ['title:s160', 'category:s60', 'body:t', 'variables:j', 'dt'],
    'ticket_categories': ['code:s40', 'label:s80', 'custom_fields:j', 'sla_policy_id:fid:sla_policies', 'active:b=1', 'dt', 'uniq:code'],
    'ticket_internal_notes': ['ticket_ref:s80', 'author_id:ui', 'body:t', 'mentions:j', 'dt', 'idx:ticket_ref'],
    'escalation_chains': ['name:s120', 'levels:j', 'active:b=1', 'dt'],
    'csat_surveys': ['rid', 'ticket_ref:s80', 'rating:ui', 'comment:t', 'ts:created_at', 'idx:reseller_id'],
    'chat_widgets': ['name:s120', 'channel:s20=in_app', 'hours:s80', 'welcome_message:t', 'enabled:b=1', 'dt'],
    'ticket_macros': ['name:s120', 'trigger:j', 'actions:j', 'active:b=1', 'dt'],
    'ticket_links': ['from_ref:s80', 'to_ref:s80', 'kind:s20=link', 'note:t', 'dt'],
    'feedback_ideas': ['rid', 'title:s160', 'body:t', 'status:s20=triaged', 'votes:ui=0', 'dt', 'idx:status'],
    # ---------------------------------------------------------------- K. Compliance, legal & data governance
    'compliance_cases': ['rid', 'type:s20=access', 'requester:s190', 'status:s20=open', 'ts:sla_due_at', 'assigned_to:ui', 'resolution:t', 'export_file:s190', 'dt', 'idx:status'],
    'consent_records': ['rid', 'subject_type:s20=reseller', 'subject_id:ui', 'consent_type:s20=tos', 'granted:b=1', 'version:s20', 'ip:s45', 'ts:recorded_at', 'idx:reseller_id'],
    'breach_incidents': ['title:s160', 'severity:s20=medium', 'status:s20=open', 'ts:detected_at', 'affected_resellers:j', 'checklist:j', 'ts:notified_at', 'report:t', 'note:t', 'dt'],
    'data_regions': ['code:s10', 'name:s120', 'country:s4', 'rules:j', 'active:b=1', 'dt', 'uniq:code'],
    'dpa_records': ['rid', 'version:s20', 'signer_email:s190', 'status:s20=sent', 'file_name:s190', 'ts:signed_at', 'dt', 'idx:reseller_id'],
    'legal_documents': ['kind:s20=tos', 'version:s20', 'title:s160', 'body:t', 'forced:b=0', 'ts:published_at', 'active:b=1', 'dt'],
    'subprocessors': ['name:s120', 'purpose:s190', 'country:s4', 'data_types:s190', 'url:s190', 'active:b=1', 'dt'],
    'pentest_records': ['vendor:s120', 'ts:tested_at', 'scope:t', 'findings:j', 'status:s20=open', 'ts:remediation_due', 'report:s190', 'dt'],
    'vulnerabilities': ['cve:s40', 'package:s120', 'severity:s20=medium', 'introduced_in:s40', 'status:s20=open', 'ts:remediated_at', 'ts:sla_due', 'dt', 'idx:status'],
    # ---------------------------------------------------------------- L. System operations & reliability
    'scheduler_heartbeats': ['task:s80', 'expected_every_minutes:ui', 'ts:last_run_at', 'status:s20=ok', 'note:t', 'uniq:task'],
    'rate_limit_rules': ['endpoint:s120', 'scope:s20=reseller', 'limit:ui', 'window_seconds:ui=60', 'active:b=1', 'dt'],
    'cache_inspections': ['driver:s20', 'keys:ui', 'hit_rate:d', 'ts:taken_at', 'note:t'],
    'slow_queries': ['fingerprint:s190', 'avg_ms:d', 'calls:ub', 'recommendation:t', 'ts:first_seen', 'ts:last_seen', 'idx:fingerprint'],
    'error_reports': ['source:s20=log', 'fingerprint:s120', 'message:t', 'count:ub', 'affected_resellers:j', 'status:s20=open', 'ts:first_seen', 'ts:last_seen', 'idx:status'],
    'dr_drills': ['title:s160', 'ts:scheduled_at', 'ts:completed_at', 'checklist:j', 'result:t', 'status:s20=planned', 'dt'],
    'cost_entries': ['rid', 'period:s20', 'category:s30', 'quantity:d', 'unit_cost_minor:ub', 'total_minor:ub', 'dt', 'idx:reseller_id'],
    'regions': ['code:s10', 'name:s120', 'country:s4', 'status:s20=active', 'traffic_share:ui', 'failover_priority:ui', 'dt', 'uniq:code'],
    'oncall_schedules': ['name:s120', 'rotation:j', 'timezone:s60=Africa/Nairobi', 'ts:start_at', 'active:b=1', 'dt'],
    'oncall_shifts': ['schedule_id:fid:oncall_schedules', 'admin_name:s120', 'contact:s120', 'ts:start_at', 'ts:end_at', 'dt'],
    'maintenance_modes': ['subsystem:s40', 'message:t', 'enabled:b=0', 'ts:until', 'dt', 'uniq:subsystem'],
    # ---------------------------------------------------------------- M. Security & access control (admin-side)
    'admin_invites': ['email:s190', 'role:s40=admin', 'invited_by:ui', 'token_hash:s64', 'ts:expires_at', 'ts:accepted_at', 'dt'],
    'admin_roles': ['code:s40', 'name:s120', 'permissions:j', 'system:b=0', 'dt', 'uniq:code'],
    'admin_role_assignments': ['user_id:fid:users', 'role_code:s40', 'dt', 'uniq:user_id,role_code'],
    'admin_ip_allowlist': ['user_id:fid:users', 'cidr:s64', 'note:t', 'active:b=1', 'dt'],
    'session_policies': ['scope:s20=admin', 'max_sessions:ui', 'idle_timeout_minutes:ui', 'ts:force_logout_at', 'active:b=1', 'dt'],
    'breakglass_sessions': ['requested_by:ui', 'second_approver_id:ui', 'reason:t', 'status:s20=requested', 'ts:started_at', 'ts:ends_at', 'dt', 'idx:status'],
    'security_incidents': ['kind:s40', 'severity:s20=medium', 'actor:s120', 'ip:s45', 'description:t', 'status:s20=open', 'meta:j', 'ts:created_at', 'idx:status'],
    'hardening_checklists': ['release:s40', 'item:s160', 'status:s20=todo', 'checked_by:ui', 'ts:checked_at', 'note:t', 'dt'],
    # ---------------------------------------------------------------- N. Marketing, communications & growth
    'broadcasts': ['channel:s20=email', 'audience:j', 'subject:s190', 'body:t', 'status:s20=draft', 'ts:scheduled_at', 'ts:sent_at', 'sent_count:ui=0', 'created_by:ui', 'dt'],
    'push_subscriptions': ['endpoint:t', 'p256dh:t', 'auth:t', 'user_id:fid:users', 'ts:created_at'],
    'onboarding_sequences': ['name:s120', 'trigger:s40=signup', 'steps:j', 'active:b=1', 'dt'],
    'nps_surveys': ['period:s20', 'question:s190', 'sent:ui=0', 'responses:ui=0', 'score:d', 'ts:created_at'],
    'nps_responses': ['rid', 'survey_id:fid:nps_surveys', 'score:ui', 'comment:t', 'ts:created_at', 'idx:reseller_id'],
    # ---------------------------------------------------------------- O. Reporting & BI
    'saved_reports': ['name:s120', 'metric:s60', 'filters:j', 'schedule:s40', 'format:s10=pdf', 'owner_id:ui', 'dt'],
    'benchmark_snapshots': ['period:s20', 'metric:s60', 'platform_avg:d', 'note:t', 'ts:taken_at'],
    'forecasts': ['metric:s60', 'horizon_days:ui', 'method:s40=linear', 'value:d', 'lower:d', 'upper:d', 'note:t', 'ts:generated_at'],
    'warehouse_exports': ['destination:s30=bigquery', 'status:s20=pending', 'rows:ub', 'ts:started_at', 'ts:finished_at', 'note:t', 'dt'],
    # ---------------------------------------------------------------- P. Integrations & extensibility
    'integration_links': ['provider:s40', 'name:s120', 'config:j', 'status:s20=disconnected', 'ts:last_sync_at', 'note:t', 'dt'],
    'plugins': ['name:s120', 'vendor:s120', 'version:s20', 'signature_valid:b=0', 'enabled:b=0', 'permissions:j', 'ts:installed_at', 'dt'],
    # ---------------------------------------------------------------- Q. Operations & workflow automation
    'workflow_automations': ['name:s120', 'trigger:s80', 'conditions:j', 'actions:j', 'active:b=1', 'runs:ub=0', 'ts:last_run_at', 'dt'],
    'internal_tasks': ['title:s160', 'assignee_id:fid:users', 'ts:due_at', 'checklist:j', 'status:s20=todo', 'related_type:s40', 'related_id:s80', 'note:t', 'dt', 'idx:status'],
    'scheduled_actions': ['action:s80', 'subject_type:s40', 'subject_id:s80', 'ts:run_at', 'payload:j', 'status:s20=scheduled', 'created_by:ui', 'dt', 'idx:status'],
    'approval_flows': ['name:s120', 'trigger:s80', 'steps:j', 'active:b=1', 'dt'],
    'approval_requests': ['flow_id:fid:approval_flows', 'trigger:s80', 'subject:s190', 'requester_id:ui', 'approvers:j', 'status:s20=pending', 'ts:decided_at', 'note:t', 'dt', 'idx:status'],
    'internal_threads': ['subject_type:s40=reseller', 'subject_id:s80', 'author_id:ui', 'body:t', 'parent_id:ui', 'dt', 'idx:subject_id'],
    'runbooks': ['title:s160', 'incident:s160', 'steps:j', 'created_by:ui', 'dt'],
    'change_log_entries': ['title:s160', 'environment:s20=production', 'risk:s20=low', 'ts:rolled_out_at', 'rollback_notes:t', 'actor_id:ui', 'status:s20=done', 'dt'],
    # ---------------------------------------------------------------- R. Localization & regional ops
    'regional_rules': ['country:s4', 'kind:s40', 'value:j', 'active:b=1', 'dt', 'idx:country'],
    # ---------------------------------------------------------------- S. Reseller enablement & training
    'guided_tours': ['role:s40=reseller', 'name:s120', 'steps:j', 'active:b=1', 'dt'],
    'tour_progress': ['user_id:fid:users', 'tour_id:fid:guided_tours', 'ts:completed_at', 'uniq:user_id,tour_id'],
    'academy_courses': ['title:s160', 'level:s20=beginner', 'summary:t', 'lessons:j', 'quiz:j', 'certificate_template:s120', 'published:b=0', 'dt'],
    'course_enrollments': ['course_id:fid:academy_courses', 'user_id:fid:users', 'progress:ui=0', 'ts:completed_at', 'certificate_code:s40', 'dt', 'idx:user_id'],
    'template_marketplace_items': ['kind:s20=package', 'name:s120', 'body:j', 'shared_by_reseller_id:rid', 'published:b=0', 'downloads:ui=0', 'rating:d', 'dt'],
    'forum_threads': ['rid', 'title:s160', 'body:t', 'status:s20=published', 'moderation_note:t', 'dt', 'idx:status'],
    'office_hours_slots': ['ts:starts_at', 'ts:ends_at', 'host:s120', 'capacity:ui=1', 'booked_by:s190', 'status:s20=open', 'dt'],
    'webinars': ['title:s160', 'ts:starts_at', 'host:s120', 'meeting_url:s190', 'registrations:ui=0', 'attendance:ui=0', 'recording_url:s190', 'dt'],
    'api_playground_samples': ['name:s120', 'method:s10=GET', 'path:s190', 'body:j', 'description:t', 'dt'],
    'sample_data_presets': ['name:s120', 'description:t', 'counts:j', 'active:b=1', 'dt'],
    # ---------------------------------------------------------------- T. Advanced reseller controls
    'sender_domains': ['rid', 'domain:s190', 'spf:b=0', 'dkim:b=0', 'dmarc:b=0', 'ts:verified_at', 'status:s20=pending', 'dt', 'uniq:reseller_id,domain'],
    'reseller_subdomains': ['rid', 'subdomain:s120', 'status:s20=active', 'ts:reassigned_at', 'dt', 'uniq:subdomain'],
    'api_tiers': ['tier_scope:j', 'rate_limit:ui', 'sandbox_keys:b=1', 'active:b=1', 'dt'],
    'permission_templates': ['name:s80', 'role:s40=cashier', 'permissions:j', 'system:b=0', 'dt'],
    'password_policies': ['scope:s20=platform', 'max_age_days:ui=90', 'min_length:ui=12', 'enforced:b=0', 'dt'],
    'ip_restrictions': ['rid', 'cidr:s64', 'country:s4', 'active:b=1', 'note:t', 'dt', 'idx:reseller_id'],
    # ---------------------------------------------------------------- U. AI (settings; insights are computed from live data)
    'ai_settings': ['provider:s40=heuristic', 'model:s80', 'enabled:b=1', 'external_key_set:b=0', 'note:t', 'dt'],
    # ---------------------------------------------------------------- V. Partner & ecosystem management
    'partners': ['kind:s20=vendor', 'name:s120', 'contact:s190', 'country:s4', 'commission_bps:ui', 'status:s20=active', 'certified:b=0', 'note:t', 'dt', 'idx:kind'],
    'partner_referrals': ['partner_id:fid:partners', 'reseller_id:rid', 'status:s20=joined', 'commission_minor:ub', 'dt', 'idx:partner_id'],
    'channel_assignments': ['partner_id:fid:partners', 'reseller_id:rid', 'ts:assigned_at', 'uniq:reseller_id'],
    'hardware_products': ['name:s160', 'partner_id:fid:partners', 'price_minor:ub', 'currency:s8=KES', 'stock:ui', 'dropship_url:s190', 'active:b=1', 'dt'],
    'community_events': ['kind:s20=webinar', 'title:s160', 'ts:starts_at', 'location:s120', 'capacity:ui', 'registrations:ui=0', 'dt'],
    'case_studies': ['rid', 'title:s160', 'summary:t', 'body:t', 'published:b=0', 'url:s190', 'dt'],
}

# Columns added to existing tables.
EXTRA_COLUMNS = {
    'resellers': ["success_manager_id:fid:success_managers", "risk_band:s12", "probation_until:ts", "grace_days:ui=0", "deleted_at:ts", "parent_reseller_id:rid"],
    'platform_plans': ["feature_flags:j", "trial_days:ui=14", "highlight:s190"],
}
