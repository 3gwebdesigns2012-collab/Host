"""AP. Reseller - operations & efficiency (222-246) and AQ. Reseller - growth & business (247-270)."""
from spec import reseller_page, insight, record, both, bespoke, action, existing, backing, portal

R = '/api/reseller/ext'
G_AP, G_AQ = 'Operations & efficiency (AP)', 'Growth & business (AQ)'

# -------------------------------------------------------------------------------------------- AP pages
reseller_page('global-search', G_AP, 'Global search', 'One box: clients, packages, payments, routers, tickets and settings. Results jump to the page that owns them.')
reseller_page('bulk-ops', G_AP, 'Bulk operations', 'Pick many clients, sessions or packages and act on them at once: message, tag, discount, disconnect, enable or disable. Every run is listed.')
reseller_page('scheduled-actions', G_AP, 'Scheduled actions', 'Price changes, SMS campaigns, package end-dates and disconnects that run at a chosen time, with a log of what ran.')
reseller_page('workflows', G_AP, 'Workflow builder', 'When this happens, do that: plain-language rules with conditions and one or more actions.')
reseller_page('alert-rules', G_AP, 'Alert rules', 'Your own thresholds: revenue below X, failed payments above Y, a router silent for Z minutes. Choose where the alert goes.')
reseller_page('digests', G_AP, 'Reseller digests', 'Daily and weekly summaries by e-mail or WhatsApp: takings, new clients, failures, what needs you.')
reseller_page('report-centre', G_AP, 'Report centre', 'Revenue, clients, packages, payments and router reports as tables, PDF and CSV - with the date ranges you use.')
reseller_page('history', G_AP, 'History, versions & trash', 'Every change to a client, package or setting with who, when and the before/after; deleted items sit in the trash for 30 days.')
reseller_page('mobile-actions', G_AP, 'Mobile quick actions', 'Add to home screen: Connect client, Take payment, Send SMS, Disconnect. They open the console on that action.')
reseller_page('shortcuts', G_AP, 'Keyboard shortcuts', 'A printable list of the keys the console answers to: / search, g then o overview, n new client, ? this list.')
reseller_page('widgets', G_AP, 'Dashboard widgets', 'Choose and order what the overview shows: takings today, active sessions, low stock, tickets, top packages, map.')
reseller_page('staff-dashboards', G_AP, 'Per-staff dashboards', 'Each team member gets an overview built for their role: agents see sales, support sees tickets, finance sees takings.')
reseller_page('data-import-export', G_AP, 'Imports & exports', 'Bring clients, packages or MAC allow-lists in from CSV (preview first) and download any list as CSV.')
reseller_page('templates', G_AP, 'Template library', 'SMS, WhatsApp and e-mail templates with merge fields, grouped by purpose and versioned.')
reseller_page('notification-channels', G_AP, 'Multi-channel notifications', 'Per event, which channels fire (SMS, WhatsApp, e-mail, push) and to whom; quiet hours included.')
reseller_page('accessibility', G_AP, 'Accessibility & appearance', 'Text size, contrast, reduce motion, dark mode and language for the console - saved per staff member.')
reseller_page('offline', G_AP, 'Offline-first console', 'Open the overview from the home screen with no signal; actions queue and sync when back online.')
reseller_page('emergency-stop', G_AP, 'Emergency stop', 'One switch that pauses sales, campaigns and auto-connect everywhere, with the reason recorded and an undo.')
reseller_page('investor-view', G_AP, 'Investor view', 'A read-only, shareable page with the numbers an investor or partner asks for: growth, takings, clients, churn.')
reseller_page('activity-log', G_AP, 'Staff activity log', 'Who did what, from where, when - searchable, exportable, never editable.')
reseller_page('kpi-snapshots', G_AP, 'End-of-day takings snapshot', 'The day closed: takings by method, refunds, sessions sold, expected vs collected, with a note. Reconcile at 11 PM from the phone.')
reseller_page('segments', G_AP, 'Client tags & segments', 'Tags and saved segments (VIP, students, site A, inactive 30 days) that every bulk action and campaign can use.')
reseller_page('saved-views', G_AP, 'Saved views', 'Name the filter you keep using on clients, payments or sessions and reopen it in one tap.')

# -------------------------------------------------------------------------------------------- AQ pages
reseller_page('agent-toolkit', G_AQ, 'Agent toolkit', 'Agents sell, collect and receipt from a phone: their stock, their sales, their cash-ups, their commissions.')
reseller_page('sub-resellers', G_AQ, 'Sub-resellers', 'Sublicence part of your area to a partner with their own prices, portal and reports; you keep oversight.')
reseller_page('franchise-kit', G_AQ, 'Franchise kit', 'Everything a new branch needs: onboarding checklist, pricing sheet, portal setup, branding pack, SOP documents.')
reseller_page('multi-tenant', G_AQ, 'Multiple businesses', 'Run more than one ISP brand under one login with separate clients, packages, routers and reports; switch at the top of the screen.')
reseller_page('consignment', G_AQ, 'Consignment stock', 'Routers, SIMs and cards issued to agents or shops; sold items settle, unsold ones come back.')
reseller_page('commissions', G_AQ, 'Commissions', 'Commission rules per agent or staff role with the statements they can see themselves.')
reseller_page('investor-pack', G_AQ, 'Investor pack', 'A generated pack (PDF + figures) from your actuals: growth, margins, clients, churn, risks, asks.')
reseller_page('business-plan', G_AQ, 'Business plan generator', 'A plan built from your numbers: market, pricing, costs, 12-month projection, the risks and what you need.')
reseller_page('financing', G_AQ, 'Loan & financing support', 'Lender-ready statements: turnover, repayment history, bank-style summary letters and document checklist.')
reseller_page('compliance-tracker', G_AQ, 'Compliance tracker', 'Licences, CA renewals, tax deadlines and permits with owners and reminders before they lapse.')
reseller_page('tax-reports', G_AQ, 'Tax reports', 'Turnover, VAT schedules and withholding summaries per period, ready for the accountant.')
reseller_page('legal-templates', G_AQ, 'Legal templates', 'Client terms, acceptable-use policy, SLA and agent contracts in plain language, editable, versioned, published to the portal.')
reseller_page('marketplace', G_AQ, 'Equipment marketplace', 'Buy and sell second-hand routers, antennas and radios with other resellers on the platform.')
reseller_page('suppliers', G_AQ, 'Supplier directory', 'Suppliers of routers, bandwidth and SMS with their prices, lead times and your rating of them.')
reseller_page('group-buying', G_AQ, 'Group buying', 'Pool an order with other resellers for a better price; the platform tracks commitments and the split.')
reseller_page('expansion-playbook', G_AQ, 'Expansion playbook', 'A checklist for a new site: survey, bandwidth, pricing, portal, launch SMS, first-week targets - with your last site as the template.')
reseller_page('benchmarks', G_AQ, 'Benchmarks vs peers', 'How your ARPU, churn, margin and uptime compare with anonymised resellers of your size.')
reseller_page('peer-learning', G_AQ, 'Peer learning', 'Case studies and playbooks from other resellers, and the questions they asked that you can reuse.')
reseller_page('health-score', G_AQ, 'Business health score', 'One score from revenue trend, churn, payments success, router health, support load and growth - with what moves it most.')
reseller_page('certification', G_AQ, 'Reseller certification', 'Tiers (Starter, Growth, Pro) with the criteria, the badge on the portal and the perks of each tier.')
reseller_page('academy', G_AQ, 'Academy', 'Short courses for you and your staff: pricing, support, router care, selling - with quizzes and certificates.')
reseller_page('goals', G_AQ, 'Goals & performance reviews', 'Quarterly goals with weekly check-ins, and the review template for each staff member.')
reseller_page('growth-engine', G_AQ, 'Growth engine', 'The next best actions for this week, ranked by impact and effort, drawn from every insight on the console.')
reseller_page('localisation', G_AQ, 'Language & region', 'Console language, date and number formats, default currency and the languages offered on the portal.')

# -------------------------------------------------------------------------------------------- AP features
bespoke('AP.222', 'Global search (clients, packages, payments, routers, tickets, settings)', 'global-search', 'global_search',
        'GET /api/reseller/ext/search?q= (ExtensionOpsController::search across isp_clients, internet_packages, billing_payments, isp_routers, support_tickets, RecordCatalog settings) + console-ext.js results list',
        'Typing three characters returns grouped results with the owning page; clicking one opens that page with the item highlighted.')

both('AP.223', 'Bulk operations (message, tag, discount, enable/disable, disconnect)', 'bulk-ops', 'bulk_runs', 'bulk_runs', 'Bulk run',
     [('entity', 'sel', 'On', {'clients': 'Clients', 'sessions': 'Sessions', 'packages': 'Packages', 'routers': 'Routers'}, 'clients'),
      ('operation', 'sel', 'Do', {'message': 'Send a message', 'tag': 'Add a tag', 'discount': 'Grant a discount', 'enable': 'Enable', 'disable': 'Disable', 'disconnect': 'Disconnect'}, 'message'),
      ('selection', 'txt', 'Selection', 'Segment name or comma-separated ids', True, 200), ('payload', 'txt', 'Value', 'Message template, tag, bps or reason', False, 200),
      ('dry_run', 'bool', 'Dry run (count only)', '', True), ('status', 'sel', 'Status', {'queued': 'Queued', 'done': 'Done', 'failed': 'Failed'}, 'queued'), ('affected', 'num', 'Affected', '', 0)],
     {'entity': 'On', 'operation': 'Do', 'selection': 'Selection', 'status': 'Status', 'affected': 'Affected', 'created_at': 'When'}, toggle=None, read_only=True, widget='bulk_run',
     hint='A bulk run is always previewed first (dry run) and then committed; the list is the audit of every run.',
     evidence='POST /api/reseller/ext/bulk/run (segment or ids; per-entity actions) + GET /api/reseller/insights/bulk_runs (last runs, affected counts)',
     acceptance='A dry run reports how many items match; committing runs the operation on them and records the run with the affected count; typed reason required for disconnect.')

action('bulk_run', 'Run a bulk operation', R + '/bulk/run', 'entity:select:On:clients=Clients|sessions=Sessions|packages=Packages|routers=Routers;operation:select:Do:message=Send a message|tag=Add a tag|discount=Grant a discount|enable=Enable|disable=Disable|disconnect=Disconnect;selection:text:Segment or ids;payload:text:Value;dry_run:checkbox:Dry run;reason:text:Reason (required for disconnect)',
       hint='Dry run first; then commit.', confirm='Run this on every matching item?')

both('AP.224', 'Bulk disconnect (mass disconnect with typed reason)', 'bulk-ops', 'bulk_disconnect_preview', 'bulk_disconnects', 'Bulk disconnect',
     [('scope', 'sel', 'Scope', {'site': 'One site', 'router': 'One router', 'segment': 'Segment', 'all': 'Every active session'}, 'router'), ('scope_value', 'txt', 'Site, router or segment', '', True, 120),
      ('reason', 'txt', 'Reason', 'Required; recorded on every session', True, 200), ('sessions', 'num', 'Sessions disconnected', '', 0), ('undone', 'bool', 'Undone', '', False)],
     {'scope': 'Scope', 'scope_value': 'Target', 'reason': 'Reason', 'sessions': 'Sessions', 'undone': 'Undone', 'created_at': 'When'}, toggle=None, read_only=True, widget='bulk_disconnect',
     hint='Sessions are ended through RADIUS disconnect + router API; the run can be undone (clients re-authenticate automatically).',
     evidence='POST /api/reseller/ext/bulk/disconnect (SessionLifecycleService::end for each; reason stored) + GET /api/reseller/insights/bulk_disconnect_preview (who would be affected)',
     acceptance='The preview lists the sessions and clients that would be disconnected; running it ends them with the reason and records the count; undo re-enables the accounts.')

action('bulk_disconnect', 'Disconnect now', R + '/bulk/disconnect', 'scope:select:Scope:site=One site|router=One router|segment=Segment|all=Every active session;scope_value:text:Target;reason:text:Reason',
       confirm='Disconnect every active session in this scope?', hint='Type the reason; it is stored on each session.')

both('AP.225', 'Scheduled actions (price changes, SMS at 9am, end-dates)', 'scheduled-actions', 'scheduled_runs', 'reseller_scheduled_actions', 'Scheduled action',
     [('action', 'sel', 'Action', {'price_change': 'Change a package price', 'send_sms': 'Send an SMS campaign', 'end_package': 'End a package (disable)', 'discount_start': 'Start a discount', 'discount_end': 'End a discount', 'disconnect_segment': 'Disconnect a segment'}, 'send_sms'),
      ('target', 'txt', 'Target', 'Package id, segment or template', True, 120), ('payload', 'txt', 'Value', 'New price, template, bps', False, 200), ('run_at', 'dt', 'Run at', 'Required'), ('status', 'sel', 'Status', {'scheduled': 'Scheduled', 'done': 'Done', 'failed': 'Failed', 'cancelled': 'Cancelled'}, 'scheduled'), ('result', 'txt', 'Result', '', False, 200)],
     {'action': 'Action', 'target': 'Target', 'run_at': 'Run at', 'status': 'Status', 'result': 'Result'}, toggle=None,
     hint='The scheduler runs due actions on its HTTP pass and records the result; cancel before it runs.',
     evidence='reseller_scheduled_actions record + scheduler step (ResellerAutomationService::runScheduledActions run by ReconcilePlatformCommand) + GET /api/reseller/insights/scheduled_runs (next 7 days)',
     acceptance='An action scheduled for a time runs then (or on the next scheduler pass) and shows Done with the result; cancelling sets Cancelled.')

both('AP.226', 'Workflow builder ("when X then Y")', 'workflows', 'workflow_runs', 'reseller_workflows', 'Workflow',
     [('name', 'txt', 'Name', '', True, 120), ('trigger', 'sel', 'When', {'payment_succeeded': 'A payment succeeds', 'payment_failed': 'A payment fails', 'client_inactive_30': 'A client is inactive 30 days', 'router_down': 'A router goes down', 'session_ending': 'A session is about to end', 'ticket_opened': 'A ticket is opened'}, 'payment_failed'),
      ('condition', 'txt', 'And', 'e.g. amount >= 1000, package = 3', False, 160), ('actions', 'lines', 'Then', 'One per line: send_sms TEMPLATE | notify_me | add_tag TAG | add_points N'),
      ('runs', 'num', 'Runs', '', 0), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Name', 'trigger': 'When', 'runs': 'Runs', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Workflows are evaluated by the event hooks and the scheduler; every run is counted and logged in the activity log.',
     evidence='WorkflowEngine::fire(event, payload) called from ProcessSnapCashEvent, router heartbeat monitor and scheduler; GET /api/reseller/insights/workflow_runs (runs per workflow, failures)',
     acceptance='Enabling a workflow and causing its trigger runs the actions once per event; the run count and the activity log show it.')

both('AP.227', 'Alert rules (custom thresholds)', 'alert-rules', 'alert_rule_stats', 'reseller_alert_rules', 'Alert rule',
     [('name', 'txt', 'Name', '', True, 120), ('metric', 'sel', 'Metric', {'revenue_today': 'Takings today', 'failed_payments_1h': 'Failed payments in an hour', 'router_silent_min': 'Router silent for (minutes)', 'sessions_active': 'Active sessions', 'tickets_open': 'Open tickets', 'sms_balance': 'SMS balance below'}, 'failed_payments_1h'),
      ('operator', 'sel', 'Is', {'below': 'Below', 'above': 'Above', 'equals': 'Equal to'}, 'above'), ('threshold', 'dec', 'Value', '', 0), ('channels', 'txt', 'Send by', 'sms, whatsapp, email, push (comma separated)', True, 60),
      ('cooldown_minutes', 'num', 'Minimum minutes between repeats', '', 60), ('last_fired_at', 'dt', 'Last fired', ''), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Name', 'metric': 'Metric', 'operator': 'Is', 'threshold': 'Value', 'channels': 'Channels', 'last_fired_at': 'Last fired', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Evaluated every scheduler pass; the cooldown stops repeat alerts and every firing is logged.',
     evidence='ResellerAutomationService::evaluateResellerAlertRules (scheduler step) writing to the existing alert system + GET /api/reseller/insights/alert_rule_stats (firings per rule, last value)',
     acceptance='When the metric crosses the threshold the rule fires on the chosen channels, logs the firing and waits for the cooldown before firing again.')

both('AP.228', 'Reseller digests (daily / weekly by e-mail or WhatsApp)', 'digests', 'digest_stats', 'reseller_digests', 'Digest',
     [('kind', 'sel', 'Digest', {'daily': 'Daily takings', 'weekly': 'Weekly summary', 'monthly': 'Monthly pack'}, 'daily'), ('channel', 'sel', 'Send by', {'email': 'E-mail', 'whatsapp': 'WhatsApp', 'sms': 'SMS', 'push': 'Push'}, 'email'),
      ('recipients', 'txt', 'To', 'E-mail or numbers, comma separated', True, 160), ('send_time', 'txt', 'Time', 'HH:MM (local)', True, 5), ('weekday', 'txt', 'Day (weekly/monthly)', 'mon..sun or 1-28', False, 3),
      ('last_sent_at', 'dt', 'Last sent', ''), ('enabled', 'bool', 'Enabled', '', True)],
     {'kind': 'Digest', 'channel': 'Channel', 'recipients': 'To', 'send_time': 'Time', 'last_sent_at': 'Last sent', 'enabled': 'Enabled'}, toggle='enabled', widget='digest_send',
     hint='Built from the same numbers as the overview; the scheduler sends at the chosen time.',
     evidence='ExtensionOpsController::digestSend plus NotificationTriggerController (scheduler step; reuses InsightService KPI queries) + GET /api/reseller/insights/digest_stats (sent, failed, last preview)',
     acceptance='A digest sent now or by the scheduler arrives with the day\'s takings, new clients, failures and open items; the last-sent time updates.')

action('digest_send', 'Send a digest now', R + '/digests/send', 'digest_id:number:Digest', hint='Uses the configured channel.')

both('AP.229', 'Report centre (revenue, clients, packages, routers; PDF/CSV)', 'report-centre', 'report_library', 'reseller_reports', 'Report',
     [('name', 'txt', 'Name', '', True, 120), ('kind', 'sel', 'Report', {'revenue': 'Revenue', 'clients': 'Clients', 'packages': 'Packages', 'payments': 'Payments by method', 'routers': 'Router uptime', 'sessions': 'Sessions', 'tax': 'Tax schedule', 'churn': 'Churn'}, 'revenue'),
      ('period', 'sel', 'Period', {'today': 'Today', 'yesterday': 'Yesterday', 'last_7': 'Last 7 days', 'last_30': 'Last 30 days', 'this_month': 'This month', 'last_month': 'Last month', 'custom': 'Custom'}, 'last_30'),
      ('group_by', 'sel', 'Group by', {'day': 'Day', 'package': 'Package', 'method': 'Payment method', 'site': 'Site', 'router': 'Router', 'client': 'Client'}, 'day'),
      ('format', 'sel', 'Format', {'table': 'On screen', 'csv': 'CSV', 'pdf': 'PDF'}, 'table'), ('filters', 'txt', 'Filters', 'JSON-free: site=2; package=5', False, 200),
      ('runs', 'num', 'Times run', '', 0)],
     {'name': 'Name', 'kind': 'Report', 'period': 'Period', 'group_by': 'Group by', 'format': 'Format'}, toggle=None, widget='report_run',
     hint='Save the reports you run every week; the same report can be scheduled from Report schedules.',
     evidence='GET /api/reseller/ext/reports/{id}/run.{csv|pdf} (ExtensionOpsController::reportRun over the existing KPI queries) + GET /api/reseller/insights/report_library',
     acceptance='A saved report renders as a table with totals; CSV and PDF downloads carry the same rows and the period in the header.')

action('report_run', 'Run this report', R + '/reports/run', 'report_id:number:Report', hint='Opens the table; use the CSV / PDF buttons there.')

bespoke('AP.230', 'Undo last action', 'history', 'undo',
        'POST /api/reseller/ext/undo (ExtensionOpsController::undoLast: last reversible mutation by this staff member within 10 minutes - record update, toggle, delete, bulk run) + console-ext.js Undo toast',
        'After any reversible change a toast offers Undo for 10 seconds; undoing restores the previous values and writes an activity entry saying so.')

both('AP.231', 'Change history / versioning / trash (restore deleted)', 'history', 'history_stats', 'trash_items', 'Trashed item',
     [('entity', 'txt', 'Item type', 'e.g. internet_package', True, 60), ('entity_id', 'num', 'Item id', '', 0), ('label', 'txt', 'Label', 'Name of the item', True, 160), ('deleted_by', 'txt', 'Deleted by', '', False, 120),
      ('snapshot', 'txt', 'Snapshot', 'JSON kept by the platform', False, 255), ('purge_at', 'dt', 'Purges at', '')],
     {'entity': 'Type', 'label': 'Label', 'deleted_by': 'Deleted by', 'purge_at': 'Purges at'}, toggle=None, read_only=True, widget='trash_restore',
     hint='Soft deletes keep a snapshot; Restore puts the item back exactly as it was. History lists the before/after of every change.',
     evidence='GET /api/reseller/ext/history (immutable audit rows for this tenant) + trash_items record + POST /api/reseller/ext/trash/{id}/restore + existing RecordController soft delete',
     acceptance='A deleted item appears in the trash with who deleted it and when it purges; Restore returns it; History shows before/after values for edits.')

action('trash_restore', 'Restore', R + '/trash/restore', 'id:number:Trash item id', hint='Puts the item back as it was.')

both('AP.232', 'Mobile quick actions (home-screen shortcuts)', 'mobile-actions', 'quick_action_stats', 'quick_actions', 'Quick action',
     [('name', 'txt', 'Name', '', True, 60), ('action', 'sel', 'Opens', {'connect': 'Connect a client', 'payment': 'Take a payment', 'sms': 'Send an SMS', 'disconnect': 'Disconnect', 'new_client': 'New client', 'overview': 'Overview', 'takings': 'Takings today'}, 'connect'),
      ('params', 'txt', 'Pre-filled with', 'e.g. site=2; package=5', False, 160), ('uses', 'num', 'Uses', '', 0), ('pinned', 'bool', 'Pinned to the overview', '', True)],
     {'name': 'Name', 'action': 'Opens', 'uses': 'Uses', 'pinned': 'Pinned'}, toggle='pinned',
     hint='Each quick action has an installable URL (manifest shortcuts); pinning adds a tile to the overview.',
     evidence='GET /reseller/{slug} quick action tiles + manifest shortcuts in the reseller manifest + GET /api/reseller/insights/quick_action_stats (most used)',
     acceptance='A pinned quick action appears as a tile on the overview and opens the right page with the fields pre-filled; "Add to home screen" offers it as a shortcut.')

bespoke('AP.233', 'Keyboard shortcuts', 'shortcuts', 'shortcuts',
        'console-ext.js key handler (/ focus search, g o overview, g c clients, g p packages, g t takings, n new client, ? shortcut list, Esc close) + the shortcuts page',
        'The listed keys work on every console page; ? opens the list; the handler ignores keys typed in inputs.')

both('AP.234', 'Dashboard widgets (customise the overview)', 'widgets', 'widget_stats', 'reseller_widgets', 'Widget',
     [('widget', 'sel', 'Widget', {'takings_today': 'Takings today', 'sessions_active': 'Active sessions', 'low_stock': 'Low stock packages', 'tickets_open': 'Open tickets', 'top_packages': 'Top packages', 'routers_health': 'Router health', 'clients_new': 'New clients', 'ai_digest': 'AI digest', 'quick_actions': 'Quick actions', 'churn_risk': 'Clients at risk'}, 'takings_today'),
      ('position', 'num', 'Order', '', 0), ('size', 'sel', 'Size', {'half': 'Half width', 'full': 'Full width'}, 'half'), ('visible', 'bool', 'Visible', '', True)],
     {'widget': 'Widget', 'position': 'Order', 'size': 'Size', 'visible': 'Visible'}, toggle='visible',
     hint='The overview renders widgets in order; each is one API call, loaded lazily below the fold.',
     evidence='reseller_widgets record read by the dashboard overview + GET /api/reseller/insights/widget_stats (load time per widget)',
     acceptance='Reordering widgets changes the overview; hiding one removes it; the takings widget is first on a phone and loads before the rest.')

both('AP.235', 'Per-staff dashboards', 'staff-dashboards', 'staff_dashboards', 'staff_dashboard_profiles', 'Staff dashboard',
     [('staff', 'txt', 'Team member', 'Name or user id', True, 120), ('role', 'sel', 'Built for', {'owner': 'Owner', 'agent': 'Agent', 'support': 'Support', 'finance': 'Finance', 'field': 'Field technician'}, 'agent'),
      ('widgets', 'lines', 'Widgets', 'One per line (widget keys from the widgets page)'), ('default_page', 'txt', 'Opens on', 'e.g. overview, customers, tickets', False, 60)],
     {'staff': 'Team member', 'role': 'Built for', 'default_page': 'Opens on', 'updated_at': 'Updated'}, toggle=None,
     hint='Role presets fill the widget list; edit per person. Opening the console lands on their default page.',
     evidence='staff_dashboard_profiles record applied on login (ResellerConsoleController::show default section) + GET /api/reseller/insights/staff_dashboards (who has a profile)',
     acceptance='A team member with a profile sees their widget set and lands on their default page; the owner sees the full overview.')

both('AP.236', 'Imports & exports (CSV in and out with preview)', 'data-import-export', 'import_export_stats', 'data_imports', 'Data import',
     [('kind', 'sel', 'Import', {'clients': 'Clients', 'packages': 'Packages', 'mac_allowlist': 'MAC allow-list', 'vouchers': 'Vouchers', 'expenses': 'Expenses'}, 'clients'),
      ('file_name', 'txt', 'File', '', True, 160), ('rows_total', 'num', 'Rows', '', 0), ('rows_ok', 'num', 'Valid', '', 0), ('rows_failed', 'num', 'Invalid', '', 0),
      ('status', 'sel', 'Status', {'preview': 'Preview', 'committed': 'Committed', 'discarded': 'Discarded'}, 'preview'), ('errors', 'lines', 'Errors', 'One per line: row 12: phone missing')],
     {'kind': 'Import', 'file_name': 'File', 'rows_total': 'Rows', 'rows_ok': 'Valid', 'rows_failed': 'Invalid', 'status': 'Status'}, toggle=None, read_only=True, widget='import_csv',
     hint='Upload a CSV (or paste it) and see every row validated before anything is written; commit once.',
     evidence='POST /api/reseller/ext/import/preview and /commit (ExtensionOpsController::importPreview and importCommit: validation per type) + data_imports record + GET /api/reseller/insights/import_export_stats; existing CSV exports stay on every list',
     acceptance='A CSV with a bad row shows the error against that row and writes nothing until the bad rows are fixed or skipped; a clean file commits all rows once.')

action('import_csv', 'Preview an import', R + '/import/preview', 'kind:select:Import:clients=Clients|packages=Packages|mac_allowlist=MAC allow-list|vouchers=Vouchers|expenses=Expenses;csv:textarea:CSV rows (first line = headers)',
       hint='Nothing is written until you commit the preview.')

both('AP.237', 'Template library (SMS, WhatsApp, e-mail)', 'templates', 'template_stats', 'message_templates_ext', 'Template',
     [('name', 'txt', 'Name', '', True, 120), ('channel', 'sel', 'Channel', {'sms': 'SMS', 'whatsapp': 'WhatsApp', 'email': 'E-mail', 'push': 'Push'}, 'sms'), ('purpose', 'sel', 'Purpose', {'welcome': 'Welcome', 'winback': 'Winback', 'expiry': 'Expiry reminder', 'payment_failed': 'Payment failed', 'promo': 'Promotion', 'receipt': 'Receipt', 'support': 'Support', 'custom': 'Custom'}, 'custom'),
      ('subject', 'txt', 'Subject (e-mail)', '', False, 160), ('body', 'area', 'Body', 'Merge fields: {name} {phone} {package} {price} {validity} {hours_left} {link}'), ('version', 'num', 'Version', '', 1), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Name', 'channel': 'Channel', 'purpose': 'Purpose', 'version': 'Version', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Templates are picked by name from workflows, sequences and scheduled actions; saving a used template creates a new version.',
     evidence='message_templates_ext record + TemplateRenderer::render(name, vars) used by workflows, winback, digests + GET /api/reseller/insights/template_stats (uses per template, missing merge fields)',
     acceptance='A template with {name} renders with the client name; the usage count grows when a workflow sends it; a bad merge field is reported before sending.')

both('AP.238', 'Multi-channel notifications (per event)', 'notification-channels', 'channel_matrix', 'notification_rules_ext', 'Notification rule',
     [('event', 'sel', 'Event', {'payment_succeeded': 'Payment succeeded', 'payment_failed': 'Payment failed', 'session_ending': 'Session ending', 'router_down': 'Router down', 'router_up': 'Router up', 'ticket_opened': 'Ticket opened', 'low_sms_balance': 'Low SMS balance', 'kyc_approved': 'KYC approved', 'payout_due': 'Payout due'}, 'router_down'),
      ('channels', 'txt', 'Channels', 'sms, whatsapp, email, push (comma separated)', True, 60), ('audience', 'sel', 'To', {'me': 'Me', 'staff_role': 'A staff role', 'client': 'The client', 'custom': 'Other numbers/addresses'}, 'me'), ('audience_value', 'txt', 'Role / addresses', '', False, 160),
      ('quiet_from', 'txt', 'Quiet hours from', 'HH:MM', False, 5), ('quiet_to', 'txt', 'Quiet hours to', 'HH:MM', False, 5), ('enabled', 'bool', 'Enabled', '', True)],
     {'event': 'Event', 'channels': 'Channels', 'audience': 'To', 'quiet_from': 'Quiet from', 'quiet_to': 'Quiet to', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Extends the existing Notifications page with the channel matrix and quiet hours; events outside quiet hours go to the log only.',
     evidence='notification_rules_ext record evaluated by NotificationRouter::route(event, payload) + GET /api/reseller/insights/channel_matrix (events x channels, sends 7d)',
     acceptance='Each event can fire on any combination of channels to any audience; during quiet hours only urgent events (router down, security) still send.')

both('AP.239', 'Accessibility & appearance (WCAG AA, dark mode, language)', 'accessibility', 'a11y_report', 'appearance_profiles', 'Appearance profile',
     [('staff', 'txt', 'Team member', '', True, 120), ('theme', 'sel', 'Theme', {'system': 'Follow the phone', 'light': 'Light', 'dark': 'Dark'}, 'system'), ('text_scale', 'sel', 'Text size', {'100': 'Normal', '115': 'Large', '130': 'Larger'}, '100'),
      ('contrast', 'sel', 'Contrast', {'normal': 'Normal', 'high': 'High'}, 'normal'), ('reduce_motion', 'bool', 'Reduce motion', '', False), ('language', 'txt', 'Language', 'ISO code', False, 8)],
     {'staff': 'Team member', 'theme': 'Theme', 'text_scale': 'Text size', 'language': 'Language'}, toggle=None,
     hint='Saved per staff member and applied before the first paint from the console cookie; the report lists the pages that fail an automated check.',
     evidence='appearance_profiles record + console-dark.css / data-theme attributes + GET /api/reseller/insights/a11y_report (automated contrast/aria audit of the console pages)',
     status='partial', note='Automated checks cover contrast, labels and heading order; a full screen-reader pass is manual.',
     acceptance='Choosing dark, large text or high contrast applies immediately on every console page; the report names any page that fails a check.')

bespoke('AP.240', 'Offline-first console (queue actions without signal)', 'offline', 'offline_queue',
        'console-ext.js offline layer: IndexedDB cache of the last overview + localStorage outbox; POST /api/reseller/ext/offline/sync replays queued mutations with idempotency keys',
        'With no signal the overview opens from cache and shows the cached time; a queued action is marked pending and syncs once online, with the result in the activity log.')

both('AP.241', 'Emergency stop (pause sales, campaigns, auto-connect)', 'emergency-stop', 'stop_state', 'emergency_stops', 'Emergency stop',
     [('scope', 'sel', 'Pause', {'all': 'Everything (sales, campaigns, auto-connect)', 'sales': 'Sales only', 'campaigns': 'Campaigns only', 'auto_connect': 'Auto-connect only'}, 'all'),
      ('reason', 'txt', 'Reason', 'Required', True, 200), ('started_at', 'dt', 'Started', ''), ('ended_at', 'dt', 'Ended', ''), ('ended_by', 'txt', 'Ended by', '', False, 120)],
     {'scope': 'Paused', 'reason': 'Reason', 'started_at': 'Started', 'ended_at': 'Ended'}, toggle=None, read_only=True, widget='emergency_toggle',
     hint='While stopped, checkout returns 503 with a plain reason, campaigns and workflows hold, and auto-connect is refused; the portal shows the reseller\'s message.',
     evidence='POST /api/reseller/ext/emergency-stop (writes the state flag read by PublicCheckoutController, the scheduler and the portal session endpoint) + GET /api/reseller/insights/stop_state',
     acceptance='Stopping makes checkout and auto-connect refuse with the reason and pauses campaigns; releasing restores them; both are logged with who and why.')

action('emergency_toggle', 'Stop / release', R + '/emergency-stop', 'active:checkbox:Stopped (untick to release);scope:select:Scope:all=Everything|sales=Sales only|campaigns=Campaigns only|auto_connect=Auto-connect only;reason:text:Reason',
       confirm='This pauses sales for every client until released.', hint='The reason is shown to clients and stored.')

both('AP.242', 'Investor view (read-only, shareable)', 'investor-view', 'investor_metrics', 'investor_links', 'Investor link',
     [('name', 'txt', 'For', 'Investor or partner name', True, 120), ('token', 'txt', 'Share link', 'Generated; revoke any time', True, 80), ('sections', 'txt', 'Shows', 'growth, takings, clients, churn, margins', True, 160),
      ('expires_at', 'dt', 'Expires', ''), ('last_viewed_at', 'dt', 'Last viewed', ''), ('revoked', 'bool', 'Revoked', '', False)],
     {'name': 'For', 'token': 'Link', 'sections': 'Shows', 'expires_at': 'Expires', 'last_viewed_at': 'Last viewed', 'revoked': 'Revoked'}, toggle='revoked', read_only=True, widget='investor_create',
     hint='A public read-only page with the numbers an investor asks for, no client data, expiring links.',
     evidence='GET /investor/{token} (PublicInfoController::investor: growth, takings, clients, churn, margins) + investor_links record + GET /api/reseller/insights/investor_metrics (what the page shows)',
     acceptance='Creating a link gives a URL that shows the metrics for 30 days and records views; revoking makes it 404 immediately.')

action('investor_create', 'Create a share link', R + '/investor-links', 'name:text:For (investor or partner);expires_in_days:number:Valid for (days);sections:text:Shows',
       hint='The link appears in the list below.')

both('AP.243', 'Staff activity log (who did what, from where)', 'activity-log', 'activity_stats', 'activity_entries', 'Activity entry',
     [('actor', 'txt', 'Who', '', True, 120), ('action', 'txt', 'Did', 'e.g. package.update', True, 120), ('entity', 'txt', 'On', 'e.g. internet_package 12', False, 120), ('ip', 'txt', 'From IP', '', False, 45),
      ('reason', 'txt', 'Reason', 'Typed reason for high-impact actions', False, 200), ('before', 'txt', 'Before', '', False, 255), ('after', 'txt', 'After', '', False, 255)],
     {'actor': 'Who', 'action': 'Did', 'entity': 'On', 'ip': 'From IP', 'created_at': 'When'}, toggle=None, read_only=True,
     hint='Immutable: append-only, never editable, exportable; typed reasons are required for high-impact actions.',
     evidence='activity_entries record written by RecordController mutations, ExtensionOpsController and the console actions + GET /api/reseller/insights/activity_stats (by actor, by action, 7d)',
     acceptance='Every mutation adds an entry with actor, time, IP, before/after and the reason; the page filters by actor, action and date and exports CSV.')

both('AP.244', 'End-of-day takings snapshot (reconcile from the phone)', 'kpi-snapshots', 'takings_today', 'day_snapshots', 'Day snapshot',
     [('day', 'dt', 'Day', 'Required', True), ('expected_minor', 'num', 'Expected (minor units)', 'From succeeded payments', 0), ('collected_minor', 'num', 'Collected (minor units)', 'Counted cash + settled gateways', 0),
      ('difference_minor', 'num', 'Difference', '', 0), ('refunds_minor', 'num', 'Refunds', '', 0), ('sessions_sold', 'num', 'Sessions sold', '', 0), ('note', 'txt', 'Note', '', False, 300), ('closed_by', 'txt', 'Closed by', '', False, 120)],
     {'day': 'Day', 'expected_minor': 'Expected', 'collected_minor': 'Collected', 'difference_minor': 'Difference', 'sessions_sold': 'Sessions', 'closed_by': 'Closed by'}, toggle=None, widget='snapshot_close',
     hint='"Close the day" fills expected takings from succeeded payments by method; enter what you counted; the difference is yours to explain.',
     evidence='GET /api/reseller/insights/takings_today (by method, refunds, sessions, hour-by-hour) + day_snapshots record + POST /api/reseller/ext/day-snapshots/close',
     acceptance='At 11 PM the page shows today\'s takings by method with refunds and sessions sold; closing the day saves expected vs counted and the note; history lists every closed day.')

action('snapshot_close', 'Close the day', R + '/day-snapshots/close', 'collected_minor:number:Collected (minor units);note:text:Note',
       hint='Expected takings are filled from succeeded payments.')

both('AP.245', 'Client tags & segments', 'segments', 'segment_sizes', 'client_segments', 'Segment',
     [('name', 'txt', 'Name', '', True, 120), ('kind', 'sel', 'Kind', {'static': 'Tag (pick clients)', 'rule': 'Rule (auto-updates)'}, 'static'), ('rule', 'txt', 'Rule', 'e.g. inactive_days >= 30; spend_minor >= 5000; site = 2', False, 200),
      ('members', 'txt', 'Members (tags)', 'Comma-separated phones', False, 255), ('size', 'num', 'Clients', '', 0)],
     {'name': 'Name', 'kind': 'Kind', 'rule': 'Rule', 'size': 'Clients'}, toggle=None,
     hint='Segments feed bulk operations, campaigns, winback, alerts and the portal offers.',
     evidence='SegmentResolver::members(segmentId) (rule or static) + client_segments record + GET /api/reseller/insights/segment_sizes (members per segment, refresh time)',
     acceptance='A rule segment matches the clients its rule describes and refreshes on each run; a tag segment matches exactly its members; both can be used in a bulk run.')

both('AP.246', 'Saved views (filters you reuse)', 'saved-views', 'saved_view_stats', 'saved_views', 'Saved view',
     [('name', 'txt', 'Name', '', True, 120), ('page', 'sel', 'On', {'customers': 'Clients', 'payments': 'Payments', 'sessions': 'Sessions', 'packages': 'Packages', 'routers': 'Routers', 'tickets': 'Tickets'}, 'customers'),
      ('filters', 'txt', 'Filters', 'JSON-free: status=active; site=2; q=kahawa', True, 300), ('default', 'bool', 'Open this page with it', '', False), ('uses', 'num', 'Uses', '', 0)],
     {'name': 'Name', 'page': 'On', 'filters': 'Filters', 'default': 'Default', 'uses': 'Uses'}, toggle='default',
     hint='Save the current filter on any list; a default view opens with the page.',
     evidence='saved_views record read by console-crud.js (applies filters on mount) + GET /api/reseller/insights/saved_view_stats (most used views)',
     acceptance='Saving a filter set gives a named view on that page; selecting it applies the filters; a default view is applied on open.')

# -------------------------------------------------------------------------------------------- AQ features
both('AQ.247', 'Agent toolkit (sell, collect, receipt, cash-up)', 'agent-toolkit', 'agent_stats', 'agent_sales', 'Agent sale',
     [('agent', 'txt', 'Agent', '', True, 120), ('client_phone', 'txt', 'Client', '', True, 32), ('package_id', 'num', 'Package', '', 0), ('amount_minor', 'num', 'Amount (minor units)', '', 0),
      ('method', 'sel', 'Paid by', {'cash': 'Cash', 'mpesa': 'M-Pesa (agent)', 'card': 'Card', 'voucher': 'Voucher'}, 'cash'), ('receipt_no', 'txt', 'Receipt', '', False, 40),
      ('status', 'sel', 'Status', {'sold': 'Sold', 'cashup': 'Cash handed in', 'void': 'Void'}, 'sold'), ('sold_at', 'dt', 'Sold at', '')],
     {'agent': 'Agent', 'client_phone': 'Client', 'amount_minor': 'Amount', 'method': 'Paid by', 'status': 'Status', 'sold_at': 'Sold at'}, toggle=None, widget='agent_sale',
     hint='Agents record a sale from their phone (console or portal link); a receipt is issued and the session is created; cash-up closes the day.',
     evidence='POST /api/reseller/ext/agent-sales (creates the session via SessionLifecycleService and the receipt) + GET /api/reseller/insights/agent_stats (sales per agent, cash outstanding)',
     acceptance='An agent sale creates the client session, issues a receipt number and appears under the agent with cash outstanding until cash-up.')

action('agent_sale', 'Record an agent sale', R + '/agent-sales', 'agent:text:Agent;client_phone:text:Client phone;package_id:number:Package id;method:select:Paid by:cash=Cash|mpesa=M-Pesa (agent)|card=Card|voucher=Voucher',
       hint='Connects the client and issues a receipt.')

both('AQ.248', 'Sub-resellers (sublicence an area)', 'sub-resellers', 'sub_reseller_stats', 'sub_resellers', 'Sub-reseller',
     [('name', 'txt', 'Name', '', True, 120), ('contact_phone', 'txt', 'Phone', '', True, 32), ('contact_email', 'txt', 'E-mail', '', False, 160), ('area', 'txt', 'Area', 'e.g. Kahawa West', False, 120),
      ('share_bps', 'num', 'Your share (bps)', '1500 = 15%', 0), ('price_override', 'bool', 'Sets own prices', '', False), ('login_email', 'txt', 'Login e-mail', 'Invitation sent to', False, 160),
      ('status', 'sel', 'Status', {'invited': 'Invited', 'active': 'Active', 'suspended': 'Suspended', 'closed': 'Closed'}, 'invited')],
     {'name': 'Name', 'area': 'Area', 'share_bps': 'Share', 'status': 'Status', 'login_email': 'Login'}, toggle=None,
     hint='A sub-reseller gets a scoped team login (own clients, packages, routers, reports); you see consolidated takings and your share.',
     evidence='sub_resellers record + scoped team role "sub_reseller" with a sub_reseller_id column on tenant rows + GET /api/reseller/insights/sub_reseller_stats (takings per sub-reseller, your share)',
     acceptance='An active sub-reseller logs in and sees only their clients, packages and routers; your takings page includes their takings with your share.')

both('AQ.249', 'Franchise kit (branch onboarding)', 'franchise-kit', 'franchise_checklists', 'franchise_branches', 'Branch',
     [('name', 'txt', 'Branch', '', True, 120), ('location', 'txt', 'Location', '', False, 120), ('manager_phone', 'txt', 'Manager', '', False, 32), ('opened_at', 'dt', 'Opened', ''),
      ('checklist', 'txt', 'Checklist', 'Comma list of done items', False, 255), ('progress', 'num', 'Progress %', '', 0), ('status', 'sel', 'Status', {'planning': 'Planning', 'launching': 'Launching', 'open': 'Open'}, 'planning')],
     {'name': 'Branch', 'location': 'Location', 'progress': 'Progress', 'status': 'Status', 'opened_at': 'Opened'}, toggle=None,
     hint='Each branch follows the same checklist (survey, bandwidth, pricing, portal, branding, SOPs, launch SMS); progress is tracked per branch.',
     evidence='franchise_branches record + franchise_checklists (items per branch) + GET /api/reseller/insights/franchise_checklists (branches by progress, overdue items)',
     acceptance='A new branch starts with the full checklist; ticking items updates progress; the page shows which branch is behind.')

both('AQ.250', 'Multiple businesses under one login (multi-tenant switch)', 'multi-tenant', 'tenant_switch_stats', 'business_tenants', 'Business',
     [('name', 'txt', 'Business', '', True, 120), ('brand_color', 'txt', 'Brand colour', '#hex', False, 9), ('currency', 'txt', 'Currency', 'ISO code', True, 3), ('timezone', 'txt', 'Time zone', 'e.g. Africa/Nairobi', False, 40),
      ('default_site_id', 'num', 'Default site', '', 0), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Business', 'currency': 'Currency', 'timezone': 'Time zone', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Each business has its own clients, packages, routers, portal and reports; the switcher at the top of the console moves between them.',
     evidence='business_tenants record + tenant_id scope on reseller rows (ResellerTenantResolver) + console tenant switcher + GET /api/reseller/insights/tenant_switch_stats (takings per business)',
     acceptance='Switching business changes every list and total; data never crosses between businesses; the switcher shows each business\'s takings today.')

both('AQ.251', 'Consignment stock (routers, SIMs, cards issued to agents)', 'consignment', 'consignment_stats', 'consignment_stock', 'Stock item',
     [('item', 'txt', 'Item', 'e.g. hAP lite, 4G SIM, KES 100 card', True, 120), ('sku', 'txt', 'Code', '', False, 60), ('issued_to', 'txt', 'Issued to', 'Agent or shop', True, 120),
      ('quantity', 'num', 'Quantity', '', 1), ('unit_cost_minor', 'num', 'Unit cost', '', 0), ('unit_price_minor', 'num', 'Selling price', '', 0), ('sold', 'num', 'Sold', '', 0), ('returned', 'num', 'Returned', '', 0),
      ('status', 'sel', 'Status', {'with_agent': 'With agent', 'settled': 'Settled', 'returned': 'Returned'}, 'with_agent')],
     {'item': 'Item', 'issued_to': 'Issued to', 'quantity': 'Qty', 'sold': 'Sold', 'status': 'Status'}, toggle=None,
     hint='Issue stock to an agent; record sales and returns; settle what sold at the selling price.',
     evidence='consignment_stock record + GET /api/reseller/insights/consignment_stats (stock by agent, sold, outstanding value) + POST /api/reseller/ext/consignment/{id}/settle',
     acceptance='Issuing stock records quantity and cost; sales and returns update the item; settling records the amount due from the agent.')

both('AQ.252', 'Commissions (per agent or role, with statements)', 'commissions', 'commission_stats', 'commission_rules', 'Commission rule',
     [('name', 'txt', 'Rule', '', True, 120), ('applies_to', 'sel', 'Applies to', {'agent': 'An agent', 'role': 'A staff role', 'referrer': 'A referrer', 'sub_reseller': 'A sub-reseller'}, 'agent'),
      ('target', 'txt', 'Agent / role', 'Name or role key', True, 120), ('basis', 'sel', 'On', {'sale_amount': 'Sale amount', 'package_margin': 'Package margin', 'new_clients': 'New clients', 'collection': 'Collections'}, 'sale_amount'),
      ('rate_bps', 'num', 'Rate (bps)', '500 = 5%', 0), ('period', 'sel', 'Paid', {'weekly': 'Weekly', 'monthly': 'Monthly'}, 'monthly'), ('cap_minor', 'num', 'Cap per period', '', 0), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Rule', 'applies_to': 'Applies to', 'basis': 'On', 'rate_bps': 'Rate', 'period': 'Paid', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Statements are computed per period from the rule and the sales; mark them paid.',
     evidence='commission_rules record + CommissionStatement::forPeriod (sales/collections joined to the rule) + GET /api/reseller/insights/commission_stats (due per agent, paid)',
     acceptance='Each period shows what each agent earned under the rules; marking paid records the payment; agents see their own statement.')

both('AQ.253', 'Investor pack (generated from actuals)', 'investor-pack', 'investor_pack_data', 'investor_packs', 'Investor pack',
     [('period', 'txt', 'Period', 'e.g. 2026-11', True, 20), ('highlights', 'area', 'Highlights', 'Three sentences you approve'), ('asks', 'txt', 'Ask', 'e.g. KES 500,000 for 2 sites', False, 200),
      ('file_path', 'txt', 'PDF', '', False, 255), ('generated_at', 'dt', 'Generated', ''), ('shared_with', 'txt', 'Shared with', '', False, 160)],
     {'period': 'Period', 'asks': 'Ask', 'generated_at': 'Generated', 'shared_with': 'Shared with'}, toggle=None, read_only=True, widget='pack_generate',
     hint='Growth, margins, clients, churn, risks and the ask, composed from the same numbers as the reports; you write the highlights.',
     evidence='POST /api/reseller/ext/investor-packs (ExtensionOpsController::packGenerate + MiniPdf) + investor_packs record + GET /api/reseller/insights/investor_pack_data (figures in the pack)',
     acceptance='Generating a pack produces a PDF with the period\'s growth, takings, margins, clients, churn and your highlights; the list keeps every pack.')

action('pack_generate', 'Generate the pack', R + '/investor-packs', 'period:text:Period (YYYY-MM);highlights:textarea:Highlights;asks:text:Ask', hint='The PDF appears in the list below.')

both('AQ.254', 'Business plan generator (from your numbers)', 'business-plan', 'plan_sections', 'business_plans', 'Business plan',
     [('title', 'txt', 'Title', '', True, 160), ('period', 'txt', 'Horizon', 'e.g. 12 months from 2027-01', True, 40), ('sections', 'txt', 'Sections', 'market, pricing, costs, projection, risks', True, 255),
      ('assumptions', 'area', 'Assumptions', 'Growth %, new sites, price changes'), ('file_path', 'txt', 'PDF', '', False, 255), ('generated_at', 'dt', 'Generated', '')],
     {'title': 'Title', 'period': 'Horizon', 'sections': 'Sections', 'generated_at': 'Generated'}, toggle=None, read_only=True, widget='plan_generate',
     hint='Twelve-month projection from your trend and your assumptions; the costs section uses your recorded expenses.',
     evidence='POST /api/reseller/ext/business-plans (ExtensionOpsController::planGenerate: revenue trend, package mix, expenses, projection, risks) + business_plans record + GET /api/reseller/insights/plan_sections (section list with data availability)',
     acceptance='A plan is produced with each section filled from your data or marked "no data yet"; assumptions change the projection.')

action('plan_generate', 'Generate the plan', R + '/business-plans', 'title:text:Title;period:text:Horizon;assumptions:textarea:Assumptions', hint='The PDF appears in the list below.')

both('AQ.255', 'Loan & financing support (lender-ready statements)', 'financing', 'financing_stats', 'lender_statements', 'Lender statement',
     [('lender', 'txt', 'Lender', '', True, 120), ('purpose', 'txt', 'Purpose', 'e.g. expansion loan', True, 120), ('period_from', 'dt', 'From', ''), ('period_to', 'dt', 'To', ''),
      ('turnover_minor', 'num', 'Turnover (minor units)', '', 0), ('file_path', 'txt', 'PDF', '', False, 255), ('generated_at', 'dt', 'Generated', ''), ('status', 'sel', 'Status', {'draft': 'Draft', 'sent': 'Sent'}, 'draft')],
     {'lender': 'Lender', 'purpose': 'Purpose', 'turnover_minor': 'Turnover', 'status': 'Status', 'generated_at': 'Generated'}, toggle=None, widget='statement_generate',
     hint='Bank-style statement of turnover and repayment history for a period, plus the document checklist lenders ask for.',
     evidence='POST /api/reseller/ext/lender-statements (turnover from succeeded payments, on-time payment ratio, MiniPdf) + lender_statements record + GET /api/reseller/insights/financing_stats',
     acceptance='A statement shows turnover per month for the period, the payment success rate and the business details; the checklist lists what is still missing.')

action('statement_generate', 'Generate a statement', R + '/lender-statements', 'lender:text:Lender;purpose:text:Purpose;period_from:date:From;period_to:date:To', hint='The PDF appears in the list below.')

record('AQ.256', 'Compliance tracker (licences, CA renewals, tax deadlines)', 'compliance-tracker', 'reseller_compliance_items', 'Compliance item',
       [('item', 'txt', 'Item', 'e.g. CA licence, county permit, KRA PIN', True, 160), ('authority', 'txt', 'Authority', 'CA, KRA, county', False, 120), ('owner', 'txt', 'Owner', '', False, 120),
        ('due_at', 'dt', 'Due', 'Required', True), ('status', 'sel', 'Status', {'pending': 'Pending', 'filed': 'Filed', 'renewed': 'Renewed', 'missed': 'Missed'}, 'pending'), ('reference', 'txt', 'Reference', '', False, 80), ('notes', 'txt', 'Notes', '', False, 300)],
       {'item': 'Item', 'authority': 'Authority', 'owner': 'Owner', 'due_at': 'Due', 'status': 'Status'}, toggle=None,
       evidence='reseller_compliance_items record + scheduler reminder (14/3/0 days before due) + GET /api/reseller/insights/compliance_tracker',
       acceptance='Items due within 14 days are on the overview; the reminder fires on the chosen days; renewing sets the next due date a year ahead.')

both('AQ.257', 'Tax reports (turnover, VAT schedules, withholding)', 'tax-reports', 'tax_summary', 'tax_filings', 'Tax filing',
       [('period', 'txt', 'Period', 'e.g. 2026-11 or Q4-2026', True, 20), ('kind', 'sel', 'Filing', {'vat': 'VAT', 'turnover': 'Turnover', 'withholding': 'Withholding', 'income_tax': 'Income tax'}, 'vat'),
        ('taxable_minor', 'num', 'Taxable (minor units)', '', 0), ('tax_minor', 'num', 'Tax (minor units)', '', 0), ('filed_at', 'dt', 'Filed', ''), ('reference', 'txt', 'Receipt / reference', '', False, 80), ('status', 'sel', 'Status', {'due': 'Due', 'filed': 'Filed', 'late': 'Late'}, 'due')],
       {'period': 'Period', 'kind': 'Filing', 'taxable_minor': 'Taxable', 'tax_minor': 'Tax', 'status': 'Status', 'filed_at': 'Filed'}, toggle=None, widget='tax_schedule',
       hint='The schedule (per month/quarter: taxable sales, VAT, exempt) is computed from succeeded payments and your VAT rate (plain field); filing records what you submitted.',
       evidence='GET /api/reseller/insights/tax_summary (taxable by period from billing_payments, VAT rate from settings) + POST /api/reseller/ext/tax-schedule (CSV/PDF) + tax_filings record',
       acceptance='The period schedule matches the payments report totals; a filing records the amount submitted and the date.')

action('tax_schedule', 'Download the schedule', R + '/tax-schedule', 'period:text:Period (YYYY-MM or YYYY-Qn);format:select:Format:csv=CSV|pdf=PDF', hint='Opens the file.')

both('AQ.258', 'Legal templates (client terms, AUP, SLA, agent contracts)', 'legal-templates', 'legal_docs', 'client_legal_documents', 'Legal document',
       [('title', 'txt', 'Title', '', True, 160), ('kind', 'sel', 'Kind', {'terms': 'Client terms', 'aup': 'Acceptable use', 'sla': 'SLA', 'agent': 'Agent contract', 'privacy': 'Privacy notice', 'custom': 'Custom'}, 'terms'),
        ('body', 'area', 'Body', 'Plain language; {business} {phone} {email} merge fields'), ('version', 'num', 'Version', '', 1), ('published', 'bool', 'Published to the portal', '', False), ('updated_at', 'dt', 'Updated', '')],
       {'title': 'Title', 'kind': 'Kind', 'version': 'Version', 'published': 'Published', 'updated_at': 'Updated'}, toggle='published',
       hint='Start from a plain-language template, edit, publish to the portal (footer links); each save is a new version.',
       evidence='client_legal_documents record + GET /api/portal/{slug}/ext/legal/{kind} (published version) + portal footer links + GET /api/reseller/insights/legal_docs (which are published, age)',
       acceptance='Publishing a document makes it reachable from the portal footer with the merged business details; the list shows version and publication state.')

both('AQ.259', 'Equipment marketplace (buy/sell with other resellers)', 'marketplace', 'marketplace_listings', 'marketplace_listings', 'Listing',
       [('title', 'txt', 'Item', '', True, 160), ('kind', 'sel', 'Type', {'router': 'Router', 'antenna': 'Antenna', 'radio': 'Radio', 'sim': 'SIM / data', 'other': 'Other'}, 'router'), ('condition', 'sel', 'Condition', {'new': 'New', 'used': 'Used', 'refurbished': 'Refurbished'}, 'used'),
        ('price_minor', 'num', 'Price (minor units)', '', 0), ('location', 'txt', 'Location', '', False, 120), ('description', 'area', 'Description', ''), ('contact_phone', 'txt', 'Contact', '', True, 32),
        ('status', 'sel', 'Status', {'active': 'Listed', 'reserved': 'Reserved', 'sold': 'Sold', 'closed': 'Closed'}, 'active')],
       {'title': 'Item', 'kind': 'Type', 'price_minor': 'Price', 'location': 'Location', 'status': 'Status'}, toggle=None,
       hint='Listings from every reseller on the platform; contact the seller directly; the platform takes no part in the deal.',
       evidence='marketplace_listings record (platform-wide read, own rows editable) + GET /api/reseller/insights/marketplace_listings (all active listings, filter by type and location)',
       acceptance='A listing appears to other resellers with price and contact; marking it sold closes it; filters by type and location work.')

both('AQ.260', 'Supplier directory (routers, bandwidth, SMS)', 'suppliers', 'supplier_stats', 'suppliers', 'Supplier',
       [('name', 'txt', 'Supplier', '', True, 160), ('category', 'sel', 'Supplies', {'routers': 'Routers and CPE', 'bandwidth': 'Bandwidth / upstream', 'sms': 'SMS gateway', 'power': 'Power and solar', 'installation': 'Installation', 'other': 'Other'}, 'routers'),
        ('contact', 'txt', 'Contact', '', False, 160), ('lead_time_days', 'num', 'Lead time (days)', '', 0), ('price_note', 'txt', 'Prices', 'e.g. hAP lite 3,200', False, 200), ('rating', 'num', 'Your rating (1-5)', '', 0), ('notes', 'txt', 'Notes', '', False, 300)],
       {'name': 'Supplier', 'category': 'Supplies', 'lead_time_days': 'Lead time', 'rating': 'Rating', 'price_note': 'Prices'}, toggle=None,
       hint='Your own suppliers with lead times and prices; shared suppliers from the platform directory are listed read-only.',
       evidence='suppliers record + platform supplier directory (read-only rows) + GET /api/reseller/insights/supplier_stats (lead times, ratings per category)',
       acceptance='Suppliers are listed by category with lead time and price notes; adding one takes plain fields; the platform directory shows read-only.')

both('AQ.261', 'Group buying (pooled orders)', 'group-buying', 'group_buy_stats', 'group_buys', 'Group buy',
       [('item', 'txt', 'Item', '', True, 160), ('unit_price_minor', 'num', 'Unit price at target', '', 0), ('target_units', 'num', 'Target units', '', 0), ('committed_units', 'num', 'Committed', '', 0),
        ('your_units', 'num', 'Your units', '', 0), ('closes_at', 'dt', 'Closes', ''), ('organiser', 'txt', 'Organiser', 'Platform or a reseller', False, 120), ('status', 'sel', 'Status', {'open': 'Open', 'reached': 'Target reached', 'ordered': 'Ordered', 'cancelled': 'Cancelled'}, 'open')],
       {'item': 'Item', 'unit_price_minor': 'Unit price', 'target_units': 'Target', 'committed_units': 'Committed', 'your_units': 'Yours', 'status': 'Status', 'closes_at': 'Closes'}, toggle=None,
       hint='Commit units to an open order; when the target is reached the organiser orders and the split is recorded.',
       evidence='group_buys record (platform-wide open orders, your commitment) + POST /api/reseller/ext/group-buys/{id}/commit + GET /api/reseller/insights/group_buy_stats',
       acceptance='Committing adds to the count and records your units; the page shows how far each order is from its target and the price at target.')

both('AQ.262', 'Expansion playbook (new site checklist)', 'expansion-playbook', 'playbook_progress', 'site_launches', 'Site launch',
       [('site_name', 'txt', 'New site', '', True, 120), ('template_site_id', 'num', 'Copy settings from site', '', 0), ('checklist', 'txt', 'Checklist', 'Comma list of done items', False, 255), ('progress', 'num', 'Progress %', '', 0),
        ('target_clients', 'num', 'First-month client target', '', 0), ('target_revenue_minor', 'num', 'First-month takings target', '', 0), ('status', 'sel', 'Status', {'survey': 'Survey', 'build': 'Build', 'launch': 'Launching', 'live': 'Live', 'paused': 'Paused'}, 'survey')],
     {'site_name': 'New site', 'progress': 'Progress', 'target_clients': 'Client target', 'status': 'Status'}, toggle=None,
     hint='Survey, bandwidth, pricing, portal, branding, launch SMS, first-week targets - the same list, with your last site as the template.',
     evidence='site_launches record + GET /api/reseller/insights/playbook_progress (launches by stage, days in stage, actual vs target for live sites)',
       acceptance='Each launch tracks the checklist and the first-month target; live sites show actual clients and takings against the target.')

both('AQ.263', 'Benchmarks vs peers (anonymised)', 'benchmarks', 'peer_benchmarks', 'benchmark_rows', 'Benchmark',
     [('metric', 'sel', 'Metric', {'arpu': 'ARPU', 'churn': 'Monthly churn', 'margin': 'Gross margin', 'uptime': 'Uptime', 'support_load': 'Tickets per 100 clients', 'growth': 'Client growth'}, 'arpu'),
      ('value', 'dec', 'Your value', '', 0), ('peer_median', 'dec', 'Peer median', '', 0), ('peer_p75', 'dec', 'Peer 75th percentile', '', 0), ('cohort', 'txt', 'Compared with', 'e.g. 100-500 clients, Nairobi', False, 120)],
     {'metric': 'Metric', 'value': 'Yours', 'peer_median': 'Peer median', 'peer_p75': 'Peer top quartile', 'cohort': 'Compared with'}, toggle=None, read_only=True,
     hint='Computed by the platform nightly from anonymised, size-banded aggregates; your row is the only identified one.',
     evidence='GET /api/reseller/insights/peer_benchmarks (platform aggregates per cohort; your value computed from your data)',
     acceptance='Each metric shows your value, the peer median and the top quartile with the cohort; nothing identifies another reseller.')

insight('AQ.264', 'Peer learning (case studies and playbooks)', 'peer-learning', 'peer_learning',
        evidence='peer_playbooks record (platform-published case studies) + GET /api/reseller/insights/peer_learning (playbooks by topic with your match score from your insights)',
        acceptance='The page lists playbooks by topic, each with what the reseller did and the result; those matching your current insights are first.')

insight('AQ.265', 'Business health score', 'health-score', 'health_score',
        evidence='GET /api/reseller/insights/health_score (revenue trend, churn, payment success, router health, support load, growth; weighted 0-100 with the top movers)',
        acceptance='One score with the six inputs, the trend over 12 weeks and the two actions that would move it most.')

both('AQ.266', 'Reseller certification (tiers and badges)', 'certification', 'certification_stats', 'certifications', 'Certification',
     [('tier', 'sel', 'Tier', {'starter': 'Starter', 'growth': 'Growth', 'pro': 'Pro', 'partner': 'Partner'}, 'starter'), ('achieved_at', 'dt', 'Achieved', ''), ('score', 'num', 'Score', '', 0),
      ('badge_on_portal', 'bool', 'Show badge on the portal', '', True), ('perks', 'lines', 'Perks', 'One per line'), ('expires_at', 'dt', 'Review due', '')],
     {'tier': 'Tier', 'achieved_at': 'Achieved', 'score': 'Score', 'badge_on_portal': 'Badge on portal', 'expires_at': 'Review due'}, toggle='badge_on_portal',
     hint='Tiers are earned on health score, uptime, support response and training; the badge appears on the portal when on.',
     evidence='certifications record (platform awards tiers; reseller shows the badge) + GET /api/reseller/insights/certification_stats (criteria per tier and where you stand)',
     acceptance='The page shows the criteria for each tier and your standing; the earned tier\'s badge shows on the portal when enabled.')

both('AQ.267', 'Academy (courses, quizzes, certificates)', 'academy', 'academy_progress', 'academy_enrolments', 'Enrolment',
     [('course', 'txt', 'Course', '', True, 160), ('staff', 'txt', 'Team member', '', True, 120), ('progress', 'num', 'Progress %', '', 0), ('quiz_score', 'num', 'Quiz score %', '', 0),
      ('certificate', 'txt', 'Certificate', 'Issued when the quiz passes', False, 120), ('completed_at', 'dt', 'Completed', '')],
     {'course': 'Course', 'staff': 'Team member', 'progress': 'Progress', 'quiz_score': 'Score', 'completed_at': 'Completed'}, toggle=None,
     hint='Platform courses (pricing, support, router care, selling, safety) with short quizzes; enrol your staff and track progress.',
     evidence='academy_enrolments record + platform course catalogue (read-only) + GET /api/reseller/insights/academy_progress (per course, per staff)',
     acceptance='Enrolling a team member tracks progress; passing a quiz issues a certificate name; the page shows who is behind.')

both('AQ.268', 'Goals & performance reviews (quarterly goals, weekly check-ins)', 'goals', 'goal_progress', 'goals', 'Goal',
     [('title', 'txt', 'Goal', '', True, 160), ('owner', 'txt', 'Owner', '', True, 120), ('metric', 'txt', 'Measured by', 'e.g. new clients / month', True, 120), ('target', 'dec', 'Target', '', 0), ('current', 'dec', 'Current', '', 0),
      ('quarter', 'txt', 'Quarter', 'e.g. 2027-Q1', True, 12), ('review_notes', 'area', 'Review notes', ''), ('status', 'sel', 'Status', {'on_track': 'On track', 'at_risk': 'At risk', 'missed': 'Missed', 'done': 'Done'}, 'on_track')],
     {'title': 'Goal', 'owner': 'Owner', 'target': 'Target', 'current': 'Current', 'status': 'Status', 'quarter': 'Quarter'}, toggle=None,
     hint='Weekly check-in updates "current"; the review template per staff member lives on the goals page.',
     evidence='goals record + GET /api/reseller/insights/goal_progress (progress vs target, quarter, status suggestion) + staff review template (review_questions backing record)',
     acceptance='Each goal shows progress against the target and the quarter; the review template lists the questions per staff member and keeps the notes.')

backing('goals', 'staff_reviews', 'Staff review',
        [('staff', 'txt', 'Team member', '', True, 120), ('period', 'txt', 'Period', 'e.g. 2026-Q4', True, 12), ('rating', 'num', 'Rating (1-5)', '', 0), ('strengths', 'area', 'Strengths', ''), ('improvements', 'area', 'To improve', ''), ('goals_next', 'area', 'Goals for next period', '')],
        {'staff': 'Team member', 'period': 'Period', 'rating': 'Rating'}, toggle=None)

insight('AQ.269', 'Growth engine (next best actions, ranked)', 'growth-engine', 'growth_actions',
        evidence='GET /api/reseller/insights/growth_actions (collects the suggestions from price advisor, churn, anomalies, lifecycle, health score and expansion playbook; ranks by impact x effort; marks done actions)',
        acceptance='The page shows this week\'s actions ranked with the insight behind each; marking one done hides it and logs the decision; nothing runs automatically.')

insight('AQ.270', 'Language & region (console and portal languages)', 'localisation', 'locale_stats',
        evidence='appearance_profiles.language (AP.239) + portal-experience.languages (plain field) + hotspot.js langSelect (hs_lang) + GET /api/reseller/insights/locale_stats (languages offered, usage by language)',
        acceptance='Choosing a console language and the portal languages takes plain fields; the portal language selector shows the chosen languages; the page shows usage per language.')
