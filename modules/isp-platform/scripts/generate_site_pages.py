#!/usr/bin/env python3
"""Generates package detail pages, pricing, features, billing, support, about and contact pages."""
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
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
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

pages['packages/home'] = dict(title='Home internet packages', desc='Monthly home broadband plans with fixed speeds, fair usage and M-Pesa billing.', active='packages', body=(
    sec('pricing-table', pricing=dict(eyebrow='HOME PLANS', heading='Home internet plans', sub='Indicative monthly prices in KES. Speeds and availability depend on your area.', columns=['Plan', 'Speed', 'Price / month', 'Data', 'Best for'], rows=[
        ['Starter', '5 Mbps', 'KES 2,500', 'Unlimited with FUP', 'Browsing, WhatsApp, SD streaming'],
        ['Family', '10 Mbps', 'KES 3,500', 'Unlimited with FUP', 'HD streaming, online learning'],
        ['Stream', '20 Mbps', 'KES 4,500', 'Unlimited with FUP', 'Multiple devices, work from home'],
        ['Power', '50 Mbps', 'KES 6,500', 'Unlimited with FUP', '4K streaming, gaming, smart home'],
    ])) +
    sec('feature-grid', cards=[
        dict(icon='₣', title='Pay monthly by M-Pesa', body='STK Push reminder a few days before expiry; the line reconnects as soon as payment lands.'),
        dict(icon='✉', title='Reminders by SMS and WhatsApp', body='Never lose a customer to a forgotten due date. Reminders go out before expiry and again during the grace period.'),
        dict(icon='▥', title='Fair usage policy', body='Heavy users are throttled rather than cut off, so everyone keeps a usable connection.'),
        dict(icon='⌂', title='Wi-Fi router included', body='Or bring your own. Our team configures PPPoE and Wi-Fi during installation.'),
    ], cols=4, heading='Included with every home plan') +
    sec('steps', steps=[['Check coverage', 'Send us your estate or building name.'], ['Choose a plan', 'Pick the speed that fits your household.'], ['Installation', 'We install the router and configure the connection.'], ['Pay and stay online', 'Monthly M-Pesa billing with reminders.']], cols=4, heading='Getting connected') +
    sec('cta-cards', ctas=[['Check availability', 'Tell us your location and we will confirm coverage.', 'Contact us', '/contact'], ['Need more speed?', 'Business plans offer priority bandwidth and static IP.', 'See business plans', '/packages/business'], ['Share a line?', 'Prepaid hotspot vouchers for estates and hostels.', 'See hotspot bundles', '/packages/hotspot']])
))

pages['packages/business'] = dict(title='Business internet packages', desc='Priority bandwidth, static IP and monthly invoicing for offices, shops and estates.', active='packages', body=(
    sec('pricing-table', pricing=dict(eyebrow='BUSINESS PLANS', heading='Business internet plans', sub='Indicative monthly prices in KES. Multi-site and custom bandwidth available on request.', columns=['Plan', 'Speed', 'Price / month', 'Static IP', 'Support'], rows=[
        ['Shop', '10 Mbps', 'KES 5,000', 'Optional', 'Standard'],
        ['Office', '20 Mbps', 'KES 8,500', '1 included', 'Priority'],
        ['Office Pro', '50 Mbps', 'KES 15,000', '1 included', 'Priority'],
        ['Enterprise', '100 Mbps+', 'On request', 'Multiple', 'Dedicated engineer'],
    ])) +
    sec('feature-grid', cards=[
        dict(icon='▦', title='Consolidated invoicing', body='One invoice per month per site — or one for all sites. Purchase-order references supported.'),
        dict(icon='⌁', title='Priority bandwidth', body='Business traffic is prioritised on the network during busy hours.'),
        dict(icon='♙', title='Team access', body='Give your accountant and IT staff their own logins with limited permissions.'),
        dict(icon='♧', title='Priority support', body='Queue-jumping tickets and WhatsApp escalation for outages.'),
    ], cols=4, heading='Built for how businesses buy') +
    sec('prose', prose=dict(eyebrow='MULTI-SITE', heading='Estates, malls and campuses', html='<p class="lead">Running more than one site? Each location becomes a sales point with its own packages, routers and revenue report.</p><ul><li>Per-site pricing and bundles</li><li>Agents and cash collections per site</li><li>One dashboard for every router</li><li>Rolled-up revenue and tax reports</li></ul><p>Talk to us about <a href="/contact">multi-site deployment</a> or start with <a href="/register">a reseller account</a>.</p>'))
))

pages['packages/hotspot'] = dict(title='Hotspot Wi-Fi bundles', desc='Prepaid Wi-Fi bundles from 20 minutes to a month with branded captive portal and M-Pesa STK Push.', active='packages', body=(
    sec('pricing-table', pricing=dict(eyebrow='HOTSPOT BUNDLES', heading='Typical hotspot bundles', sub='Prices operators commonly charge in KES. You set your own bundles, speeds and caps per sales point.', columns=['Bundle', 'Validity', 'Speed', 'Data', 'Price'], rows=[
        ['Free trial', '20 min', '3 Mbps', '200 MB', 'Free'],
        ['1 hour', '60 min', '5 Mbps', '500 MB', 'KES 10'],
        ['3 hours', '3 hrs', '8 Mbps', '2 GB', 'KES 20'],
        ['Daily', '24 hrs', '10 Mbps', 'Unlimited (FUP)', 'KES 50'],
        ['3 days', '72 hrs', '10 Mbps', 'Unlimited (FUP)', 'KES 120'],
        ['Weekly', '7 days', '12 Mbps', 'Unlimited (FUP)', 'KES 250'],
        ['2 weeks', '14 days', '15 Mbps', 'Unlimited (FUP)', 'KES 450'],
        ['Monthly', '30 days', '20 Mbps', 'Unlimited (FUP)', 'KES 800'],
    ])) +
    sec('feature-grid', cards=[
        dict(icon='◉', title='Branded captive portal', body='Choose from 50+ templates and add your name, logo, phone, email and colours.', href='/features#templates', variant='highlight'),
        dict(icon='₣', title='M-Pesa STK Push', body='Customer pays from the portal and is online in seconds. Funds settle to your own Till or Paybill.'),
        dict(icon='▧', title='Vouchers', body='Bulk-generate and print scratch cards for counter sales, or deliver codes by SMS.'),
    ], cols=3, heading='How hotspot bundles are sold') +
    sec('faq', faqs=[['Who sets the prices?', 'You do. Each sales point can have its own bundles with its own speed, validity, data cap and price.'], ['Can I limit speed per bundle?', 'Yes — the bundle speed becomes the MikroTik rate limit for the session.'], ['What is a fair usage policy?', 'Unlimited bundles can carry a data threshold after which the speed is reduced instead of the session ending.'], ['Can customers roam between my routers?', 'Yes. An active bundle works on any router in the same sales point or network.']], heading='Hotspot bundle questions')
))

pages['pricing'] = dict(title='Pricing', desc='Transparent platform pricing for hotspot and WLAN operators: per router, per subscriber or revenue share.', active='packages', body=(
    sec('pricing-table', pricing=dict(eyebrow='PLATFORM PRICING', heading='NetBill platform plans', sub='Pricing for resellers using the NetBill billing platform. Customer bundles are priced by you.', columns=['Plan', 'Price', 'Routers', 'Hotspot revenue share', 'PPPoE customers', 'Support'], rows=[
        ['Trial', 'Free for 14 days', '1', '0%', 'Up to 10', 'Email'],
        ['Starter', 'KES 500 / month', '1', '0%', 'Up to 50', 'Email + tickets'],
        ['Growth', 'KES 1,500 / month', 'Up to 5', '0%', 'Up to 300', 'Priority tickets'],
        ['Scale', 'KES 3,500 / month', 'Up to 15', '0%', 'Unlimited', 'Priority + WhatsApp'],
        ['Enterprise', 'On request', 'Unlimited', '0%', 'Unlimited', 'Dedicated engineer'],
    ], featured_col=3)) +
    sec('feature-grid', cards=[
        dict(icon='⌁', title='Per-router pricing', body='A flat monthly fee per MikroTik you register — predictable, and more routers cost less each.', variant='highlight'),
        dict(icon='♙', title='Per-subscriber pricing', body='Alternatively, pay a small fee per active PPPoE customer per month with a minimum commitment.'),
        dict(icon='₣', title='0% of hotspot sales', body='Your hotspot revenue is yours. We never take a percentage of what your customers pay.'),
    ], cols=3, heading='Three ways to pay — pick the one that fits') +
    sec('info-list', info=[['Money settles to your account', 'M-Pesa payments go straight to your Paybill, Till or bank. No float, no settlement delays.', True], ['No hidden charges', 'Setup, branded captive portals, vouchers, SMS logs and reports are included.', True],['SMS at cost', 'SMS is billed at your provider’s rate (Africa’s Talking or Vertext) — we add no markup.', True], ['Optional installation', 'Prefer not to touch the router? A one-time installation service is available.', True]], infoHeading='What is and is not included', infoEyebrow='TRANSPARENCY') +
    sec('cta-cards', ctas=[['Start free for 14 days', 'Full platform, one router, no card required.', 'Create account', '/register'], ['Need more routers?', 'Growth and Scale plans cover multi-site networks.', 'Talk to us', '/contact'], ['Compare features', 'Every module side by side.', 'See features', '/features']])
))

pages['features'] = dict(title='Platform features', desc='M-Pesa STK Push, Paybill and Till reconciliation, MikroTik v6/v7 automation, branded captive portals, vouchers, SMS and WhatsApp.', active='services', body=(
    sec('feature-grid', cards=[
        dict(icon='₣', title='M-Pesa STK Push', body='Customer enters their number, confirms the Safaricom prompt, and is online in seconds. Daraja callbacks, retries and reconciliation handled.', bullets=['Instant activation', 'Receipt by SMS', 'Failed-payment recovery']),
        dict(icon='▣', title='Paybill and Till', body='Match Paybill and Buy Goods payments by account number or phone. Shortfalls and overpayments are tracked.', bullets=['Statement reconciliation', 'Reference matching', 'Business invoicing']),
        dict(icon='⌁', title='MikroTik RouterOS v6 / v7', body='Register any MikroTik, create hotspot users and PPPoE secrets with the right profile, rate limit and uptime.', bullets=['Hotspot and PPPoE', 'Walled garden and profiles', 'Works behind CGNAT and Starlink']),
        dict(icon='◉', title='Branded captive portal', body='50+ templates the reseller picks and customises — name, logo, phone, email, colours and adverts.', bullets=['Live preview', 'Per-sales-point branding', 'Mobile-first'], variant='highlight'),
        dict(icon='▧', title='Vouchers', body='Bulk-generate, print and track voucher codes for counter and agent sales.', bullets=['Batch generation', 'Print-ready cards', 'Used / unused inventory']),
        dict(icon='✉', title='SMS and WhatsApp', body='Payment confirmations, expiry reminders, suspension alerts and bulk campaigns.', bullets=["Africa's Talking and Vertext", 'WhatsApp gateway', 'Delivery logs']),
        dict(icon='▥', title='Fair Usage Policy', body='Data caps on unlimited bundles with automatic throttling instead of disconnection.', bullets=['Per-package caps', 'Throttle profiles', 'Top downloader reports']),
        dict(icon='⌁', title='Roaming and multi-router', body='Active customers connect to any of your routers. Sync profiles to one or all routers.', bullets=['Cross-router sessions', 'Bulk transfer', 'Router monitoring']),
        dict(icon='▤', title='Reports and tax', body='Daily and period revenue, usage per router, best-selling bundles and CSV exports.', bullets=['Revenue per router', 'Payment-method breakdown', 'Accountant-ready CSV']),
    ], cols=3, heading='Everything in one platform', sub='Stop paying for separate billing, SMS, monitoring and support tools.') +
    '<section class="section-wrap content-section" id="templates"><div class="section-heading"><p class="eyebrow">CAPTIVE PORTAL</p><h2>50+ hotspot templates</h2><p>Pick a template, then customise the business name, phone, email, logo and colours — no coding required.</p></div><div class="feature-grid cols-4">' +
    ''.join(f"<article class=\"feature-card\"><div class=\"feature-icon\">{icon}</div><h3>{name}</h3><p>{desc}</p></article>" for icon, name, desc in [
        ('▣', 'Corporate', 'Clean cards and tables for estates and offices.'), ('⌁', 'Nightlife', 'Dark backgrounds with bright accents for bars and venues.'), ('ϟ', 'Neon', 'High-contrast gradients for youth markets and campuses.'), ('◉', 'Minimal', 'One column, big buttons, fastest on low-end phones.'), ('▤', 'Split', 'Image on one side, packages on the other.'), ('♧', 'Playful', 'Rounded shapes and soft colours for salons and cafés.'), ('▧', 'Classic', 'Traditional hotspot layout with voucher box.'), ('✉', 'Advert', 'Large advert slot above the bundle list.'), ('⌂', 'Estate', 'Resident-focused copy with support contacts.'), ('▥', 'Hotel', 'Room-number style login and concierge details.'), ('◎', 'Event', 'Time-limited bundles for concerts and conferences.'), ('♙', 'Market', 'Big prices, Kiswahili-friendly copy, voucher first.'),
    ]) + '</div><p class="small" style="text-align:center;color:#62718d;font-size:12px;margin-top:14px">…and 38 more layouts in the template library. Resellers choose and customise from the dashboard.</p></section>\n' +
    sec('faq', faqs=[['Which routers are supported?', 'MikroTik RouterOS v6 and v7 (hAP, hEX, hEX S, RB5009, CCR). UniFi, TP-Link Omada and OpenWrt can be registered for monitoring.'], ['Does the platform hold my money?', 'No. Payments settle directly to your own M-Pesa Paybill, Till or bank account.'], ['Can I customise the captive portal?', 'Yes — choose a template, then set your business name, phone, email, logo and colours per sales point.'], ['What about notifications?', 'SMS via Africa’s Talking or Vertext, plus WhatsApp for confirmations and reminders.']], heading='Feature questions')
))

pages['billing'] = dict(title='Billing and payments', desc='M-Pesa STK Push, Paybill and Till reconciliation, cards and bank — settled to your own account with instant activation.', active='billing', body=(
    sec('feature-grid', cards=[
        dict(icon='₣', title='M-Pesa STK Push', body='The customer enters their phone number on the portal and approves the prompt on their phone.', bullets=['Daraja integration', 'Callback retries', 'Instant activation']),
        dict(icon='▣', title='Paybill and Till', body='For customers who prefer to pay from their M-Pesa menu using your Paybill or Till number.', bullets=['Account-number matching', 'Statement reconciliation', 'Shortfall handling']),
        dict(icon='▤', title='Bank and card', body='Bank transfers and cards for business customers, with invoices and references.', bullets=['Invoice numbering', 'Bank references', 'Receipts']),
    ], cols=3, id='methods', heading='Payment methods', sub='Enable the methods you want per reseller; customers only see what is active.') +
    sec('steps', steps=[['Customer chooses a bundle', 'Price, validity and speed are shown on the portal.'], ['Payment is initiated', 'STK Push, Paybill reference, voucher or bank transfer.'], ['Payment is verified', 'Signed callbacks and reconciliation confirm the money.'], ['Access is granted', 'Router creates the session; expiry and disconnection are automatic.']], cols=4, heading='From payment to connection') +
    sec('info-list', info=[['Instant activation', 'Access is granted within seconds of a verified payment.', True], ['Automatic disconnection', 'Sessions end exactly at expiry, with grace periods you control.', True], ['Receipts and SMS', 'Every payment produces a printable receipt and an SMS confirmation.', True], ['Reconciliation export', 'Filter unresolved payments by provider, status and date, then export CSV.', True], ['Webhook inbox', 'Every payment callback is stored, signature-verified and retryable.', True], ['Never holds funds', 'Money settles to your own Paybill, Till or bank account.', True]], infoHeading='Billing guarantees', infoEyebrow='WHY IT MATTERS') +
    sec('cta-cards', ctas=[['Customer?', 'View receipts, pay and renew from the portal.', 'Open customer portal', '/client/dashboard'], ['Operator?', 'Enable M-Pesa, SnapCashPay and more from your dashboard.', 'Reseller sign in', '/login'], ['Questions?', 'We are happy to walk you through settlement options.', 'Contact us', '/contact']])
))

pages['support'] = dict(title='Support center', desc='Guides for hotspot users, broadband customers and resellers — plus answers to the questions we hear most.', active='support', body=(
    sec('feature-grid', cards=[
        dict(icon='⌁', title='Hotspot users', body='How to connect, buy a bundle, redeem a voucher and what to do if the STK prompt does not arrive.', href='#faq'),
        dict(icon='⌂', title='Broadband customers', body='Renewals, receipts, usage checks and moving house.', href='#faq'),
        dict(icon='▦', title='Resellers', body='Router setup for RouterOS v6/v7, payment credentials, templates and team roles.', href='/features'),
        dict(icon='♧', title='Open a ticket', body='Still stuck? Open a ticket from the portal and track the reply.', href='/client/dashboard'),
    ], cols=4, heading='How can we help?') +
    sec('faq', faqs=[
        ['How do I check availability in my area?', 'Contact our team with your location so we can confirm current service coverage and available packages.'],
        ['How can I pay for my service?', 'Available payment options are shown during checkout or in your account, depending on your provider and package.'],
        ['Can I view my usage and receipts?', 'Sign in to the customer portal to review available usage details and payment receipts.'],
        ['How do hotspot packages work?', 'Choose a package on the hotspot portal, complete payment using an enabled provider, and access is granted after payment confirmation.'],
        ['How do I contact support?', 'Use the contact information below or open a support request from the customer portal.'],
        ['I did not receive the M-Pesa prompt. What now?', 'Check that the number entered is your Safaricom line, then retry from the portal. If it still fails, pay via Paybill using your account number or buy a voucher.'],
        ['I paid but I am still offline.', 'Wait about thirty seconds — activation follows the payment confirmation. If you are still offline, open a ticket with the M-Pesa code and we will match it manually.'],
        ['How do I redeem a voucher?', 'Open the portal, choose “I have a voucher”, enter the code and your phone number. Access starts immediately.'],
        ['When will my bundle expire?', 'The portal shows the exact expiry time of your active session and sends an SMS reminder before it ends.'],
        ['Can I use my bundle on another of your routers?', 'Yes — an active bundle works on any router in the same network.'],
    ], heading='Frequently Asked Questions', id='faq', grid=True) +
    sec('cta-cards', ctas=[['Still need help?', 'Open a ticket and we will respond within one business day.', 'Open a ticket', '/client/dashboard'], ['Urgent outage?', 'Call or WhatsApp us — we answer Mon–Sat, 8am–8pm.', 'Contact us', '/contact']])
))

pages['about'] = dict(title='About us', desc='NetConnect ISP runs on NetBill Kenya — a hotspot and WLAN billing platform designed in Nairobi.', active='about', body=(
    sec('prose', prose=dict(eyebrow='WHO WE ARE', heading='Built around your connection', html='<p class="lead">NetConnect ISP provides broadband and hotspot services for homes, businesses and communities — powered by NetBill Kenya, a billing platform designed in Nairobi for Kenyan network operators.</p><p>We started with a simple observation: small ISPs and hotspot operators were losing hours every day to manual M-Pesa matching, router logins and spreadsheets. NetBill automates all of it, so operators can focus on growing their networks instead of chasing payments.</p><h3>What we believe</h3><ul><li><strong>Money goes to the operator.</strong> Payments settle to your own Paybill, Till or bank account. We never hold customer funds or take a cut of hotspot sales.</li><li><strong>Networks should run themselves.</strong> Activation on payment, disconnection on expiry, reminders before due dates.</li><li><strong>Branding matters.</strong> Your customers should see your name, logo and colours — not ours.</li><li><strong>Support is part of the product.</strong> Real people who understand MikroTik answer your tickets.</li></ul>')) +
    sec('feature-grid', cards=[
        dict(icon='⌁', title='Hotspot and WLAN focus', body='Hourly-to-monthly hotspot bundles and monthly PPPoE plans on the same routers and dashboard.'),
        dict(icon='₣', title='Kenya-first payments', body='M-Pesa STK Push, Paybill and Till reconciliation built in, with cards and bank for business customers.'),
        dict(icon='⌁', title='MikroTik native', body='RouterOS v6 and v7: hotspot users, PPPoE secrets, profiles, rate limits and walled gardens.'),
        dict(icon='✉', title='SMS and WhatsApp', body="Africa's Talking and Vertext for confirmations, reminders and campaigns."),
    ], cols=4, heading='What makes us different') +
    sec('cta-cards', ctas=[['See the platform', 'Every module explained in plain language.', 'Features', '/features'], ['See pricing', 'Flat per router, per subscriber or 0% of hotspot sales.', 'Pricing', '/pricing'], ['Say hello', 'We reply within one business day.', 'Contact us', '/contact']])
))

pages['contact'] = dict(title='Contact us', desc='Talk with our team about broadband, hotspot services or becoming a NetBill reseller.', active='contact', body=(
    "    @include('pages.sections.contact-form')\n" +
    sec('feature-grid', cards=[
        dict(icon='⌂', title='Home internet', body='Check coverage and book installation for your house or apartment.', href='/packages/home'),
        dict(icon='▥', title='Business internet', body='Priority bandwidth, static IP and consolidated invoicing.', href='/packages/business'),
        dict(icon='⌁', title='Hotspot for my venue', body='Branded portal, vouchers and M-Pesa for your customers.', href='/services/wifi-hotspots'),
        dict(icon='♙', title='Become a reseller', body='Run your own ISP or hotspot business on NetBill.', href='/register'),
    ], cols=4, heading='What are you looking for?')
))

root = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'resources', 'views', 'pages')
for path, d in pages.items():
    full = os.path.join(root, path + '.blade.php')
    os.makedirs(os.path.dirname(full), exist_ok=True)
    with open(full, 'w', encoding='utf-8') as fh:
        fh.write(HEAD.replace('__TITLE__', d['title']).replace('__DESC__', d['desc']).replace('__ACTIVE__', d['active']) + d['body'] + FOOT)
print(len(pages), 'pages written')
