<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seven real Jumia Kenya catalogue references. Selling prices are each live reference + KES 1,000.
 * The 100-unit-per-SKU starter stock was explicitly approved for this seed but is NOT verified
 * physical inventory: checkout remains unavailable for each item until an administrator confirms it.
 */
final class ShopCatalogSeeder extends Seeder
{
    public const MARKUP_MINOR = 100000;
    public const STARTER_UNITS_PER_PRODUCT = 100;
    public const PRICE_SNAPSHOT_DATE = '2026-12-07';

    public function run(): void
    {
        $products = [
            [
                'sku' => 'TPL-ARCHER-C6', 'slug' => 'tp-link-archer-c6-ac1200',
                'name' => 'TP-Link Archer C6 AC1200 Gigabit Wi-Fi Router', 'brand' => 'TP-Link', 'category' => 'Routers',
                'summary' => 'Dual-band AC1200 Wi-Fi 5 with MU-MIMO and gigabit wired ports.',
                'description' => 'The Archer C6 is a dual-band Wi-Fi 5 router with up to 300 Mbps on 2.4 GHz and 867 Mbps on 5 GHz. It includes MU-MIMO, four external antennas plus one internal antenna, gigabit WAN/LAN ports and access-point mode. Confirm your ISP connection type before purchase.',
                'reference_kes' => 6500,
                'price_checked_at' => '2026-12-07 00:00:00',
                'source_url' => 'https://www.jumia.co.ke/tp-link-archer-c6-ac1200-wireless-mu-mimo-gigabit-router-210071080.html',
                'images' => ['/assets/shop/products/archer-c6-1.jpg', '/assets/shop/products/archer-c6-2.jpg', '/assets/shop/products/archer-c6-3.jpg'],
            ],
            [
                'sku' => 'TPL-ARCHER-C50', 'slug' => 'tp-link-archer-c50-ac1200',
                'name' => 'TP-Link Archer C50 AC1200 Dual-Band Wi-Fi Router', 'brand' => 'TP-Link', 'category' => 'Routers',
                'summary' => 'AC1200 dual-band Wi-Fi with four external antennas and access-point mode.',
                'description' => 'The Archer C50 supports Wi-Fi 5 with up to 300 Mbps on 2.4 GHz and 867 Mbps on 5 GHz. Four external antennas help provide coverage, while access-point mode can share a wired connection over Wi-Fi. Check your internet service and coverage needs before buying.',
                'reference_kes' => 5999,
                'price_checked_at' => '2026-12-07 00:00:00',
                'source_url' => 'https://www.jumia.co.ke/tp-link-archer-c50-ac1200-wireless-dual-band-wi-fi-router-220388080.html',
                'images' => ['/assets/shop/products/archer-c50-1.jpg', '/assets/shop/products/archer-c50-2.jpg', '/assets/shop/products/archer-c50-3.jpg'],
            ],
            [
                'sku' => 'TPL-TL-MR6400', 'slug' => 'tp-link-tl-mr6400-4g-lte-router',
                'name' => 'TP-Link TL-MR6400 4G LTE Router, 300 Mbps', 'brand' => 'TP-Link', 'category' => 'Routers',
                'summary' => 'SIM-enabled 4G LTE router with Wi-Fi for up to 32 wireless devices.',
                'description' => 'The TL-MR6400 combines a 4G LTE modem and Wi-Fi router. Insert a compatible SIM card to share mobile data with up to 32 Wi-Fi devices; the listed maximum LTE download speed is up to 150 Mbps. It also has Ethernet ports and two detachable LTE antennas. Mobile-network speeds and SIM compatibility vary by location and carrier.',
                'reference_kes' => 8929,
                'price_checked_at' => '2026-12-07 00:00:00',
                'source_url' => 'https://www.jumia.co.ke/tp-link-tl-mr6400-300-mbps-wireless-4g-lte-router-102129139.html',
                'images' => ['/assets/shop/products/tl-mr6400-1.jpg', '/assets/shop/products/tl-mr6400-2.jpg', '/assets/shop/products/tl-mr6400-3.jpg'],
            ],
            [
                'sku' => 'HUAWEI-WIFI5-MIFI', 'slug' => 'huawei-wifi-5-4g-lte-mobile-mifi',
                'name' => 'Huawei Wi-Fi 5 4G LTE Mobile MiFi Router', 'brand' => 'Huawei', 'category' => 'Modems & MiFi',
                'summary' => 'Portable 4G LTE mobile Wi-Fi hotspot for compatible SIM cards.',
                'description' => 'A compact Huawei 4G LTE mobile MiFi router for sharing a cellular data connection over Wi-Fi while travelling or away from fixed broadband. The Jumia listing identifies this item as a Wi-Fi 5 4G LTE Mobile MiFi Router. Network bands, operator compatibility and battery capacity should be confirmed for your SIM before use.',
                'reference_kes' => 9500,
                'price_checked_at' => '2026-12-07 00:00:00',
                'source_url' => 'https://www.jumia.co.ke/huawei-wifi-5-4g-lte-mobile-mifi-router-254526417.html',
                'images' => ['/assets/shop/products/huawei-mifi-1.jpg', '/assets/shop/products/huawei-mifi-2.jpg', '/assets/shop/products/huawei-mifi-3.jpg'],
            ],
            [
                'sku' => 'TPL-TL-WA820RE', 'slug' => 'tp-link-tl-wa820re-usb-wifi-range-extender',
                'name' => 'TP-Link TL-WA820RE 300 Mbps USB Wi-Fi Range Extender', 'brand' => 'TP-Link', 'category' => 'Wi-Fi Accessories',
                'summary' => 'Compact, USB-powered Wi-Fi extender with WPS and two external antennas.',
                'description' => 'The TL-WA820RE is a compact 300 Mbps Wi-Fi range extender powered through USB. It has two external antennas, WPS setup and an intelligent signal light to help find a suitable placement. Actual range depends on the router, walls and interference.',
                'reference_kes' => 2200,
                'price_checked_at' => '2026-06-03 00:00:00',
                'source_url' => 'https://www.jumia.co.ke/tp-link-tl-wa820re-300mbps-usb-wi-fi-range-extender-204533000.html',
                'images' => ['/assets/shop/products/tl-wa820re-1.jpg', '/assets/shop/products/tl-wa820re-2.jpg', '/assets/shop/products/tl-wa820re-3.jpg'],
            ],
            [
                'sku' => 'TPL-TL-WN725N', 'slug' => 'tp-link-tl-wn725n-nano-usb-wifi-adapter',
                'name' => 'TP-Link TL-WN725N 150 Mbps Nano USB Wi-Fi Adapter', 'brand' => 'TP-Link', 'category' => 'Wi-Fi Accessories',
                'summary' => 'Small USB wireless adapter for compatible desktop and laptop computers.',
                'description' => 'The TL-WN725N is a miniature USB Wi-Fi adapter supporting wireless N connections up to 150 Mbps. Its compact design can remain in a laptop or desktop USB port. Confirm operating-system and driver compatibility before purchase.',
                'reference_kes' => 1999,
                'price_checked_at' => '2026-12-07 00:00:00',
                'source_url' => 'https://www.jumia.co.ke/tp-link-150-mbps-wireless-wifi-dongle-tl-wn725n-267860709.html',
                'images' => ['/assets/shop/products/tl-wn725n-1.jpg', '/assets/shop/products/tl-wn725n-2.jpg', '/assets/shop/products/tl-wn725n-3.jpg'],
            ],
            [
                'sku' => 'GEN-4G-USB-MODEM-WIFI', 'slug' => 'generic-4g-lte-usb-modem-wifi-hotspot',
                'name' => 'Generic 4G LTE USB Modem with Wi-Fi Hotspot', 'brand' => 'Generic', 'category' => 'Modems & MiFi',
                'summary' => 'USB-powered cellular modem with a built-in Wi-Fi hotspot and SIM slot.',
                'description' => 'A generic USB 4G LTE modem that creates a Wi-Fi hotspot for compatible SIM cards. The Jumia listing names Safaricom, Airtel and Telkom; compatibility depends on local network bands and the active SIM. A SIM/data plan is not included.',
                'reference_kes' => 1797,
                'price_checked_at' => '2026-12-07 00:00:00',
                'source_url' => 'https://www.jumia.co.ke/generic-4g-lte-usb-modem-with-wifi-hotspot-for-safaricom-airtel-telkom-266026853.html',
                'images' => ['/assets/shop/products/generic-4g-usb-modem-1.jpg', '/assets/shop/products/generic-4g-usb-modem-2.jpg', '/assets/shop/products/generic-4g-usb-modem-3.jpg'],
            ],
        ];

        foreach ($products as $product) {
            if (DB::table('shop_products')->where('sku', $product['sku'])->exists()) {
                continue;
            }
            $referenceMinor = (int) $product['reference_kes'] * 100;
            DB::table('shop_products')->insert([
                'sku' => $product['sku'],
                'slug' => $product['slug'],
                'name' => $product['name'],
                'brand' => $product['brand'],
                'category' => $product['category'],
                'summary' => $product['summary'],
                'description' => $product['description'],
                'reference_price_minor' => $referenceMinor,
                'price_minor' => $referenceMinor + self::MARKUP_MINOR,
                'markup_minor' => self::MARKUP_MINOR,
                'price_source_url' => $product['source_url'],
                'price_checked_at' => $product['price_checked_at'] ?? self::PRICE_SNAPSHOT_DATE.' 00:00:00',
                'images' => json_encode($product['images'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'stock_on_hand' => self::STARTER_UNITS_PER_PRODUCT,
                'stock_verified' => false,
                'is_published' => true,
                'is_on_sale' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
