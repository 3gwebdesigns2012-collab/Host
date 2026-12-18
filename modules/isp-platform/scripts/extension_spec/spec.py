#!/usr/bin/env python3
"""EXTENDED FEATURE SPECIFICATION (sections AJ-AZ, 205 features) - single source of truth.

Every feature of the extension is one record here.  `generate.py` turns the records into the migration,
RecordCatalog resources, admin drawer pages, reseller nav pages, OpenAPI paths, the feature-matrix section and the
generated test; hand-written code (insights, ops endpoints, portal script) is referenced through `evidence`.

Field tuples (same shapes as scripts/extended_admin):
    ('name','txt','Label', hint, required, max)      ('name','area','Label', hint)       ('name','num','Label', hint, min)
    ('name','dec','Label', hint)                     ('name','bool','Label', hint, default)
    ('name','sel','Label', {value: label}, default, hint)
    ('name','dt','Label', hint)                      ('name','lines','Label', hint)      ('name','ref','Label', table, name_col, hint)
"""
from __future__ import annotations

FEATURES: list[dict] = []
ADMIN_PAGES: dict[str, tuple] = {}      # slug -> (group, title, icon, subtitle)
RESELLER_PAGES: dict[str, tuple] = {}   # slug -> (group, title, subtitle)


def admin_page(slug: str, group: str, title: str, icon: str, subtitle: str) -> None:
    ADMIN_PAGES[slug] = (group, title, icon, subtitle)


def reseller_page(slug: str, group: str, title: str, subtitle: str) -> None:
    RESELLER_PAGES[slug] = (group, title, subtitle)


def _base(fid: str, title: str, kind: str, **kw) -> dict:
    section, n = fid.split('.')
    d = dict(id=fid, section=section, n=int(n), title=title, kind=kind)
    d.update(kw)
    return d


def existing(fid: str, title: str, evidence: str, page: str | None = None, acceptance: str = '', status: str = 'done') -> None:
    """Already delivered by an earlier section; the matrix row points at the live implementation."""
    FEATURES.append(_base(fid, title, 'existing', evidence=evidence, page=page, acceptance=acceptance, status=status))


def record(fid: str, title: str, page: str, table: str, label: str, fields: list, columns: dict, search: list | None = None,
           toggle: str | None = None, unique: list | None = None, extra: list | None = None, hint: str = '', read_only: bool = False,
           nullable_reseller: bool = False, role: str = 'manager', evidence: str = '', acceptance: str = '', status: str = 'done', note: str = '', widget: str = '') -> None:
    """A plain-field record set (list / add / edit / delete / toggle / CSV) on its own page."""
    FEATURES.append(_base(fid, title, 'record', page=page, table=table, label=label, fields=fields, columns=columns,
                          search=search or [f[0] for f in fields if f[1] in ('txt', 'area')][:3], toggle=toggle, unique=unique or [],
                          extra=extra or [], hint=hint, read_only=read_only, nullable_reseller=nullable_reseller, role=role, evidence=evidence,
                          acceptance=acceptance, status=status, note=note, widget=widget))


def insight(fid: str, title: str, page: str, key: str, params: str = '', acceptance: str = '', status: str = 'done', note: str = '', evidence: str = '') -> None:
    """Computed from live data by InsightService and rendered by console-ext.js (tiles, tables, notes, actions)."""
    FEATURES.append(_base(fid, title, 'insight', page=page, insight=key, params=params, acceptance=acceptance, status=status, note=note, evidence=evidence))


def portal(fid: str, title: str, evidence: str, acceptance: str, status: str = 'done', note: str = '') -> None:
    """Captive-portal behaviour (hotspot.js / hotspot-ext.js / portal API)."""
    FEATURES.append(_base(fid, title, 'portal', evidence=evidence, acceptance=acceptance, status=status, note=note))


def both(fid: str, title: str, page: str, key: str, table: str, label: str, fields: list, columns: dict, params: str = '', search: list | None = None,
         toggle: str | None = None, unique: list | None = None, extra: list | None = None, hint: str = '', read_only: bool = False,
         nullable_reseller: bool = False, role: str = 'manager', evidence: str = '', acceptance: str = '', status: str = 'done', note: str = '',
         widget: str = '') -> None:
    """A page with a computed insight AND its plain-field record set (the common AI/ops shape: suggestions + decisions)."""
    FEATURES.append(_base(fid, title, 'both', page=page, insight=key, params=params, table=table, label=label, fields=fields, columns=columns,
                          search=search or [f[0] for f in fields if f[1] in ('txt', 'area')][:3], toggle=toggle, unique=unique or [], extra=extra or [],
                          hint=hint, read_only=read_only, nullable_reseller=nullable_reseller, role=role, evidence=evidence, acceptance=acceptance,
                          status=status, note=note, widget=widget))


def bespoke(fid: str, title: str, page: str, widget: str, evidence: str, acceptance: str, status: str = 'done', note: str = '') -> None:
    """A console page with a hand-written widget/endpoint (bulk dry-run, undo, emergency stop, QR poster...)."""
    FEATURES.append(_base(fid, title, 'bespoke', page=page, widget=widget, evidence=evidence, acceptance=acceptance, status=status, note=note))


def by_id(fid: str) -> dict:
    for f in FEATURES:
        if f['id'] == fid:
            return f
    raise KeyError(fid)


# -------------------------------------------------------------------------------------------- portal pages (reseller console)
reseller_page('portal-experience', 'Portal experience (AJ)', 'Portal merchandising & UX switches',
              'Plain-field switches for the captive portal: recommendations, comparison, filters, badges, countdowns, stock, greeting, FAQs, previews, social proof, compatibility, method status, success/progress screens, usage meter, sharing, devices, pause, reminders, grace offers, accessibility, offline page, troubleshooting, chat, splash, NFC, family, rollover, insights, offers and surveys.')
reseller_page('portal-qr', 'Portal experience (AJ)', 'QR-code portal entry', 'Print-ready QR poster that opens the captive portal instantly (cafés, hotels, counters).')
reseller_page('portal-currency', 'Portal experience (AJ)', 'Currency display & conversion notes', 'Which currencies the portal may show next to the package price, with the rate and the margin applied.')

# -------------------------------------------------------------------------------------------- AJ. Client-facing portal (1-75)
portal('AJ.01', 'Smart package recommendation engine - "Best for you" strip',
       'GET /api/portal/{slug}/ext/recommendations (PortalDiscoveryService::recommend) + hotspot-ext.js "Best for you" strip; reseller switch portal-experience.recommendations_enabled',
       'Portal shows up to three packages chosen from device type, hour of day, the number\'s past purchases and what nearby clients bought most, each with a one-line reason; hides when nothing qualifies.')
portal('AJ.02', 'Package comparison view',
       'hotspot-ext.js compare table (data-ext-compare) built from the packages already loaded; switch compare_enabled',
       'Client picks up to three packages and sees duration, speed, data, devices, price and features side by side; no extra request.')
portal('AJ.03', 'Package search + filter',
       'hotspot-ext.js search box and filters (duration, price range, speed tier, data cap); switch filters_enabled',
       'Typing or choosing a filter narrows the package list instantly on the device; "All" restores it.')
portal('AJ.04', 'Category tabs (time / speed / data / bundles / promotions / enterprise)',
       'existing: hotspot.js renderPackages category chips + store-layout category tabs (package.category)',
       'Packages carrying categories are grouped under tabs/chips; "All" shows every package.')
portal('AJ.05', '"Most popular" / "Best value" / "New" badges',
       'PublicCheckoutController::packages adds merchandising flags (most_popular = top sellers last 30 days, best_value = lowest price per megabyte and minute, is_new = created within 14 days); hotspot.js already renders package.badge',
       'Each package card shows at most one computed badge plus the reseller\'s own badge text.')
portal('AJ.06', 'Dynamic pricing display (per hour / per GB / per Mbps)',
       'hotspot-ext.js unit-price line under each price (fmtUnitPrices) from the package fields; switch unit_pricing_enabled',
       'Every package shows "KES x/hr", "KES y/GB" (capped packages) and "KES z/Mbps" so packages compare like for like.')
portal('AJ.07', 'Promo countdown timers',
       'internet_packages.promo_ends_at (plain field in the package editor) + hotspot-ext.js countdown; switch countdown_enabled',
       'A package with promo_note and promo_ends_at in the future shows "Offer ends in hh:mm:ss", ticking once a second only while visible; expired offers show nothing.')
portal('AJ.08', 'Limited-stock indicator',
       'internet_packages.stock_limit / stock_sold + checkout gate in PublicCheckoutController (422 when sold out); switch stock_enabled',
       'When the reseller sets stock_limit, the card shows "Only N left at this price" once 70% are sold, and checkout refuses with a plain reason when none are left.')
portal('AJ.09', 'Recently viewed packages (per device)',
       'hotspot-ext.js "Recently viewed" strip from sessionStorage hs_recent',
       'The last three packages the device looked at reappear at the top of the shop on the next visit.')
portal('AJ.10', 'Personalized greeting for a recognised number',
       'hotspot-ext.js greeting banner after customer/lookup (masked number); switch greeting_enabled',
       'A returning number sees "Welcome back, +254···123" above the packages; new numbers see nothing extra.')
portal('AJ.11', 'Guest vs returning client flow',
       'existing: PublicCheckoutController::customerLookup + hotspot.js applyCustomerMode (sign-up fields hidden for returning numbers)',
       'A known number skips sign-up; an unknown number signs up once (OTP when the admin enables it) and then pays.')
portal('AJ.12', 'Package FAQs accordion',
       'internet_packages.faq (one question per line "Q? | A") + hotspot-ext.js accordion; switch faq_enabled',
       'Packages with FAQ lines show a "What is included?" accordion that expands in place.')
portal('AJ.13', 'Speed-experience previews',
       'internet_packages.preview_note / preview_image_url + hotspot-ext.js lazy image (loading=lazy, only when the card is visible); switch previews_enabled',
       'A short "what this speed feels like" note per package; an optional picture loads lazily and never blocks the first paint.')
portal('AJ.14', 'Live "X people bought this today"',
       'PublicCheckoutController::packages adds bought_today (succeeded payments today per package); hotspot-ext.js social-proof line; switch social_proof_enabled',
       'Cards for packages with at least one buyer today show "N bought today"; zero-buyer packages show nothing.')
portal('AJ.15', 'Instant availability / compatibility check',
       'PublicCheckoutController::packages adds network_speed_mbps (fastest recent speed test) and compatible flag; hotspot-ext.js line; switch compatibility_enabled',
       'When a recent speed test exists, packages within the link speed show "compatible with your router" and faster ones "may be limited by your link".')
portal('AJ.16', 'One-tap M-Pesa STK push with pre-filled number',
       'existing: hotspot.js pre-fills the phone from hs_customer_phone and the returning-customer lookup; checkout posts the STK/collection request',
       'A returning client taps Pay once; the number is already filled in.')
portal('AJ.17', 'Payment method selector with live status',
       'PublicCheckoutController::packages adds payment_methods[].health (ok/degraded/down/unknown from gateway_status rows and the last hour of provider refusals); hotspot-ext.js dots; switch method_status_enabled',
       'Each method in the selector carries a coloured dot; a method that refused every request in the last hour is marked down and not preselected.')
portal('AJ.18', 'Auto-detected recommended payment method',
       'PublicCheckoutController::packages adds payment_methods[].recommended (reseller default, else M-Pesa rail for KE numbers, else a card method); hotspot-ext.js preselects; portal-experience.recommended_method',
       'The selector opens on the recommended method when the client has no remembered one.')
portal('AJ.19', 'Payment method memory',
       'hotspot-ext.js remembers the last successful method in sessionStorage/hs_method (per device); switch method_memory_enabled',
       'After a successful payment the same device opens on that method next time.')
portal('AJ.20', 'Saved payment profile (phone + preferred method)',
       'isp_clients.preferred_method + POST /api/portal/profile (ClientPortalController::updateProfile) and the portal account panel',
       'A registered client can store a preferred method and phone; both are prefilled; nothing card-related is ever stored.')
portal('AJ.21', 'Order summary with fee transparency',
       'existing: hotspot.js updateOrderSummary (package price, coupon discount, method fee note, total) from the coupon quote and payment_methods[].fee_routing',
       'The total line shows what is charged and which fees, if any, the client bears.')
portal('AJ.22', 'Coupon / promo code with instant validation',
       'existing: POST /api/portal/{slug}/coupon + hotspot.js applyCoupon',
       'The code is validated on the fly and the discount appears immediately with a plain reason when invalid.')
portal('AJ.23', 'Voucher code redemption',
       'existing: POST /api/portal/{slug}/redeem-voucher + hotspot.js bindVoucher',
       'A valid voucher activates the session without payment.')
portal('AJ.24', 'Referral code entry',
       'existing: checkout `ref` attribution (FeatureService::recordReferralAtCheckout) + hotspot.js attribution()',
       'A friend\'s code is attached to the purchase and both sides are rewarded per the reseller\'s referral settings.')
portal('AJ.25', 'STK push progress screen with auto-polling',
       'existing: hotspot.js startStkCountdown + /api/portal/session polling',
       'After the request the screen says to check the phone and updates itself when the provider confirms.')
portal('AJ.26', 'STK resend with cooldown',
       'existing resend button (hotspot.js stkResend) + 15-second cooldown added in hotspot-ext.js',
       'Resend is disabled for 15 seconds after a push so the provider\'s prompt limit is not hit.')
portal('AJ.27', 'STK timeout fallback to another method',
       'hotspot-ext.js: after the 60-second countdown the message offers the other enabled methods, manual Paybill and a voucher as buttons; switch timeout_fallback_enabled',
       'When no confirmation arrives in 60 seconds the client can switch with one tap.')
portal('AJ.28', 'Manual Paybill flow with "I\'ve paid - verify"',
       'existing instructions (awaitingMessage) + POST /api/portal/{slug}/ext/paybill/verify checks imported M-Pesa statements (StatementReconciliationService) for the phone and amount',
       'After paying from the M-Pesa menu the client taps "I\'ve paid"; a matching statement line activates the session, otherwise the client is told to wait or contact support.')
portal('AJ.29', 'Payment retry with preserved cart',
       'existing: hotspot.js keeps package, phone and coupon in the form/sessionStorage after a failure and clears only the idempotency key',
       'A failed attempt leaves the package selected so retrying is one tap.')
portal('AJ.30', 'Multi-currency display with conversion note',
       'PublicCheckoutController::packages adds display_currencies from enabled currency_rates; hotspot-ext.js currency selector converts labels client-side with "approx." note; switch multi_currency_enabled',
       'The client can see prices in an enabled currency with the rate and an "approximate" note; checkout is always in the package currency.')
portal('AJ.31', 'Animated success confirmation',
       'hotspot-ext.js success overlay (CSS animation, package summary, reference) when /api/portal/session turns active; switch success_animation_enabled',
       'On activation the client sees a celebration card with the package, validity and reference before the session panel.')
portal('AJ.32', 'Live connection progress',
       'hotspot-ext.js four-step progress list (payment received, provisioning access, connecting, done) driven by session status and the router login attempt; switch progress_enabled',
       'Each step lights up as the portal learns it from the session endpoint and router-login.')
portal('AJ.33', 'Client session dashboard',
       'existing: hotspot.js loadLiveSession + partials/active.blade.php (time remaining, status)',
       'The client sees status and time remaining while online.')
portal('AJ.34', 'Live speed test widget',
       'existing: POST /api/portal/{slug}/speed-test + hotspot.js bindSpeedTest + speed history',
       'The client can measure the link and see past results.')
portal('AJ.35', 'Data usage meter with time-to-exhaustion',
       'hotspot-ext.js meter from client_sessions.bytes_in+bytes_out vs package data_cap_mb (/api/portal/live) with an ETA from the current rate; switch usage_meter_enabled',
       'Capped packages show used / total as a bar plus an estimate of when the cap is reached at the current rate.')
portal('AJ.36', 'One-tap disconnect / reconnect',
       'existing: hotspot.js bindSessionActions (session panel actions)',
       'The client can end or restore the session from the panel.')
portal('AJ.37', 'Extend / top-up mid-session',
       'existing: POST /api/portal/{slug}/topup + hotspot.js bindTopup',
       'A client can buy more time without signing in again.')
portal('AJ.38', 'Upgrade to a higher tier mid-session (pay the difference)',
       'GET /api/portal/{slug}/ext/upgrade/quote?from=&to= + checkout `upgrade_of` credit in PublicCheckoutController; switch upgrades_enabled',
       'The client picks a better package, sees the credit for unused time and pays only the difference; the session moves to the new package.')
portal('AJ.39', 'Receipt + downloadable invoice (PDF)',
       'existing: GET /api/portal/receipts, /api/portal/receipts/{id}/pdf (PortalExtensionsController::receiptPdf) and the receipts panel',
       'Every payment has a receipt the client can open or download.')
portal('AJ.40', 'Share receipt (WhatsApp / SMS / share sheet)',
       'hotspot-ext.js share button on receipts (navigator.share, else wa.me / sms: links with the reference); switch share_receipt_enabled',
       'One tap shares the reference, amount and package.')
portal('AJ.41', 'Saved devices management',
       'GET /api/portal/{slug}/ext/devices + POST /api/portal/{slug}/ext/devices/{id}/revoke (PortalExtensionController::devices/revokeDevice) + panel in hotspot-ext.js; switch device_management_enabled',
       'A client sees the devices (MAC, last seen) on their number and can sign one out; the next login on that device needs a new purchase.')
portal('AJ.42', 'Session history',
       'existing: receipts panel (every past purchase with status and validity)',
       'Past purchases are listed with dates and references.')
portal('AJ.43', 'Pause session (reseller-enabled, fair-use limited)',
       'POST /api/portal/{slug}/ext/session/pause + /resume (client_sessions.paused_at / pause_remaining_minutes, max pauses per day from portal-experience.max_pauses_per_day); switch session_pause_enabled',
       'Pausing freezes the remaining time and disconnects; resuming restores the remaining time, up to the daily pause limit.')
portal('AJ.44', 'Renewal reminder banner',
       'hotspot-ext.js banner when paid_until is within renewal_reminder_minutes (default 1) with a Renew button; switch renewal_reminder_enabled',
       'One minute before expiry the client sees "ending soon - renew now" and can renew in place.')
portal('AJ.45', 'Grace-period offer after expiry',
       'portal-experience.grace_offer_enabled / grace_minutes_free / grace_window_minutes; PublicCheckoutController grants bonus minutes when the same number checks out inside the window; hotspot-ext.js banner from /api/portal/{slug}/ext/grace-offer',
       'Right after expiry the client is offered N free minutes on top of any package bought within the window; the bonus appears on the session.')
portal('AJ.46', 'Ultra-lightweight portal (<100KB first load)',
       'existing: hotspot.css + hotspot.js + logo only, no web fonts or images (HotspotTemplatesTest asserts the budget); extension code lives in hotspot-ext.js loaded lazily after first paint',
       'The first load stays under the budget; extension features load after the shop renders.')
portal('AJ.47', 'Progressive Web App (installable, offline shell)',
       'existing: hotspot-manifest.webmanifest + hotspot-sw.js (stale-while-revalidate shell)',
       'The portal installs and opens from the cached shell inside the walled garden.')
portal('AJ.48', 'Skeleton loaders + progressive rendering',
       'hotspot.css skeleton placeholders shown by hotspot-ext.js while the shop loads; switch skeleton_enabled',
       'Cards appear as skeletons until the package list arrives, then render progressively.')
portal('AJ.49', 'Dark / light mode auto-detect + manual toggle',
       'existing: hotspot.js bindTheme + head.blade.php prefers-color-scheme bootstrap',
       'Follows the device setting and can be toggled per device.')
portal('AJ.50', 'Accessibility (WCAG 2.1 AA)',
       'existing: labelled controls, aria states, focus styles, contrast (ResponsiveLayoutTest / HotspotTemplatesTest); extension controls follow the same pattern (aria-live messages, buttons not divs)',
       'Screen-reader labels, keyboard navigation and focus indicators on every control, including the extension panels.')
portal('AJ.51', 'Multi-language with auto-detect + RTL',
       'existing language selector (en/sw/fr/es/de) + hotspot-ext.js string dictionary applied to the main labels and `dir=rtl` for Arabic (ar added); switch languages_enabled',
       'The portal\'s main labels follow the selected language and the layout mirrors for Arabic.')
portal('AJ.52', 'Font-size and contrast controls',
       'hotspot-ext.js accessibility widget (A-, A+, high contrast, reduce motion) persisted per device; switch a11y_controls_enabled',
       'Larger text, high contrast and reduced motion can be switched on without changing the template.')
portal('AJ.53', 'Offline error page with retry',
       'hotspot-ext.js listens to offline/online and shows a friendly panel with Retry; service worker keeps the shell',
       'When the connection drops the client sees "You\'re offline" with a Retry button instead of a browser error.')
portal('AJ.54', 'Troubleshooting wizard',
       'hotspot-ext.js step list (Wi-Fi off/on, forget network, reopen portal, router login retry, contact support); switch troubleshooting_enabled',
       '"Not connected?" opens a numbered guide whose last step offers the reseller\'s WhatsApp/phone.')
portal('AJ.55', 'WhatsApp / phone support button',
       'existing: extras partial supportContacts + /api/portal/{slug}/info (support phone, WhatsApp, e-mail)',
       'One tap opens the reseller\'s WhatsApp or dialer.')
portal('AJ.56', 'Live chat widget (when configured)',
       'portal-experience.chat_widget_url; hotspot-ext.js injects the widget script only after consent and only when the URL is set; switch chat_widget_enabled',
       'When the reseller pastes a chat widget URL the portal shows it after cookie consent; otherwise nothing loads.')
portal('AJ.57', 'FAQ + help centre links',
       'existing: GET /api/portal/{slug}/page/faq + KB; reseller faq_entries (AN.186) feed the portal FAQ',
       'The FAQ tab answers common questions and links to the knowledge base.')
portal('AJ.58', 'Legal pages with mandatory first-purchase acceptance and version tracking',
       'existing: /terms, /privacy, tos-versions + tos-acceptances records, hotspot.js termsAgree and bindConsent',
       'The first purchase requires accepting the current terms; the accepted version is recorded.')
portal('AJ.59', 'Cookie consent banner',
       'existing: hotspot.js bindConsent + POST /api/portal/cookie-consent + cookie-consents record',
       'Essential cookies always work; analytics only after consent.')
portal('AJ.60', 'Announcement / status banner',
       'existing: maintenance windows with portal_banner + announcements via /api/portal/{slug}/info and hotspot.js banner()',
       'The reseller can show a maintenance or announcement banner on the portal.')
portal('AJ.61', 'QR-code portal entry',
       'reseller page portal-qr: GET /api/reseller/ext/qr/portal.svg (App\\Support\\QrCode encodes the portal URL; posters print the SVG/PNG) + print view /reseller/portal-qr/poster',
       'The reseller downloads a QR poster pointing at the portal; scanning it on the hotspot opens the captive page.')
portal('AJ.62', 'NFC / Bluetooth proximity promo (optional)',
       'hotspot-ext.js Web NFC (NDEFReader when the browser supports it) reads a tag URL and shows the welcome offer; switch nfc_promo_enabled (default off)',
       'On supported Android devices tapping the reseller\'s NFC tag opens the promo; elsewhere nothing happens.', status='partial',
       note='Web NFC is Chrome/Android only; iOS has no browser NFC API.')
portal('AJ.63', 'Splash ad / video (skippable)',
       'portal-experience.splash_html (TinyMCE rich text, sanitised) + splash_seconds; hotspot-ext.js shows it once per device with Skip; switch splash_enabled',
       'A skippable branded intro plays once per device for at most the configured seconds; never blocks checkout.')
portal('AJ.64', 'Client loyalty wallet (points, redeem)',
       'loyalty_rules / loyalty_ledger (AO.206) + GET /api/portal/{slug}/ext/loyalty; loyalty panel in hotspot-ext.js; switch loyalty_enabled',
       'The client sees points earned and what they are worth; points can be redeemed at checkout.')
portal('AJ.65', 'Client referral dashboard',
       'existing: GET /api/portal/referral + hotspot.js loadReferral (link, invites, rewards)',
       'The client shares a link and sees rewards.')
portal('AJ.66', 'Gift a package to another number',
       'checkout field gift_phone (PublicCheckoutController creates the session for the gifted number and the receipt for the buyer); hotspot-ext.js gift field; switch gifting_enabled',
       'Buying for 07XX… sends the package to that number; the buyer gets the receipt, the recipient gets the session.')
portal('AJ.67', 'Scheduled purchases ("buy now, start at 8 PM")',
       'checkout field start_at (within 7 days) -> client_sessions.status=scheduled, starts_at; the cron sweep and the session endpoint activate due sessions; hotspot-ext.js time picker; switch scheduled_purchases_enabled',
       'A scheduled purchase is paid now and starts at the chosen time (whole minutes, at most 7 days ahead).')
portal('AJ.68', 'Auto-renew toggle (opt-in)',
       'existing: internet_packages.auto_renew + the client account marketing/auto-renew preference saved through POST /api/portal/profile',
       'Clients opt in per profile; the reseller\'s notification run renews per package settings.')
portal('AJ.69', 'Family / group plan management',
       'family_members (AO.202) + GET/POST/DELETE /api/portal/{slug}/ext/family; router-login admits member numbers while the owner has an active session with spare device slots; switch family_plan_enabled',
       'The owner adds up to device_limit numbers; members connect with their own number on the owner\'s plan.')
portal('AJ.70', 'Data rollover view',
       'client_sessions.rollover_mb / isp_clients.rollover_balance_mb; the reconcile sweep carries unused data forward when rollover_enabled; the session panel shows the carried balance',
       'Unused data from the last session is shown and added to the next session\'s cap.')
portal('AJ.71', 'Usage insights ("you use ~2GB/week")',
       'GET /api/portal/{slug}/ext/insights?phone= (PortalDiscoveryService::usageInsights from past sessions) + hotspot-ext.js line; switch usage_insights_enabled',
       'A returning client sees their weekly usage and the package that fits it.')
portal('AJ.72', 'Personalized offers pushed to specific clients',
       'client_offers record (reseller) + GET /api/portal/{slug}/ext/offers?phone=; the portal applies the offer discount at checkout when valid; switch offers_enabled',
       'An offer for a number shows as a banner with its code and is honoured at checkout until it expires or is used up.')
portal('AJ.73', 'Saved payment methods (tokenized)',
       'payment_tokens record (provider token, brand, last4 - never the full card) + POST /api/portal/{slug}/ext/payment-tokens after a card checkout that returns a reusable token; portal lists/forgets tokens',
       'Card tokens returned by a gateway are stored per client and offered at checkout; M-Pesa keeps only the phone.', status='partial',
       note='Token capture depends on the gateway returning a reusable authorization; the storage, listing and forgetting sides are complete.')
portal('AJ.74', 'Device-based auto-login (returning devices)',
       'existing: hotspot.js autoLoginToggle / autoLoginBtn and router login',
       'A returning device can skip the form and log in to the router directly.')
portal('AJ.75', 'Feedback micro-survey after the session',
       'POST /api/portal/{slug}/ext/feedback (rating 1-5 + comment) + hotspot-ext.js thumbs widget when a session ends; reseller feedback page (AO.198)',
       'After the session a one-tap rating (optional comment) is recorded; the reseller sees the summary.')

# -------------------------------------------------------------------------------------------- backing records
# Record sets that back a page without being a numbered feature of the specification (settings rows, link tables).
BACKING_RECORDS: list[dict] = []


def backing(page: str, table: str, label: str, fields: list, columns: dict, search: list | None = None, toggle: str | None = None,
            unique: list | None = None, extra: list | None = None, read_only: bool = False, role: str = 'manager', hint: str = '', widget: str = '') -> None:
    BACKING_RECORDS.append(dict(page=page, table=table, label=label, fields=fields, columns=columns, search=search or [f[0] for f in fields if f[1] in ('txt', 'area')][:3],
                                toggle=toggle, unique=unique or [], extra=extra or [], read_only=read_only, role=role, hint=hint, widget=widget))


backing('portal-experience', 'portal_experience_settings', 'Portal experience', [
    ('recommendations_enabled', 'bool', 'Best-for-you recommendations', '', True), ('compare_enabled', 'bool', 'Side-by-side comparison', '', True),
    ('filters_enabled', 'bool', 'Search + filters', '', True), ('unit_pricing_enabled', 'bool', 'Price per hour / GB / Mbps', '', True),
    ('countdown_enabled', 'bool', 'Promo countdowns', '', True), ('stock_enabled', 'bool', 'Limited-stock indicator', '', True),
    ('greeting_enabled', 'bool', 'Welcome-back greeting', '', True), ('faq_enabled', 'bool', 'Package FAQs', '', True),
    ('previews_enabled', 'bool', 'Speed previews', '', False), ('social_proof_enabled', 'bool', '"Bought today" counts', '', True),
    ('product_analytics_enabled', 'bool', 'Anonymous usage beacons', 'Feature and event names only (no names, phones or MACs) so you can see which portal tools get used; off = nothing is sent', True),
    ('compatibility_enabled', 'bool', 'Router compatibility check', '', True), ('method_status_enabled', 'bool', 'Live method status dots', '', True),
    ('recommended_method', 'txt', 'Recommended method code', 'e.g. snapcashpay or paystack; blank = auto', False, 40),
    ('method_memory_enabled', 'bool', 'Remember the last method', '', True), ('success_animation_enabled', 'bool', 'Success animation', '', True),
    ('progress_enabled', 'bool', 'Connection progress steps', '', True), ('usage_meter_enabled', 'bool', 'Data usage meter', '', True),
    ('share_receipt_enabled', 'bool', 'Share receipt', '', True), ('device_management_enabled', 'bool', 'Device management', '', True),
    ('session_pause_enabled', 'bool', 'Pause session', '', False), ('max_pauses_per_day', 'num', 'Max pauses per number per day', '', 0),
    ('renewal_reminder_enabled', 'bool', 'Renewal reminder banner', '', True), ('renewal_reminder_minutes', 'num', 'Reminder minutes before expiry', '', 1),
    ('grace_offer_enabled', 'bool', 'Grace-period offer', '', False), ('grace_minutes_free', 'num', 'Free bonus minutes', '', 0),
    ('grace_window_minutes', 'num', 'Window after expiry (minutes)', '', 0), ('a11y_controls_enabled', 'bool', 'Text size / contrast controls', '', True),
    ('offline_page_enabled', 'bool', 'Offline error page', '', True), ('troubleshooting_enabled', 'bool', 'Troubleshooting wizard', '', True),
    ('chat_widget_enabled', 'bool', 'Live chat widget', '', False), ('chat_widget_url', 'txt', 'Chat widget URL', 'Script URL from your chat provider', False, 300),
    ('splash_enabled', 'bool', 'Splash intro', '', False), ('splash_html', 'area', 'Splash content', 'Text and an image URL; scripts are stripped', ''),
    ('splash_seconds', 'num', 'Splash seconds', '', 3), ('nfc_promo_enabled', 'bool', 'NFC promo (Android)', '', False),
    ('nfc_promo_text', 'txt', 'NFC welcome offer text', '', False, 160), ('family_plan_enabled', 'bool', 'Family / group plan', '', False),
    ('rollover_enabled', 'bool', 'Data rollover', '', False), ('usage_insights_enabled', 'bool', 'Usage insights', '', True),
    ('offers_enabled', 'bool', 'Personalized offers', '', True), ('gifting_enabled', 'bool', 'Gift a package', '', True),
    ('scheduled_purchases_enabled', 'bool', 'Scheduled purchases', '', False), ('upgrades_enabled', 'bool', 'Mid-session upgrades', '', False),
    ('multi_currency_enabled', 'bool', 'Multi-currency display', '', False), ('skeleton_enabled', 'bool', 'Skeleton loaders', '', True),
    ('timeout_fallback_enabled', 'bool', 'STK timeout fallback buttons', '', True), ('loyalty_enabled', 'bool', 'Loyalty points on the portal', '', False),
    ('data_alert_percent', 'num', 'Data alert at % of cap', '', 80), ('time_alert_minutes', 'num', 'Time alert minutes before expiry', '', 5),
    ('languages', 'txt', 'Portal languages', 'Comma-separated codes offered in the portal selector, e.g. en, sw', False, 120),
    ('feedback_widget_enabled', 'bool', 'Connection feedback widget', 'One-tap "How was your connection?" after a session', True)],
    {'recommendations_enabled': 'Recommendations', 'compare_enabled': 'Compare', 'filters_enabled': 'Filters', 'session_pause_enabled': 'Pause', 'grace_offer_enabled': 'Grace offer', 'languages': 'Languages', 'updated_at': 'Updated'},
    search=['recommended_method', 'chat_widget_url', 'languages'], toggle='recommendations_enabled', unique=[['reseller_id']])


# -------------------------------------------------------------------------------------------- generic action forms
# A page may carry a hand-written endpoint behind a generated form: `action(key, ...)` describes the form, the
# feature references it with widget=key, console-ext.js renders it and posts JSON to the endpoint.
ACTIONS: dict[str, dict] = {}


def action(key: str, title: str, endpoint: str, fields: str, method: str = 'POST', hint: str = '', confirm: str = '') -> None:
    """fields: 'name:type:label[:options]' items separated by ';'.  type = text|textarea|number|select|date|datetime|checkbox;
    select options are 'value=Label|value2=Label2'."""
    ACTIONS[key] = dict(key=key, title=title, endpoint=endpoint, method=method, fields=fields, hint=hint, confirm=confirm)
