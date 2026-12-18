<?php
namespace App\Http\Controllers;

use App\Support\BillingPackageCatalog;
use App\Support\SiteContent;
use App\Support\SiteMenu;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

/**
 * Public marketing pages. Every menu tab and service tile resolves to its own page while
 * sharing the home page's design (partials.site-header / site-footer / page-hero).
 *
 * RemitOva sells internet billing packages to hotspot and WLAN operators — not internet — so the
 * copy, the packages (database rows the admin controls) and the payment methods (M-Pesa alongside
 * SnapCashPay, Airtel Money, cards and bank) all speak to operators.
 */
final class PageController extends Controller
{
    private const PAYMENT_METHODS = [
        ['icon' => '₣', 'title' => 'M-Pesa STK Push', 'body' => 'The customer enters their phone number, confirms the prompt on their handset and the bundle starts the moment Daraja confirms — no Paybill numbers to memorise.'],
        ['icon' => 'Ⓢ', 'title' => 'SnapCashPay', 'body' => 'Accept SnapCashPay wallet payments and payouts with full reconciliation of every transaction, reference and fee — ideal for operators settling agents and resellers.'],
        ['icon' => '₮', 'title' => 'M-Pesa Paybill & Till', 'body' => 'Customers pay your Paybill or Buy-Goods Till from their own M-Pesa menu; RemitOva matches the statement or the claimed reference and activates the bundle.'],
        ['icon' => '◎', 'title' => 'Airtel Money', 'body' => 'Reach Airtel customers through aggregator or PayHero routes with the same instant activation as M-Pesa.'],
        ['icon' => '▣', 'title' => 'Cards (Visa / Mastercard)', 'body' => 'Paystack and IntaSend card checkout for hotels, offices and visitors who prefer to pay by card.'],
        ['icon' => '▤', 'title' => 'Bank transfer & aggregators', 'body' => 'Kopo Kopo, PayHero and Paystack links for Till and bank settlements, with webhook verification and automatic reconciliation.'],
        ['icon' => '▧', 'title' => 'Vouchers', 'body' => 'Printed scratch cards or digital codes sold at the counter, by agents or over WhatsApp — redeemed on the portal with no payment provider involved.'],
        ['icon' => '♙', 'title' => 'Customer portal', 'body' => 'Customers see receipts, usage and renewal options, update their profile and open support tickets without calling you.'],
    ];

    public function services(): View
    {
        return $this->page('services', [
            'eyebrow' => 'BILLING SERVICES',
            'title' => 'Everything your network needs to sell internet — billed.',
            'lead' => 'Hotspot, WLAN and PPPoE billing with M-Pesa, SnapCashPay, Airtel Money, cards and vouchers, MikroTik automation, branded portals, receipts and reports: one connected platform for operators.',
            'crumb' => 'Services',
            'actions' => [['View billing packages', '/packages', 'yellow'], ['Talk to us', '/contact', 'ghost']],
        ] + ['cards' => array_map(fn($s) => ['icon' => $s['icon'], 'title' => $s['title'], 'body' => $s['blurb'], 'href' => '/services/'.$s['slug'], 'variant' => $s['slug'] === 'hotspot-billing' ? 'highlight' : ''], SiteMenu::SERVICES)]);
    }

    public function service(string $slug): View
    {
        $service = SiteMenu::find($slug);
        abort_unless($service, 404);
        $meta = [
            'hotspot-billing' => ['eyebrow' => 'SERVICE · HOTSPOT BILLING', 'title' => 'Hotspot billing that runs itself', 'lead' => 'Guests, residents and passers-by connect to your Wi-Fi, land on your branded portal, pick a bundle and pay with M-Pesa, SnapCashPay, Airtel Money, card or voucher. The MikroTik lets them online the moment the payment confirms — and takes them back to the portal when the bundle ends.',
                'bullets' => ['Bundles from 20 minutes to a month, with speed tiers, GB caps and fair-usage throttling', 'Captive redirect on connect and on expiry, so an expired customer renews in seconds', 'RouterOS v6 / v7 hotspot user profiles created and synced automatically', 'Voucher codes for counter sales and agents', 'Session, usage and revenue reports per sales point'],
                'steps' => [['Customer connects', 'Any device joins the Wi-Fi; the first website request is redirected to your portal.'], ['Picks a bundle', 'Your prices, your brand, your support number — on phones, laptops and tablets.'], ['Pays', 'M-Pesa STK Push, SnapCashPay, Airtel Money, card, Paybill or voucher.'], ['Online instantly', 'The router account is created with the right uptime and speed limit; expiry returns them to the portal.']],
                'faq' => [['Does the customer need an app?', 'No. Everything happens in the browser the device already opens — Chrome, Safari, Samsung Internet or the iOS captive assistant.'], ['What happens on expiry?', 'The router ends the session and the next page the customer opens is your portal again, ready to renew.'], ['Which routers are supported?', 'Any MikroTik RouterOS v6 or v7 device with the hotspot service. hAP lite to CCR.'], ['Can I sell through shop attendants?', 'Yes — generate vouchers in bulk, print scratch cards and redeem them on the portal.']]],
            'wlan-pppoe-billing' => ['eyebrow' => 'SERVICE · WLAN & PPPoE BILLING', 'title' => 'Monthly WLAN and PPPoE plans, billed on time', 'lead' => 'For estates, hostels, offices and small ISPs: recurring plans, RADIUS authentication, renewal reminders by SMS and WhatsApp, dunning and automatic suspension when a customer falls behind.',
                'bullets' => ['Monthly and annual plans with automatic renewal reminders before expiry', 'PPPoE secrets and RADIUS users created, throttled and disconnected automatically', 'Invoices with KRA eTIMS submission, receipts and statement history', 'Team roles for agents who collect cash, and reconciliation of their collections', 'Fair-usage and static-IP options per plan'],
                'steps' => [['Onboard the customer', 'Create the account with phone, plan and site — or import a list.'], ['Issue the invoice', 'RemitOva schedules invoices, reminders and receipts by SMS, WhatsApp and e-mail.'], ['Collect', 'M-Pesa Paybill, Till, SnapCashPay, bank transfer or cash recorded by an agent.'], ['Enforce', 'Paid plans stay online; unpaid ones are reminded, throttled and finally suspended, automatically.']],
                'faq' => [['Do I need a RADIUS server?', 'No. RemitOva bridges to RouterOS directly and can act as the RADIUS for PPPoE where you already run one.'], ['Can customers pay in instalments?', 'Part-payments and balances are tracked per invoice; access follows the plan status you choose.'], ['Is eTIMS mandatory?', 'Only if you are VAT-registered. The module can be switched on when you are ready.']]],
            'payments' => ['eyebrow' => 'SERVICE · PAYMENTS & RECONCILIATION', 'title' => 'Every shilling accounted for', 'lead' => 'M-Pesa STK Push, Paybill and Till, SnapCashPay, Airtel Money, cards and bank transfers — settled to your own accounts and matched to the right customer, session or invoice.',
                'bullets' => ['STK Push with automatic session activation on Daraja confirmation', 'Paybill / Till statement import and claim matching, including SnapCashPay transaction matching', 'Aggregators: Paystack, PayHero, Kopo Kopo and IntaSend with signed webhooks', 'Failed and reversed payments handled, refunded or expired — never left hanging', 'Revenue reports by provider, sales point and package'],
                'steps' => [['Choose providers', 'Enter your Daraja, SnapCashPay or aggregator credentials; enable only what you have.'], ['Customers pay', 'From the portal, the customer portal or your Till — the money lands in your account.'], ['RemitOva matches', 'Callbacks, statements and claims are reconciled to sessions and invoices.'], ['Reports', 'Export provider-level revenue, fees and exceptions to CSV for your accountant.']],
                'faq' => [['Where does the money go?', 'Straight to your M-Pesa Paybill/Till, SnapCashPay wallet or bank account. RemitOva never holds customer funds.'], ['What if a customer pays but the session does not start?', 'The payment stays visible as unmatched and can be matched manually or by the nightly statement import.'], ['Are webhooks secure?', 'Every callback is signature-verified (Daraja, SnapCashPay, Paystack, PayHero, Kopo Kopo) or token-protected, and replayed events are ignored.']]],
            'vouchers' => ['eyebrow' => 'SERVICE · VOUCHERS & COUNTER SALES', 'title' => 'Sell access at the counter, through agents, on WhatsApp', 'lead' => 'Generate hundreds of codes in seconds, print scratch cards, share digital codes and let agents sell on commission — all redeemed on your portal and tracked to the session.',
                'bullets' => ['Bulk generation by package, quantity and expiry', 'Printable card sheets with your logo and brand', 'Per-agent tracking of codes sold and redeemed', 'Redemption on the portal with instant router access', 'Voucher status reports: sold, redeemed, expired'],
                'steps' => [['Generate', 'Pick the bundle, how many codes and how long they stay valid.'], ['Distribute', 'Print cards for the shop, export codes for agents or send them over WhatsApp.'], ['Customer redeems', 'They type the code on your portal — no payment provider needed.'], ['Session starts', 'RemitOva creates the router account for the bundle duration and speed.']],
                'faq' => [['Can I set commission for agents?', 'Agents are team members with their own sales point; reports show codes issued, redeemed and revenue per agent.'], ['Do vouchers work without internet at the router?', 'The code must be redeemed through the portal once; the router then keeps the session alive locally.']]],
            'captive-portal' => ['eyebrow' => 'SERVICE · BRANDED CAPTIVE PORTAL', 'title' => 'Your brand, your bundles, every device', 'lead' => 'When someone connects to your hotspot — laptop or phone — the browser opens your portal. They choose a bundle, pay, and are online. When the bundle expires they are brought straight back to renew.',
                'bullets' => ['50+ responsive templates: classic, hotel, corporate, playful, advert, voucher and more', 'Your logo, colours, phone, WhatsApp and support message on every page', 'Automatic redirect on connect and on expiry through the MikroTik hotspot login page', 'Works with Windows, macOS, Android and iOS captive prompts', 'Package list, vouchers and receipts in one place'],
                'steps' => [['Pick a template', 'Preview dozens of designs and choose one that fits your venue.'], ['Brand it', 'Upload your logo, set your name, contacts and a welcome message.'], ['Publish', 'The portal is live on your RemitOva address; the router redirect points to it.'], ['Sell', 'Customers pick, pay and connect — on any device, without your involvement.']],
                'faq' => [['Will iPhone users see the portal?', 'Yes — the iOS captive network assistant opens it automatically after joining the Wi-Fi.'], ['Can I change prices often?', 'Prices live in your console; changes show on the portal immediately.']]],
            'customer-portal' => ['eyebrow' => 'SERVICE · CUSTOMER SELF-SERVICE', 'title' => 'Receipts, usage and renewals without a phone call', 'lead' => 'Your customers get their own portal: pay and renew, download receipts, see usage and expiry, refer friends and open support tickets — all under your brand.',
                'bullets' => ['Pay or renew a bundle in two taps', 'Receipt history with PDF and CSV export', 'Usage, session and expiry visibility', 'Referral credits and loyalty bonuses', 'Support tickets answered from your console'],
                'steps' => [['Customer signs in', 'With the phone number they paid from — no passwords to forget.'], ['Sees their account', 'Active bundle, expiry, usage and receipts.'], ['Renews or refers', 'Pays again or shares a referral code for bonus minutes.'], ['Gets help', 'Opens a ticket that lands in your console and is answered by your team.']],
                'faq' => [['Is customer data safe?', 'Personal data is stored per reseller tenant, exportable and erasable on request under the privacy policy.']]],
            'notifications' => ['eyebrow' => 'SERVICE · SMS, WHATSAPP & E-MAIL', 'title' => 'Receipts, reminders and campaigns that reach them', 'lead' => 'Automatic payment receipts, expiry and renewal reminders, suspension notices and marketing campaigns — by SMS, WhatsApp or e-mail, with templates you control and a full delivery ledger.',
                'bullets' => ['Templates for every event, editable per reseller', 'Scheduled campaigns with audience counts and CSV export', 'Africa\'s Talking and Vertext SMS providers; WhatsApp via Africa\'s Talking', 'Delivery ledger with provider responses and costs', 'Opt-in / opt-out handling for marketing messages'],
                'steps' => [['Connect a provider', 'Add your Africa\'s Talking or Vertext credentials and sender ID.'], ['Tune the templates', 'Edit the wording for receipts, reminders and notices.'], ['Automate', 'RemitOva sends the right message at the right moment.'], ['Measure', 'See delivery status and cost per message in the ledger.']],
                'faq' => [['What if I have no SMS provider yet?', 'Receipts still appear in the customer portal; SMS and WhatsApp are skipped until you configure a provider.']]],
            'reports' => ['eyebrow' => 'SERVICE · REPORTS & KRA eTIMS', 'title' => 'Numbers your accountant — and KRA — will accept', 'lead' => 'Revenue by provider, package and sales point, usage per customer, router health, and tax invoices ready for KRA eTIMS submission. Everything exportable to CSV.',
                'bullets' => ['Revenue, usage, top customers and reconciliation reports', 'Invoices with VAT, reminders, credit notes and eTIMS submission', 'Router heartbeats, sessions and fair-usage exceptions', 'Scheduled reports and exports for your team', 'Audit trail of who changed what'],
                'steps' => [['Collect', 'Every payment, session and invoice is recorded as it happens.'], ['Review', 'Dashboards show revenue, exceptions and router health in real time.'], ['Report', 'Export CSV for accounting or submit invoices to eTIMS.'], ['Decide', 'See which bundles and sites make money and adjust prices.']],
                'faq' => [['Do you support eTIMS?', 'Yes — VAT-registered resellers can submit invoices to KRA eTIMS from the billing module.']]],
        ][$slug];
        return $this->page('services.show', ['service' => $service, 'eyebrow' => $meta['eyebrow'], 'title' => $meta['title'], 'lead' => $meta['lead'], 'crumb' => 'Services · '.$service['title'], 'service' => $service] + $meta);
    }

    public function packages(): View
    {
        return $this->page('packages', [
            'eyebrow' => 'INTERNET BILLING PACKAGES',
            'title' => 'Billing packages that grow with your network.',
            'lead' => 'A flat monthly or annual fee per package — no revenue share, no hidden charges. Pick Starter for one site, Growth for many, Enterprise for a city-wide network; switch whenever you grow.',
            'crumb' => 'Billing packages',
            'actions' => [['Start a free trial', '/register', 'yellow'], ['Compare all packages', '/pricing', 'ghost']],
        ]);
    }

    /** Detail page for one billing package (slug = package slug or code). */
    public function package(string $slug): View
    {
        $plan = BillingPackageCatalog::find($slug);
        abort_unless($plan && $plan->show_on_website, 404);
        $period = $plan->billing_period === 'annual' ? 'year' : 'month';
        return $this->page('packages.plan', [
            'eyebrow' => 'BILLING PACKAGE · '.strtoupper($plan->billing_period === 'annual' ? 'ANNUAL' : 'MONTHLY'),
            'title' => $plan->name,
            'lead' => $plan->headline.' — '.$plan->price_label.' per '.$period.'.',
            'crumb' => 'Billing packages · '.$plan->name,
            // The chosen package travels into sign-up (/register?plan=…): after registration + OTP the reseller lands on the billing page to pay for it.
            'actions' => [['Choose '.$plan->name, '/register?plan='.rawurlencode($plan->slug), 'yellow'], ['Compare packages', '/pricing', 'ghost']],
        ] + ['plan' => $plan]);
    }

    public function pricing(): View
    {
        return $this->page('pricing', [
            'eyebrow' => 'PRICING',
            'title' => 'Transparent pricing for every network size.',
            'lead' => 'Flat package pricing in Kenya Shillings, billed monthly or annually. Your customers\' bundle prices are yours to set; RemitOva never takes a share of your revenue.',
            'crumb' => 'Pricing',
            'actions' => [['Start a free trial', '/register', 'yellow'], ['Compare features', '/features', 'ghost']],
        ]);
    }

    public function features(): View
    {
        return $this->page('features', [
            'eyebrow' => 'PLATFORM FEATURES',
            'title' => 'Built for Kenyan hotspot and WLAN operators.',
            'lead' => 'M-Pesa STK Push, Paybill and Till reconciliation, SnapCashPay, Airtel Money, cards and bank; MikroTik RouterOS v6/v7 automation; branded captive portals; vouchers; SMS and WhatsApp receipts; eTIMS-ready invoices and reports.',
            'crumb' => 'Features',
            'actions' => [['See billing packages', '/packages', 'yellow'], ['View pricing', '/pricing', 'ghost']],
        ] + ['paymentMethods' => self::PAYMENT_METHODS]);
    }

    public function billing(): View
    {
        return $this->page('billing', [
            'eyebrow' => 'BILLING & PAYMENTS',
            'title' => 'Easy. Secure. Convenient.',
            'lead' => 'M-Pesa STK Push, Paybill and Till, SnapCashPay, Airtel Money, cards and bank transfers — payments settle to your own account and access is granted the moment the payment is confirmed.',
            'crumb' => 'Billing',
            'actions' => [['Open the customer portal', '/client/dashboard', 'yellow'], ['Payment methods', '/billing#methods', 'ghost']],
        ] + ['paymentMethods' => self::PAYMENT_METHODS]);
    }

    public function support(): View
    {
        return $this->page('support', [
            'eyebrow' => 'HERE TO HELP',
            'title' => 'Support center and FAQs',
            'lead' => 'Guides for hotspot customers, WLAN operators and resellers — plus answers to the questions we hear most about payments, routers and packages.',
            'crumb' => 'Support',
            'actions' => [['Open a support ticket', '/client/dashboard', 'yellow'], ['Contact us', '/contact', 'ghost']],
        ]);
    }

    public function about(): View
    {
        return $this->page('about', [
            'eyebrow' => 'ABOUT US',
            'title' => 'Billing that keeps Kenyan networks paid.',
            'lead' => 'RemitOva is a billing platform built in Nairobi for hotspot and WLAN operators — from a single router in a hostel to a city-wide network — so payments, access and receipts run without an attendant.',
            'crumb' => 'About Us',
            'actions' => [['See the platform', '/features', 'yellow'], ['Contact us', '/contact', 'ghost']],
        ]);
    }

    public function contact(): View
    {
        return $this->page('contact', [
            'eyebrow' => 'CONTACT US',
            'title' => 'Ready to bill your network?',
            'lead' => 'Talk with our team about hotspot billing, WLAN billing or becoming a RemitOva operator.',
            'crumb' => 'Contact Us',
        ]);
    }

    private function page(string $view, array $data): View
    {
        $data['services'] = SiteMenu::SERVICES;
        $data['serviceMenu'] = SiteMenu::serviceMenu();
        $data['site'] = SiteContent::all();
        $data['billingPackages'] = BillingPackageCatalog::forWebsite();
        return view('pages.' . $view, $data);
    }
}
