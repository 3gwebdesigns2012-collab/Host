#!/usr/bin/env python3
"""Generates the public service detail pages (resources/views/pages/services/*.blade.php).
Content is informed by competitor research (hotspots.co.ke, jasiyo.com, vunaflow.co.ke, netily.co.ke, centipid)."""
import os

HEAD = '''<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>__TITLE__ — NetConnect ISP</title>
  <meta name="description" content="__DESC__">
  <link rel="stylesheet" href="/assets/experience.css">
  <link rel="stylesheet" href="/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => '__ACTIVE__'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb])
'''
FOOT = '''  </main>
  @include('partials.site-footer')
</body>
</html>
'''


def php(v):
    if isinstance(v, dict):
        return "[" + ", ".join(f"'{k}' => {php(x)}" for k, x in v.items()) + "]"
    if isinstance(v, list):
        return "[" + ", ".join(php(x) for x in v) + "]"
    if isinstance(v, bool):
        return "true" if v else "false"
    if isinstance(v, int):
        return str(v)
    return "'" + str(v).replace("\\", "\\\\").replace("'", "\\'") + "'"


def sec(partial, **kw):
    return f"    @include('pages.sections.{partial}', [" + ", ".join(f"'{k}' => {php(v)}" for k, v in kw.items()) + "])\n"


pages = {}

pages['services/internet-access'] = dict(title='Internet Access', desc='Home and business internet access sold as monthly PPPoE or hotspot plans with automatic billing.', active='services', body=(
    sec('feature-grid', cards=[
        dict(icon='⌂', title='Home broadband', body='Monthly plans with a fixed speed and a fair usage policy. Renewal reminders go out by SMS and WhatsApp before expiry.', bullets=['5 / 10 / 20 / 50 Mbps tiers', 'PPPoE username and password', 'Auto-reconnect on payment'], href='/packages/home'),
        dict(icon='▥', title='Business broadband', body='Prioritised bandwidth, static IP options and consolidated invoicing for offices, shops and estates.', bullets=['Static IP allocations', 'Priority support queue', 'Multi-site billing'], href='/packages/business', variant='highlight'),
        dict(icon='⌁', title='Prepaid WLAN', body='Voucher-based access for estates, hostels and shared lines — no monthly commitment.', bullets=['Hourly to monthly vouchers', 'Speed and data caps', 'Printed scratch cards'], href='/packages/hotspot'),
    ], cols=3, heading='Ways to connect', sub='Choose the model that matches your customers — or run all three on the same routers.') +
    sec('steps', steps=[['Pick a plan', 'Choose speed, validity and price — monthly for PPPoE, prepaid for hotspot.'], ['Pay with M-Pesa', 'STK Push to the customer phone, Paybill or Till. Money settles to your own account.'], ['Router activates the user', 'MikroTik creates the hotspot user or PPPoE secret with the right profile and limits.'], ['Stay online while paid', 'Renewal reminders, grace periods and automatic disconnection on expiry.']], cols=4, heading='How access is sold and renewed', sub='From payment to connection with no manual work.') +
    sec('faq', faqs=[['Does the customer need a router?', 'For hotspot, any Wi-Fi device works. For PPPoE the customer needs a router or an ONT; our team helps with configuration.'], ['What happens when a plan expires?', 'The user is disconnected automatically. A reminder is sent before expiry and the line reconnects as soon as payment is confirmed.'], ['Can I offer a free trial bundle?', 'Yes — define a free package with a short validity and a data cap so new users can test the network.']], heading='Internet access questions')
))

pages['services/online-billing'] = dict(title='Online Billing', desc='Secure online billing with M-Pesa STK Push, Paybill and Till reconciliation, cards and bank transfers.', active='services', body=(
    sec('feature-grid', cards=[
        dict(icon='₣', title='M-Pesa STK Push', body='The customer enters their phone number on the portal and confirms the Safaricom prompt. No till-number tickets, no manual matching.', bullets=['Instant activation on confirmation', 'Daraja callback handling and retries', 'Receipt by SMS']),
        dict(icon='▣', title='Paybill and Till', body='Customers who prefer Paybill or Buy Goods can pay with their account number as reference; the payment is matched automatically.', bullets=['Statement reconciliation', 'Account-number matching', 'Shortfall and overpayment handling']),
        dict(icon='▤', title='Cards and bank', body='Card payments and bank transfers for business customers who need invoices and purchase orders.', bullets=['Invoices and credit notes', 'Bank transfer references', 'Tax-ready exports']),
    ], cols=3, heading='Payment methods', sub='Settlement goes to your own Paybill, Till or bank account — the platform never holds customer money.') +
    sec('info-list', info=[['Instant activation', 'Access is granted the moment the verified callback arrives — typically under ten seconds.', True], ['Automatic disconnection', 'Sessions end exactly when the paid period expires, with grace periods you control.', True], ['Receipts your customers keep', 'Every payment gets a printable receipt and an SMS confirmation.', True], ['Failed-payment recovery', 'Timed-out or cancelled STK prompts can be retried from the portal without starting over.', True]], infoHeading='What you get', infoEyebrow='BILLING AUTOMATION') +
    sec('faq', faqs=[['How long does an M-Pesa payment take to activate?', 'Usually a few seconds after the customer enters their PIN. If the callback is delayed the portal keeps polling and activates automatically.'], ['Can customers pay in advance?', 'Yes — paying before expiry extends the paid period instead of restarting it.'], ['Do you support Paybill for business customers?', 'Yes. Business accounts can be invoiced monthly and pay via Paybill, Till or bank transfer.']], heading='Billing questions')
))

pages['services/customer-portal'] = dict(title='Customer Portal', desc='Self-service portal for your customers: bundles, receipts, usage, support tickets and profile.', active='services', body=(
    sec('feature-grid', cards=[
        dict(icon='₣', title='Pay and renew', body='Customers buy or extend a bundle from their phone — no need to visit the shop or call support.', bullets=['M-Pesa STK Push', 'Voucher redemption', 'Plan upgrades'], href='/client/dashboard'),
        dict(icon='▧', title='Receipts and history', body='Every payment is listed with reference, amount, method and time. Download as PDF or CSV.', bullets=['Printable receipts', 'CSV export', 'Date filters']),
        dict(icon='♧', title='Support tickets', body='Open a ticket from the portal, track its status and read replies. Tickets are routed to the reseller inbox.', bullets=['Billing, connection, installation topics', 'Status tracking', 'Response history']),
        dict(icon='▥', title='Usage and session', body='See the active session, data used and the exact expiry time.', bullets=['Live bytes in / out', 'Expiry countdown', 'Connected router']),
        dict(icon='♙', title='Profile and privacy', body='Update name and email, export personal data or request erasure in line with the Data Protection Act 2019.', bullets=['Data export (JSON)', 'Account erasure', 'Contact preferences']),
        dict(icon='◉', title='Works on any device', body='Mobile-first pages that load fast on low-end Android phones and poor connections.', bullets=['No app to install', 'Lightweight pages', 'Session resume']),
    ], cols=3, heading='Everything a customer needs, self-service', sub='Fewer calls to your office, faster renewals, happier customers.') +
    sec('cta-cards', ctas=[['Already a customer?', 'Sign in to buy a bundle, view receipts or open a ticket.', 'Open the portal', '/client/dashboard'], ['Have a voucher?', 'Redeem a code from your shop or agent.', 'Redeem a voucher', '/client/dashboard'], ['Need help?', 'Our support guides cover common questions.', 'Visit support', '/support']])
))

pages['services/network-monitoring'] = dict(title='Network Monitoring', desc='Live router health, sessions, bandwidth usage and Fair Usage Policy controls for MikroTik networks.', active='services', body=(
    sec('feature-grid', cards=[
        dict(icon='⌁', title='Router health', body='Every MikroTik checks in over its heartbeat. See online / offline, uptime, model and active users per router.', bullets=['Online / offline alerts', 'Per-router active count', 'Firmware and telemetry']),
        dict(icon='▥', title='Live sessions', body='Who is online now, what they paid, how much bandwidth they are using — disconnect any device in one click.', bullets=['Real-time bytes in / out', 'Session duration', 'Force disconnect']),
        dict(icon='ϟ', title='Fair Usage Policy', body='Set data caps on unlimited plans and throttle heavy users instead of cutting them off.', bullets=['Per-package caps', 'Throttle profile on MikroTik', 'Protects bandwidth for all']),
        dict(icon='▤', title='Usage reports', body='Daily, weekly and monthly usage per router and per customer, top downloaders and busiest hours.', bullets=['CSV export', 'Revenue per router', 'Best-selling packages']),
    ], cols=4, heading='Know exactly what your network is doing', sub='Monitoring is included with every router you register.') +
    sec('info-list', info=[['Heartbeat every minute', 'Routers report status, uptime and active sessions; missed check-ins raise an alert.', True], ['Disconnection insights', 'Know why a session ended — timeout, data cap, expiry or admin action.', True], ['Multi-router sync', 'Push customer and profile changes to one router or all routers at once.', True], ['Works behind CGNAT and Starlink', 'No static IP or port forwarding required — if the router can browse, it can be managed.', True]], infoHeading='Operational controls', infoEyebrow='NETWORK MANAGEMENT')
))

pages['services/technical-support'] = dict(title='Technical Support', desc='Setup help for MikroTik RouterOS v6 and v7, hotspot, PPPoE, RADIUS and payment callbacks.', active='support', body=(
    sec('feature-grid', cards=[
        dict(icon='♧', title='Ticket system', body='Open tickets from the portal or dashboard, assign them to technicians and track priority and SLA.', bullets=['Billing / connection / installation topics', 'Technician assignment', 'Customer notifications'], href='/support'),
        dict(icon='⌁', title='Router setup guides', body='Step-by-step guides for RouterOS v6 and v7: hotspot profiles, walled garden, PPPoE secrets and RADIUS.', bullets=['Copy-paste terminal scripts', 'MikroTik hAP, hEX, CCR', 'UniFi, TP-Link and OpenWrt']),
        dict(icon='₣', title='Payment troubleshooting', body='Reconciliation tools for stuck or duplicate M-Pesa payments, webhook retries and Till statement matching.', bullets=['Pending payment search', 'Webhook inbox and retries', 'CSV reconciliation export']),
        dict(icon='✉', title='Notifications', body='SMS and WhatsApp delivery logs with per-message status so you can prove a reminder was sent.', bullets=["Africa's Talking and Vertext", 'Delivery receipts', 'Bulk campaigns']),
    ], cols=4, heading='Help when you need it', sub='Support is built into the product — not an add-on.') +
    sec('faq', faqs=[['Which MikroTik routers are supported?', 'Any router running RouterOS v6 or v7 with the API enabled: hAP, hEX, hEX S, RB5009, CCR and friends.'], ['Do you support RADIUS?', 'Yes. Hotspot and PPPoE can authenticate against the built-in RADIUS-compatible endpoints with accounting.'], ['How fast is support?', 'Resellers on paid plans get a same-business-day response on tickets; WhatsApp support is available for urgent outages.'], ['Can you set up my router for me?', 'Yes — a one-time installation service is available. Contact us with your router model and location.']], heading='Support questions')
))

pages['services/business-solutions'] = dict(title='Business Solutions', desc='Multi-site connectivity for estates, hotels, campuses, offices and events with consolidated billing and team roles.', active='services', body=(
    sec('feature-grid', cards=[
        dict(icon='▦', title='Multi-site networks', body='Group routers into sales points (estate, mall, campus) and report revenue per site.', bullets=['Sales points per location', 'Per-site packages and pricing', 'Consolidated invoicing'], href='/packages/business'),
        dict(icon='♙', title='Team access', body='Owners, managers, agents and viewers — each with the right permissions for your operation.', bullets=['Role-based access', 'Agent cash collections', 'Audit trail of every action']),
        dict(icon='⌁', title='Hospitality and venues', body='Hotspot for hotels, restaurants, matatu stages and events with branded portals and vouchers.', bullets=['Room-number or table plans', 'Time-limited event bundles', 'Adverts on the portal'], href='/services/wifi-hotspots'),
        dict(icon='▤', title='Reports and tax', body='Revenue, collections and usage reports that are ready for your accountant and KRA.', bullets=['Daily and period reports', 'Payment-method breakdown', 'CSV and PDF exports']),
    ], cols=4, heading='Built for growing operators', sub='From one router to a city-wide network on the same platform.') +
    sec('steps', steps=[['Plan the sites', 'List your locations, expected users and backhaul (fibre, wireless or Starlink).'], ['Deploy routers', 'Register each MikroTik and assign it to a sales point.'], ['Set prices per site', 'Different estates and venues can have different bundles.'], ['Monitor and grow', 'Watch revenue per site, add routers and agents as you expand.']], cols=4, heading='Rolling out a multi-site network')
))

pages['services/wifi-hotspots'] = dict(title='Wi-Fi Hotspots', desc='Branded captive portals, hourly to monthly bundles, M-Pesa STK Push and vouchers for public Wi-Fi.', active='services', body=(
    sec('feature-grid', cards=[
        dict(icon='⌁', title='Branded captive portal', body='Pick from 50+ portal templates and make it yours — business name, logo, phone, email, colours and adverts.', bullets=['Mobile-first templates', 'Live preview', 'Per-sales-point branding'], href='/features#templates', variant='highlight'),
        dict(icon='₣', title='M-Pesa STK Push', body='The customer picks a bundle, enters their number and confirms the prompt. Access starts the moment payment is confirmed.', bullets=['No till-number support tickets', 'Instant activation', 'Receipt by SMS']),
        dict(icon='▧', title='Vouchers', body='Generate codes in bulk, print scratch cards for the counter, or let SMS deliver them after payment.', bullets=['Batch generation and printing', 'Used / unused tracking', 'Agent cash sales']),
        dict(icon='▥', title='Bundles that match your market', body='20 minutes, 1 hour, 3 hours, daily, 3 days, weekly, 2 weeks, monthly — each with its own speed and data cap.', bullets=['Speed tiers per bundle', 'Unlimited with FUP', 'Free trial bundle']),
        dict(icon='⌂', title='Hotspot trials', body='Give new devices a few free minutes so they can experience the speed before paying.', bullets=['Per-device trial limits', 'One trial per MAC', 'Converts to paying users']),
        dict(icon='⌁', title='Roaming', body='Customers connect to any of your routers while their package is active — one account across the estate or town.', bullets=['Cross-router sessions', 'No duplicate records', 'Central billing']),
    ], cols=3, heading='Everything a public Wi-Fi business needs', sub='Markets, estates, hotels, campuses, matatu stages, salons and events.') +
    sec('steps', steps=[['Customer connects to Wi-Fi', 'The router redirects to your branded portal.'], ['Chooses a bundle', 'Bundles with price, speed and validity are shown with your logo and colours.'], ['Pays with M-Pesa', 'STK Push to the phone, or a voucher code from the shop.'], ['Online instantly', 'The router grants access; the portal shows the expiry time.']], cols=4, heading='The customer journey', sub='Four steps, under a minute.') +
    sec('faq', faqs=[['Where does the money go?', 'Straight to your own M-Pesa Paybill, Till or bank account. The platform never holds customer funds.'], ['Can I sell vouchers offline?', 'Yes. Generate and print codes in bulk; each code activates a session with the duration and data cap you set.'], ['Does it work without a public IP?', 'Yes. Routers check in over an outbound heartbeat, so CGNAT, 4G and Starlink backhaul all work.'], ['Can I show adverts on the portal?', 'Yes — templates include an advert slot you can use for your own promotions or paid placements.']], heading='Hotspot questions')
))

pages['services/fiber-internet'] = dict(title='Fiber Internet', desc='Fixed broadband where available — check coverage by location and get connected.', active='services', body=(
    sec('feature-grid', cards=[
        dict(icon='ϟ', title='Home fiber', body='Symmetric speeds for streaming, learning and work from home.', bullets=['Monthly plans', 'Fair usage policy', 'Wi-Fi router included or BYO'], href='/packages/home'),
        dict(icon='▥', title='Business fiber', body='Dedicated bandwidth, static IP and SLA-backed support.', bullets=['Static IP options', 'Priority support', 'Monthly invoicing'], href='/packages/business'),
        dict(icon='⌖', title='Coverage check', body='Availability depends on your estate or building. Tell us your location and we will confirm within one business day.', bullets=['Estate and building lookup', 'Site survey if needed', 'Installation booking'], href='/contact'),
    ], cols=3, heading='Fiber plans', sub='Fiber is sold as a monthly subscription with automatic billing.') +
    sec('prose', prose=dict(eyebrow='AVAILABILITY', heading='How to check coverage', html='<p class="lead">Fiber reach grows every month. The fastest way to know whether your building is covered is to send us your location.</p><ol><li>Open the <a href="/contact">contact form</a> and choose “Home internet” or “Business internet”.</li><li>Tell us your estate or building name and the number of users.</li><li>We reply with available speeds, pricing and the earliest installation date.</li></ol><p>Already covered? You can <a href="/register">create an account</a> and manage the service online.</p>'))
))

root = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'resources', 'views', 'pages')
for path, d in pages.items():
    full = os.path.join(root, path + '.blade.php')
    os.makedirs(os.path.dirname(full), exist_ok=True)
    with open(full, 'w', encoding='utf-8') as fh:
        fh.write(HEAD.replace('__TITLE__', d['title']).replace('__DESC__', d['desc']).replace('__ACTIVE__', d['active']) + d['body'] + FOOT)
print(len(pages), 'service pages written to', root)
