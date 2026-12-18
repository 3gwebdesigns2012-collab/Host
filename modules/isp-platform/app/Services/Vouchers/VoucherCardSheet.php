<?php
namespace App\Services\Vouchers;

use App\Support\MiniPdf;

/**
 * Renders a batch of freshly issued voucher codes as printable scratch cards (A4, 3x4 = 12 per sheet).
 * Codes live in memory only; nothing about the layout is persisted.
 */
final class VoucherCardSheet
{
    public const PER_SHEET = 12;

    /** @param array<int, array{code:string, package:string, expires_at:?string, price_minor?:?int, validity_minutes?:?int}> $vouchers */
    public function render(array $vouchers, string $brand, string $supportLine, array $options = []): string
    {
        $pdf = new MiniPdf();
        $cards = [];
        foreach ($vouchers as $v) {
            $cards[] = [
                'code' => (string)$v['code'],
                'package' => (string)($v['package'] ?? ''),
                'expires_at' => isset($v['expires_at']) ? (string)$v['expires_at'] : null,
                'price' => isset($v['price_minor']) ? (int)$v['price_minor'] : null,
                'validity' => isset($v['validity_minutes']) ? (int)$v['validity_minutes'] : null,
            ];
        }
        $page = 0;
        while ($page * self::PER_SHEET < max(1, count($cards))) {
            $pdf->addPage();
            $y = 790;
            $pdf->textCentered(297.64, $y, strtoupper($brand), 15, 'F2', [0.05, 0.35, 0.45]);
            $pdf->textCentered(297.64, $y - 16, $supportLine, 8.5);
            $pdf->textCentered(297.64, $y - 28, 'Scratch the panel below and enter the code at the captive portal to connect.', 8.5, 'F1', [0.35, 0.35, 0.35]);
            $pdf->textCentered(297.64, $y - 40, 'Issued '.date('Y-m-d H:i'), 8, 'F1', [0.45, 0.45, 0.45]);
            $pdf->line(30, $y - 50, 565, $y - 50, 0.8, [0.6, 0.7, 0.75]);

            $colW = 175; $rowH = 155; $gapX = 7; $gapY = 12; $left = 33; $top = $y - 62;
            for ($i = 0; $i < self::PER_SHEET; $i++) {
                $idx = $page * self::PER_SHEET + $i;
                if ($idx >= count($cards)) { break; }
                $col = $i % 3; $row = intdiv($i, 3);
                $x = $left + $col * ($colW + $gapX);
                $yTop = $top - $row * ($rowH + $gapY);
                $this->card($pdf, $x, $yTop - $rowH, $colW, $rowH, $cards[$idx], $brand, $supportLine);
            }
            $pdf->textCentered(297.64, 28, 'Keep this card dry. One code = one device login; validity starts at first use.', 7.5, 'F1', [0.45, 0.45, 0.45]);
            $page++;
        }
        return $pdf->render();
    }

    private function card(MiniPdf $pdf, float $x, float $y, float $w, float $h, array $card, string $brand, string $supportLine): void
    {
        $pdf->rect($x, $y, $w, $h, null, [0.55, 0.65, 0.7], 0.8, true);
        $pdf->rect($x, $y + $h - 6, $w, 6, [0.05, 0.35, 0.45]);
        $pdf->text($x + 8, $y + $h - 22, mb_strtoupper($brand), 10, 'F2', [0.05, 0.35, 0.45]);
        $pdf->text($x + 8, $y + $h - 34, 'INTERNET VOUCHER', 6.5, 'F1', [0.4, 0.4, 0.4]);
        $pdf->text($x + 8, $y + $h - 52, $this->clip($card['package'], 30), 9, 'F2');
        $detail = $card['validity'] ? $this->duration($card['validity']) : '';
        $pdf->text($x + 8, $y + $h - 64, $detail, 7.5, 'F1', [0.3, 0.3, 0.3]);
        if ($card['price'] !== null) {
            $pdf->text($x + $w - 8 - $pdf->textWidth($this->money($card['price']), 9, 'F2'), $y + $h - 52, $this->money($card['price']), 9, 'F2');
        }
        // Scratch panel
        $panelY = $y + 30;
        $pdf->rect($x + 8, $panelY, $w - 16, 34, [0.92, 0.92, 0.9], [0.6, 0.6, 0.6], 0.6);
        $code = trim(chunk_split($card['code'], 4, ' '));
        $pdf->textCentered($x + $w / 2, $panelY + 14, $code, 12, 'F3');
        $pdf->textCentered($x + $w / 2, $panelY + 25, 'SCRATCH HERE', 5.5, 'F1', [0.5, 0.5, 0.5]);
        $pdf->text($x + 8, $y + 78, 'Connect to the WiFi network, enter the code at the portal, done.', 6.5, 'F1', [0.35, 0.35, 0.35]);
        $pdf->text($x + 8, $y + 18, $this->clip($supportLine, 30), 6.5, 'F1', [0.35, 0.35, 0.35]);
        if ($card['expires_at']) {
            $pdf->text($x + $w - 8 - $pdf->textWidth('Use before '.$this->date($card['expires_at']), 6.5), $y + 18, 'Use before '.$this->date($card['expires_at']), 6.5, 'F1', [0.35, 0.35, 0.35]);
        }
    }

    private function clip(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 3)).'...' : $text;
    }

    private function money(int $minor): string { return 'KES '.number_format($minor / 100, 2); }

    private function duration(int $minutes): string
    {
        if ($minutes >= 1440 && $minutes % 1440 === 0) { return ($minutes / 1440).' day'.($minutes / 1440 === 1 ? '' : 's'); }
        if ($minutes >= 60 && $minutes % 60 === 0) { return ($minutes / 60).' hour'.($minutes / 60 === 1 ? '' : 's'); }
        return $minutes.' min';
    }

    private function date(string $iso): string { $t = strtotime($iso); return $t ? date('d M Y', $t) : $iso; }
}
