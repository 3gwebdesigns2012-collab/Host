<?php
namespace App\Support;

/**
 * Minimal dependency-free PDF writer (PDF 1.4, Helvetica/Helvetica-Bold/Courier-Bold, WinAnsi text).
 * Enough for scratch cards, receipts and other simple printables without pulling a PDF library into the payload.
 * Coordinates are in points from the bottom-left corner of the page.
 */
final class MiniPdf
{
    private const FONTS = ['F1' => 'Helvetica', 'F2' => 'Helvetica-Bold', 'F3' => 'Courier-Bold'];
    private string $page = '';
    /** @var string[] */
    private array $pages = [];
    private readonly float $width;
    private readonly float $height;

    public function __construct(float $width = 595.28, float $height = 841.89)
    {
        $this->width = $width; $this->height = $height;
    }

    /** Finishes the current page (if anything was drawn) and starts a new one. */
    public function addPage(): void
    {
        if ($this->page !== '') { $this->pages[] = $this->page; }
        $this->page = '';
    }

    public function pageCount(): int { return count($this->pages) + ($this->page === '' ? 0 : 1); }

    /** Draws text with its baseline at (x, y). */
    public function text(float $x, float $y, string $text, float $size = 10, string $font = 'F1', ?array $rgb = null): void
    {
        $font = isset(self::FONTS[$font]) ? $font : 'F1';
        $this->page .= $this->color($rgb, true).sprintf('BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET%s', $font, $size, $x, $y, self::escape($text), "\n");
    }

    public function textWidth(string $text, float $size, string $font = 'F1'): float
    {
        // Average glyph width of the core fonts relative to the font size (Helvetica ≈ 0.5, Courier = 0.6).
        $ratio = $font === 'F3' ? 0.6 : ($font === 'F2' ? 0.56 : 0.5);
        return mb_strlen(self::escape($text)) * $size * $ratio;
    }

    public function textCentered(float $cx, float $y, string $text, float $size = 10, string $font = 'F1', ?array $rgb = null): void
    {
        $this->text($cx - $this->textWidth($text, $size, $font) / 2, $y, $text, $size, $font, $rgb);
    }

    public function rect(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $stroke = null, float $lineWidth = 0.6, bool $dashed = false): void
    {
        $op = $fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S');
        $this->page .= sprintf('%.2F w%s ', $lineWidth, $dashed ? ' [3 2] 0 d' : ' [] 0 d').$this->color($fill, true).$this->color($stroke, false).sprintf('%.2F %.2F %.2F %.2F re %s%s', $x, $y, $w, $h, $op, "\n");
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.6, ?array $rgb = null, bool $dashed = false): void
    {
        $this->page .= sprintf('%.2F w%s ', $width, $dashed ? ' [3 2] 0 d' : ' [] 0 d').$this->color($rgb, false).sprintf('%.2F %.2F m %.2F %.2F l S%s', $x1, $y1, $x2, $y2, "\n");
    }

    public function render(): string
    {
        $this->addPage();
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $fontIds = [];
        $next = 3;
        foreach (self::FONTS as $name => $base) { $fontIds[$name] = $next; $objects[$next++] = '<< /Type /Font /Subtype /Type1 /BaseFont /'.$base.' /Encoding /WinAnsiEncoding >>'; }
        $resources = '<< /Font << '.implode(' ', array_map(static fn($name, $id) => '/'.$name.' '.$id.' 0 R', array_keys($fontIds), $fontIds)).' >> >>';
        foreach (array_values($this->pages) as $content) {
            $pageId = $next++; $streamId = $next++;
            $objects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R >>', $this->width, $this->height, $resources, $streamId);
            $objects[$streamId] = null;
            $kids[] = $pageId;
            $streams[$streamId] = $content;
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn($id) => $id.' 0 R', $kids)).'] /Count '.count($kids).' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            if ($body === null) { $stream = $streams[$id]; $pdf .= $id." 0 obj\n<< /Length ".strlen($stream)." >>\nstream\n".$stream."\nendstream\nendobj\n"; }
            else { $pdf .= $id." 0 obj\n".$body."\nendobj\n"; }
        }
        $xref = strlen($pdf);
        $pdf .= sprintf("xref\n0 %d\n", count($objects) + 1)."0000000000 65535 f \n";
        for ($i = 1; $i <= max(array_keys($objects)); $i++) { $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0); }
        $pdf .= sprintf("trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", count($objects) + 1, $xref);
        return $pdf;
    }

    private function color(?array $rgb, bool $fill): string
    {
        if ($rgb === null) { return ''; }
        [$r, $g, $b] = array_map(static fn($v) => max(0, min(1, (float)$v)), array_slice(array_pad((array)$rgb, 3, 0), 0, 3));
        return sprintf('%.3F %.3F %.3F %s ', $r, $g, $b, $fill ? 'rg' : 'RG');
    }

    private static function escape(string $text): string
    {
        $text = preg_replace('/[^\x20-\x7E]/u', '-', $text) ?? ''; // core fonts are WinAnsi; keep the printable ASCII range
        return addcslashes($text, '\\()');
    }
}
