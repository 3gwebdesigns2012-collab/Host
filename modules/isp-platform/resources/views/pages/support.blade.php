<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#071b57"><title>{{ \App\Support\SiteContent::title('Support & FAQs') }}</title>
  @include('partials.seo-meta')

  <link rel="icon" type="image/svg+xml" href="{{ $site['brand']['logo_url'] }}">
  <link rel="stylesheet" href="/isp/assets/experience.css">
  <link rel="stylesheet" href="/isp/assets/pages.css">
</head>
<body>
  @include('partials.site-header', ['active' => 'support'])
  <main>
    @include('partials.page-hero', ['eyebrow' => $eyebrow, 'title' => $title, 'lead' => $lead, 'crumb' => $crumb, 'actions' => $actions ?? []])
    @include('pages.sections.feature-grid', ['cards' => [
        ['icon' => '⌁', 'title' => 'Hotspot customers', 'body' => 'How to connect, buy a bundle with M-Pesa, SnapCashPay or a voucher, and what to do if the STK prompt does not arrive.', 'href' => '#faq', 'label' => 'Customer questions'],
        ['icon' => '▦', 'title' => 'WLAN customers', 'body' => 'Renewals, receipts, usage checks, invoices and moving house.', 'href' => '#faq', 'label' => 'Customer questions'],
        ['icon' => '♟', 'title' => 'Operators', 'body' => 'Router setup for RouterOS v6/v7, payment credentials (Daraja, SnapCashPay, Paystack), templates, team roles and packages.', 'href' => '/features', 'label' => 'Platform features'],
        ['icon' => '♧', 'title' => 'Open a ticket', 'body' => 'Still stuck? Open a ticket from the portal and track the reply.', 'href' => '/client/dashboard', 'label' => 'Customer portal'],
    ], 'cols' => 4, 'heading' => 'How can we help?'])
    @include('pages.sections.steps', ['eyebrow' => 'OPERATOR ONBOARDING', 'heading' => 'Getting your network online', 'cols' => 5, 'steps' => [
        ['Create the account', 'Register as an operator; the 14-day Growth trial starts immediately.'],
        ['Add your router', 'Enter the MikroTik IP, API port, username and password; RemitOva tests the connection and prepares profiles.'],
        ['Connect payments', 'Daraja (STK, Paybill, Till), SnapCashPay, Airtel Money, Paystack, PayHero or Kopo Kopo credentials — only what you use.'],
        ['Brand the portal', 'Choose a template, upload your logo, set your phone and WhatsApp.'],
        ['Create bundles', 'Set prices in KES; the portal updates instantly and customers can buy.'],
    ]])
    @include('pages.sections.faq', ['faqs' => [
        ['What is RemitOva?', 'An internet billing platform for hotspot and WLAN operators. Customers pay for bundles on your portal with M-Pesa, SnapCashPay, Airtel Money, card or voucher, and your MikroTik grants access automatically.'],
        ['I did not receive the M-Pesa prompt. What now?', 'Check that the number entered is your Safaricom line, then retry from the portal. If it still fails, pay via Paybill using your account number, use SnapCashPay, or buy a voucher.'],
        ['I paid but I am still offline.', 'Wait about thirty seconds — activation follows the payment confirmation. If you are still offline, open a ticket with the M-Pesa or SnapCashPay code and the operator will match it manually.'],
        ['How do I redeem a voucher?', 'Open the portal, choose “I have a voucher”, enter the code and your phone number. Access starts immediately.'],
        ['When will my bundle expire, and what happens then?', 'The portal shows the exact expiry time and sends an SMS reminder before it ends. When it ends you are taken back to the portal to choose another bundle.'],
        ['Can I use my bundle on another of the operator\'s routers?', 'Yes — an active bundle works on any router in the same network.'],
        ['How do I pay for my RemitOva package as an operator?', 'From your console with M-Pesa STK Push or Paybill, or by bank transfer. Renewal reminders are sent 72, 48 and 24 hours before expiry and a 72-hour grace period follows.'],
        ['Which routers are supported?', 'MikroTik RouterOS v6 and v7 (hAP, hEX, hEX S, RB5009, CCR) over the router API, for hotspot and PPPoE.'],
        ['How do I contact support?', 'Use the contact details on the contact page or open a support request from the customer portal or operator console.'],
        ['Is there a free trial?', 'Yes — every new operator account starts with a 14-day trial of the Growth package.'],
    ], 'heading' => 'Frequently Asked Questions', 'id' => 'faq', 'grid' => true])
    @php $hours = trim((string)($site['contact']['hours'] ?? '')); @endphp
    @include('pages.sections.cta-cards', ['ctas' => [['Still need help?', 'Open a ticket and we will respond within one business day.', 'Open a ticket', '/client/dashboard'], ['Urgent outage?', 'Call or WhatsApp us'.($hours !== '' ? ' — we answer '.$hours.'.' : '.'), 'Contact us', '/contact'], ['Compare packages', 'Limits and prices for Starter, Growth and Enterprise.', 'See pricing', '/pricing']]])
  </main>
  @include('partials.site-footer')
</body>
</html>
