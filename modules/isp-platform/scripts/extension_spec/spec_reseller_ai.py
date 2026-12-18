"""AN. Reseller - AI & smart automation (176-190 incl. 179a) and AO. Reseller - client experience & retention (191-220)."""
from spec import reseller_page, insight, record, both, bespoke, action, existing, backing, portal

R = '/api/reseller/ext'
G_AN, G_AO = 'AI & smart automation (AN)', 'Client experience (AO)'

# -------------------------------------------------------------------------------------------- AN pages
# -------------------------------------------------------------------------------------------- pages
reseller_page('ai-pricing', G_AN, 'AI package price advisor', 'For each package: what it sells at, how often it converts, how it compares with your other packages, and a suggested price with the reason.')
reseller_page('ai-churn', G_AN, 'AI churn prediction for clients', 'Clients likely to stop buying, each with the evidence and the retention action that fits.')
reseller_page('ai-copy', G_AN, 'AI SMS copy generator', 'Describe the message ("winback SMS for inactive clients") and get ready-to-review copy; every draft is kept.')
reseller_page('ai-promos', G_AN, 'AI promo idea generator', 'Campaign ideas from the season, local events and what your clients buy; save the ones you run.')
reseller_page('ai-chatbot', G_AN, 'AI support chatbot for clients', 'Answers common portal questions (payment failed, cannot connect) from your packages and FAQ before escalating to you.')
reseller_page('ai-anomalies', G_AN, 'AI anomaly alerts', '"Your revenue dropped 30% yesterday vs typical - investigate?" Unusual days in revenue, payments, sessions and sign-ups.')
reseller_page('ai-bandwidth', G_AN, 'AI bandwidth forecast', 'Peak hours and the bandwidth each site will need, from sessions and speed tests.')
reseller_page('ai-revenue', G_AN, 'AI revenue forecast', 'Next 30 / 60 / 90 days of revenue from your trend, with the band and what moves it.')
reseller_page('ai-fraud', G_AN, 'AI fraud detection per client', 'Accounts showing sharing or abuse patterns (many devices, odd hours, reversals) with the evidence.')
reseller_page('ai-translation', G_AN, 'AI translation', 'Translate client messages and portal content; accepted pairs are remembered.')
reseller_page('ai-digest', G_AN, 'AI weekly insights digest', 'A narrated summary of your week: revenue, top packages, clients at risk, what to do next.')
reseller_page('ai-faq', G_AN, 'AI FAQ auto-generation', 'Draft FAQ entries from the questions clients actually ask in tickets; accept the ones you want on the portal.')
reseller_page('ai-images', G_AN, 'AI promo image generator', 'Promo graphics for social media from a headline, a package and a palette - downloadable PNG/SVG.')
reseller_page('ai-experiments', G_AN, 'AI pricing experiments (A/B with rollback)', 'Price tests with automatic significance tracking and a rollback when revenue drops.')
reseller_page('ai-voice', G_AN, 'AI voice messages', 'Spoken messages for WhatsApp/SMS campaigns where the channel allows it; provider key is a plain field.')
reseller_page('ai-documents', G_AN, 'AI document extraction (receipts, invoices)', 'Snap or paste a receipt: vendor, date, amount and category land in your expenses for review.')
reseller_page('nps', G_AO, 'Client NPS tracking', 'Post-purchase survey, NPS over time and the comments behind the score.')
reseller_page('csat', G_AO, 'Client satisfaction dashboard', 'CSAT from session ratings, segmented by package, site and router.')
reseller_page('lifecycle', G_AO, 'Client lifecycle stages', 'New, active, at-risk and churned clients - and the automation that runs at each stage.')
reseller_page('winback', G_AO, 'Winback automation', 'Multi-touch sequences (SMS, WhatsApp, e-mail) for inactive clients.')
reseller_page('onboarding', G_AO, 'Client onboarding sequence', 'Welcome message, tips and a first-purchase coupon for new clients.')
reseller_page('rewards', G_AO, 'Birthday, anniversary & milestone rewards', "Automatic rewards on a client's birthday, anniversary or purchase milestone.")
reseller_page('feedback', G_AO, 'Client feedback loop', 'Thumbs after each session, weekly summary and the action items you take from it.')
reseller_page('complaints', G_AO, 'Complaint management', 'Log, track and resolve complaints with resolution times.')
reseller_page('vip', G_AO, 'Client VIP program', 'High-value clients tagged automatically, with their perks.')
reseller_page('family', G_AO, 'Family / group plan management', 'Owners add numbers to their plan; members connect on it within the device limit.')
reseller_page('pause-resume', G_AO, 'Pause / resume subscriptions', 'Clients can pause a session (when enabled) and resume with the remaining time; every pause is listed here.')
reseller_page('wallets', G_AO, 'Client wallets (prepaid balance)', 'Prepaid balances clients draw down at checkout without paying again.')
reseller_page('gift-credit', G_AO, 'Gift credit to a friend', 'Buy credit for another number; gifts and their use are listed here.')
reseller_page('loyalty', G_AO, 'Client loyalty points', 'Points earned per purchase and what they are worth when redeemed.')
reseller_page('push', G_AO, 'Client push notifications', '"Your package expires in 1 hour" to installed portals (needs VAPID keys); audiences are plain fields.')
reseller_page('session-alerts', G_AO, 'Client session alerts', '"80% of your data used" and "5 minutes left" on the portal, with what was sent.')
reseller_page('usage-digest', G_AO, 'Client usage insights (weekly summary)', 'Weekly "you used X GB, spent Y" summary to clients who opted in.')
reseller_page('device-cleanup', G_AO, 'Client device cleanup', 'Inactive devices removed automatically after N days, VIPs excepted.')
reseller_page('anti-sharing', G_AO, 'Anti-sharing enforcement', 'Accounts used from too many devices are flagged and prompted to fix it.')
reseller_page('prepaid-cards', G_AO, 'Prepaid card resale', 'Card batches, sales and activations tracked by agent.')
reseller_page('affiliates', G_AO, 'Affiliate tracking', 'Which agents and clients drive referrals, and what they earned.')
reseller_page('community', G_AO, 'Community building', 'WhatsApp/Telegram client groups you run, linked from the portal.')
reseller_page('device-whitelist', G_AO, 'Client device whitelisting', 'Clients trust their own devices for auto-login; the list lives here.')
reseller_page('feedback-widget', G_AO, 'Session-end feedback widget', 'The one-tap rating shown when a session ends; results on the feedback page.')

# -------------------------------------------------------------------------------------------- AN features
insight('AN.176', 'AI package price advisor', 'ai-pricing', 'price_advisor',
        evidence='GET /api/reseller/insights/price_advisor (per package: sales 30d, conversion, price per Mbps/GB vs own packages, suggested price ± and reason)',
        acceptance='Each package shows its sales, conversion and unit price next to a suggested price with the reason; packages with no sales say so.')

insight('AN.177', 'AI churn prediction for clients (with retention action)', 'ai-churn', 'client_churn',
        evidence='GET /api/reseller/insights/client_churn (clients ranked by days since last purchase vs their own cadence; action per segment)',
        acceptance='Clients at risk are listed with their last purchase, cadence and the recommended action (SMS, coupon, call).')

both('AN.178', 'AI SMS copy generator ("write a winback SMS for inactive clients")', 'ai-copy', 'copy_stats', 'reseller_copy_drafts', 'Copy draft',
     [('kind', 'sel', 'Kind', {'sms': 'SMS', 'whatsapp': 'WhatsApp', 'promo': 'Promo', 'winback': 'Winback'}, 'sms'), ('brief', 'txt', 'Brief', '', True, 300),
      ('tone', 'sel', 'Tone', {'friendly': 'Friendly', 'formal': 'Formal', 'short': 'Short'}, 'friendly'), ('language', 'txt', 'Language', 'ISO code', False, 8),
      ('draft', 'area', 'Draft', ''), ('status', 'sel', 'Status', {'draft': 'Draft', 'approved': 'Approved', 'sent': 'Sent', 'discarded': 'Discarded'}, 'draft')],
     {'kind': 'Kind', 'tone': 'Tone', 'language': 'Language', 'status': 'Status', 'created_at': 'Created'}, toggle=None, widget='res_copy',
     hint='Write the brief in your own words; the draft uses your business name and packages and stays here until you approve it.',
     evidence='POST /api/reseller/ext/ai/copy (ExtensionOpsController::aiCopy) + drafts record + GET /api/reseller/insights/copy_stats (drafts by status)',
     acceptance='A brief returns a ready-to-review draft under 160 characters for SMS (longer for WhatsApp); approved drafts can be sent from the SMS page.')

both('AN.179', 'AI promo idea generator (season, local events, client behaviour)', 'ai-promos', 'promo_ideas', 'reseller_promo_ideas', 'Promo idea',
     [('title', 'txt', 'Campaign', '', True, 160), ('occasion', 'txt', 'Occasion', 'e.g. December holidays, back to school, rainy days', False, 120),
      ('package_id', 'num', 'Package id', '', 0), ('discount_bps', 'num', 'Discount (bps)', '1000 = 10%', 0), ('runs_from', 'dt', 'From', ''), ('runs_until', 'dt', 'Until', ''),
      ('status', 'sel', 'Status', {'idea': 'Idea', 'scheduled': 'Scheduled', 'running': 'Running', 'done': 'Done'}, 'idea')],
     {'title': 'Campaign', 'occasion': 'Occasion', 'discount_bps': 'Discount', 'status': 'Status', 'runs_until': 'Until'}, toggle=None,
     hint='Ideas are generated from the calendar, your best sellers and your quiet days; save the ones you run.',
     evidence='GET /api/reseller/insights/promo_ideas (calendar occasions + top packages + demand dips) + reseller_promo_ideas record',
     acceptance='The page lists at least three concrete campaign ideas with the package, the discount and the dates that fit the data; saved ideas appear in the list.')

both('AN.180', 'AI support chatbot for clients (payment failed, cannot connect)', 'ai-chatbot', 'chatbot_stats', 'chatbot_settings', 'Chatbot',
     [('greeting', 'txt', 'Greeting', '', True, 200), ('fallback', 'txt', 'When it does not know', '', True, 200), ('escalate_to_phone', 'txt', 'Escalate to phone', '', False, 32),
      ('escalate_to_whatsapp', 'txt', 'Escalate to WhatsApp', '', False, 32), ('knowledge', 'lines', 'Knowledge', 'One per line: question | answer'), ('enabled', 'bool', 'Enabled on the portal', '', True)],
     {'greeting': 'Greeting', 'enabled': 'Enabled', 'escalate_to_phone': 'Phone', 'updated_at': 'Updated'}, toggle='enabled',
     hint='The chat answers from your FAQ entries and packages; anything else offers your phone or WhatsApp.',
     evidence='POST /api/portal/{slug}/ext/chat {message} (PortalExtensionController::chat: keyword scoring over FAQ entries, package facts and the knowledge lines) + GET /api/reseller/insights/chatbot_stats',
     acceptance='A question such as "payment failed" gets the matching answer; an unknown question gets the fallback with the escalation contacts; every turn is counted.')

insight('AN.181', 'AI anomaly alerts ("revenue dropped 30% yesterday vs typical")', 'ai-anomalies', 'anomalies',
        evidence='GET /api/reseller/insights/anomalies (daily revenue, payments, sessions, sign-ups vs trailing mean and standard deviation)',
        acceptance='Unusual days are listed with the value, the typical range and a sentence explaining the deviation; quiet days explain themselves too.')

insight('AN.182', 'AI bandwidth forecast (peak hours, capacity needs)', 'ai-bandwidth', 'bandwidth_forecast',
        evidence='GET /api/reseller/insights/bandwidth_forecast (hourly session counts and data volume from client_sessions, peak detection, 30-day projection per site)',
        acceptance='The page shows the peak hours, data per hour and the projected monthly volume per site with the headroom left on the fastest package.')

insight('AN.183', 'AI revenue forecast (30/60/90 days)', 'ai-revenue', 'revenue_forecast',
        evidence='GET /api/reseller/insights/revenue_forecast (least-squares on daily succeeded payments with a band from residuals; weekday pattern noted)',
        acceptance='The forecast shows the 30/60/90-day totals with the band and the weekday pattern; too little data says so.')

both('AN.184', 'AI fraud detection per client (sharing/abuse patterns with evidence)', 'ai-fraud', 'client_fraud_flags', 'client_fraud_flags', 'Fraud flag',
     [('client_phone', 'txt', 'Client phone', '2547...', True, 32), ('reason', 'txt', 'Reason', '', True, 200), ('evidence', 'area', 'Evidence', 'Devices, IPs, hours, reversals'),
      ('status', 'sel', 'Status', {'open': 'Open', 'contacted': 'Client contacted', 'cleared': 'Cleared', 'enforced': 'Enforced (device limit)'}, 'open')],
     {'client_phone': 'Client', 'reason': 'Reason', 'status': 'Status', 'created_at': 'Flagged'}, toggle=None,
     hint='Computed flags from devices, IPs, hours and reversals; keep the outcome of each one here.',
     evidence='GET /api/reseller/insights/client_fraud_flags + client_fraud_flags record',
     acceptance='Clients with many devices, odd hours or repeated reversals are listed with the evidence; a flag can be moved to Contacted, Cleared or Enforced.')

both('AN.185', 'AI translation (client messages, portal content)', 'ai-translation', 'translation_stats', 'reseller_translation_memory', 'Translation',
     [('source_language', 'txt', 'From', 'ISO code', True, 8), ('target_language', 'txt', 'To', 'ISO code', True, 8), ('source_text', 'area', 'Source', ''), ('target_text', 'area', 'Translation', ''), ('provider', 'txt', 'Provider', 'memory or provider name', False, 40)],
     {'source_language': 'From', 'target_language': 'To', 'source_text': 'Source', 'target_text': 'Translation', 'updated_at': 'Updated'}, toggle=None, widget='res_translate',
     hint='Translate a client message or portal text; accepted pairs are reused next time.',
     evidence='POST /api/reseller/ext/ai/translate (memory first, provider second, honest answer otherwise) + GET /api/reseller/insights/translation_stats',
     acceptance='Translating a message returns the translation or a plain explanation that a provider key is needed; nothing is invented.')

insight('AN.186', 'AI weekly insights digest (narrated business summary)', 'ai-digest', 'weekly_digest',
        evidence='GET /api/reseller/insights/weekly_digest (narrative from revenue, top packages, new clients, clients at risk, routers, tickets; saved as weekly_digests)',
        acceptance='The digest reads as a page of prose with the numbers behind each statement and three recommended actions; Narrate reads it aloud.')

both('AN.187', 'AI FAQ auto-generation (from support tickets)', 'ai-faq', 'faq_drafts', 'faq_entries', 'FAQ entry',
     [('question', 'txt', 'Question', '', True, 200), ('answer', 'area', 'Answer', ''), ('category', 'txt', 'Category', 'Payments, Connectivity, Packages', False, 60),
      ('from_tickets', 'num', 'Ticket count that produced it', '', 0), ('enabled', 'bool', 'Shown on the portal', '', True)],
     {'question': 'Question', 'category': 'Category', 'from_tickets': 'Tickets', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Drafts cluster the questions clients asked in tickets; accepting one saves it here and on the portal FAQ.',
     evidence='GET /api/reseller/insights/faq_drafts (ticket subjects clustered by keyword) + POST /api/reseller/ext/faq-drafts/accept + faq_entries feed GET /api/portal/{slug}/ext/faq',
     acceptance='The page lists draft Q/A pairs with the ticket count behind each; accepting a draft publishes it to the portal FAQ immediately.')

both('AN.188', 'AI image generator (promo graphics for social media)', 'ai-images', 'image_stats', 'promo_images', 'Promo image',
     [('title', 'txt', 'Headline', '', True, 80), ('subtitle', 'txt', 'Sub-heading', '', False, 120), ('package_id', 'num', 'Package id', '', 0), ('cta', 'txt', 'Button text', 'e.g. Buy now', False, 40),
      ('palette', 'sel', 'Palette', {'sunset': 'Sunset', 'ocean': 'Ocean', 'forest': 'Forest', 'mono': 'Mono', 'brand': 'Brand colour'}, 'sunset'), ('format', 'sel', 'Format', {'square': 'Square 1080', 'story': 'Story 1080x1920', 'banner': 'Banner 1200x628'}, 'square'),
      ('prompt', 'txt', 'Prompt', 'What the picture should say', False, 200)],
     {'title': 'Headline', 'package_id': 'Package', 'palette': 'Palette', 'format': 'Format', 'created_at': 'Created'}, toggle=None, widget='promo_image',
     hint='Renders a typographic poster from your headline, package price and palette; download the PNG/SVG for WhatsApp or Instagram.',
     evidence='GET /api/reseller/ext/promo-images/{id}.svg and .png (ExtensionOpsController::promoImage: palette, headline, price, CTA rendered server-side)',
     status='partial', note='Graphics are composed from typography, palettes and your logo; there is no generative image model behind it.',
     acceptance='A headline, package and palette produce a downloadable poster with the price and CTA; the record keeps every poster made.')

both('AN.189', 'AI pricing experiments (automatic A/B with rollback)', 'ai-experiments', 'experiment_stats', 'reseller_ab_notes', 'Experiment note',
     [('ab_test_id', 'num', 'A/B test id', '', 0), ('hypothesis', 'txt', 'Hypothesis', '', False, 300), ('rollback_rule', 'txt', 'Rollback when', 'e.g. revenue -10% over 3 days', False, 120),
      ('decision', 'sel', 'Decision', {'running': 'Keep running', 'ship_a': 'Ship A', 'ship_b': 'Ship B', 'rolled_back': 'Rolled back'}, 'running')],
     {'ab_test_id': 'Test', 'hypothesis': 'Hypothesis', 'decision': 'Decision', 'updated_at': 'Updated'}, toggle=None,
     hint='Statistics for your price tests; a rollback is suggested automatically when the variant loses revenue.',
     evidence='GET /api/reseller/insights/experiment_stats (ab_tests + ab_conversions: rates, z-score, significance, revenue per variant, rollback flag)',
     acceptance='Each test shows per-variant conversions, revenue and significance; a losing variant is flagged for rollback with the rule that fired.')

both('AN.190', 'AI voice messages (text to voice for campaigns)', 'ai-voice', 'voice_stats', 'voice_messages', 'Voice message',
     [('campaign', 'txt', 'Campaign', '', True, 120), ('text', 'area', 'Text', 'What is said', ''), ('language', 'txt', 'Language', 'ISO code', True, 8), ('voice', 'txt', 'Voice', 'Provider voice name', False, 60),
      ('status', 'sel', 'Status', {'draft': 'Draft', 'rendered': 'Rendered', 'sent': 'Sent', 'failed': 'Failed'}, 'draft'), ('provider_message_id', 'txt', 'Provider message id', '', False, 120)],
     {'campaign': 'Campaign', 'language': 'Language', 'status': 'Status', 'created_at': 'Created'}, toggle=None, widget='voice_render',
     hint='Renders the text as audio through your voice provider (plain field in AI settings); without a provider the message says so.',
     evidence='POST /api/reseller/ext/voice-messages/render (ExtensionOpsController::voiceRender: a provider when VOICE_PROVIDER is configured, otherwise a stored text script; stores the audio URL) + voice_messages record',
     status='partial', note='Needs a text-to-speech provider configured in the environment; the record, rendering call and campaign listing are complete.',
     acceptance='With a provider configured the message becomes Rendered with an audio URL and can be attached to a campaign; otherwise the page explains what is missing.')

both('AN.191', 'AI document extraction (receipts / invoices into expenses)', 'ai-documents', 'expense_stats', 'expense_receipts', 'Expense receipt',
     [('vendor', 'txt', 'Vendor', '', False, 120), ('file_name', 'txt', 'File name', '', False, 160), ('amount_minor', 'num', 'Amount (minor units)', '', 0), ('currency', 'txt', 'Currency', 'ISO code', True, 3),
      ('expense_date', 'dt', 'Date', ''), ('category', 'sel', 'Category', {'hardware': 'Hardware', 'connectivity': 'Connectivity', 'transport': 'Transport', 'licenses': 'Licences and fees', 'marketing': 'Marketing', 'other': 'Other'}, 'other'),
      ('status', 'sel', 'Status', {'pending_review': 'Pending review', 'confirmed': 'Confirmed', 'rejected': 'Rejected'}, 'pending_review')],
     {'vendor': 'Vendor', 'amount_minor': 'Amount', 'category': 'Category', 'status': 'Status', 'created_at': 'Added'}, toggle=None, widget='receipt_extract',
     hint='Paste the receipt text (or upload a .txt): vendor, date, amount and category are extracted for you to confirm.',
     evidence='POST /api/reseller/ext/ai/extract (vendor, date, amount and category heuristics) + expense_receipts record + GET /api/reseller/insights/expense_stats',
     status='partial', note='Extraction works on pasted or text-file receipts; photos need an OCR provider key.',
     acceptance='Pasted receipt text yields vendor, date, amount and category in a review queue; confirmed receipts total by category on the page.')

# -------------------------------------------------------------------------------------------- AO features
both('AO.192', 'Client NPS tracking (post-purchase survey)', 'nps', 'nps', 'client_nps_surveys', 'NPS survey',
     [('question', 'txt', 'Question', '', True, 200), ('trigger', 'sel', 'Ask after', {'session_end': 'Session ends', 'purchase': 'Purchase', 'manual': 'Manual link'}, 'purchase'),
      ('scale_max', 'num', 'Scale maximum', '', 10), ('enabled', 'bool', 'Enabled', '', True)],
     {'question': 'Question', 'trigger': 'Ask after', 'scale_max': 'Scale', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Responses come from the portal; NPS, trend and comments are on the page.',
     evidence='POST /api/portal/{slug}/ext/nps {score, comment} + GET /api/reseller/insights/nps (promoters/passives/detractors, NPS, trend) + client_nps_surveys record',
     acceptance='The page shows the NPS score, its trend over 12 weeks and the verbatim comments; the survey question and trigger are plain fields.')

insight('AO.193', 'Client satisfaction dashboard (CSAT by package, site, router)', 'csat', 'csat',
        evidence='GET /api/reseller/insights/csat (average rating and response count from session_feedback, segmented by package, site and router)',
        acceptance='CSAT is shown overall and per package, site and router with the number of responses behind each; segments with no responses say so.')

both('AO.194', 'Client lifecycle stages (new, active, at-risk, churned) with workflows', 'lifecycle', 'client_lifecycle', 'lifecycle_automations', 'Lifecycle automation',
     [('stage', 'sel', 'Stage', {'new': 'New', 'active': 'Active', 'at_risk': 'At risk', 'churned': 'Churned'}, 'at_risk'), ('action', 'sel', 'Action', {'sms': 'Send SMS', 'coupon': 'Grant coupon', 'tag': 'Tag client', 'notify_me': 'Notify me'}, 'sms'),
      ('template', 'txt', 'Template / value', 'SMS template name, coupon code or tag', False, 120), ('delay_hours', 'num', 'Delay (hours) after entering the stage', '', 0), ('enabled', 'bool', 'Enabled', '', True)],
     {'stage': 'Stage', 'action': 'Action', 'template': 'Template', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Clients move between stages from their purchase cadence; each automation runs when a client enters its stage.',
     evidence='GET /api/reseller/insights/client_lifecycle (stage counts, lists, movers) + lifecycle_automations record evaluated by the scheduler run',
     acceptance='Each stage lists its clients and how many moved in this week; enabled automations fire once per client per stage.')

both('AO.195', 'Winback automation (multi-touch sequences)', 'winback', 'winback_audience', 'winback_sequences', 'Winback sequence',
     [('name', 'txt', 'Name', '', True, 120), ('audience', 'sel', 'Audience', {'inactive_30': 'No purchase in 30 days', 'inactive_60': 'No purchase in 60 days', 'inactive_90': 'No purchase in 90 days', 'churned': 'Lifecycle stage churned'}, 'inactive_30'),
      ('steps', 'lines', 'Steps', 'One per line: channel | delay days | message', ''), ('max_contacts', 'num', 'Maximum clients per run', '', 50), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Name', 'audience': 'Audience', 'max_contacts': 'Max per run', 'enabled': 'Enabled'}, toggle='enabled', widget='winback_run',
     hint='Run now sends the first step to the audience (up to the maximum) through your SMS/WhatsApp settings and records every send.',
     evidence='POST /api/reseller/ext/winback-sequences/{id}/run (audience query + Notifier) + GET /api/reseller/insights/winback_audience (audience size per rule)',
     acceptance='The page shows how many clients each audience rule matches; running a sequence sends the first step and records recipients and failures.')

both('AO.196', 'Client onboarding sequence (welcome SMS, tips, first-purchase coupon)', 'onboarding', 'onboarding_stats', 'client_onboarding_sequences', 'Onboarding sequence',
     [('name', 'txt', 'Name', '', True, 120), ('welcome_message', 'area', 'Welcome message', 'Sent after the first purchase'), ('tip_messages', 'lines', 'Tips', 'One per line, sent one per day'),
      ('first_purchase_coupon', 'txt', 'Coupon code for new clients', '', False, 40), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Name', 'first_purchase_coupon': 'Coupon', 'enabled': 'Enabled', 'updated_at': 'Updated'}, toggle='enabled',
     hint='A new client receives the welcome message after the first purchase, one tip per day, and the coupon with the welcome.',
     evidence='ResellerAutomationService::applyOnboardingSequences (scheduler step) sends the welcome message and daily tips after a client\'s first succeeded payment + GET /api/reseller/insights/onboarding_stats (new clients, welcomed, second purchase rate)',
     acceptance='New clients are welcomed once; the page shows how many new clients were welcomed this month and how many bought again.')

both('AO.197', 'Birthday / anniversary rewards', 'rewards', 'reward_stats', 'client_rewards', 'Client reward',
     [('client_phone', 'txt', 'Client phone', '', True, 32), ('kind', 'sel', 'Kind', {'birthday': 'Birthday', 'anniversary': 'Anniversary', 'milestone': 'Milestone', 'vip': 'VIP perk', 'manual': 'Manual'}, 'birthday'),
      ('reward_type', 'sel', 'Reward', {'free_package': 'Free package', 'discount_bps': 'Discount', 'bonus_minutes': 'Bonus minutes', 'loyalty_points': 'Loyalty points'}, 'bonus_minutes'),
      ('value', 'txt', 'Value', 'Package id, bps, minutes or points', True, 40), ('status', 'sel', 'Status', {'due': 'Due', 'granted': 'Granted', 'expired': 'Expired'}, 'due'), ('expires_at', 'dt', 'Expires', '')],
     {'client_phone': 'Client', 'kind': 'Kind', 'reward_type': 'Reward', 'value': 'Value', 'status': 'Status'}, toggle=None,
     hint='Rewards are generated from the reward rules and the client profile (birthday on the portal profile); grant or let them expire.',
     evidence='GET /api/reseller/insights/reward_stats (due/granted/expired, upcoming birthdays) + reward_rules backing record + client_rewards record',
     acceptance='A client with a birthday this week appears with a due reward; granting it records the day and the value.')

backing('rewards', 'reward_rules', 'Reward rule',
        [('trigger', 'sel', 'Trigger', {'birthday': 'Birthday', 'anniversary': 'Anniversary of first purchase', 'milestone_10': '10th purchase', 'milestone_25': '25th purchase', 'vip': 'Enters VIP'}, 'birthday'),
         ('reward_type', 'sel', 'Reward', {'free_package': 'Free package', 'discount_bps': 'Discount', 'bonus_minutes': 'Bonus minutes', 'loyalty_points': 'Loyalty points'}, 'bonus_minutes'),
         ('value', 'txt', 'Value', 'Package id, bps, minutes or points', True, 40), ('cooldown_days', 'num', 'Cooldown (days)', 'Same client cannot get it again before', 365), ('enabled', 'bool', 'Enabled', '', True)],
        {'trigger': 'Trigger', 'reward_type': 'Reward', 'value': 'Value', 'cooldown_days': 'Cooldown', 'enabled': 'Enabled'}, toggle='enabled')

insight('AO.198', 'Milestone rewards ("10 packages bought - here is a free one")', 'rewards', 'reward_stats', params='milestones',
        evidence='reward_rules trigger milestone_10 / milestone_25 + GET /api/reseller/insights/reward_stats (purchase counts per client; clients crossing a milestone)',
        acceptance='Clients reaching the purchase count in a milestone rule get a due reward; the page lists who crossed which milestone.')

both('AO.199', 'Client feedback loop (thumbs after each session, weekly summary)', 'feedback', 'feedback_summary', 'session_feedback', 'Session feedback',
     [('client_phone', 'txt', 'Client phone', '', True, 32), ('rating', 'num', 'Rating (1-5)', '', 1), ('comment', 'txt', 'Comment', '', False, 300), ('action_taken', 'txt', 'Action taken', 'What you did about it', False, 200)],
     {'client_phone': 'Client', 'rating': 'Rating', 'comment': 'Comment', 'action_taken': 'Action', 'created_at': 'Received'}, toggle=None,
     hint='Ratings come from the portal; add the action you took so the weekly summary has it.',
     evidence='POST /api/portal/{slug}/ext/feedback + GET /api/reseller/insights/feedback_summary (average, distribution, this week vs last, comments without action)',
     acceptance='The page shows the weekly summary with the comments that still need an action; the action field is saved with the rating.')

record('AO.200', 'Complaint management (log, track, resolve, measure)', 'complaints', 'complaints', 'Complaint',
       [('client_phone', 'txt', 'Client phone', '', True, 32), ('subject', 'txt', 'Subject', '', True, 160), ('details', 'area', 'Details', ''),
        ('priority', 'sel', 'Priority', {'low': 'Low', 'normal': 'Normal', 'high': 'High'}, 'normal'), ('status', 'sel', 'Status', {'open': 'Open', 'investigating': 'Investigating', 'resolved': 'Resolved', 'closed': 'Closed'}, 'open'),
        ('resolution', 'area', 'Resolution', ''), ('resolved_at', 'dt', 'Resolved at', '')],
       {'client_phone': 'Client', 'subject': 'Subject', 'priority': 'Priority', 'status': 'Status', 'resolved_at': 'Resolved'}, toggle=None,
       evidence='complaints record + GET /api/reseller/insights/complaint_stats (open, average resolution hours, by priority)',
       acceptance='Open complaints and the average resolution time are on the page; resolving records the time.')

both('AO.201', 'Client VIP program (auto-tag high-value clients)', 'vip', 'vip_clients', 'vip_rules', 'VIP rule',
     [('name', 'txt', 'Program', '', True, 120), ('min_spend_minor', 'num', 'Minimum spend (minor units)', '', 0), ('min_purchases', 'num', 'Minimum purchases', '', 0),
      ('discount_bps', 'num', 'Discount (bps)', '', 0), ('perks', 'lines', 'Perks', 'One per line'), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Program', 'min_spend_minor': 'Spend', 'min_purchases': 'Purchases', 'discount_bps': 'Discount', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Clients meeting a rule are listed as VIP with their perks; the discount is applied at checkout for VIP numbers.',
     evidence='GET /api/reseller/insights/vip_clients (clients by spend and purchases vs rules) + vip_rules record; checkout applies the VIP discount bps',
     acceptance='The page lists VIP clients under each rule; a VIP number gets the rule\'s discount at checkout.')

existing('AO.202', 'Client self-service portal account (history, devices, auto-renew)',
         'existing: portal account panel (GET/POST /api/portal/profile, receipts, devices via AJ.41, auto-renew preference) + client-dashboard for hotspot clients', page='portaldesign')

both('AO.203', 'Family / group plan management', 'family', 'family_stats', 'family_members', 'Family member',
     [('owner_phone', 'txt', 'Owner phone', '', True, 32), ('member_phone', 'txt', 'Member phone', '', True, 32), ('label', 'txt', 'Label', 'e.g. Mum, office laptop', False, 60),
      ('status', 'sel', 'Status', {'active': 'Active', 'removed': 'Removed'}, 'active')],
     {'owner_phone': 'Owner', 'member_phone': 'Member', 'label': 'Label', 'status': 'Status', 'created_at': 'Added'}, toggle=None,
     hint='Owners manage members from the portal (up to the package device limit); this list is the record.',
     evidence='GET/POST/DELETE /api/portal/{slug}/ext/family + GET /api/reseller/insights/family_stats (owners, members, spare slots)',
     acceptance='An owner can add members up to the device limit and remove them; members appear here with the owner and status.')

both('AO.204', 'Pause / resume subscriptions (travel, away)', 'pause-resume', 'session_pauses', 'session_pause_rules', 'Pause rule',
     [('max_pauses_per_day', 'num', 'Max pauses per number per day', '', 2), ('max_paused_hours', 'num', 'Max paused hours per pause', '', 72), ('eligible_packages', 'lines', 'Eligible packages', 'One package id per line; blank = all'),
      ('enabled', 'bool', 'Enabled', '', False)],
     {'max_pauses_per_day': 'Max per day', 'max_paused_hours': 'Max hours', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Paused sessions with their remaining time; Resume or End from the list.',
     evidence='GET /api/reseller/insights/session_pauses (paused sessions, pauses per number today) + POST /api/reseller/ext/sessions/{id}/resume + session_pause_rules record',
     acceptance='Paused sessions are listed with remaining time and pause count; resume restores the time, end closes the session; the daily limit is enforced.')

both('AO.205', 'Client wallets (prepaid balance)', 'wallets', 'wallet_stats', 'client_wallets', 'Client wallet',
     [('client_phone', 'txt', 'Client phone', '', True, 32), ('balance_minor', 'num', 'Balance (minor units)', '', 0), ('currency', 'txt', 'Currency', 'ISO code', True, 3),
      ('status', 'sel', 'Status', {'active': 'Active', 'frozen': 'Frozen'}, 'active')],
     {'client_phone': 'Client', 'balance_minor': 'Balance', 'currency': 'Currency', 'status': 'Status', 'updated_at': 'Updated'}, toggle=None,
     hint='Balances per client; the ledger records every top-up and draw-down, and the portal can pay from the wallet.',
     evidence='GET /api/reseller/insights/wallet_stats (total held, wallets with balance, draw-downs 30d) + client_wallets/wallet_ledger records; checkout method "wallet" draws the balance',
     acceptance='A client with balance can pay a package from the wallet at checkout; the ledger shows the draw-down and the balance drops by the price.')

backing('wallets', 'wallet_ledger', 'Wallet entry',
        [('wallet_id', 'num', 'Wallet id', '', 0), ('client_phone', 'txt', 'Client phone', '', True, 32), ('amount_minor', 'num', 'Amount (minor units, negative = spent)', '', 0),
         ('reason', 'txt', 'Reason', 'top-up, purchase, gift, adjustment', True, 80), ('reference', 'txt', 'Reference', 'Payment reference or gift id', False, 80)],
        {'client_phone': 'Client', 'amount_minor': 'Amount', 'reason': 'Reason', 'reference': 'Reference', 'created_at': 'When'}, toggle=None)

both('AO.206', 'Gift credit (buy credit for a friend)', 'gift-credit', 'gift_stats', 'gift_topups', 'Gift top-up',
     [('from_phone', 'txt', 'From', 'Buyer number', True, 32), ('to_phone', 'txt', 'To', 'Recipient number', True, 32), ('amount_minor', 'num', 'Amount (minor units)', '', 0),
      ('message', 'txt', 'Message', '', False, 160), ('status', 'sel', 'Status', {'pending': 'Pending', 'credited': 'Credited', 'failed': 'Failed'}, 'pending')],
     {'from_phone': 'From', 'to_phone': 'To', 'amount_minor': 'Amount', 'status': 'Status', 'created_at': 'Created'}, toggle=None,
     hint='Gifts are bought on the portal; when the payment succeeds the recipient\'s wallet is credited.',
     evidence='checkout fields wallet_topup=1 + gift_phone (PublicCheckoutController) and ProcessSnapCashEvent credits the wallet on success + GET /api/reseller/insights/gift_stats',
     acceptance='A gift payment that succeeds credits the recipient wallet with the amount and records the gift; the buyer gets the receipt.')

both('AO.207', 'Client loyalty points (earn per purchase, redeem)', 'loyalty', 'loyalty_stats', 'loyalty_rules', 'Loyalty rule',
     [('points_per_100', 'num', 'Points per KES 100 spent', '', 1), ('minor_per_point', 'num', 'Value per point (minor units)', 'e.g. 10 = 10 cents', 0),
      ('min_redemption_points', 'num', 'Minimum points to redeem', '', 100), ('bonus_points_for_signup', 'num', 'Bonus points for signing up', '', 0), ('enabled', 'bool', 'Enabled', '', False)],
     {'points_per_100': 'Earn', 'minor_per_point': 'Value per point', 'min_redemption_points': 'Minimum', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Points are earned on succeeded payments and shown on the portal; redeeming applies the value at checkout.',
     evidence='GET /api/reseller/insights/loyalty_stats (points issued/redeemed, members) + loyalty_rules/loyalty_ledger records; checkout field redeem_points applies the discount',
     acceptance='A succeeded purchase adds points by the rule; the portal shows the balance; redeeming at checkout reduces the price by the points value and records the ledger entry.')

backing('loyalty', 'loyalty_ledger', 'Loyalty entry',
        [('client_phone', 'txt', 'Client phone', '', True, 32), ('points', 'num', 'Points (negative = redeemed)', '', 0), ('reason', 'txt', 'Reason', 'purchase, redeem, bonus, adjustment', True, 80),
         ('reference', 'txt', 'Reference', 'Payment reference', False, 80)],
        {'client_phone': 'Client', 'points': 'Points', 'reason': 'Reason', 'reference': 'Reference', 'created_at': 'When'}, toggle=None)

existing('AO.208', 'Referral tracking (client-facing)', 'existing reseller page "referrals" (referral-links record, GET /api/reseller/referrals) + portal referral dashboard', page='referrals')
existing('AO.209', 'Client app (optional PWA)', 'existing: portal PWA (hotspot-manifest.webmanifest + service worker), installable from the portal', page='portaldesign')

both('AO.210', 'Client push notifications ("expires in 1 hour - renew now")', 'push', 'push_stats', 'push_audiences', 'Push audience',
     [('name', 'txt', 'Audience', '', True, 120), ('topic', 'txt', 'Topic', 'expiry, data, offers, outage', True, 60), ('filter', 'sel', 'Filter', {'all': 'Everyone subscribed', 'expiring_1h': 'Sessions ending within an hour', 'expiring_24h': 'Sessions ending within a day', 'package': 'One package (fill the value)'}, 'all'),
        ('filter_value', 'txt', 'Package id', '', False, 20), ('enabled', 'bool', 'Enabled', '', True)],
     {'name': 'Audience', 'topic': 'Topic', 'filter': 'Filter', 'enabled': 'Enabled'}, toggle='enabled', widget='push_send',
     hint='Send a push to an audience; delivery needs VAPID keys (environment) and clients who installed the portal.',
     evidence='POST /api/portal/{slug}/ext/push/subscribe (browser subscription) + POST /api/reseller/ext/push/send (Web Push) + GET /api/reseller/insights/push_stats',
     status='partial', note='Subscriptions, audiences and the sender are implemented; delivery depends on VAPID keys and the device push service.',
     acceptance='With VAPID keys set, sending to an audience reports delivered/failed counts per subscription; without keys the page explains it.')

insight('AO.211', 'Client session alerts ("80% of your data used", "5 minutes left")', 'session-alerts', 'session_alerts',
        evidence='portal thresholds (portal-experience.data_alert_percent / time_alert_minutes) + client_alerts rows written by the portal session endpoint + GET /api/reseller/insights/session_alerts',
        acceptance='The page counts alerts by type for the week and lists the latest; thresholds are plain fields on the portal experience page.')

both('AO.212', 'Client usage insights e-mails (weekly summary)', 'usage-digest', 'usage_digest_stats', 'usage_digests', 'Usage digest',
     [('frequency', 'sel', 'Frequency', {'weekly': 'Weekly', 'monthly': 'Monthly'}, 'weekly'), ('channel', 'sel', 'Channel', {'email': 'E-mail', 'sms': 'SMS'}, 'email'),
      ('recipients_rule', 'sel', 'Send to', {'opted_in': 'Clients who opted in to marketing', 'all_with_email': 'All clients with an e-mail', 'vip': 'VIP clients'}, 'opted_in'),
      ('min_usage_mb', 'num', 'Only clients with at least this usage (MB)', '', 0), ('enabled', 'bool', 'Enabled', '', False)],
     {'frequency': 'Frequency', 'channel': 'Channel', 'recipients_rule': 'Send to', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Each client gets "you used X GB, spent Y on your plan"; the scheduler sends it on the chosen frequency.',
     evidence='usage_digests record + scheduler step (HTTP scheduler run) composing per-client usage from client_sessions + GET /api/reseller/insights/usage_digest_stats',
     acceptance='With the digest enabled the scheduler sends the summary to the matching clients and records sends; the page shows who received it.')

both('AO.213', 'Client device cleanup (inactive devices removed after N days)', 'device-cleanup', 'device_cleanup_stats', 'device_cleanup_rules', 'Device cleanup rule',
     [('inactive_days', 'num', 'Inactive after (days)', '', 90), ('action', 'sel', 'Action', {'revoke': 'Sign out (revoke session)', 'flag': 'Only flag'}, 'flag'),
      ('exclude_vip', 'bool', 'Keep VIP clients', '', True), ('enabled', 'bool', 'Enabled', '', False)],
     {'inactive_days': 'Days', 'action': 'Action', 'exclude_vip': 'Keep VIP', 'enabled': 'Enabled'}, toggle='enabled',
     hint='The reconcile pass applies the rule; the page shows what would be cleaned.',
     evidence='device_cleanup_rules record applied in the reconcile pass + GET /api/reseller/insights/device_cleanup_stats (devices by inactivity)',
     acceptance='Devices idle for more than N days are listed; with the rule enabled the reconcile pass revokes them (VIPs excepted) and records the count.')

both('AO.214', 'Anti-sharing enforcement (too many MACs, prompt client to fix)', 'anti-sharing', 'sharing_flags', 'anti_sharing_rules', 'Anti-sharing rule',
     [('max_macs_per_client', 'num', 'Maximum devices per client', '', 3), ('window_days', 'num', 'Window (days)', '', 7), ('action', 'sel', 'Action', {'flag': 'Flag only', 'notify_client': 'Notify client on the portal', 'enforce_limit': 'Enforce the device limit'}, 'notify_client'),
      ('enabled', 'bool', 'Enabled', '', False)],
     {'max_macs_per_client': 'Max devices', 'window_days': 'Window', 'action': 'Action', 'enabled': 'Enabled'}, toggle='enabled',
     hint='Accounts seen on more devices than the rule inside the window; the portal asks the client to sign out unused devices.',
     evidence='GET /api/reseller/insights/sharing_flags (distinct MACs per client in the window) + anti_sharing_rules record; the portal shows the prompt when the client exceeds the rule',
     acceptance='Clients over the limit are listed with their devices; on the portal they are asked to remove unused devices; with enforcement the oldest device is signed out.')

both('AO.217', 'Prepaid card resale (inventory, sales, activations)', 'prepaid-cards', 'prepaid_card_stats', 'prepaid_card_batches', 'Card batch',
     [('batch_code', 'txt', 'Batch code', '', True, 60), ('face_value_minor', 'num', 'Face value (minor units)', '', 0), ('quantity', 'num', 'Cards', '', 0),
      ('supplier', 'txt', 'Supplier', '', False, 120), ('received_at', 'dt', 'Received', ''), ('status', 'sel', 'Status', {'received': 'Received', 'on_sale': 'On sale', 'closed': 'Closed'}, 'received')],
     {'batch_code': 'Batch', 'face_value_minor': 'Face value', 'quantity': 'Cards', 'status': 'Status', 'received_at': 'Received'}, toggle=None,
     hint='Every sale creates a voucher for the buyer; activations are tracked per card.',
     evidence='GET /api/reseller/insights/prepaid_card_stats (sold, activated, stock) + prepaid_card_batches / prepaid_card_sales records; POST /api/reseller/ext/prepaid-cards/sell creates the voucher',
     acceptance='Selling a card records the sale and issues a voucher code for its face value; activation is shown when the voucher is redeemed.')

backing('prepaid-cards', 'prepaid_card_sales', 'Card sale',
        [('batch_id', 'num', 'Batch id', '', 0), ('card_code', 'txt', 'Card code', '', True, 80), ('voucher_code', 'txt', 'Voucher issued', '', False, 80), ('sold_to_phone', 'txt', 'Sold to', '', False, 32),
         ('amount_minor', 'num', 'Amount (minor units)', '', 0), ('agent', 'txt', 'Agent', '', False, 120), ('activated_at', 'dt', 'Activated', '')],
        {'card_code': 'Card', 'voucher_code': 'Voucher', 'sold_to_phone': 'Sold to', 'amount_minor': 'Amount', 'activated_at': 'Activated'}, toggle=None)

both('AO.218', 'Affiliate tracking (agents and clients who drive referrals)', 'affiliates', 'affiliate_stats', 'affiliate_payouts', 'Affiliate payout',
     [('affiliate', 'txt', 'Affiliate', 'Referral code, agent or client phone', True, 80), ('period', 'txt', 'Period', 'e.g. 2026-11', True, 20), ('referrals', 'num', 'Referrals', '', 0),
      ('amount_minor', 'num', 'Amount (minor units)', '', 0), ('status', 'sel', 'Status', {'due': 'Due', 'paid': 'Paid', 'cancelled': 'Cancelled'}, 'due'), ('paid_at', 'dt', 'Paid at', '')],
     {'affiliate': 'Affiliate', 'period': 'Period', 'referrals': 'Referrals', 'amount_minor': 'Amount', 'status': 'Status'}, toggle=None,
     hint='Referrals and rewards per affiliate from the referral records; record payouts here.',
     evidence='GET /api/reseller/insights/affiliate_stats (referrals, conversions and rewards per affiliate) + affiliate_payouts record',
     acceptance='The leaderboard shows referrals, conversions and rewards per affiliate; a payout can be marked paid for a period.')

record('AO.219', 'Community building (WhatsApp/Telegram client groups)', 'community', 'community_groups', 'Community group',
       [('platform', 'sel', 'Platform', {'whatsapp': 'WhatsApp', 'telegram': 'Telegram', 'facebook': 'Facebook', 'other': 'Other'}, 'whatsapp'), ('name', 'txt', 'Group name', '', True, 120),
        ('link', 'txt', 'Invite link', '', True, 300), ('purpose', 'txt', 'Purpose', 'News, promos, support', False, 160), ('moderated', 'bool', 'Moderated', '', True), ('enabled', 'bool', 'Shown on the portal', '', False)],
       {'platform': 'Platform', 'name': 'Group', 'link': 'Link', 'moderated': 'Moderated', 'enabled': 'On portal'}, toggle='enabled',
       evidence='community_groups record; GET /api/portal/{slug}/ext/info lists enabled groups and the support panel shows them',
       acceptance='Enabled groups appear as links on the portal support panel; the record keeps platform, link and moderation.')

both('AO.220', 'Client device whitelisting (clients trust their own devices)', 'device-whitelist', 'whitelist_stats', 'mac_allowlist_ext', 'Client-trusted device',
     [('client_phone', 'txt', 'Client phone', '', True, 32), ('mac_address', 'txt', 'MAC', 'aa:bb:cc:dd:ee:ff', True, 17), ('label', 'txt', 'Label', '', False, 60), ('enabled', 'bool', 'Trusted', '', True)],
     {'client_phone': 'Client', 'mac_address': 'MAC', 'label': 'Label', 'enabled': 'Trusted', 'created_at': 'Added'}, toggle='enabled',
     hint='Clients tap "Trust this device" on the portal; the device appears here with the client who trusted it.',
     evidence='POST /api/portal/{slug}/ext/devices/trust (stores the device MAC from the latest session) + GET /api/reseller/insights/whitelist_stats',
     acceptance='A trusted device is listed with its client; auto-login is offered on it; disabling trust removes the offer.')

insight('AO.221', 'Session-end feedback widget (one-tap rating)', 'feedback-widget', 'feedback_widget',
        evidence='POST /api/portal/{slug}/ext/feedback (hotspot-ext.js widget shown when the session ends or is revoked) + GET /api/reseller/insights/feedback_widget (shown / answered / skipped, embed snippet, portal switch)',
        acceptance='The page shows how often the widget was shown and answered and carries the switch that turns it on; the widget itself asks "How was your connection?" with one tap.')

action('res_copy', 'Generate copy', R + '/ai/copy', 'kind:select:Kind:sms=SMS|whatsapp=WhatsApp|promo=Promo|winback=Winback;brief:textarea:Brief;tone:select:Tone:friendly=Friendly|formal=Formal|short=Short;language:text:Language',
       hint='The draft is saved below for review.')
action('res_translate', 'Translate', R + '/ai/translate', 'text:textarea:Text;target:select:To language:sw=Kiswahili|en=English|fr=Français|ar=Arabic',
       hint='Accepted pairs are remembered.')
action('promo_image', 'Render a promo image', R + '/promo-images/render', 'title:text:Headline;subtitle:text:Sub-heading;package_id:number:Package id;cta:text:Button text;palette:select:Palette:sunset=Sunset|ocean=Ocean|forest=Forest|mono=Mono|brand=Brand;format:select:Format:square=Square|story=Story|banner=Banner',
       hint='The poster is saved below with download links.')
action('voice_render', 'Render a voice message', R + '/voice-messages/render', 'text:textarea:Text;language:text:Language (ISO);voice:text:Voice (optional)',
       hint='Needs a voice provider in the environment.')
action('receipt_extract', 'Extract a receipt', R + '/ai/extract', 'text:textarea:Receipt text',
       hint='Vendor, date, amount and category go to the review queue below.')
action('winback_run', 'Run a sequence now', R + '/winback-sequences/run', 'sequence_id:number:Sequence id',
       hint='Sends the first step to the audience.', confirm='Send the first step to every client in the audience?')
action('push_send', 'Send a push', R + '/push/send', 'audience_id:number:Audience;title:text:Title;body:textarea:Body',
       hint='Delivery needs VAPID keys.')

existing('AO.215', 'Guest passes (one-time pass to a friend)', 'existing reseller page "guestpasses" (guest_passes record) + POST /api/portal/{slug}/guest-pass/redeem', page='guestpasses')
portal('AO.216', 'Client-to-client gifting (buy a package for a friend)',
       'checkout field gift_phone (PublicCheckoutController::checkout creates the session for the gifted number; buyer gets the receipt) - same flow as AJ.66, switch portal-experience.gifting_enabled',
       'A client buys a package for another number; the recipient is connected on their next login and the buyer keeps the receipt.')

backing('portal-qr', 'qr_posters', 'QR poster',
        [('name', 'txt', 'Name', 'e.g. Counter poster', True, 80), ('size', 'sel', 'Size', {'a4': 'A4', 'a5': 'A5', 'a6': 'A6 (tent card)'}, 'a4'),
         ('caption', 'txt', 'Caption', 'Shown under the code', False, 120), ('show_price', 'bool', 'Show the cheapest package price', '', True), ('show_logo', 'bool', 'Show the logo', '', True)],
        {'name': 'Name', 'size': 'Size', 'caption': 'Caption', 'show_price': 'Price', 'show_logo': 'Logo'}, toggle=None, widget='qr_poster',
        hint='Each poster renders the live portal URL as a QR code (App\\Support\\QrCode); print from the page.')
backing('portal-currency', 'portal_currency_notes', 'Currency note',
        [('currency', 'txt', 'Currency', 'ISO code, e.g. USD', True, 3), ('rate', 'dec', 'Rate', '1 KES = ? (plain field, updated by you)', '', ''),
         ('margin_bps', 'num', 'Margin (bps)', '100 = 1%', 0), ('note', 'txt', 'Note', 'e.g. indicative, settled in KES', False, 160), ('enabled', 'bool', 'Shown on the portal', '', False)],
        {'currency': 'Currency', 'rate': 'Rate', 'margin_bps': 'Margin', 'note': 'Note', 'enabled': 'Shown'}, toggle='enabled',
        hint='Plain fields: which currencies the portal may show next to the price, at which rate, with which note.')
action('qr_poster', 'Render the poster', R + '/qr/poster', 'name:text:Name;size:select:Size:a4=A4|a5=A5|a6=A6 (tent card);caption:text:Caption', hint='Opens the print view.')
