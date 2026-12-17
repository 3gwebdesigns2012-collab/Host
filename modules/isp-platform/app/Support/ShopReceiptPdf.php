<?php

namespace App\Support;

use App\Support\MiniPdf;
use App\Support\SiteContent;
use Illuminate\Support\Facades\DB;

/** Branded, one-page Official Receipt PDF for paid guest shop orders. */
final class ShopReceiptPdf
{
    public function render(object $order): string
    {
        $items = DB::table('shop_order_items')->where('shop_order_id', $order->id)->orderBy('id')->get();
        $site = SiteContent::all();
        $brand = (array) ($site['brand'] ?? []);
        $contact = (array) ($site['contact'] ?? []);
        $pdf = new MiniPdf(612, 792);

        $navy = [0.035, 0.10, 0.30];
        $blue = [0.02, 0.30, 0.82];
        $muted = [0.35, 0.40, 0.49];
        $line = [0.84, 0.88, 0.93];
        $pdf->rect(34, 692, 544, 64, [0.94, 0.97, 1.0], [0.77, 0.83, 0.91], 1);
        $pdf->text(52, 730, 'OFFICIAL RECEIPT', 23, 'F2', $navy);
        $pdf->text(52, 708, self::ascii((string) ($brand['legal_name'] ?? $brand['name'] ?? 'RemitOva Kenya')), 11, 'F2', $blue);
        $pdf->text(396, 733, 'RECEIPT NO.', 8, 'F2', $muted);
        $pdf->text(396, 716, self::ascii((string) $order->reference), 11, 'F2', $navy);

        $y = 670;
        foreach ([
            ['Business', (string) ($brand['legal_name'] ?? $brand['name'] ?? 'RemitOva Kenya')],
            ['Phone', (string) ($contact['phone'] ?? '')],
            ['Email', (string) ($contact['email'] ?? $contact['support_email'] ?? '')],
            ['Address', (string) ($contact['address'] ?? '')],
        ] as [$label, $value]) {
            if (trim($value) === '') { continue; }
            $pdf->text(48, $y, $label, 8, 'F2', $muted);
            $pdf->text(127, $y, self::truncate(self::ascii($value), 82), 9, 'F1', $navy);
            $y -= 15;
        }

        $y -= 4;
        $pdf->line(48, $y, 564, $y, 0.7, $line);
        $y -= 22;
        $pdf->text(48, $y, 'CUSTOMER', 8, 'F2', $muted);
        $y -= 17;
        $pdf->text(48, $y, 'Name', 8, 'F2', $muted);
        $pdf->text(127, $y, self::truncate(self::ascii((string) $order->customer_name), 65), 10, 'F2', $navy);
        $y -= 15;
        $pdf->text(48, $y, 'Phone', 8, 'F2', $muted);
        $pdf->text(127, $y, self::truncate(self::ascii((string) $order->customer_phone), 65), 9, 'F1', $navy);
        $y -= 15;
        $pdf->text(48, $y, 'Email', 8, 'F2', $muted);
        $pdf->text(127, $y, self::truncate(self::ascii((string) $order->customer_email), 65), 9, 'F1', $navy);

        $y -= 21;
        $pdf->line(48, $y, 564, $y, 0.7, $line);
        $y -= 19;
        $pdf->text(48, $y, 'ITEM', 8, 'F2', $muted);
        $pdf->text(390, $y, 'QTY', 8, 'F2', $muted);
        $pdf->text(440, $y, 'UNIT (KES)', 8, 'F2', $muted);
        $pdf->text(520, $y, 'TOTAL', 8, 'F2', $muted);
        $y -= 15;

        foreach ($items as $item) {
            if ($y < 220) { break; }
            $pdf->text(48, $y, self::truncate(self::ascii((string) $item->product_name), 55), 8, 'F1', $navy);
            $pdf->text(396, $y, (string) (int) $item->quantity, 8, 'F1', $navy);
            $pdf->text(440, $y, number_format((int) $item->unit_price_minor / 100, 2), 7.5, 'F1', $navy);
            $pdf->text(514, $y, number_format((int) $item->line_total_minor / 100, 2), 7.5, 'F2', $navy);
            $y -= 12;
        }

        $y -= 4;
        $pdf->line(48, $y, 564, $y, 0.7, $line);
        $y -= 21;
        $pdf->text(350, $y, 'Subtotal', 9, 'F1', $muted);
        $pdf->text(498, $y, 'KES '.number_format((int) $order->subtotal_minor / 100, 2), 9, 'F1', $navy);
        $y -= 17;
        $pdf->text(350, $y, 'Delivery', 9, 'F1', $muted);
        $pdf->text(498, $y, 'KES '.number_format((int) $order->delivery_fee_minor / 100, 2), 9, 'F1', $navy);
        $y -= 23;
        $pdf->rect(340, $y - 10, 224, 34, [0.93, 0.96, 1.0], [0.77, 0.83, 0.91], 0.7);
        $pdf->text(352, $y + 2, 'AMOUNT PAID', 10, 'F2', $navy);
        $pdf->text(462, $y + 2, 'KES '.number_format((int) $order->total_minor / 100, 2), 11, 'F2', $blue);

        $paymentLabel = strtoupper(str_replace('_', ' ', (string) ($order->payment_method ?? '')));
        $pdf->text(48, 112, 'Payment method: '.self::truncate(self::ascii($paymentLabel), 60), 9, 'F1', $muted);
        $pdf->text(48, 96, 'Paid at: '.self::ascii((string) ($order->paid_at ?? '')), 9, 'F1', $muted);
        if (trim((string) ($order->gateway_reference ?? '')) !== '') {
            $pdf->text(48, 80, 'Payment reference: '.self::truncate(self::ascii((string) $order->gateway_reference), 70), 8, 'F1', $muted);
        }
        $pdf->line(48, 58, 564, 58, 0.7, $line);
        $pdf->textCentered(306, 40, 'This is an official receipt for payment received. Thank you.', 8, 'F1', $muted);

        return $pdf->render();
    }

    private static function ascii(string $value): string
    {
        return preg_replace('/[^\x20-\x7E]/', '-', $value) ?? '';
    }

    private static function truncate(string $value, int $max): string
    {
        return mb_strlen($value) > $max ? mb_substr($value, 0, max(1, $max - 3)).'...' : $value;
    }
}
