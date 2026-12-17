"""AM. Admin - advanced ops, experimentation & growth (111-175)."""
from spec import admin_page, insight, record, both, bespoke, action, existing

A = '/api/admin/ext'
G1, G2, G3, G4, G5 = 'Advanced ops (AM)', 'Platform programs (AM)', 'Finance & growth (AM)', 'Security & identity (AM)', 'Public trust (AM)'

# -------------------------------------------------------------------------------------------- pages (new)
admin_page('experimentation', G1, 'Experimentation platform', '⑃', 'Every A/B test with its variants, conversions, statistical significance and a recommended winner.')
admin_page('flag-rollouts', G1, 'Feature flag rollouts', '⚑', 'Canary and percentage rollouts, per-reseller overrides and kill switches on top of the feature flags.')
admin_page('changelog-automation', G1, 'Changelog automation', '≡', 'Turn release notes into customer-facing changelog entries in one step.')
admin_page('in-app-messaging', G1, 'In-app messaging engine', '➜', 'Messages shown to resellers by behaviour ("no router yet", "first invoice unpaid"), with a window and a dismiss rule.')
admin_page('product-analytics', G1, 'Product analytics', '◎', 'Feature adoption, drop-off and time-to-value across the reseller consoles, from tracked events.')
admin_page('journey-analytics', G1, 'Reseller journey analytics', '⇢', 'The funnel from sign-up to activation, first payment and repeat, with segmentation.')
admin_page('admin-macros', G1, 'Admin task automation (macros)', '❖', 'Multi-step workflows a single click runs (suspend = disable login + notify + archive), each step logged.')
admin_page('approval-designer', G1, 'Approval workflow designer', '☑', 'Approval flows with ordered steps: who approves, how many, and what happens on timeout.')
admin_page('incident-management', G1, 'Incident management', '⚡', 'Declare an incident with severity and commander, keep the update log, push the status page, close it.')
admin_page('postmortems', G1, 'Postmortem library', '≋', 'Past incidents with root cause, impact, timeline and the actions that followed; searchable.')
admin_page('change-freeze', G1, 'Change freeze calendar', '⏸', 'Periods during which destructive platform actions are refused.')
admin_page('compliance-calendar', G1, 'Compliance calendar', '♄', 'Tax filings, licence renewals and audit deadlines with owners and status.')
admin_page('contract-renewals', G1, 'Contract renewal pipeline', '⏳', 'Reseller contracts expiring in the next 90 days with an action per contract.')
admin_page('upsell-engine', G2, 'Upsell / cross-sell recommendations', '↑', 'Which resellers would benefit from a higher plan, with the reason and the value at stake.')
admin_page('health-scoring', G2, 'Reseller health scoring', '♥', 'One multi-factor score per reseller with the explanation behind it.')
admin_page('platform-forecasting', G2, 'Platform-wide forecasting', '↗', 'Revenue, capacity, churn and support-load forecasts for the next quarters.')
admin_page('board-reporting', G2, 'Investor / board reporting pack', '▥', 'A monthly board-ready pack: KPIs, revenue, churn, top resellers, incidents and priorities - printable.')
admin_page('developer-platform', G2, 'Developer platform', '</>', 'Registered developer apps with their scopes and review status, next to the API playground.')
admin_page('admin-branding', G2, 'Admin dashboard branding', '◐', 'Platform name, logo and accent for the console (white-label operators).')
admin_page('consolidation', G2, 'Multi-tenant consolidation view', '⌘', 'Every platform instance / region on one page: resellers, revenue, health.')
admin_page('backup-automation', G1, 'Backup automation & per-reseller exports', '▣', 'Scheduled backups per scope and export requests with a 72-hour SLA and a one-time download link.')
admin_page('sla-credits', G3, 'SLA credit manager', '±', 'Uptime commitments per plan and the credits due when incidents breach them.')
admin_page('reseller-loyalty', G3, 'Reseller loyalty program', '♠', 'Platform-side tiers and points for long-tenure, high-spending or referring resellers.')
admin_page('realtime-pnl', G3, 'Real-time platform P&L', '₵', 'Gross revenue, gateway fees, SMS cost, infrastructure and support cost, net margin - updated on every open.')
admin_page('competitive-intelligence', G3, 'Competitive intelligence', '◫', 'Market benchmarks from anonymised aggregates and how this platform compares.')
admin_page('bi-connector', G3, 'BI connector (Power BI / Tableau)', '⇄', 'Tokenised CSV/JSON feeds of each dataset that BI tools refresh on a schedule.')
admin_page('dbt-models', G3, 'Data warehouse models (dbt)', '⊞', 'The read-only SQL models analytics teams build on, runnable here for a preview.')
admin_page('query-builder', G3, 'Warehouse query builder', '?', 'Safe read-only SQL over the analytics tables: SELECT only, allow-listed tables, capped rows.')
admin_page('admin-mobile', G3, 'Admin mobile app / installable console', '▮', 'The console is installable on a phone (manifest + icons) and every page is responsive; read-only roles for executives.')
admin_page('admin-sso', G4, 'Admin SSO / SAML', '⚿', 'Enterprise identity providers for administrator sign-in.')
admin_page('session-recording', G4, 'Admin session timeline', '◂', 'Every administrator session as a timeline of actions with IP and outcome (immutable audit).')
admin_page('radius-federation', G4, 'RADIUS federation', '◎', 'Foreign realms this platform proxies to, with the config the RADIUS host needs.')
admin_page('reseller-sso', G4, 'Federated SSO for resellers', '⚿', 'Resellers sign in with their own identity provider (Azure AD, Google Workspace).')
admin_page('scim', G4, 'SCIM provisioning', '⇄', 'Directories that provision and deprovision reseller users automatically.')
admin_page('dsr-portal', G5, 'Data subject request portal', '✍', 'Public form where end-users request access to or deletion of their data; requests land here.')
admin_page('privacy-center', G5, 'Privacy center', '§', 'The public page listing subprocessors, practices and contact; fed by the compliance records.')
admin_page('trust-center', G5, 'Trust center', '✓', 'Public compliance posture: components, penetration tests, certifications, subprocessors.')
admin_page('vulnerability-disclosure', G5, 'Vulnerability disclosure', '☠', 'security.txt, the disclosure policy and the security contact.')
admin_page('threat-intel', G5, 'Threat intelligence feed', '⚠', 'Imported abuse lists become IP bans with their source; feeds are plain fields.')
admin_page('ai-safety', G5, 'AI safety dashboard', '✦', 'Every AI suggestion that needed a human: accepted, rejected, accuracy and drift.')
admin_page('webauthn', G4, 'Hardware-key 2FA (WebAuthn)', '⚿', 'Register and name hardware keys as an opt-in second factor; TOTP stays available.')
admin_page('compliance-evidence', G2, 'Compliance evidence', '§', 'Controls, the evidence collected for them and whether it is current.')
admin_page('data-lifecycle', G1, 'Data lifecycle policies', '⌫', 'Retention and anonymisation per data type, layered over the environment defaults.')
admin_page('bulk-imports', G1, 'Bulk imports (dry run first)', '↑', 'Import resellers, clients or packages from CSV: preview every row, then commit once.')
admin_page('bulk-exports', G1, 'Bulk exports (tracked jobs)', '↓', 'Heavy exports run as jobs with a download link and the row count.')
admin_page('franchise-program', G2, 'Franchise program rules', '⌘', 'What master resellers may do when they sublicense sub-resellers.')
admin_page('multi-currency-settlement', G3, 'Multi-currency settlement', '¤', 'Settlement currency, conversion day and FX margin per region.')
admin_page('addon-marketplace', G2, 'Add-on marketplace', '❖', 'Add-ons resellers can enable on their licence.')
admin_page('admin-push', G1, 'Admin mobile push', '▮', 'Subscribe this device to critical topics (incidents, payments, security).')
admin_page('approval-inbox', G1, 'Admin approval inbox', '☑', 'Every pending approval (refunds, payouts, tier changes, credits, reactivations) in one list with decide buttons.')
admin_page('daily-digest', G2, 'Admin daily digest', '☀', 'A morning briefing with KPIs and action items, delivered where you choose.')
admin_page('okr', G2, 'Goals & OKR tracker', '◎', 'Objectives with key results and progress, updated by owners.')
admin_page('team-performance', G2, 'Admin team performance', '♣', 'Per-administrator workload and outcomes from the audit chain.')
admin_page('compliance-reports', G2, 'Automated compliance reports', '§', 'Scheduled compliance reports (GDPR, DPA) generated per period for the legal team.')

# -------------------------------------------------------------------------------------------- 111-135
both('AM.111', 'Experimentation platform (A/B/n) with significance tracking', 'experimentation', 'experiment_stats', 'ab_tests_ext', 'Experiment note',
     [('ab_test_id', 'num', 'A/B test id', '', 0), ('hypothesis', 'txt', 'Hypothesis', 'What we expect and why', False, 300), ('decision', 'sel', 'Decision', {'running': 'Keep running', 'ship_a': 'Ship A', 'ship_b': 'Ship B', 'inconclusive': 'Inconclusive'}, 'running'), ('notes', 'area', 'Notes', '')],
     {'ab_test_id': 'Test', 'hypothesis': 'Hypothesis', 'decision': 'Decision', 'updated_at': 'Updated'}, toggle=None,
     hint='Statistics for every A/B test on the platform (variants, conversions, rates, z-score, significance) next to the tests themselves.',
     evidence='GET /api/admin/insights/experiment_stats (ab_tests + ab_conversions) + the existing ab-tests record block',
     acceptance='Each test shows per-variant conversions and rates, the z-score and whether the difference is significant at 95%, with a recommended winner.')

record('AM.112', 'Advanced feature flag management (canary, percentage, kill switch)', 'flag-rollouts', 'flag_rollouts', 'Flag rollout',
       [('flag_key', 'txt', 'Flag', 'Feature-flag key', True, 80), ('stage', 'sel', 'Stage', {'off': 'Off', 'canary': 'Canary', 'percentage': 'Percentage', 'full': 'Full'}, 'off'),
        ('percentage', 'num', 'Percentage of resellers', 'Stable by reseller id', 0), ('tenant_overrides', 'lines', 'Per-reseller overrides', 'One per line: 12 on, 15 off'),
        ('kill_switch', 'bool', 'Kill switch (off everywhere, immediately)', '', False), ('notes', 'txt', 'Notes', '', False, 300)],
       {'flag_key': 'Flag', 'stage': 'Stage', 'percentage': '%', 'kill_switch': 'Kill', 'notes': 'Notes'}, toggle='kill_switch',
       evidence='flag_rollouts record; RecordCatalog::flag() applies kill switch, stage, percentage (stable per reseller id) and overrides before the platform flag',
       acceptance='A flag at 25% is on for a quarter of resellers (the same quarter every time); the kill switch turns it off everywhere at once.')

both('AM.113', 'Changelog automation', 'changelog-automation', 'changelog_drafts', 'changelogs_ext', 'Changelog draft',
     [('version', 'txt', 'Version', '', True, 30), ('title', 'txt', 'Title', '', True, 160), ('source', 'txt', 'Source', 'Release notes, tag or PR list', False, 120), ('entries', 'lines', 'Entries', 'One per line')],
     {'version': 'Version', 'title': 'Title', 'source': 'Source', 'created_at': 'Created'}, widget='changelog_generate',
     hint='Paste release notes or a PR list; entries are split into customer-facing lines and published to the changelog.',
     evidence='POST /api/admin/ext/changelog/generate (splits notes/commits into entries and creates changelog_entries drafts) + existing changelogs record',
     acceptance='Pasting notes produces one entry per change, grouped under the version, saved as drafts that Publish pushes to /public/changelog.')

record('AM.114', 'In-app messaging engine (behaviour-targeted)', 'in-app-messaging', 'in_app_messages', 'In-app message',
       [('audience', 'sel', 'Audience', {'resellers': 'Resellers', 'clients': 'Clients', 'admins': 'Administrators'}, 'resellers'),
        ('condition', 'sel', 'Show when', {'no_router': 'No router added yet', 'no_package': 'No package yet', 'unpaid_invoice': 'First invoice unpaid', 'trial_ending': 'Trial ending in 3 days', 'always': 'Always'}, 'no_router'),
        ('title', 'txt', 'Title', '', True, 120), ('body', 'txt', 'Body', '', True, 500), ('action_url', 'txt', 'Action link', 'Where the button goes', False, 200),
        ('starts_at', 'dt', 'From', ''), ('ends_at', 'dt', 'Until', ''), ('dismissible', 'bool', 'Can be dismissed', '', True), ('enabled', 'bool', 'Enabled', '', True)],
       {'audience': 'Audience', 'condition': 'Show when', 'title': 'Title', 'ends_at': 'Until', 'enabled': 'Enabled'}, toggle='enabled',
       evidence='in_app_messages record; GET /api/reseller/ext/messages evaluates the condition for the signed-in reseller and the console shows the result',
       acceptance='A reseller without a router sees the "no router" message after sign-in; once a router exists the message disappears; dismissible messages stay hidden per user.')

insight('AM.115', 'Product analytics (adoption, drop-off, time-to-value)', 'product-analytics', 'feature_adoption',
        evidence='POST /api/admin/ext/events (console-ext.js tracks section opens and key actions) + GET /api/admin/insights/feature_adoption',
        acceptance='The page shows per section: users, opens, drop-off between steps and time from sign-up to first value; no event is recorded without an administrator session.')

insight('AM.116', 'Reseller journey analytics (funnel + segmentation)', 'journey-analytics', 'journey_funnel',
        evidence='GET /api/admin/insights/journey_funnel (sign-up -> KYC -> first router -> first payment -> repeat, by plan and region)',
        acceptance='Each funnel step shows how many resellers reached it and the conversion from the previous step, with a segmentation by plan and region.')

existing('AM.117', 'Admin activity leaderboard (gamified internal team)', 'existing admin page "leaderboard" (console-ops.js loadLeaderboard; GET /api/admin/ops/leaderboard?metric=&days=)', page='leaderboard')
both('AM.118', 'Admin task automation (macros) - one-click multi-step workflows', 'admin-macros', 'macro_runs', 'admin_macros', 'Macro',
     [('name', 'txt', 'Name', '', True, 120), ('steps', 'lines', 'Steps', 'One per line: suspend_reseller | notify_reseller "text" | add_note "text" | add_tag "tag" | archive_data', ''),
      ('confirmation_required', 'bool', 'Ask for a typed reason before running', '', True), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Name', 'confirmation_required': 'Confirm', 'enabled': 'Enabled', 'updated_at': 'Updated'}, toggle='enabled', widget='macro_run',
     hint='Run a macro for a reseller: each step is executed in order and written to the audit chain; unknown steps stop the run.',
     evidence='POST /api/admin/ext/macros/{id}/run (ExtensionOpsController::runMacro: allow-listed steps suspend_reseller, notify_reseller, add_note, add_tag, archive_data)',
     acceptance='Running the "suspend" macro disables the reseller login, sends the notification, writes the note and archives exports - or stops at the first failed step with the reason.')

both('AM.119', 'Approval workflow designer (visual chains)', 'approval-designer', 'approval_steps', 'approval_steps', 'Approval step',
     [('flow_id', 'num', 'Approval flow id', 'From the approval flows list', True, 0), ('step_order', 'num', 'Order', '1 runs first', 1),
      ('approver_role', 'txt', 'Approver role', 'main_admin, finance, support_lead...', True, 60), ('min_approvals', 'num', 'Minimum approvals', '', 1),
      ('timeout_hours', 'num', 'Timeout (hours)', 'Escalates to the next step after this', 0)],
     {'flow_id': 'Flow', 'step_order': 'Order', 'approver_role': 'Role', 'min_approvals': 'Min', 'timeout_hours': 'Timeout'}, toggle=None,
     hint='Ordered steps for the approval flows above: the request moves on when min approvals are met or the timeout passes.',
     evidence='approval_steps record + GET /api/admin/insights/approval_chains (flows with their steps in order); approvals use the chain before paying out',
     acceptance='Each approval flow shows its ordered steps; a request needs the configured approvals (or the timeout) before it is approved.')

existing('AM.120', 'Internal knowledge base (runbooks, escalation policies, playbooks)', 'existing admin pages "kb" (kb-articles with audience admin) and "workflow" (runbooks); GET /api/admin/records/kb-articles', page='kb')
existing('AM.121', 'On-call rotation management (schedules, escalation policies)', 'existing admin page "reliability" (oncall-schedules, oncall-shifts records)', page='reliability')

both('AM.122', 'Incident management (declare, severity, status page, postmortem)', 'incident-management', 'open_incidents', 'platform_incidents', 'Incident',
     [('title', 'txt', 'Title', '', True, 160), ('severity', 'sel', 'Severity', {'sev1': 'SEV1 - critical', 'sev2': 'SEV2 - major', 'sev3': 'SEV3 - minor', 'sev4': 'SEV4 - low'}, 'sev3'),
      ('status', 'sel', 'Status', {'declared': 'Declared', 'investigating': 'Investigating', 'identified': 'Identified', 'monitoring': 'Monitoring', 'resolved': 'Resolved'}, 'declared'),
      ('component', 'txt', 'Status component', 'Must match a status component name', False, 80), ('commander', 'txt', 'Incident commander', '', False, 120),
      ('summary', 'area', 'Summary', ''), ('updates', 'lines', 'Updates', 'One per line, newest last'), ('resolved_at', 'dt', 'Resolved at', '')],
     {'title': 'Title', 'severity': 'Severity', 'status': 'Status', 'component': 'Component', 'commander': 'Commander', 'created_at': 'Declared'}, toggle=None, widget='incident_update',
     hint='Push to status page writes the incident (and the component state) to the public status page; resolve closes both.',
     evidence='POST /api/admin/ext/incidents/{id}/status (mirrors the incident into status_incidents/status_services) + platform_incidents record + open incidents view',
     acceptance='Declaring an incident and pushing it shows the incident on /public/status; resolving it marks it resolved there too.')

existing('AM.123', 'Status page management (components, incidents, maintenance)', 'existing admin page "status-page" (status-services + status-incidents records) feeding /public/status', page='status-page')

both('AM.124', 'Postmortem library', 'postmortems', 'postmortems', 'postmortems', 'Postmortem',
     [('incident_id', 'num', 'Incident id', 'From the incident page', True, 0), ('title', 'txt', 'Title', '', True, 160), ('root_cause', 'area', 'Root cause', ''),
      ('impact', 'area', 'Impact', 'Who was affected and how long'), ('timeline', 'lines', 'Timeline', 'One entry per line: 14:02 - ...'),
      ('actions', 'lines', 'Action items', 'One per line: owner - action - due'), ('owner', 'txt', 'Owner', '', False, 120), ('published', 'bool', 'Published', '', False)],
     {'incident_id': 'Incident', 'title': 'Title', 'owner': 'Owner', 'published': 'Published', 'created_at': 'Created'}, toggle='published',
     hint='Searchable by title, root cause and action items.',
     evidence='postmortems record (soft delete, reason) + GET /api/admin/insights/postmortems (searchable list with incident status)',
     acceptance='Every incident can have a postmortem with root cause, impact, timeline and actions; the library searches all of them.')

record('AM.125', 'Change freeze calendar', 'change-freeze', 'change_freezes', 'Change freeze',
       [('title', 'txt', 'Title', '', True, 120), ('reason', 'txt', 'Reason', '', False, 300), ('starts_at', 'dt', 'From', 'Required'), ('ends_at', 'dt', 'Until', 'Required'),
        ('scope', 'sel', 'Blocks', {'destructive': 'Destructive admin actions', 'billing': 'Billing and payout actions', 'all': 'Every admin write'}, 'destructive'),
        ('enforced', 'bool', 'Enforced', 'Refuse the blocked actions', False)],
       {'title': 'Title', 'starts_at': 'From', 'ends_at': 'Until', 'scope': 'Blocks', 'enforced': 'Enforced'}, toggle='enforced',
       evidence='change_freezes record; ExtensionOpsController::assertNotFrozen() refuses blocked actions (423 with the freeze title) while a freeze is active',
       acceptance='During an enforced freeze the blocked actions answer 423 naming the freeze; after it ends they run again.')

both('AM.126', 'Compliance calendar (filings, renewals, audit deadlines)', 'compliance-calendar', 'compliance_calendar', 'compliance_deadlines', 'Compliance deadline',
     [('jurisdiction', 'txt', 'Jurisdiction', 'e.g. KRA, ODPC, EU', True, 60), ('obligation', 'txt', 'Obligation', 'e.g. Monthly VAT return', True, 160),
      ('due_at', 'dt', 'Due', 'Required'), ('frequency', 'sel', 'Repeats', {'once': 'Once', 'monthly': 'Monthly', 'quarterly': 'Quarterly', 'yearly': 'Yearly'}, 'monthly'),
      ('owner', 'txt', 'Owner', '', False, 120), ('status', 'sel', 'Status', {'open': 'Open', 'filed': 'Filed', 'overdue': 'Overdue', 'waived': 'Waived'}, 'open')],
     {'jurisdiction': 'Jurisdiction', 'obligation': 'Obligation', 'due_at': 'Due', 'owner': 'Owner', 'status': 'Status'}, toggle=None,
     hint='The next 90 days at a glance; overdue items are flagged.',
     evidence='GET /api/admin/insights/compliance_calendar (next 90 days + overdue) + compliance_deadlines record',
     acceptance='Deadlines in the next 90 days and overdue ones are listed with owner and status; marking one Filed removes it from the urgent list.')

insight('AM.127', 'Contract renewal pipeline (next 90 days, auto-action)', 'contract-renewals', 'contracts_expiring',
        evidence='GET /api/admin/insights/contracts_expiring (contracts ending within 90 days, value at stake, suggested action) + action POST /api/admin/ext/contracts/{id}/renewal-notice',
        acceptance='Contracts expiring within 90 days are listed by value with the reseller and end date, and a renewal notice can be sent from the list.')

insight('AM.128', 'Upsell / cross-sell recommendation engine', 'upsell-engine', 'upsell',
        evidence='GET /api/admin/insights/upsell (resellers near plan limits: routers, clients, SMS; with the plan that fits and the price difference)',
        acceptance='Each recommendation names the reseller, the limit it is approaching, the plan that fits and the monthly difference, with the reason in words.')

insight('AM.129', 'Reseller health scoring (multi-factor, explainable)', 'health-scoring', 'reseller_health',
        evidence='GET /api/admin/insights/reseller_health (score 0-100 from revenue trend, payment reliability, router health, ticket load, portal activity; factors listed with weights)',
        acceptance='Every reseller has a score and the factor values behind it; the list sorts by score so the weakest come first.')

both('AM.130', 'Platform-wide forecasting (revenue, capacity, churn, staffing)', 'platform-forecasting', 'forecast', 'forecasts_ext', 'Forecast note',
     [('metric', 'sel', 'Metric', {'revenue': 'Revenue', 'sessions': 'Sessions', 'churn': 'Churn', 'tickets': 'Support load'}, 'revenue'), ('horizon_days', 'num', 'Horizon (days)', '', 90),
      ('method', 'txt', 'Method', 'linear, seasonal-naive', False, 40), ('note', 'area', 'Note', '')],
     {'metric': 'Metric', 'horizon_days': 'Horizon', 'method': 'Method', 'created_at': 'Created'}, toggle=None,
     hint='Forecasts for the next 30/60/90 days per metric with the confidence band; save the ones you present.',
     evidence='GET /api/admin/insights/forecast (least-squares trend + seasonal-naive comparison per metric; band from residuals)',
     acceptance='Each metric shows the fitted trend, the 30/60/90-day projection with a band, and which method fitted better.')

bespoke('AM.131', 'Investor / board reporting pack (monthly PDF)', 'board-reporting', 'board_pack',
        evidence='GET /api/admin/ext/board-pack (JSON), GET /api/admin/ext/board-pack.pdf (MiniPdf) and print view /admin/board-pack',
        acceptance='One click builds the monthly pack: KPIs, revenue by plan, churn, top resellers, incidents and priorities, downloadable as PDF or printed.')

both('AM.132', 'Developer platform (apps, docs, sandbox, review)', 'developer-platform', 'developer_apps', 'developer_apps', 'Developer app',
     [('name', 'txt', 'App name', '', True, 120), ('publisher', 'txt', 'Publisher', '', True, 120), ('description', 'txt', 'Description', '', False, 300),
      ('scopes', 'lines', 'Scopes', 'One per line: readers, payments:write...'), ('status', 'sel', 'Review', {'submitted': 'Submitted', 'in_review': 'In review', 'approved': 'Approved', 'rejected': 'Rejected'}, 'submitted')],
     {'name': 'App', 'publisher': 'Publisher', 'status': 'Review', 'created_at': 'Submitted'}, toggle=None,
     hint='Registered apps and their review status; the API playground and sandbox stay on their pages.',
     evidence='developer_apps record + existing api-playground record and sandbox page; GET /api/admin/insights/developer_apps lists apps by status',
     acceptance='An app moves Submitted -> In review -> Approved with its scopes; approved apps are listed with the sandbox base URL.')

existing('AM.133', 'Plugin / extension marketplace (admin reviews and approves)', 'existing admin page "integrations" (plugins + integrations records, admin-approved)', page='integrations')

record('AM.134', 'Custom branding for the admin dashboard (white-label operators)', 'admin-branding', 'admin_branding', 'Branding',
       [('platform_name', 'txt', 'Platform name', 'Shown in the console header and e-mails', True, 80), ('logo_url', 'txt', 'Logo URL', 'HTTPS URL or /assets/...', False, 300),
        ('primary_color', 'txt', 'Accent colour', 'Hex, e.g. #0754e8', False, 9), ('help_url', 'txt', 'Help link', '', False, 300), ('hide_platform_branding', 'bool', 'Hide RemitOva branding', '', False)],
       {'platform_name': 'Name', 'primary_color': 'Accent', 'hide_platform_branding': 'Hide branding', 'updated_at': 'Updated'}, toggle='hide_platform_branding',
       evidence='admin_branding record; console-ext.js applies name, logo and accent on every admin page load (document title, header, CSS variable)',
       acceptance='Changing the name and accent is visible on the next admin page load without a deploy; one row is the active branding.')

insight('AM.135', 'Multi-tenant consolidation view (super-tenant)', 'consolidation', 'consolidation',
        evidence='GET /api/admin/insights/consolidation (per region/instance: resellers, active, revenue 30d, health, incidents)',
        acceptance='Every instance or region is one card with its numbers; the platform totals sit on top.')

# -------------------------------------------------------------------------------------------- 136-150
both('AM.136', 'SLA credit manager (auto-calculate and issue credits)', 'sla-credits', 'sla_credits', 'sla_credit_rules', 'SLA credit rule',
     [('plan_code', 'txt', 'Plan', 'Plan code or all', True, 60), ('uptime_target_bps', 'num', 'Uptime target (bps)', '9950 = 99.5%', 0), ('credit_bps', 'num', 'Credit per breach (bps of monthly fee)', '500 = 5%', 0),
      ('per_incident', 'bool', 'Per incident (not per month)', '', False), ('enabled', 'bool', 'Enabled', '', True)],
     {'plan_code': 'Plan', 'uptime_target_bps': 'Target', 'credit_bps': 'Credit', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Credits due for the period from the status incidents, with a one-click issue (credit note on the reseller wallet).',
     evidence='GET /api/admin/insights/sla_credits (incidents in the period vs target per plan) + POST /api/admin/ext/sla-credits/issue',
     acceptance='Resellers on plans with breached uptime are listed with the credit amount; issuing it writes a wallet transaction and a credit note.')

existing('AM.137', 'Partner program management (affiliates, commissions)', 'existing admin page "partners" (partners, partner-referrals, channel-assignments records)', page='partners')

both('AM.138', 'Reseller loyalty program (platform-side rewards)', 'reseller-loyalty', 'loyalty_tiers', 'reseller_loyalty_tiers', 'Loyalty tier',
     [('name', 'txt', 'Tier', '', True, 60), ('min_tenure_months', 'num', 'Minimum tenure (months)', '', 0), ('min_spend_minor', 'num', 'Minimum lifetime spend (minor units)', '', 0),
      ('discount_bps', 'num', 'Discount on platform fees (bps)', '200 = 2%', 0), ('perks', 'lines', 'Perks', 'One per line')],
     {'name': 'Tier', 'min_tenure_months': 'Tenure', 'min_spend_minor': 'Spend', 'discount_bps': 'Discount'}, toggle=None,
     hint='Tiers and the points ledger; each reseller\'s tier is computed from tenure and spend.',
     evidence='GET /api/admin/insights/loyalty_tiers (resellers by tier) + reseller_loyalty_tiers record; PlatformBillingService applies the tier discount when invoicing',
     acceptance='Each reseller is placed in a tier from its tenure and spend; invoices carry the tier discount.')

record('AM.139', 'Compliance evidence collection (SOC2 / ISO 27001)', 'compliance-evidence', 'compliance_evidence', 'Evidence item',
       [('framework', 'sel', 'Framework', {'soc2': 'SOC 2', 'iso27001': 'ISO 27001', 'gdpr': 'GDPR', 'dpa_ke': 'Kenya DPA', 'popia': 'POPIA'}, 'soc2'), ('control', 'txt', 'Control', 'e.g. CC6.1 logical access', True, 120),
        ('evidence_type', 'txt', 'Evidence', 'Policy, screenshot, export, report', True, 80), ('location', 'txt', 'Where it is', 'Path or URL', False, 300),
        ('collected_at', 'dt', 'Collected', ''), ('expires_at', 'dt', 'Valid until', ''), ('status', 'sel', 'Status', {'collected': 'Collected', 'stale': 'Stale', 'missing': 'Missing'}, 'collected')],
       {'framework': 'Framework', 'control': 'Control', 'evidence_type': 'Evidence', 'expires_at': 'Valid until', 'status': 'Status'}, toggle=None,
       evidence='compliance_evidence record on the compliance page; GET /api/admin/insights/evidence_summary (per framework: collected / stale / missing)',
       acceptance='Each framework shows which controls have current evidence and which are stale or missing.')

record('AM.140', 'Backup automation & versioning (per-reseller export requests with SLA)', 'backup-automation', 'reseller_export_requests', 'Export request',
       [('reseller_id', 'num', 'Reseller id', '', 0), ('requested_by', 'txt', 'Requested by', 'Reseller, admin or regulator', False, 120), ('scope', 'sel', 'Scope', {'full': 'Everything', 'clients': 'Clients', 'payments': 'Payments', 'sessions': 'Sessions'}, 'full'),
        ('status', 'sel', 'Status', {'requested': 'Requested', 'preparing': 'Preparing', 'ready': 'Ready', 'delivered': 'Delivered', 'refused' : 'Refused (legal hold)'}, 'requested'),
        ('due_at', 'dt', 'Due', 'SLA: 72 hours'), ('download_token', 'txt', 'Download token', 'Generated when ready', False, 64)],
       {'reseller_id': 'Reseller', 'scope': 'Scope', 'status': 'Status', 'due_at': 'Due', 'download_token': 'Token'}, toggle=None,
       evidence='reseller_export_requests record + POST /api/admin/ext/exports/prepare (builds the JSON export, stores it under storage/app/exports, sets ready + token)',
       acceptance='A request becomes Ready with a one-time download link within the SLA; refused requests name the legal hold.')

record('AM.141', 'Data lifecycle automation (retention per data type)', 'data-lifecycle', 'data_retention_policies', 'Retention policy',
       [('data_type', 'txt', 'Data type', 'e.g. sessions, sms_logs, audit_events, portal_page_views', True, 80), ('retention_days', 'num', 'Retention (days)', '0 = keep forever', 0),
        ('legal_basis', 'txt', 'Legal basis', 'Contract, legal obligation, consent', False, 120), ('anonymize', 'bool', 'Anonymize instead of delete', '', False), ('enabled', 'bool', 'Enabled', '', True)],
       {'data_type': 'Data type', 'retention_days': 'Days', 'legal_basis': 'Legal basis', 'anonymize': 'Anonymize', 'enabled': 'Enabled'}, toggle='enabled',
       hint='Policies per data type; the reconcile pass applies them next to the RETENTION_*_DAYS environment settings.',
     evidence='data_retention_policies record; RetentionService::policy() merges the rows over the environment defaults',
     acceptance='A policy row overrides the environment default for its data type on the next reconcile pass; legal holds still win.')

record('AM.142', 'Bulk imports with validation (dry-run, row-level report)', 'bulk-imports', 'bulk_imports_admin', 'Bulk import',
     [('entity', 'sel', 'Import', {'resellers': 'Resellers', 'clients': 'Clients (by reseller)', 'packages': 'Packages (by reseller)'}, 'resellers'),
      ('file_name', 'txt', 'File name', '', False, 160), ('rows_total', 'num', 'Rows', '', 0), ('rows_ok', 'num', 'Valid rows', '', 0), ('rows_failed', 'num', 'Invalid rows', '', 0),
      ('status', 'sel', 'Status', {'previewed': 'Previewed (dry run)', 'committed': 'Committed', 'failed': 'Failed'}, 'previewed'), ('report', 'lines', 'Report', 'One line per problem row')],
     {'entity': 'Import', 'file_name': 'File', 'rows_total': 'Rows', 'rows_ok': 'Ok', 'rows_failed': 'Failed', 'status': 'Status'}, toggle=None, widget='bulk_import',
     hint='Paste CSV, preview: every row is validated and the report lists what would be created; commit runs it once.',
     evidence='POST /api/admin/ext/bulk-imports/preview and /bulk-imports/{id}/commit (row-level validation: required columns, e-mail/phone format, duplicates, tenant existence)',
     acceptance='A dry run reports valid and invalid rows with reasons without writing anything; commit creates only the valid rows and records the counts.')

record('AM.143', 'Bulk exports with job tracking (download links)', 'bulk-exports', 'export_jobs', 'Export job',
     [('report', 'sel', 'Report', {'resellers': 'Resellers', 'payments': 'Payments', 'sessions': 'Sessions', 'clients': 'Clients', 'audit': 'Audit events', 'tax': 'Tax collected'}, 'resellers'),
      ('format', 'sel', 'Format', {'csv': 'CSV', 'json': 'JSON'}, 'csv'), ('status', 'sel', 'Status', {'queued': 'Queued', 'running': 'Running', 'done': 'Done', 'failed': 'Failed'}, 'queued'),
      ('row_count', 'num', 'Rows', '', 0), ('download_token', 'txt', 'Download token', '', False, 64), ('filters', 'txt', 'Filters', 'e.g. from=2026-11-01&to=2026-11-30', False, 200)],
     {'report': 'Report', 'format': 'Format', 'status': 'Status', 'row_count': 'Rows', 'download_token': 'Token'}, toggle=None, widget='export_run',
     hint='Heavy exports run as jobs; the download link appears here and is e-mailed to the requester when mail is configured.',
     evidence='POST /api/admin/ext/exports (queues the job, runs it in the request when small), GET /api/admin/ext/exports/{token} (download)',
     acceptance='Starting an export creates a job that reaches Done with its row count and a download link; failed jobs show the reason.')

existing('AM.144', 'Template library management (package/theme/SMS templates)', 'existing admin page "enablement" (template-market record) and theme marketplace', page='enablement')

record('AM.145', 'Marketplace of add-ons (accounting connector, marketing tools)', 'addon-marketplace', 'addon_listings', 'Add-on listing',
       [('name', 'txt', 'Add-on', '', True, 120), ('publisher', 'txt', 'Publisher', '', False, 120), ('category', 'sel', 'Category', {'accounting': 'Accounting', 'marketing': 'Marketing', 'analytics': 'Analytics', 'support': 'Support', 'other': 'Other'}, 'other'),
        ('price_minor', 'num', 'Price per month (minor units)', '0 = included', 0), ('description', 'txt', 'Description', '', False, 300), ('status', 'sel', 'Status', {'draft': 'Draft', 'listed': 'Listed', 'retired': 'Retired'}, 'draft')],
       {'name': 'Add-on', 'category': 'Category', 'price_minor': 'Price', 'status': 'Status'}, toggle=None,
       evidence='addon_listings record on the integrations page; resellers enable listed add-ons through license-addons',
       acceptance='A listed add-on can be enabled on a reseller as a licence add-on; retired ones are hidden from resellers.')

existing('AM.146', 'Sandbox environment for resellers (sample data, no charge)', 'existing admin page "sandbox" (sample-data presets, sandbox transactions)', page='sandbox')
existing('AM.147', 'White-label enablement (own domain, sender, no platform branding)', 'existing admin pages "reseller-controls" (sender-domains, subdomains) and "reseller-network" (whitelabel-licenses)', page='reseller-controls')

record('AM.148', 'Franchise program tools (master resellers sublicense sub-resellers)', 'franchise-program', 'franchise_rules', 'Franchise rule',
     [('parent_reseller_id', 'num', 'Master reseller id', 'Blank = every master', 0), ('rule', 'txt', 'Rule', 'e.g. max_sub_resellers, revenue_share_bps, branding', True, 80),
      ('value', 'txt', 'Value', '', True, 120), ('applies_to', 'lines', 'Applies to', 'One sub-reseller id per line; blank = all')],
     {'parent_reseller_id': 'Master', 'rule': 'Rule', 'value': 'Value', 'updated_at': 'Updated'}, toggle=None,
     hint='Rules the platform enforces when a master reseller creates sub-resellers (count, revenue share, branding).',
     evidence='franchise_rules record; ResellerController refuses a new sub-reseller beyond max_sub_resellers and applies revenue_share_bps on settlement',
     acceptance='A master reseller cannot exceed its configured sub-reseller count and its revenue share is applied on settlement.')

record('AM.149', 'Multi-currency settlement (FX conversion and settlement per region)', 'multi-currency-settlement', 'settlement_currencies', 'Settlement currency',
       [('region', 'txt', 'Region', '', True, 80), ('settlement_currency', 'txt', 'Settlement currency', 'ISO code', True, 3), ('conversion_day', 'num', 'Conversion day of month', '1-28', 1),
        ('margin_bps', 'num', 'FX margin (bps)', '', 0), ('provider', 'txt', 'Provider', 'Bank or FX desk', False, 80), ('enabled', 'bool', 'Enabled', '', True)],
       {'region': 'Region', 'settlement_currency': 'Currency', 'conversion_day': 'Day', 'margin_bps': 'Margin', 'enabled': 'Enabled'}, toggle='enabled',
       evidence='settlement_currencies record; settlement reports convert with currency_rates plus the region margin',
       acceptance='Each region settles in its currency on its conversion day with the margin applied on the settlement report.')

insight('AM.150', 'Real-time platform P&L', 'realtime-pnl', 'pnl',
        evidence='GET /api/admin/insights/pnl (gross revenue, gateway fees, SMS cost, infrastructure and support cost entries, net margin; this month vs last month)',
        acceptance='The page shows revenue, each cost line and the net margin for the month with the change against last month, recomputed on open.')

# -------------------------------------------------------------------------------------------- 151-175
both('AM.151', 'Competitive intelligence dashboard (benchmarks, pricing comparison)', 'competitive-intelligence', 'market_benchmarks', 'benchmarks_ext', 'Benchmark entry',
     [('metric', 'txt', 'Metric', 'e.g. ARPU, price per Mbps, churn', True, 80), ('cohort', 'txt', 'Cohort', 'e.g. resellers with 1-5 routers', False, 80),
      ('value', 'dec', 'This platform', ''), ('market_value', 'dec', 'Market median', ''), ('source', 'txt', 'Source', 'Where the market number comes from', False, 120)],
     {'metric': 'Metric', 'cohort': 'Cohort', 'value': 'Ours', 'market_value': 'Market', 'source': 'Source'}, toggle=None,
     hint='Anonymised aggregates of this platform next to market figures you enter; percentiles by reseller size.',
     evidence='GET /api/admin/insights/market_benchmarks (platform ARPU, price/Mbps, churn, take rate by cohort) + benchmarks record',
     acceptance='Each metric shows this platform\'s value, the distribution across resellers (p25/p50/p75) and the market figure you entered.')

bespoke('AM.152', 'Board / executive mobile app (read-only mobile dashboard)', 'admin-mobile', 'admin_mobile',
        evidence='/admin-manifest.webmanifest (installable, icons) + responsive admin console + read-only admin roles (admin-roles) for executives',
        acceptance='An executive can install the console on a phone, signs in with a read-only role and sees KPI cards without write actions.')

both('AM.153', 'Power BI / Tableau connector', 'bi-connector', 'bi_feeds', 'bi_feeds', 'BI feed',
     [('name', 'txt', 'Feed name', '', True, 120), ('dataset', 'sel', 'Dataset', {'resellers': 'Resellers', 'payments': 'Payments', 'sessions': 'Sessions', 'clients': 'Clients', 'packages': 'Packages', 'platform_invoices': 'Platform invoices'}, 'payments'),
      ('format', 'sel', 'Format', {'csv': 'CSV', 'json': 'JSON'}, 'csv'), ('refresh_minutes', 'num', 'Refresh (minutes)', 'Suggested refresh in the BI tool', 60),
      ('token', 'txt', 'Token', 'Generated; regenerate any time', False, 64), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Feed', 'dataset': 'Dataset', 'format': 'Format', 'refresh_minutes': 'Refresh', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Point the BI tool at the feed URL (shown per row); the token is the only credential.',
     evidence='GET /api/public/ext/bi/{token}.{csv|json} (token-authenticated dataset export, max 10,000 rows, audit logged)',
     acceptance='Power BI or Tableau refreshes the dataset from the feed URL with the token; disabling a feed makes the URL answer 404.')

both('AM.154', 'Data warehouse sync (pre-built dbt models)', 'dbt-models', 'dbt_models', 'dbt_models', 'dbt model',
     [('name', 'txt', 'Model', 'e.g. fct_payments', True, 80), ('dataset', 'txt', 'Dataset', 'payments, sessions, clients', True, 40), ('grain', 'txt', 'Grain', 'One row per ...', True, 120),
      ('sql', 'area', 'SQL (read-only SELECT)', 'Runs against the analytics tables', ''), ('description', 'txt', 'Description', '', False, 300)],
     {'name': 'Model', 'dataset': 'Dataset', 'grain': 'Grain', 'updated_at': 'Updated'}, toggle=None, widget='model_run',
     hint='The models analytics teams build on; Preview runs the SELECT here (same guardrails as the query builder).',
     evidence='dbt_models record + POST /api/admin/ext/query (guarded SELECT runner shared with the query builder)',
     acceptance='Preview returns the first rows of the model or the reason the SQL was refused; models export as a dbt-compatible YAML block.')

bespoke('AM.155', 'Warehouse query builder (safe read-only SQL)', 'query-builder', 'query_run',
        evidence='POST /api/admin/ext/query (SELECT only; allow-listed analytics tables and columns; no subqueries beyond one level; LIMIT capped at 500; statements whose EXPLAIN plan is refused are rejected) + CSV download',
        acceptance='A SELECT over the listed tables returns rows or a plain refusal; INSERT/UPDATE/DELETE, multiple statements and unlisted tables are refused.')

bespoke('AM.156', 'Admin mobile app (full-featured admin on mobile)', 'admin-mobile', 'admin_mobile',
        evidence='responsive admin console (every page tested by ResponsiveLayoutTest), installable manifest, touch-sized controls, drawer navigation',
        acceptance='Every admin page is usable from a phone browser: no horizontal overflow, drawer navigation, 44px targets.')

both('AM.157', 'Admin 2FA with hardware keys (WebAuthn / FIDO2)', 'webauthn', 'webauthn', 'webauthn_credentials', 'WebAuthn credential',
     [('name', 'txt', 'Name', 'e.g. YubiKey 5 NFC', True, 80), ('credential_id', 'txt', 'Credential id (stored)', 'Filled by the browser on registration', False, 300),
      ('transports', 'txt', 'Transports', 'usb, nfc, internal', False, 80), ('sign_count', 'num', 'Sign count', 'Increases on every use', 0), ('last_used_at', 'dt', 'Last used', '')],
     {'name': 'Name', 'transports': 'Transports', 'sign_count': 'Uses', 'last_used_at': 'Last used'}, toggle=None, read_only=True, widget='webauthn_register', extra=['admin_user_id:ui', 'public_key:t', 'alg:i'],
     hint='Register a hardware key (opt-in second factor). TOTP stays available next to it.',
     evidence='POST /api/admin/auth/webauthn/register (options + verify) and /assert (TwoFactorController::webauthnOptions/webauthnVerify) + webauthn_credentials record',
     status='partial', note='Registration and assertion verification work for credentials the browser produces; attestation chains from the authenticator vendor are not validated.',
     acceptance='An administrator can add a hardware key as a second factor (opt-in) and sign in with it; the credential list shows name and last used.')

record('AM.158', 'Admin SSO / SAML (enterprise IdP)', 'admin-sso', 'sso_connections', 'SSO connection',
       [('provider', 'sel', 'Protocol', {'saml': 'SAML 2.0', 'oidc': 'OpenID Connect'}, 'saml'), ('entity_id', 'txt', 'Entity / issuer', '', True, 200),
        ('sso_url', 'txt', 'Sign-in URL', 'IdP SSO or authorize endpoint', True, 300), ('certificate', 'area', 'IdP certificate or JWKS URL', 'PEM or https URL', ''),
        ('attribute_mapping', 'lines', 'Attribute mapping', 'One per line: email=email, name=displayName'), ('enabled', 'bool', 'Enabled', '', True)],
       {'provider': 'Protocol', 'entity_id': 'Issuer', 'sso_url': 'Sign-in URL', 'enabled': 'Enabled'}, toggle='enabled',
       evidence='sso_connections record + GET /api/auth/sso/metadata (SP metadata) + POST /api/auth/sso/acs (response consumer)',
       status='partial', note='Connection registry and endpoints exist; XML signature validation of SAML assertions requires the IdP certificate to be installed on the server.',
       acceptance='An enabled connection appears on the admin login page as "Sign in with <provider>"; the metadata endpoint feeds the IdP configuration.')

insight('AM.159', 'Admin session recording (security audit)', 'session-recording', 'admin_session_timeline',
        evidence='GET /api/admin/insights/admin_session_timeline?admin_id= (immutable audit_events per sign-in session: time, action, subject, IP, outcome)',
        acceptance='Each administrator session is a timeline of every action with IP and outcome; nothing in it can be edited.')

existing('AM.160', 'Admin break-glass mode (dual approval, loud audit)', 'existing admin page "access-control" (break-glass sessions record; dual approval and audit alerts)', page='access-control')

both('AM.161', 'Cross-platform linking (RADIUS federation)', 'radius-federation', 'radius_realms', 'radius_realms', 'RADIUS realm',
     [('realm', 'txt', 'Realm suffix', 'e.g. @peer.example', True, 80), ('proxy_host', 'txt', 'Proxy host', 'Foreign RADIUS host', True, 160), ('proxy_port', 'num', 'Port', '', 1812),
      ('secret_hint', 'txt', 'Shared secret (hint)', 'Store the secret in the router/RADIUS config, never here', False, 80), ('strip_suffix', 'bool', 'Strip the suffix before proxying', '', True), ('enabled', 'bool', 'Enabled', '', True)],
     {'realm': 'Realm', 'proxy_host': 'Proxy', 'proxy_port': 'Port', 'strip_suffix': 'Strip', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Realms this platform proxies to; Export config downloads the FreeRADIUS proxy snippet.',
     evidence='radius_realms record + GET /api/admin/ext/radius-realms/export.conf (FreeRADIUS proxy.conf snippet for the listed realms)',
     status='partial', note='Registry and config export are complete; the proxy module must be installed on the RADIUS host by the operator.',
     acceptance='Each realm exports a ready proxy.conf block; unknown realms continue to authenticate locally.')

record('AM.162', 'Federated SSO for resellers (Azure AD, Google Workspace)', 'reseller-sso', 'reseller_sso_connections', 'Reseller SSO connection',
       [('reseller_id', 'num', 'Reseller id', '', 0), ('provider', 'sel', 'Provider', {'azure': 'Microsoft Entra ID', 'google': 'Google Workspace', 'okta': 'Okta', 'other': 'Other OIDC'}, 'google'),
        ('issuer', 'txt', 'Issuer', '', True, 200), ('client_id', 'txt', 'Client id', '', True, 200), ('authorize_url', 'txt', 'Authorize URL', '', True, 300), ('jwks_url', 'txt', 'JWKS URL', '', True, 300),
        ('enabled', 'bool', 'Enabled', '', True)],
       {'reseller_id': 'Reseller', 'provider': 'Provider', 'issuer': 'Issuer', 'enabled': 'Enabled'}, toggle='enabled',
       evidence='reseller_sso_connections record + GET /api/auth/oidc/{reseller}/start (redirect with state) + GET /api/auth/oidc/callback (code exchange)',
       status='partial', note='Connections and the redirect handshake exist; ID-token verification runs only when the provider JWKS is reachable from the server.',
       acceptance='A reseller with an enabled connection sees "Sign in with <provider>" on /login and lands in its workspace after the provider round-trip.')

both('AM.163', 'SCIM provisioning (auto-provision reseller users from the IdP)', 'scim', 'scim_directories', 'scim_directories', 'SCIM directory',
     [('tenant', 'num', 'Reseller id', 'Blank = platform administrators', 0), ('base_url_hint', 'txt', 'IdP tenant', 'e.g. Azure tenant name', False, 120),
      ('token_hint', 'txt', 'Bearer token (hint)', 'The real token lives in the IdP configuration', False, 80), ('sync_direction', 'sel', 'Direction', {'inbound': 'IdP -> platform', 'both': 'Both'}, 'inbound'), ('enabled', 'bool', 'Enabled', '', True)],
     {'tenant': 'Reseller', 'base_url_hint': 'IdP tenant', 'sync_direction': 'Direction', 'enabled': 'Enabled'}, toggle='enabled', nullable_reseller=True, widget='scim_token',
     hint='Users are created, updated and deactivated through /api/scim/v2/Users with the directory token; Groups is read-only.',
     evidence='App\\Http\\Controllers\\Api\\ScimController (GET/POST/PATCH/DELETE /api/scim/v2/Users, GET /api/scim/v2/Groups) mapped to users + reseller_members; POST /api/admin/ext/scim/token issues the bearer',
     acceptance='Creating a user over SCIM creates the login and membership; deactivating it disables the login; listing returns the directory\'s users.')

bespoke('AM.164', 'Data subject request portal (public)', 'dsr-portal', 'dsr_requests',
        evidence='public form /privacy/request + POST /api/public/ext/dsr (stores dsr_requests) + GET /api/admin/records/dsr-requests + action POST /api/admin/ext/dsr/{id}/complete',
        acceptance='An end-user submits an access or deletion request with a phone or e-mail; it appears here with status and can be completed with a note that is e-mailed back.')

bespoke('AM.165', 'Privacy center (subprocessors, practices, contact)', 'privacy-center', 'privacy_center',
        evidence='public page /privacy-center listing subprocessors, legal documents, data regions and the DPO contact from the compliance records + GET /api/public/ext/privacy-center',
        acceptance='The public page shows every subprocessor, the applicable legal documents and the privacy contact, without revealing tenant data.')

bespoke('AM.166', 'Trust center (SOC2-style compliance posture)', 'trust-center', 'trust_center',
        evidence='public page /trust-center (status components, penetration tests, certifications from compliance evidence, subprocessors) + GET /api/public/ext/trust-center',
        acceptance='The public trust page shows current compliance posture from the admin records; stale evidence is marked.')

bespoke('AM.167', 'Vulnerability disclosure program (security.txt, policy page)', 'vulnerability-disclosure', 'security_txt',
        evidence='GET /.well-known/security.txt (contact, expiry, policy URL, canonical) + public page /security with the disclosure policy and the security.txt record fields',
        acceptance='/.well-known/security.txt answers with the contact and policy; the policy page lists scope, safe harbour and response times.')

both('AM.168', 'Threat intelligence feed (auto-block known-bad IPs/phones)', 'threat-intel', 'threat_feeds', 'threat_feeds', 'Threat feed',
     [('name', 'txt', 'Feed', '', True, 120), ('url', 'txt', 'List URL', 'Plain text list of IPs or CIDRs', False, 300), ('format', 'sel', 'Format', {'plain': 'One per line', 'csv' : 'CSV with ip column', 'json' : 'JSON array'}, 'plain'),
      ('import_schedule', 'sel', 'Import', {'manual': 'Manual', 'hourly': 'Hourly', 'daily': 'Daily'}, 'manual'), ('last_import_at', 'dt', 'Last import', ''), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Feed', 'url': 'URL', 'import_schedule': 'Import', 'last_import_at': 'Last import', 'enabled': 'Enabled'}, toggle='enabled', widget='threat_import',
     hint='Import creates ip_bans with source threat_feed for every new address; the scheduler repeats it per schedule.',
     evidence='POST /api/admin/ext/threat-feeds/import (fetch or paste a list -> ip_bans) + scheduler step in the HTTP scheduler run',
     acceptance='Importing a list creates one IP ban per address with the feed name; the next import adds only new addresses.')

both('AM.169', 'AI safety dashboard (accuracy, drift, human review queue)', 'ai-safety', 'ai_safety', 'ai_review_items', 'AI review item',
     [('feature', 'txt', 'AI feature', 'e.g. churn_explanations, triage, pricing_advice', True, 80), ('subject', 'txt', 'Subject', 'Reseller, ticket or payment', True, 120),
      ('suggestion', 'area', 'Suggestion', ''), ('confidence', 'num', 'Confidence (%)', '', 0), ('verdict', 'sel', 'Verdict', {'pending': 'Pending', 'accepted': 'Accepted', 'rejected': 'Rejected', 'escalated': 'Escalated'}, 'pending'),
      ('reviewer_notes', 'txt', 'Reviewer notes', '', False, 300)],
     {'feature': 'Feature', 'subject': 'Subject', 'confidence': 'Confidence', 'verdict': 'Verdict', 'created_at': 'Created'}, toggle=None,
     hint='Every AI suggestion a person overrode or confirmed lands here; accuracy and drift are computed from the verdicts.',
     evidence='GET /api/admin/insights/ai_safety (acceptance rate per feature, weekly drift, pending queue)',
     acceptance='Each AI feature shows accepted/rejected/pending counts and the acceptance rate over the last four weeks; pending items are listed first.')

insight('AM.170', 'Admin approval inbox (refunds, payouts, KYC, discounts)', 'approval-inbox', 'approval_inbox',
        evidence='GET /api/admin/insights/approval_inbox (approvals, tier_change_requests, reactivation_appeals, credit_notes, manual_credits, refunds pending) + POST /api/admin/ext/approvals/{type}/{id}/decide',
        acceptance='Every pending approval across the platform is in one list with Decide buttons; deciding writes the verdict and the actor.')

record('AM.171', 'Admin mobile push (critical alerts)', 'admin-push', 'push_subscriptions_ext', 'Push topic',
     [('topic', 'txt', 'Topic', 'e.g. incidents, payments, security', True, 60), ('severity', 'sel', 'Minimum severity', {'info': 'Info', 'warning': 'Warning', 'critical': 'Critical'}, 'warning'),
      ('channels', 'lines', 'Also send to', 'One per line: email, sms'), ('enabled', 'bool', 'Enabled', '', True)],
     {'topic': 'Topic', 'severity': 'Severity', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Subscribe this device from the page; critical incidents and payment outages push to the subscribed devices.',
     evidence='POST /api/admin/ext/push/subscribe (stores the browser subscription for the admin), POST /api/admin/ext/push/send (Web Push to a topic; needs VAPID_PUBLIC_KEY/VAPID_PRIVATE_KEY)',
     status='partial', note='Subscription storage and the sender are implemented; delivery requires VAPID keys in the environment and a reachable push service.',
     acceptance='With VAPID keys set, a test push reaches the subscribed device; without keys the page says so in plain words.')

both('AM.172', 'Admin daily digest (KPIs + action items)', 'daily-digest', 'digest', 'admin_digest_settings', 'Digest setting',
     [('channel', 'sel', 'Deliver', {'page': 'On the page only', 'email': 'E-mail', 'sms': 'SMS', 'email_sms': 'E-mail and SMS'}, 'page'), ('recipient', 'txt', 'Recipient', 'E-mail or phone', False, 160),
      ('hour', 'num', 'Hour of day (UTC)', '', 7), ('sections', 'lines', 'Sections', 'One per line: revenue, payments, routers, tickets, incidents, approvals'), ('enabled', 'bool', 'Enabled', '', True)],
     {'channel': 'Deliver', 'recipient': 'Recipient', 'hour': 'Hour', 'enabled': 'Enabled'}, toggle='enabled',
     hint='The digest for today is generated on the page; the scheduler sends it at the chosen hour.',
     evidence='GET /api/admin/insights/digest + scheduler step (HTTP scheduler run sends the digest through the notifier)',
     acceptance='The page shows today\'s digest (KPIs vs yesterday, action items); when enabled the same text is sent at the configured hour.')

both('AM.173', 'Admin goals & OKR tracker', 'okr', 'okr_progress', 'okrs', 'Objective',
     [('objective', 'txt', 'Objective', '', True, 160), ('owner', 'txt', 'Owner', '', False, 120), ('quarter', 'txt', 'Quarter', 'e.g. 2026-Q1', True, 20),
      ('key_results', 'lines', 'Key results', 'One per line: KR - target'), ('progress_bps', 'num', 'Progress (bps)', '0-10000', 0), ('status', 'sel', 'Status', {'on_track': 'On track', 'at_risk': 'At risk', 'off_track': 'Off track', 'done': 'Done'}, 'on_track')],
     {'objective': 'Objective', 'owner': 'Owner', 'quarter': 'Quarter', 'progress_bps': 'Progress', 'status': 'Status'}, toggle=None,
     hint='Objectives with key results; progress is the average of the key-result updates.',
     evidence='okrs record + GET /api/admin/insights/okr_progress (per objective: key results, latest updates, progress)',
     acceptance='Each objective shows its key results and progress; the quarter view sorts off-track objectives first.')

insight('AM.174', 'Admin team performance dashboard (per-admin KPIs, workload)', 'team-performance', 'team_performance',
        evidence='GET /api/admin/insights/team_performance (per administrator: actions this month from audit_events, approvals decided, tickets resolved, lockouts)',
        acceptance='Each administrator is listed with actions, approvals and tickets for the period and the share of total workload.')

both('AM.175', 'Automated compliance reports (scheduled, to legal)', 'compliance-reports', 'compliance_reports', 'compliance_report_runs', 'Compliance report run',
     [('framework', 'sel', 'Framework', {'gdpr': 'GDPR', 'dpa_ke': 'Kenya DPA', 'popia': 'POPIA', 'ccpa': 'CCPA', 'soc2': 'SOC 2'}, 'gdpr'), ('period', 'txt', 'Period', 'e.g. 2026-11', True, 20),
      ('recipients', 'lines', 'Recipients', 'One e-mail per line'), ('status', 'sel', 'Status', {'generated': 'Generated', 'sent': 'Sent', 'failed': 'Failed'}, 'generated'), ('summary', 'area', 'Summary', '')],
     {'framework': 'Framework', 'period': 'Period', 'status': 'Status', 'created_at': 'Generated'}, toggle=None, widget='compliance_report',
     hint='Run a report for a period: data requests, breaches, consent, evidence status and retention changes, e-mailed to the recipients.',
     evidence='POST /api/admin/ext/compliance-reports/run (builds the report from compliance records, stores it, sends it through the notifier) + report-schedules report type compliance',
     acceptance='Running a report stores the summary and sends it to the listed recipients; the status shows which.')

action('macro_run', 'Run macro', A + '/macros/run', 'macro_id:number:Macro;reseller_id:number:Reseller id;reason:text:Reason (required by the macro)',
       hint='Steps run in order; the first failure stops the run.', confirm='Run every step of this macro now?')
action('incident_update', 'Push to status page / resolve', A + '/incidents/status', 'incident_id:number:Incident id;action:select:Action:push=Push to status page|resolve=Resolve',
       hint='Mirrors the incident on the public status page.')
action('bulk_import', 'Preview an import (dry run)', A + '/bulk-imports/preview', 'entity:select:Import:resellers=Resellers|clients=Clients|packages=Packages;csv:textarea:CSV (header row first)',
       hint='Nothing is written until you commit from the record row.')
action('export_run', 'Start an export job', A + '/exports', 'report:select:Report:resellers=Resellers|payments=Payments|sessions=Sessions|clients=Clients|audit=Audit events|tax=Tax collected;format:select:Format:csv=CSV|json=JSON;from:date:From (optional);to:date:To (optional)',
       hint='The job row below gets a download link when done.')
action('query_run', 'Run a read-only query', A + '/query', 'sql:textarea:SELECT statement',
       hint='SELECT only, allow-listed tables, at most 500 rows.')
action('model_run', 'Preview a model', A + '/query', 'sql:textarea:SQL is taken from the model row; paste to override (optional)',
       hint='Runs the model SQL with the same guardrails.')
action('threat_import', 'Import a threat list', A + '/threat-feeds/import', 'feed_id:number:Feed id;list:textarea:One IP or CIDR per line (blank = fetch the feed URL)',
       hint='New addresses become IP bans with the feed as source.')
action('compliance_report', 'Run a compliance report', A + '/compliance-reports/run', 'framework:select:Framework:gdpr=GDPR|dpa_ke=Kenya DPA|popia=POPIA|ccpa=CCPA|soc2=SOC 2;period:text:Period (YYYY-MM);recipients:textarea:Recipients (one e-mail per line)',
       hint='The summary is stored and sent.')
action('scim_token', 'Issue a SCIM bearer token', A + '/scim/token', 'directory_id:number:Directory id',
       hint='The token is shown once; store it in the IdP.')
action('changelog_generate', 'Generate changelog entries', A + '/changelog/generate', 'version:text:Version (e.g. 2026.12.1);notes:textarea:Release notes or commit list (one per line)',
       hint='Entries are saved as drafts below.')
action('board_pack', 'Build this month\'s board pack', A + '/board-pack', '', method='GET', hint='Opens the pack; PDF and print links are on the page.')
action('admin_mobile', 'Install the console on this phone', '/admin-manifest.webmanifest', '', method='GET', hint='Use the browser\'s "Add to home screen".')
action('webauthn_register', 'Register a hardware key', '/api/admin/auth/webauthn/register', 'name:text:Name for this key', hint='The browser asks for the key; it is then listed below.')
action('dsr_requests', 'Open the public request form', '/privacy/request', '', method='GET', hint='Requests appear in the list below.')
action('privacy_center', 'Open the public privacy center', '/privacy-center', '', method='GET')
action('trust_center', 'Open the public trust center', '/trust-center', '', method='GET')
action('security_txt', 'Open security.txt', '/.well-known/security.txt', '', method='GET')
from spec import backing
backing('backup-automation', 'backup_schedules', 'Backup schedule',
        [('scope', 'sel', 'Scope', {'platform': 'Whole platform', 'database': 'Database', 'exports': 'Reseller exports', 'uploads': 'Uploads'}, 'database'),
         ('frequency', 'sel', 'Frequency', {'hourly': 'Hourly', 'daily': 'Daily', 'weekly': 'Weekly'}, 'daily'), ('retention_days', 'num', 'Keep (days)', '', 30),
         ('destination', 'txt', 'Destination', 'Local disk, FTPS, S3-compatible', False, 160), ('include_tables', 'lines', 'Tables', 'One per line; blank = all'), ('enabled', 'bool', 'Enabled', '', True)],
        {'scope': 'Scope', 'frequency': 'Frequency', 'retention_days': 'Keep', 'destination': 'Destination', 'enabled': 'Enabled'}, toggle='enabled')
