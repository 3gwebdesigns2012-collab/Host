<?php

namespace App\Support;

/** Focused search keywords for the fixed public pages; CMS content supplies its own editable keywords. */
final class SiteSeoCatalog
{
    public static function keywords(string $path, string $title): string
    {
        $path = trim($path, '/');
        $fixed = [
            '' => 'RemitOva Kenya, hotspot billing, WLAN billing, M-Pesa internet billing, MikroTik billing platform',
            'services' => 'hotspot billing services Kenya, WLAN billing, MikroTik automation, M-Pesa payments, internet access billing software',
            'packages' => 'hotspot billing packages Kenya, ISP billing software pricing, WLAN billing plans',
            'pricing' => 'RemitOva pricing Kenya, hotspot billing costs, ISP billing packages, WLAN billing software',
            'features' => 'Kenyan ISP billing features, hotspot management, router automation, M-Pesa reconciliation',
            'billing' => 'M-Pesa billing for ISPs Kenya, Paybill reconciliation, hotspot payments, SnapCashPay',
            'about' => 'RemitOva Kenya, Nairobi internet billing software, hotspot and WLAN operators',
            'contact' => 'RemitOva support Kenya, hotspot billing help, WLAN billing contact',
            'faq' => 'hotspot billing FAQs Kenya, MikroTik questions, ISP billing support',
            'support' => 'RemitOva help centre, router troubleshooting, hotspot and WLAN support',
            'status' => 'RemitOva service status, billing platform uptime, router and payment status',
            'kb' => 'router help articles, MikroTik knowledge base, hotspot troubleshooting Kenya',
            'changelog' => 'RemitOva product updates, ISP billing software releases, platform improvements',
            'blog' => 'Kenya internet guides, router troubleshooting, ISP operations, Wi-Fi and hotspot advice',
            'trust-center' => 'RemitOva security, Kenya data protection, platform trust and compliance',
            'privacy-center' => 'RemitOva privacy, Kenya Data Protection Act, personal data requests',
            'privacy' => 'RemitOva privacy policy, Kenya Data Protection Act, personal information',
            'terms' => 'RemitOva terms of service, Kenya hotspot billing platform terms',
            'sitemap' => 'RemitOva site map, public pages, internet billing guides Kenya',
            'investor' => 'RemitOva platform overview, Kenyan ISP billing market, product information',
            'privacy/request' => 'RemitOva privacy request, Kenya data access and deletion request',
        ];
        if (isset($fixed[$path])) { return $fixed[$path]; }
        if (str_starts_with($path, 'services/')) { return 'internet billing services Kenya, '.$title.', hotspot and WLAN operators, RemitOva'; }
        if (str_starts_with($path, 'packages/')) { return 'RemitOva billing package, '.$title.', ISP billing subscription Kenya'; }
        if (str_starts_with($path, 'kb/')) { return 'router help, '.$title.', internet troubleshooting Kenya, RemitOva knowledge base'; }
        return $title.', internet networking Kenya, router troubleshooting, RemitOva';
    }
}
