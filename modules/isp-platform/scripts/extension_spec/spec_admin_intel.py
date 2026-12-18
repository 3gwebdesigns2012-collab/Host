"""AK. Admin - platform intelligence & AI (76-90) and AL. Admin - enterprise & regional controls (96-110)."""
from spec import admin_page, insight, record, both, bespoke, action, existing

A = '/api/admin/ext'

# -------------------------------------------------------------------------------------------- AK pages
admin_page('ai-copilot', 'Intelligence & AI (AK)', 'AI operations copilot', '✦', 'Ask in plain language ("resellers with declining revenue this month", "failed payments yesterday", "routers offline") and get the filtered list, the numbers and a chart, computed from live data.')
admin_page('ai-anomalies', 'Intelligence & AI (AK)', 'AI anomaly detection', '≈', 'Daily series for revenue, payments, sessions and new clients are compared with their own trailing window; unusual days are flagged with an explanation. Sensitivity is a plain field.')
admin_page('ai-forensics', 'Intelligence & AI (AK)', 'AI fraud forensics', '⚖', 'One investigation view for any payment: client, devices, IPs, the number\'s history, related resellers and the provider answer - and the case file you keep on it.')
admin_page('ai-pricing', 'Intelligence & AI (AK)', 'AI pricing recommendations', '₵', 'Per plan: what it costs today, who is on it, how it churns and what the data suggests - with a decision log so a suggestion is never applied silently.')
admin_page('ai-churn', 'Intelligence & AI (AK)', 'AI churn explainability', '↯', 'Resellers at risk, each with the contributing factors a person can check (falling revenue, failed payments, offline routers, open tickets, late invoices).')
admin_page('ai-briefings', 'Intelligence & AI (AK)', 'AI executive briefings', '▤', 'A weekly narrative of platform health and priorities, generated from live numbers, saved and printable.')
admin_page('ai-support-copilot', 'Intelligence & AI (AK)', 'AI support copilot', '✆', 'For a ticket: a summary of the thread, draft replies in the reseller\'s tone and the knowledge-base articles that fit.')
admin_page('ai-triage', 'Intelligence & AI (AK)', 'AI ticket triage', '⊇', 'Open tickets are categorised, prioritised and routed from their text, with the reason shown; keyword rules are plain fields.')
admin_page('ai-copy', 'Intelligence & AI (AK)', 'AI copy generation', '✎', 'Draft SMS, e-mail, promo or announcement copy from a brief, a tone and a language; every draft is kept for review.')
admin_page('ai-translation', 'Intelligence & AI (AK)', 'AI translation', 'Ω', 'Translate admin content and support replies; a translation memory grows from every accepted translation and a provider key can be added as a plain field.')
admin_page('ai-documents', 'Intelligence & AI (AK)', 'AI document extraction', '⎘', 'KYC documents and receipts: the extracted fields land in a review queue and are written to the reseller profile only after a person confirms them.')
admin_page('ai-summaries', 'Intelligence & AI (AK)', 'AI reseller history summaries', '≡', 'Pick a reseller and read one line of history: tenure, tickets, payment behaviour, routers online, revenue trend.')
admin_page('ai-fraud-scoring', 'Intelligence & AI (AK)', 'AI fraud risk scoring', '%', 'Every transaction gets a 0-100 risk score with human-readable reasons (device sharing, velocity, amount outliers, provider refusals).')
admin_page('ai-narration', 'Intelligence & AI (AK)', 'AI-narrated analytics', '♪', 'The executive briefing read aloud by the device\'s speech engine - the same text, for administrators who cannot look at a screen.')
admin_page('ai-leakage', 'Intelligence & AI (AK)', 'AI revenue-leakage finder', '◌', 'Money the platform should have but does not: active sessions without a succeeded payment, reversals after credit, refunds without a reason, stale pendings - each a case to close.')
admin_page('ai-models', 'Intelligence & AI (AK)', 'AI model & provider registry', '⚙', 'Which provider and model each AI feature uses, the plain-field key reference, the fallback, and whether it must answer honestly when unsure.')
admin_page('ai-feedback', 'Intelligence & AI (AK)', 'AI suggestion feedback', '☝', 'Every suggestion can be marked useful or not; the tally shows which features to trust and which to tune.')
admin_page('ai-onboarding-risk', 'Intelligence & AI (AK)', 'AI onboarding-risk prediction', '⧗', 'New resellers who will not go live within 30 days, with the missing step and the nudge that fits.')
admin_page('ai-payment-failures', 'Intelligence & AI (AK)', 'AI payment-failure explainer', '₱', 'Why payments fail, per method and reseller, in plain words with the fix: insufficient funds, wrong PIN, refused keys, timeouts, duplicates.')
admin_page('ai-capacity', 'Intelligence & AI (AK)', 'AI predictive capacity planning', '↗', 'Forecasts for SMS volume, session load, data volume and database growth from the last 90 days, with the date each current headroom runs out.')

# -------------------------------------------------------------------------------------------- AL pages
admin_page('multi-region', 'Enterprise & regional (AL)', 'Multi-region deployment', '⊕', 'Regions, their deployments and health, and which resellers are routed to each.')
admin_page('data-residency', 'Enterprise & regional (AL)', 'Data residency enforcement', '⌂', 'Where each reseller\'s data must live; the policy is enforced when a region is set.')
admin_page('compliance-packs', 'Enterprise & regional (AL)', 'Regional compliance packs', '§', 'One-click bundles (GDPR, Kenya DPA, POPIA, CCPA): the obligations they switch on, and the resellers they apply to.')
admin_page('regional-payments', 'Enterprise & regional (AL)', 'Regional payment governance', '₮', 'Which payment methods may be offered in each country.')
admin_page('regional-sms', 'Enterprise & regional (AL)', 'Regional SMS routing', '✉', 'Provider and failover per country.')
admin_page('regional-pricing', 'Enterprise & regional (AL)', 'Regional pricing & tax', '¤', 'Tier prices and tax treatment per country.')
admin_page('regional-legal', 'Enterprise & regional (AL)', 'Regional legal templates', '¶', 'Which legal document version applies in each region.')
admin_page('regional-support', 'Enterprise & regional (AL)', 'Regional support teams', '☎', 'Time zone, languages, hours and escalation contact per region.')
admin_page('regional-outages', 'Enterprise & regional (AL)', 'Regional outage management', '⚡', 'Declare a regional incident and notify only the affected resellers.')
admin_page('regional-currency', 'Enterprise & regional (AL)', 'Regional currency configuration', '¤', 'Default currency and FX margin per region.')
admin_page('partner-directory', 'Enterprise & regional (AL)', 'Regional partner directories', '♠', 'Approved hardware vendors and ISPs per region.')
admin_page('tax-remittance', 'Enterprise & regional (AL)', 'Regional tax remittance reports', '₡', 'Tax collected per country and period, ready to file.')
admin_page('abuse-blocklists', 'Enterprise & regional (AL)', 'Regional abuse & blocklists', '⛔', 'Country-level blocks for sign-up, login or checkout, next to the single-IP bans.')
admin_page('regional-flags', 'Enterprise & regional (AL)', 'Regional feature flags', '⚑', 'Beta features switched on only in selected regions.')
admin_page('legal-hold', 'Enterprise & regional (AL)', 'Regional legal hold', '⛔', 'Freeze deletion for a region or reseller during an investigation.')

# -------------------------------------------------------------------------------------------- AK features
both('AK.76', 'AI operations copilot - natural-language admin assistant', 'ai-copilot', 'copilot', 'ai_copilot_queries', 'Saved question',
     [('name', 'txt', 'Name', '', True, 120), ('question', 'txt', 'Question', 'e.g. resellers with declining revenue this month', True, 300),
      ('schedule', 'sel', 'Send me the answer', {'never': 'Only on the page', 'daily': 'Every morning', 'weekly': 'Every Monday'}, 'never'),
      ('recipients', 'lines', 'Recipients', 'One e-mail per line')],
     {'name': 'Name', 'question': 'Question', 'schedule': 'Schedule', 'created_at': 'Saved'},
     params='q', toggle=None, hint='Ask anything below; the answer is computed from live data every time. Save a question to reuse it.',
     evidence='GET /api/admin/insights/copilot?q= (InsightService::copilot: intent parser -> filtered rows, KPI tiles and a chart) + console-ext.js ask box',
     acceptance='A question such as "resellers with declining revenue this month" returns the matching resellers with this month vs last month, a chart and the filters used; unknown questions list what can be asked.')

both('AK.77', 'AI anomaly detection engine', 'ai-anomalies', 'anomalies', 'anomaly_rules', 'Anomaly rule',
     [('metric', 'sel', 'Metric', {'revenue': 'Revenue', 'payments_failed': 'Failed payments', 'sessions': 'Sessions', 'new_clients': 'New clients', 'routers_offline': 'Routers offline'}, 'revenue'),
      ('window_days', 'num', 'Trailing window (days)', 'Days the series is compared with', 7), ('sensitivity', 'dec', 'Sensitivity (standard deviations)', 'Lower = more flags; 2.5 is a good start'),
      ('min_samples', 'num', 'Minimum history (days)', '', 7), ('notify_channel', 'sel', 'Notify', {'none' : 'On the page', 'email' : 'E-mail', 'sms' : 'SMS'}, 'none'), ('enabled', 'bool', 'Enabled', '', True)],
     {'metric': 'Metric', 'window_days': 'Window', 'sensitivity': 'Sensitivity', 'enabled': 'Enabled'},
     toggle='enabled', hint='Flags unusual days in each series with the value, the expected range and the reason.',
     evidence='GET /api/admin/insights/anomalies (z-score against the trailing window per series) + anomaly_rules plain fields',
     acceptance='With a rule enabled, days whose value lies outside mean ± sensitivity·σ of the trailing window are listed with the expected range and the deviation explained in words.')

both('AK.78', 'AI fraud forensics view', 'ai-forensics', 'forensics', 'fraud_cases', 'Fraud case',
     [('subject_type', 'sel', 'Subject', {'payment' : 'Payment', 'client' : 'Client', 'reseller' : 'Reseller'}, 'payment'), ('subject_id', 'txt', 'Reference or id', 'Payment reference, phone or reseller id', True, 80),
      ('severity', 'sel', 'Severity', {'low' : 'Low', 'medium' : 'Medium', 'high' : 'High'}, 'medium'), ('status', 'sel', 'Status', {'open' : 'Open', 'investigating' : 'Investigating', 'closed_cleared' : 'Closed - cleared', 'closed_confirmed' : 'Closed - confirmed fraud'}, 'open'),
      ('summary', 'area', 'Findings', 'What the investigation showed'), ('resolution', 'txt', 'Resolution / action taken', '', False, 300)],
     {'subject_type': 'Subject', 'subject_id': 'Reference', 'severity': 'Severity', 'status': 'Status', 'updated_at': 'Updated'},
     params='payment', toggle=None, hint='Enter a payment reference to pull every related fact into one view, then keep the case file here.',
     evidence='GET /api/admin/insights/forensics?payment= (payment, client, devices, IPs, phone history, related payments and resellers, provider metadata, risk)',
     acceptance='For a payment reference the view lists the payment, the client, every device and IP seen, the number\'s other payments, related resellers and the provider answer, with a risk summary.')

both('AK.79', 'AI pricing recommendations', 'ai-pricing', 'pricing_advice', 'pricing_recommendations', 'Pricing recommendation',
     [('plan_code', 'txt', 'Plan', 'Plan code, e.g. growth', True, 60), ('current_price_minor', 'num', 'Current price (minor units)', '', 0),
      ('suggested_price_minor', 'num', 'Suggested price (minor units)', '', 0), ('rationale', 'area', 'Rationale', 'Why the model suggests this'),
      ('status', 'sel', 'Decision', {'proposed' : 'Proposed', 'accepted' : 'Accepted', 'rejected' : 'Rejected', 'tested' : 'In A/B test'}, 'proposed')],
     {'plan_code': 'Plan', 'current_price_minor': 'Current', 'suggested_price_minor': 'Suggested', 'status': 'Decision', 'created_at': 'Created'},
     toggle=None, hint='Suggestions per plan with the evidence behind them; record what you decided.',
     evidence='GET /api/admin/insights/pricing_advice (active subscriptions, churn, adoption and margin per plan)',
     acceptance='Each plan shows its current price, subscriber count, churn and a suggested direction (raise/hold/lower) with the reasons in words.')

insight('AK.80', 'AI churn explainability ("why is reseller X at risk?")', 'ai-churn', 'churn_explanations', params='reseller_id',
        evidence='GET /api/admin/insights/churn_explanations (risk score per reseller with contributing factors)',
        acceptance='Each reseller has a risk level and the factors behind it (revenue trend, failed payments, offline routers, open tickets, overdue invoices) with the numbers that produced them.')

both('AK.81', 'AI-generated executive briefings', 'ai-briefings', 'briefing', 'exec_briefings', 'Executive briefing',
     [('period', 'txt', 'Period', 'e.g. 2026-W49', True, 40), ('title', 'txt', 'Title', '', True, 160), ('body', 'area', 'Briefing', 'Generated narrative; edit before publishing', ''),
      ('published', 'bool', 'Published to admins', '', False)],
     {'period': 'Period', 'title': 'Title', 'published': 'Published', 'created_at': 'Created'}, toggle='published',
     hint='The current briefing is generated on the page; save the ones you want to keep.',
     evidence='GET /api/admin/insights/briefing (narrative from revenue, payments, sessions, routers, tickets, incidents)',
     acceptance='The page writes a weekly narrative (headline numbers, what changed, what needs attention) and offers Save as a briefing record.')

both('AK.82', 'AI support copilot for agents', 'ai-support-copilot', 'support_copilot', 'support_suggestions', 'Support suggestion',
     [('ticket_id', 'num', 'Ticket id', '', 0), ('kind', 'sel', 'Kind', {'reply' : 'Suggested reply', 'summary' : 'Thread summary', 'kb' : 'Knowledge-base article'}, 'reply'),
      ('body', 'area', 'Suggestion', ''), ('used', 'bool', 'Used in a reply', '', False)],
     {'ticket_id': 'Ticket', 'kind': 'Kind', 'used': 'Used', 'created_at': 'Created'}, params='ticket',
     hint='Pick a ticket: thread summary, two draft replies and matching knowledge-base articles.',
     evidence='GET /api/admin/insights/support_copilot?ticket= (thread summarisation + reply drafts + KB matches)',
     acceptance='For a ticket id the view shows the thread summary, draft replies and the knowledge-base articles whose text matches the ticket.')

both('AK.83', 'AI ticket triage', 'ai-triage', 'triage', 'triage_rules', 'Triage rule',
     [('keyword', 'txt', 'Keyword or phrase', 'Matched against the ticket text', True, 80), ('category', 'txt', 'Category', 'e.g. Billing, Connectivity', True, 60),
      ('priority', 'sel', 'Priority', {'low' : 'Low', 'normal' : 'Normal', 'high' : 'High', 'urgent' : 'Urgent'}, 'normal'),
      ('assignee_role', 'txt', 'Route to role', 'e.g. billing, network, support_lead', False, 60), ('enabled', 'bool', 'Enabled', '', True)],
     {'keyword': 'Keyword', 'category': 'Category', 'priority': 'Priority', 'assignee_role': 'Route', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Open tickets are triaged from their text and your keyword rules; each suggestion says why.',
     evidence='GET /api/admin/insights/triage (open tickets -> category, priority, route with reasons)',
     acceptance='Every open ticket gets a category, priority and route with the rule or keyword that produced it.')

both('AK.84', 'AI copy generation', 'ai-copy', 'copy_drafts', 'copy_drafts', 'Copy draft',
     [('kind', 'sel', 'Kind', {'sms' : 'SMS', 'email' : 'E-mail', 'promo' : 'Promo', 'announcement' : 'Announcement', 'winback' : 'Winback SMS'}, 'sms'),
      ('brief', 'txt', 'Brief', 'What the copy must say', True, 300), ('tone', 'sel', 'Tone', {'friendly' : 'Friendly', 'formal' : 'Formal', 'short' : 'Short'}, 'friendly'),
      ('language', 'txt', 'Language', 'ISO code, e.g. en, sw', False, 8), ('draft', 'area', 'Draft', ''), ('status', 'sel', 'Status', {'draft' : 'Draft', 'approved' : 'Approved', 'sent' : 'Sent', 'discarded' : 'Discarded'}, 'draft')],
     {'kind': 'Kind', 'tone': 'Tone', 'status': 'Status', 'created_at': 'Created'}, toggle=None, widget='ai_copy',
     hint='Write a brief, pick a tone, generate - drafts stay here for review before anything is sent.',
     evidence='POST /api/admin/ext/ai/copy (ExtensionOpsController::aiCopy: structured copy from the brief, the reseller\'s packages and the chosen tone) + drafts record',
     acceptance='Given a kind, brief and tone the endpoint returns ready-to-review copy in under a second and saves it as a draft; a provider key (plain field in AI settings) is used when present.')

both('AK.85', 'AI translation', 'ai-translation', 'translation_memory', 'translation_memory', 'Translation',
     [('source_language', 'txt', 'From', 'ISO code', True, 8), ('target_language', 'txt', 'To', 'ISO code', True, 8),
      ('source_text', 'area', 'Source text', ''), ('target_text', 'area', 'Translation', ''), ('provider', 'txt', 'Provider', 'e.g. memory, deepl, openai', False, 40)],
     {'source_language': 'From', 'target_language': 'To', 'source_text': 'Source', 'target_text': 'Translation', 'updated_at': 'Updated'},
     toggle=None, widget='ai_translate', hint='Translate admin content or a support reply; accepted pairs are remembered and reused.',
     evidence='POST /api/admin/ext/ai/translate (translation memory first, configured provider second, honest "needs a provider" otherwise)',
     acceptance='Translating text returns the remembered translation when one exists, the provider\'s translation when a key is configured, and a plain explanation otherwise - never a fabricated translation.')

both('AK.86', 'AI document extraction (KYC, receipts)', 'ai-documents', 'extraction_queue', 'kyc_extractions', 'Document extraction',
     [('reseller_id', 'num', 'Reseller id', '', 0), ('document_type', 'sel', 'Document', {'kyc_id': 'KYC document', 'receipt': 'Receipt', 'invoice': 'Invoice'}, 'kyc_id'),
      ('file_name', 'txt', 'File name', '', False, 160), ('extracted_fields', 'lines', 'Extracted fields', 'One key: value per line'), ('status', 'sel', 'Status', {'pending_review': 'Pending review', 'confirmed': 'Confirmed', 'rejected': 'Rejected'}, 'pending_review')],
     {'reseller_id': 'Reseller', 'document_type': 'Document', 'file_name': 'File', 'status': 'Status', 'created_at': 'Received'}, toggle=None, widget='ai_extract',
     hint='Paste document text and extract; the fields land in the review queue below.',
     evidence='POST /api/admin/ext/ai/extract (ExtensionOpsController::aiExtract: ID numbers, names, dates and amounts pulled from pasted text or a .txt/.csv upload) + kyc_extractions review queue',
        acceptance='Pasted document text yields extracted fields in a review queue; nothing reaches the reseller profile until the status is set to Confirmed.')

both('AK.87', 'AI summarization of reseller history', 'ai-summaries', 'reseller_summary', 'reseller_summary_notes', 'Summary note',
     [('reseller_id', 'num', 'Reseller id', '', 0), ('summary', 'area', 'One-line summary', ''), ('pinned', 'bool', 'Pin to the reseller page', '', False)],
     {'reseller_id': 'Reseller', 'summary': 'Summary', 'pinned': 'Pinned', 'created_at': 'Created'}, params='reseller_id', toggle='pinned',
     hint='Pick a reseller for a one-line history; save the ones worth keeping.',
     evidence='GET /api/admin/insights/reseller_summary?reseller_id= (tenure, tickets, payments on time, routers online, revenue trend in one sentence)',
     acceptance='For a reseller the page shows one sentence of history with the numbers behind it and offers to save it as a note.')

insight('AK.88', 'AI fraud risk scoring per transaction', 'ai-fraud-scoring', 'fraud_score', params='payment',
        evidence='GET /api/admin/insights/fraud_score?payment= (0-100 score: device sharing, velocity, amount outliers, provider refusals, new number)',
        acceptance='A payment reference returns a score, a band and the reasons; the same inputs always give the same score.')

both('AK.89', 'AI-narrated analytics', 'ai-narration', 'briefing', 'ai_narration_settings', 'Narration setting',
     [('voice', 'txt', 'Voice', 'Browser voice name; blank = default', False, 80), ('rate', 'dec', 'Rate', '0.8 slow, 1 normal, 1.2 fast'), ('auto_play', 'bool', 'Play when the page opens', '', False)],
     {'voice': 'Voice', 'rate': 'Rate', 'auto_play': 'Auto-play', 'updated_at': 'Updated'}, widget='narrate',
     hint='Press Narrate: the briefing is read by the device\'s speech engine.',
     evidence='console-ext.js narrate button (Web Speech API speechSynthesis) reading GET /api/admin/insights/briefing',
     acceptance='The Narrate button reads the briefing aloud and can be stopped; without a speech engine the button says so.')

insight('AK.90', 'AI predictive capacity planning', 'ai-capacity', 'capacity_forecast',
        evidence='GET /api/admin/insights/capacity_forecast (linear projection of SMS volume, sessions, data volume and database growth from 90 days)',
        acceptance='Each resource shows current use, the projected use in 30/60/90 days and the date the current headroom is exhausted, or "no trend" with too little data.')

both('AK.91', 'AI revenue-leakage finder (sessions without payment, reversals, double credits)', 'ai-leakage', 'revenue_leaks', 'leak_cases', 'Leak case',
     [('kind', 'sel', 'Kind', {'unpaid_session': 'Active session without a succeeded payment', 'reversal_after_credit': 'Reversal after the session was credited', 'double_credit': 'Two credits for one payment', 'refund_no_reason': 'Refund without a reason', 'stale_pending': 'Pending payment older than 24 h'}, 'unpaid_session'),
      ('reseller_id', 'num', 'Reseller id', '', 0), ('reference', 'txt', 'Payment / session reference', '', False, 80), ('amount_minor', 'num', 'Amount (minor units)', '', 0),
      ('status', 'sel', 'Status', {'open': 'Open', 'recovered': 'Recovered', 'waived': 'Waived (reason kept)', 'false_positive': 'Not a leak'}, 'open'), ('resolution', 'txt', 'Resolution', '', False, 200)],
     {'kind': 'Kind', 'reseller_id': 'Reseller', 'reference': 'Reference', 'amount_minor': 'Amount', 'status': 'Status'}, toggle=None, read_only=True, widget='leak_resolve',
     hint='Cases are computed from billing_payments and client_sessions; closing one records what was done.',
     evidence='GET /api/admin/insights/revenue_leaks (unpaid active sessions, reversals after credit, duplicate idempotency credits, refunds without reason, stale pendings) + leak_cases record',
     acceptance='The page totals the leaked amount by kind and lists the cases with reseller and reference; Recovered/Waived/Not a leak are recorded with the amount.')

both('AK.92', 'AI model & provider registry (per-feature provider, key reference, fallback, honest mode)', 'ai-models', 'model_usage', 'ai_models', 'AI model',
     [('feature', 'sel', 'Feature', {'copilot': 'Operations copilot', 'copy': 'Copy generation', 'translate': 'Translation', 'extract': 'Document extraction', 'triage': 'Ticket triage', 'narration': 'Narration', 'reseller_ai': 'Reseller AI (copy, translate, chat, extract)', 'voice': 'Voice messages'}, 'copilot'),
      ('provider', 'txt', 'Provider', 'e.g. openai, anthropic, local', True, 60), ('model', 'txt', 'Model', '', True, 80), ('api_key_env', 'txt', 'Key (environment variable name)', 'The key itself is never stored here', True, 80),
      ('fallback_model', 'txt', 'Fallback model', 'Used when the provider fails', False, 80), ('honest_mode', 'bool', 'Answer honestly when unsure (never invent)', '', True), ('max_tokens', 'num', 'Max tokens per call', '', 400),
      ('monthly_cap_minor', 'num', 'Monthly cost cap (minor units)', '0 = no cap', 0), ('enabled', 'bool', 'Enabled', '', False)],
     {'feature': 'Feature', 'provider': 'Provider', 'model': 'Model', 'api_key_env': 'Key reference', 'honest_mode': 'Honest mode', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Keys live in the environment under the name given here; the page shows calls, failures and cost per feature.',
     evidence='ai_models record read by AiGateway::call(feature, prompt) (provider HTTP call, fallback, honest-mode refusal) + GET /api/admin/insights/model_usage (calls, failures, latency, cost per feature)',
     acceptance='Disabling a model makes its feature answer honestly that no provider is configured; the key reference is a plain field and the key never appears on the page or in the API.')

both('AK.93', 'AI suggestion feedback (useful / not useful on every suggestion)', 'ai-feedback', 'ai_feedback', 'ai_suggestion_feedback', 'Suggestion feedback',
     [('feature', 'txt', 'Feature', 'e.g. ai-pricing, reseller price_advisor', True, 80), ('suggestion_key', 'txt', 'Suggestion', 'What was suggested', True, 160), ('subject', 'txt', 'About', 'Reseller, package, client', False, 120),
      ('verdict', 'sel', 'Verdict', {'useful': 'Useful', 'not_useful': 'Not useful', 'acted_on': 'Acted on'}, 'useful'), ('comment', 'txt', 'Comment', '', False, 300)],
     {'feature': 'Feature', 'suggestion_key': 'Suggestion', 'subject': 'About', 'verdict': 'Verdict', 'created_at': 'When'}, toggle=None, read_only=True,
     hint='Every AI panel carries two small buttons; the tally decides which suggestions keep showing.',
     evidence='POST /api/admin/ext/ai/feedback (also /api/reseller/ext/ai/feedback) + GET /api/admin/insights/ai_feedback (useful rate per feature; features below 50% are flagged for tuning)',
     acceptance='Marking a suggestion records the verdict; the page shows the useful rate per feature and lists the suggestions with the most negative verdicts.')

insight('AK.94', 'AI onboarding-risk prediction (resellers who will not go live in 30 days)', 'ai-onboarding-risk', 'onboarding_risk',
        evidence='GET /api/admin/insights/onboarding_risk (days since sign-up vs steps done: router, package, portal, first sale; probability from the step history of past resellers) + nudge action via existing reseller-onboarding',
        acceptance='New resellers are listed with the missing step, days since sign-up and the suggested nudge; the list is a suggestion only - nothing is sent automatically.')

insight('AK.95', 'AI payment-failure explainer (per method and reseller, with the fix)', 'ai-payment-failures', 'payment_failure_explanations',
        evidence='GET /api/admin/insights/payment_failure_explanations (failure codes and provider reasons grouped per method and reseller; each group mapped to a plain explanation and the fix) + SnapCashPayClient::explainFailure',
        acceptance='Each failure group shows the count, the plain explanation and the fix; a reseller with refused keys is pointed at the key field rather than blamed for fraud.')

# -------------------------------------------------------------------------------------------- AL features
both('AL.96', 'Multi-region deployment management', 'multi-region', 'regions', 'region_deployments', 'Region deployment',
     [('region', 'txt', 'Region', 'e.g. Nairobi, Frankfurt', True, 80), ('provider', 'txt', 'Provider', 'Hostinger, AWS...', False, 80),
      ('endpoint', 'txt', 'Endpoint', 'HTTPS base URL of the region', False, 200), ('status', 'sel', 'Status', {'active' : 'Active', 'degraded' : 'Degraded', 'standby' : 'Standby', 'down' : 'Down'}, 'active'),
      ('traffic_share', 'num', 'Traffic share (%)', '', 0), ('notes', 'txt', 'Notes', '', False, 300)],
     {'region': 'Region', 'provider': 'Provider', 'status': 'Status', 'traffic_share': 'Share', 'endpoint': 'Endpoint'}, toggle=None,
     hint='Deployments per region and the resellers routed to each; health comes from the scheduler heartbeats.',
     evidence='GET /api/admin/insights/regions (regions table + deployments + reseller counts + heartbeat health)',
     acceptance='Each region lists its deployments, status, traffic share and the resellers routed to it.')

both('AL.97', 'Data residency enforcement', 'data-residency', 'residency', 'residency_policies', 'Residency policy',
     [('region', 'txt', 'Region', 'e.g. Kenya only', True, 80), ('policy', 'sel', 'Policy', {'store_in_region' : 'Store in this region only', 'store_and_backup_in_region' : 'Store and back up in this region', 'no_restriction' : 'No restriction'}, 'store_in_region'),
      ('enforced', 'bool', 'Enforced', 'Export and deletion requests are refused for other regions', False), ('notes', 'txt', 'Notes', '', False, 300)],
     {'region': 'Region', 'policy': 'Policy', 'enforced': 'Enforced', 'updated_at': 'Updated'}, toggle='enforced', nullable_reseller=True,
     hint='Policies per region or per reseller (tenant column optional).',
     evidence='residency_policies record (nullable reseller) + GET /api/admin/insights/residency (policies joined to data-regions and resellers)',
     acceptance='A policy can be set per region and per reseller; the view shows which resellers are covered and whether enforcement is on.')

both('AL.98', 'Regional compliance packs', 'compliance-packs', 'compliance_packs', 'compliance_packs', 'Compliance pack',
     [('code', 'txt', 'Code', 'e.g. gdpr, dpa_ke, popia, ccpa', True, 40), ('name', 'txt', 'Name', '', True, 120), ('jurisdiction', 'txt', 'Jurisdiction', 'e.g. EU, Kenya, South Africa, California', True, 60),
      ('obligations', 'lines', 'Obligations switched on', 'One per line: consent records, DPA, breach window, data subject requests, retention'),
      ('enabled', 'bool', 'Available', '', True)],
     {'code': 'Code', 'name': 'Name', 'jurisdiction': 'Jurisdiction', 'enabled': 'Available'}, toggle='enabled', widget='compliance_apply',
     hint='Apply a pack to a reseller: a compliance case and consent obligation are recorded for it.',
     evidence='POST /api/admin/ext/compliance-packs/{id}/apply?reseller_id= (records a compliance case + obligations on the reseller)',
     acceptance='Applying a pack to a reseller writes a compliance case listing the obligations, visible on the compliance page.')

record('AL.99', 'Regional payment method governance', 'regional-payments', 'regional_payment_rules', 'Regional payment rule',
       [('country', 'txt', 'Country', 'ISO code, e.g. KE', True, 4), ('method_code', 'txt', 'Payment method', 'Catalogue code, e.g. stripe', True, 40),
        ('allowed', 'bool', 'Allowed', '', False), ('note', 'txt', 'Reason', '', False, 200)],
       {'country': 'Country', 'method_code': 'Method', 'allowed': 'Allowed', 'note': 'Reason'}, toggle='allowed',
       evidence='regional_payment_rules record; PublicCheckoutController::packages hides methods not allowed for the reseller country',
       acceptance='A method switched off for a country does not appear on that country\'s portals; the rule and its reason are listed here.')

record('AL.100', 'Regional SMS routing control', 'regional-sms', 'sms_routing_rules', 'SMS routing rule',
       [('country', 'txt', 'Country', 'ISO code', True, 4), ('provider', 'txt', 'Primary provider', 'vertext, africastalking', True, 40),
        ('fallback_provider', 'txt', 'Failover provider', '', False, 40), ('priority', 'num', 'Priority', 'Lower runs first', 1), ('enabled', 'bool', 'Enabled', '', True)],
       {'country': 'Country', 'provider': 'Primary', 'fallback_provider': 'Failover', 'priority': 'Priority', 'enabled': 'Enabled'}, toggle='enabled',
       evidence='sms_routing_rules record; ResellerSmsSender reads the rule for the destination country before the reseller chain',
       acceptance='SMS to a country with an enabled rule goes to the primary provider and falls over to the secondary on failure.')

record('AL.101', 'Regional pricing and tax management', 'regional-pricing', 'regional_price_overrides', 'Regional price',
       [('country', 'txt', 'Country', 'ISO code', True, 4), ('plan_code', 'txt', 'Plan', 'Plan code', True, 60), ('price_minor', 'num', 'Price (minor units)', '', 0),
        ('currency', 'txt', 'Currency', 'ISO code', True, 3), ('tax_code', 'txt', 'Tax rule', 'Name of a tax rule', False, 60), ('note', 'txt', 'Note', '', False, 200)],
       {'country': 'Country', 'plan_code': 'Plan', 'price_minor': 'Price', 'currency': 'Currency', 'tax_code': 'Tax'}, toggle=None,
       evidence='regional_price_overrides record; PlatformBillingService uses the override for the reseller country when quoting a plan',
       acceptance='A reseller in a country with an override is quoted the overridden price and tax rule.')

record('AL.102', 'Regional legal document templates', 'regional-legal', 'regional_legal_assignments', 'Legal template assignment',
       [('region', 'txt', 'Region', '', True, 80), ('document_type', 'sel', 'Document', {'terms': 'Terms of service', 'privacy': 'Privacy policy', 'dpa': 'Data processing agreement', 'refund': 'Refund policy', 'sla': 'SLA'}, 'terms'),
        ('version', 'txt', 'Version', 'Must match a legal document version', True, 40), ('effective_from', 'dt', 'Effective from', '')],
       {'region': 'Region', 'document_type': 'Document', 'version': 'Version', 'effective_from': 'From'}, toggle=None,
       evidence='regional_legal_assignments record next to legal-documents; the reseller terms page resolves the version by region',
       acceptance='Each region resolves to one version per document type; resellers in that region accept that version.')

record('AL.103', 'Regional support teams', 'regional-support', 'regional_support_teams', 'Regional support team',
       [('region', 'txt', 'Region', '', True, 80), ('timezone', 'txt', 'Time zone', 'e.g. Africa/Nairobi', True, 60), ('languages', 'lines', 'Languages', 'One per line'),
        ('business_hours', 'txt', 'Business hours', 'e.g. 08:00-20:00', False, 80), ('escalation_contact', 'txt', 'Escalation contact', 'Phone or e-mail', False, 120)],
       {'region': 'Region', 'timezone': 'Time zone', 'languages': 'Languages', 'business_hours': 'Hours'}, toggle=None,
       evidence='regional_support_teams record; triage and assignment rules use the team for the reseller region',
       acceptance='A ticket from a reseller is routed to the team covering its region with its hours and escalation contact shown.')

both('AL.104', 'Regional outage management', 'regional-outages', 'regional_outages', 'regional_outages', 'Regional outage',
     [('region', 'txt', 'Region', '', True, 80), ('severity', 'sel', 'Severity', {'minor' : 'Minor', 'major' : 'Major', 'critical' : 'Critical'}, 'major'),
      ('status', 'sel', 'Status', {'declared' : 'Declared', 'investigating' : 'Investigating', 'resolved' : 'Resolved'}, 'declared'),
      ('summary', 'txt', 'What clients experience', '', True, 300), ('resolved_at', 'dt', 'Resolved at', '')],
     {'region': 'Region', 'severity': 'Severity', 'status': 'Status', 'summary': 'Summary', 'created_at': 'Declared'}, toggle=None, widget='outage_notify',
     hint='Notify resellers sends the outage summary (as a broadcast and, when configured, SMS) to resellers in that region only.',
     evidence='POST /api/admin/ext/regional-outages/{id}/notify (broadcast + notifications limited to resellers whose region matches)',
     acceptance='Notifying an outage reaches only the resellers in that region; the broadcast and recipients are listed.')

both('AL.105', 'Regional currency configuration', 'regional-currency', 'regional_currencies', 'regional_currencies', 'Regional currency',
     [('region', 'txt', 'Region', '', True, 80), ('currency', 'txt', 'Currency', 'ISO code', True, 3), ('fx_margin_bps', 'num', 'FX margin (basis points)', '100 = 1%', 0),
      ('is_default', 'bool', 'Default for the region', '', False)],
     {'region': 'Region', 'currency': 'Currency', 'fx_margin_bps': 'FX margin', 'is_default': 'Default'}, toggle='is_default',
     hint='Default currency and FX margin per region, with the resellers that use each.',
     evidence='regional_currencies record + GET /api/admin/insights/regional_currencies (resellers per currency)',
     acceptance='Each region has a default currency and FX margin; the view shows which resellers use which currency.')

record('AL.106', 'Regional partner directories', 'partner-directory', 'regional_partner_directory', 'Directory entry',
       [('region', 'txt', 'Region', '', True, 80), ('partner_type', 'sel', 'Type', {'hardware_vendor' : 'Hardware vendor', 'isp' : 'ISP / uplink', 'installer' : 'Installer', 'integrator' : 'Integrator'}, 'hardware_vendor'),
        ('name', 'txt', 'Name', '', True, 120), ('country', 'txt', 'Country', 'ISO code', True, 4), ('city', 'txt', 'City', '', False, 80),
        ('services', 'txt', 'Services', '', False, 200), ('website', 'txt', 'Website', '', False, 200)],
       {'region': 'Region', 'partner_type': 'Type', 'name': 'Name', 'country': 'Country', 'city': 'City'}, toggle=None,
       evidence='regional_partner_directory record (resellers see the directory for their region on the suppliers page)',
       acceptance='Directory entries are listed per region and shown to resellers of that region.')

insight('AL.107', 'Regional tax remittance reports', 'tax-remittance', 'tax_remittance_report', params='country',
        evidence='GET /api/admin/insights/tax_remittance_report (tax collected per country and month from billing_payments + tax rules; export CSV)',
        acceptance='The report lists tax collected per country and month with the remittance status from tax-remittances, and exports to CSV.')

record('AL.108', 'Regional abuse & blocklists', 'abuse-blocklists', 'country_blocks', 'Country block',
       [('country_code', 'txt', 'Country', 'ISO code, e.g. RU', True, 4), ('block_type', 'sel', 'Blocks', {'signup' : 'Sign-up', 'login' : 'Login', 'checkout' : 'Checkout', 'all' : 'Everything'}, 'signup'),
        ('reason', 'txt', 'Reason', '', False, 200), ('enabled', 'bool', 'Enabled', '', True)],
       {'country_code': 'Country', 'block_type': 'Blocks', 'reason': 'Reason', 'enabled': 'Enabled'}, toggle='enabled',
       evidence='country_blocks record; registration, login and checkout refuse IPs from blocked countries when the resolver knows the country (Cloudflare header) or the admin sets it',
       acceptance='An enabled country block refuses the chosen action for that country with a plain reason and lists the block here.')

record('AL.109', 'Regional feature flags', 'regional-flags', 'regional_feature_flags', 'Regional feature flag',
       [('region', 'txt', 'Region', '', True, 80), ('flag_key', 'txt', 'Flag', 'Feature-flag key', True, 80), ('enabled', 'bool', 'Enabled in this region', '', True), ('note', 'txt', 'Note', '', False, 200)],
       {'region': 'Region', 'flag_key': 'Flag', 'enabled': 'Enabled', 'note': 'Note'}, toggle='enabled',
       evidence='regional_feature_flags record; RecordCatalog::flag() honours the region override for resellers routed to that region',
       acceptance='A flag enabled only for a region is on for that region\'s resellers and off elsewhere.')

record('AL.110', 'Regional legal hold', 'legal-hold', 'legal_holds', 'Legal hold',
       [('region', 'txt', 'Region', 'Blank = platform-wide', False, 80), ('reseller_id', 'num', 'Reseller id', 'Blank = every reseller in the region', 0),
        ('matter', 'txt', 'Matter', 'Case or investigation reference', True, 120), ('held_by', 'txt', 'Held by', '', True, 120), ('reason', 'txt', 'Reason', '', False, 300),
        ('released_at', 'dt', 'Released at', '')],
       {'region': 'Region', 'reseller_id': 'Reseller', 'matter': 'Matter', 'held_by': 'Held by', 'released_at': 'Released'}, toggle=None,
       evidence='legal_holds record; RetentionService::purgeable() skips resellers under hold and reseller deletion refuses while a hold is open',
       acceptance='While a hold is open nothing is purged or deleted for its scope; releasing it resumes normal retention.')

action('ai_copy', 'Generate copy', A + '/ai/copy', 'kind:select:Kind:sms=SMS|email=E-mail|promo=Promo|announcement=Announcement|winback=Winback SMS;brief:textarea:Brief;tone:select:Tone:friendly=Friendly|formal=Formal|short=Short;language:text:Language',
       hint='The draft is saved to the record list below for review.')
action('ai_translate', 'Translate', A + '/ai/translate', 'text:textarea:Text;target:select:To language:sw=Kiswahili|en=English|fr=Français|es=Español|de=Deutsch|ar=العربية',
       hint='Remembered translations are reused; a provider key in AI settings is used when set.')
action('ai_extract', 'Extract fields', A + '/ai/extract', 'document_type:select:Document:kyc_id=KYC document|receipt=Receipt|invoice=Invoice;text:textarea:Pasted document text;reseller_id:number:Reseller id (optional)',
       hint='Extracted fields go to the review queue; nothing is written to a profile until confirmed.')
action('narrate', 'Narrate the briefing', A + '/insights/briefing', '', method='GET', hint='Reads the briefing aloud with the device speech engine.')
action('compliance_apply', 'Apply pack to reseller', A + '/compliance-packs/apply', 'pack_id:number:Pack id;reseller_id:number:Reseller id',
       hint='Writes a compliance case with the pack obligations for that reseller.')
action('outage_notify', 'Notify affected resellers', A + '/regional-outages/notify', 'outage_id:number:Outage id',
       hint='Broadcast and (when configured) SMS to the resellers of that region only.', confirm='Notify every reseller in this region?')

action('leak_resolve', 'Close a case', A + '/leak-cases/resolve', 'id:number:Case;status:select:Outcome:recovered=Recovered|waived=Waived|false_positive=Not a leak;resolution:text:Resolution', hint='Recorded with who closed it.')
action('ai_feedback', 'Rate a suggestion', A + '/ai/feedback', 'feature:text:Feature;suggestion_key:text:Suggestion;verdict:select:Verdict:useful=Useful|not_useful=Not useful|acted_on=Acted on;comment:text:Comment', hint='Shapes which suggestions keep showing.')
