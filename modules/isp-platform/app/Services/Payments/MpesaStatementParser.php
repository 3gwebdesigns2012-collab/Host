<?php
namespace App\Services\Payments;

use InvalidArgumentException;

/**
 * Parses M-Pesa Paybill / Till statement exports (CSV with comma, semicolon or tab separators) into normalised
 * lines. Column names differ between the M-Pesa portal, Daraja C2B reports and aggregators, so headers are matched
 * by keyword and phone/account references are also recovered from free-text "Details" cells.
 *
 * Each line: ['receipt' => ?string, 'time' => ?string (ISO-8601), 'phone' => ?string (digits, 254… or local),
 * 'amount_minor' => ?int, 'reference' => ?string, 'status' => ?string, 'details' => ?string, 'raw' => array].
 */
final class MpesaStatementParser
{
    private const HEADER_HINTS = ['receipt', 'transid', 'transaction id', 'completion time', 'transaction time', 'amount', 'msisdn', 'phone', 'details', 'description', 'account', 'bill ref', 'reference', 'paid in', 'status'];

    /** @return array{header: string[], delimiter: string, lines: array<int, array<string,mixed>>} */
    public function parse(string $csv): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", ltrim($csv, "\xEF\xBB\xBF"));
        $rows = [];
        foreach (explode("\n", $text) as $row) {
            if ($row === '' || trim($row, " \t;,") === '') { continue; }
            $rows[] = $row;
        }
        if (! $rows) { throw new InvalidArgumentException('The statement is empty.'); }
        $delimiter = $this->detectDelimiter($rows);
        $headerIndex = null;
        foreach ($rows as $i => $row) {
            $cells = str_getcsv($row, $delimiter);
            $score = 0;
            foreach ($cells as $cell) { foreach (self::HEADER_HINTS as $hint) { if (str_contains(strtolower(trim($cell, " \t\"")), $hint)) { $score++; break; } } }
            if ($score >= 2 && count($cells) >= 2) { $headerIndex = $i; break; }
        }
        if ($headerIndex === null) { throw new InvalidArgumentException('No recognisable statement header row (receipt, time, amount, phone or reference columns).'); }
        $header = array_map(static fn($h) => strtolower(trim((string)$h, " \t\"")), str_getcsv($rows[$headerIndex], $delimiter));
        $columns = $this->mapColumns($header);
        if (! isset($columns['amount']) || (! isset($columns['receipt']) && ! isset($columns['phone']) && ! isset($columns['details']))) {
            throw new InvalidArgumentException('Statement needs at least an amount column plus a receipt, phone or details column.');
        }
        $lines = [];
        for ($i = $headerIndex + 1; $i < count($rows); $i++) {
            $cells = str_getcsv($rows[$i], $delimiter);
            if (count($cells) < 2) { continue; }
            $get = static function (string $key) use ($columns, $cells): ?string {
                if (! isset($columns[$key])) { return null; }
                $value = trim((string)($cells[$columns[$key]] ?? ''), " \t\"'");
                return $value === '' ? null : $value;
            };
            $details = $get('details');
            $receipt = $get('receipt');
            $reference = $get('reference');
            if ($reference !== null) { $reference = $this->cleanReference($reference); }
            $phone = $this->digits($get('phone'));
            if ($phone === null && $details !== null) { $phone = $this->phoneFromText($details); }
            if ($reference === null && $details !== null) { $reference = $this->referenceFromText($details); }
            $amount = self::amountToMinor($get('amount'));
            $line = ['receipt' => $receipt !== null ? strtoupper($receipt) : null, 'time' => self::normaliseTime($get('time')), 'phone' => $phone !== null ? $this->normalisePhone($phone) : null, 'amount_minor' => $amount, 'reference' => $reference !== null ? strtoupper($reference) : null, 'status' => $get('status'), 'details' => $details, 'raw' => array_values($cells)];
            if ($line['amount_minor'] === null) { continue; }
            $lines[] = $line;
        }
        return ['header' => $header, 'delimiter' => $delimiter, 'lines' => $lines];
    }

    public function lineFailed(array $line): bool
    {
        $status = (string)($line['status'] ?? '');
        return $status !== '' && ! preg_match('/completed|success|ok|paid|valid/i', $status);
    }

    /** Portal exports start with free-text preface rows, so the separator is chosen by counting across the whole file. */
    private function detectDelimiter(array $rows): string
    {
        $counts = [',' => 0, ';' => 0, "\t" => 0];
        foreach ($rows as $row) { foreach ($counts as $sep => $_) { $counts[$sep] += substr_count($row, $sep); } }
        arsort($counts);
        $best = array_key_first($counts);
        return $counts[$best] > 0 ? $best : ',';
    }

    /** @param string[] $header @return array<string,int> */
    private function mapColumns(array $header): array
    {
        $map = [];
        $taken = [];
        $claim = static function (string $key, array $patterns) use (&$map, &$taken, $header): void {
            if (isset($map[$key])) { return; }
            foreach ($patterns as $pattern) {
                foreach ($header as $index => $name) {
                    if (isset($taken[$index]) || $name === '') { continue; }
                    if (preg_match($pattern, $name)) { $map[$key] = $index; $taken[$index] = true; return; }
                }
            }
        };
        $claim('receipt', ['/(^|[^a-z])receipt/', '/trans(action)?[ _-]?id$/', '/^txid$/', '/mpesa[ _-]?(code|ref)/', '/transaction[ _-]?ref/']);
        $claim('time', ['/^completion[ _-]?time/', '/transaction[ _-]?time/', '/^actual[ _-]?time/', '/^value[ _-]?date/', '/^(transaction[ _-]?)?date( time)?$/', '/^date/', '/time$/']);
        $claim('details', ['/^details/', '/^description/', '/^narrative/', '/^particulars/', '/^remarks?/']);
        $claim('phone', ['/msisdn/', '/^phone/', '/mobile/', '/^sender/', '/^from$/', '/^source/']);
        $claim('reference', ['/bill[ _-]?ref/', '/account[ _-]?(no|number)?/', '/^reference/', '/ref[ _-]?no/', '/^invoice/', '/third[ _-]?party/']);
        $claim('status', ['/^status/', '/status$/', '/^result/', '/^trans(action)?[ _-]?(status|state)/']);
        $claim('amount', ['/^amount/', '/paid[ _-]?in/', '/^credit/', '/^deposit/', '/transaction[ _-]?amount/', '/^value/']);
        return $map;
    }

    /** "Ref: INV-99" / "Account No 1234" / " nb-123 " → INV-99 / 1234 / NB-123 */
    private function cleanReference(string $value): ?string
    {
        if (str_contains($value, ':')) { $value = substr($value, strrpos($value, ':') + 1); }
        $clean = strtoupper((string)preg_replace('/[\s]+/', '', $value));
        return $clean === '' ? null : $clean;
    }

    private function digits(?string $value): ?string
    {
        if ($value === null) { return null; }
        $digits = preg_replace('/\D+/', '', $value);
        return $digits === '' ? null : $digits;
    }

    private function normalisePhone(string $digits): string
    {
        if (str_starts_with($digits, '0') && strlen($digits) === 10) { return '254' . substr($digits, 1); }
        if (str_starts_with($digits, '7') && strlen($digits) === 9) { return '254' . $digits; }
        if (str_starts_with($digits, '1') && strlen($digits) === 9) { return '254' . $digits; }
        return $digits;
    }

    private function phoneFromText(string $text): ?string
    {
        if (preg_match('/(?:from|msisdn|phone|sender)[^\d]{0,5}(\+?\d{9,13})/i', $text, $m)) { return $this->normalisePhone($this->digits($m[1])); }
        if (preg_match('/\b(?:254|0)(?:7|1)\d{8}\b/', $text, $m)) { return $this->normalisePhone($this->digits($m[0])); }
        return null;
    }

    private function referenceFromText(string $text): ?string
    {
        if (preg_match('/account[ _-]?(?:no\.?|number)?[^\w]{0,3}([A-Za-z0-9][A-Za-z0-9\-_\/]{1,40})/i', $text, $m)) { return strtoupper($m[1]); }
        if (preg_match('/\b(?:bill|txn|trans(?:action)?)\s*ref(?:erence)?\b[^\w]{0,3}([A-Za-z0-9][A-Za-z0-9\-_\/]{1,40})/i', $text, $m)) { return strtoupper($m[1]); }
        if (preg_match('/\bref(?:erence)?\s*(?:no\.?|number)?\s*[:=]\s*([A-Za-z0-9][A-Za-z0-9\-_\/]{1,40})/i', $text, $m)) { return strtoupper($m[1]); }
        return null;
    }

    public static function amountToMinor(?string $value): ?int
    {
        if ($value === null) { return null; }
        $clean = preg_replace('/[^0-9.,]/', '', $value);
        if ($clean === '' || $clean === '.' || $clean === ',') { return null; }
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $clean)) { $clean = str_replace(',', '', $clean); }
        elseif (substr_count($clean, ',') === 1 && strpos($clean, '.') === false && preg_match('/^\d+,\d{1,2}$/', $clean)) { $clean = str_replace(',', '.', $clean); }
        else { $clean = str_replace(',', '', $clean); }
        if (! is_numeric($clean)) { return null; }
        return (int) round(((float)$clean) * 100);
    }

    public static function normaliseTime(?string $value): ?string
    {
        if ($value === null) { return null; }
        $value = trim($value);
        if (preg_match('/^\d{14}$/', $value)) { $value = substr($value, 0, 4) . '-' . substr($value, 4, 2) . '-' . substr($value, 6, 2) . ' ' . substr($value, 8, 2) . ':' . substr($value, 10, 2) . ':' . substr($value, 12, 2); }
        // The trailing | resets fields missing from the format to zero instead of the current time (date-only rows become midnight).
        $formats = array_map(static fn($f) => $f . '|', ['Y-m-d H:i:s', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s.uP', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y', 'm/d/Y H:i:s', 'm/d/Y H:i', 'm/d/Y', 'Y/m/d H:i:s', 'd-M-Y H:i:s', 'd-M-Y', 'j-M-y H:i', 'j M Y H:i']);
        foreach ($formats as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            if ($date instanceof \DateTimeImmutable) { return $date->format('Y-m-d H:i:s'); }
        }
        $timestamp = strtotime($value);
        return $timestamp === false ? null : gmdate('Y-m-d H:i:s', $timestamp);
    }
}
