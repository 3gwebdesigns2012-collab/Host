<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('About RemitOva') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'about'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    @include('pages.sections.prose', ['prose' => ['eyebrow' => 'WHO WE ARE', 'heading' => 'Built for operators, by people who ran networks', 'html' => '<p class="lead">'.e($site['brand']['legal_name'] ?: $site['brand']['name']).' builds internet billing software for Kenyan hotspot and WLAN operators — hostels, estates, hotels, cyber cafés, matatu Wi-Fi, SACCOs and small ISPs.</p><p>We started with a simple observation: operators were losing hours every day to manual M-Pesa matching, router logins and spreadsheets, and losing customers to bundles that ended without a way to renew. RemitOva automates all of it: the customer pays with M-Pesa, SnapCashPay, Airtel Money, card or voucher, the MikroTik lets them online, receipts go out by SMS and WhatsApp, and the operator sees the whole business in one dashboard.</p><h3>What we believe</h3><ul><li><strong>RemitOva bills internet, it does not sell it.</strong> You buy bandwidth upstream and sell it in bundles you price; we make sure every bundle is paid for.</li><li><strong>Money goes to the operator.</strong> Payments settle to your own Paybill, Till, SnapCashPay wallet or bank account. We never hold customer funds or take a share of your revenue.</li><li><strong>Networks should run themselves.</strong> Activation on payment, disconnection on expiry, reminders before due dates, and a portal that brings expired customers straight back to renew.</li><li><strong>Branding matters.</strong> Your customers see your name, logo and colours — never ours.</li><li><strong>Support is part of the product.</strong> Real people who understand MikroTik answer your tickets.</li></ul>']])
    @include('pages.sections.feature-grid', ['eyebrow' => 'WHAT MAKES US DIFFERENT', 'heading' => 'Kenya-first, operator-first', 'cols' => 4, 'cards' => [
        ['icon' => '⌁', 'title' => 'Hotspot and WLAN in one', 'body' => 'Hourly-to-monthly hotspot bundles and monthly PPPoE plans on the same routers and dashboard.'],
        ['icon' => '₣', 'title' => 'Kenya-first payments', 'body' => 'M-Pesa STK Push, Paybill and Till reconciliation, SnapCashPay, Airtel Money, cards and bank built in.'],
        ['icon' => '⌁', 'title' => 'MikroTik native', 'body' => 'RouterOS v6 and v7: hotspot users, PPPoE secrets, profiles, rate limits, walled gardens and portal redirects.'],
        ['icon' => '✉', 'title' => 'SMS and WhatsApp', 'body' => 'Africa\'s Talking and Vertext for receipts, reminders and campaigns, with eTIMS-ready invoices.'],
    ]])
    @include('pages.sections.steps', ['eyebrow' => 'OUR OPERATORS', 'heading' => 'Who runs on RemitOva', 'cols' => 5, 'steps' => [
        ['Hostels & estates', 'Bundle sales for residents with receipts by SMS.'],
        ['Hotels & venues', 'Hourly and daily Wi-Fi for guests, branded portal.'],
        ['Cyber cafés', 'Voucher sales at the counter and timed sessions.'],
        ['Matatu & PSV Wi-Fi', 'Short bundles tied to trips and agents.'],
        ['Small ISPs', 'Monthly PPPoE plans, RADIUS and invoices.'],
    ]])
    @include('pages.sections.cta-cards', ['ctas' => [['See the platform', 'Every module explained in plain language.', 'Features', '/features'], ['See billing packages', 'Flat monthly or annual pricing, no revenue share.', 'Packages', '/packages'], ['Say hello', 'We reply within one business day.', 'Contact us', '/contact']]])
  </main>
  @include('partials.site-footer')
</body></html>
