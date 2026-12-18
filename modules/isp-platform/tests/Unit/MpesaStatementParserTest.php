<?php
namespace Tests\Unit;

use App\Services\Payments\MpesaStatementParser;
use PHPUnit\Framework\TestCase;

final class MpesaStatementParserTest extends TestCase
{
    public function test_parses_mpesa_portal_paybill_export_with_preface_rows_and_details_text(): void
    {
        $csv = "M-Pesa Paybill Statement,,,,,,,,,\n"
            . "Account Name: KAHAWA WIFI;Paybill 123456,,,,,,,,,\n"
            . "Receipt Number,Completion Time,Details,Paid In,Withdrawn,Balance,Transaction Status,Actual Time\n"
            . "QGH7X8Y9Z0,2026-12-01 10:15:22,\"Paybill payment from 254712345678 Account Number 254712345678\",100.00,,4500.00,Completed,2026-12-01 10:15:30\n"
            . "ABC123XYZ9,01/12/2026 11:00:00,\"Customer Paybill Payment from 254733344444 Account Number MP-ABCDEF\",\"1,000.50\",,4300.00,Completed,\n"
            . "FAIL000001,01/12/2026 11:05:00,\"Customer Paybill Payment from 0700000000\",50.00,,4250.00,Failed,\n";

        $parser = new MpesaStatementParser();
        $parsed = $parser->parse($csv);
        self::assertSame(',', $parsed['delimiter']);
        self::assertCount(3, $parsed['lines']);
        [$a, $b, $c] = $parsed['lines'];
        self::assertSame('QGH7X8Y9Z0', $a['receipt']);
        self::assertSame('2026-12-01 10:15:22', $a['time']);
        self::assertSame('254712345678', $a['phone']);
        self::assertSame(10000, $a['amount_minor']);
        self::assertSame('254712345678', $a['reference'], 'account number is recovered from the details text');
        self::assertSame('Completed', $a['status']);
        self::assertFalse($parser->lineFailed($a));

        self::assertSame('2026-12-01 11:00:00', $b['time'], 'day-first dates are read as d/m/Y');
        self::assertSame('254733344444', $b['phone']);
        self::assertSame(100050, $b['amount_minor'], 'thousands separators are removed');
        self::assertSame('MP-ABCDEF', $b['reference']);

        self::assertSame('254700000000', $c['phone'], 'local 07xx numbers are normalised to 254 format');
        self::assertNull($c['reference'], 'the word Paybill alone is not treated as an account reference');
        self::assertTrue($parser->lineFailed($c));
    }

    public function test_parses_semicolon_delimited_c2b_export_with_explicit_columns_and_compact_timestamps(): void
    {
        $csv = "Transaction ID;Completion Time;MSISDN;Amount;Bill Reference;Status\n"
            . "QGH7X8Y9Z0;20261201101522;254712345678;100;NB-AAAA1111;Completed\n"
            . "QGH7X8Y9Z1;2026-12-01 11:00:00;+254 733 344 444;\"1,000\";;Success\n"
            . "QGH7X8Y9Z2;2026-12-01 11:05:00;254700000000;KES 250.5;Ref: INV-99;Completed\n";

        $parsed = (new MpesaStatementParser())->parse($csv);
        self::assertSame(';', $parsed['delimiter']);
        self::assertCount(3, $parsed['lines']);
        self::assertSame(['2026-12-01 10:15:22', '254712345678', 10000, 'NB-AAAA1111'], [$parsed['lines'][0]['time'], $parsed['lines'][0]['phone'], $parsed['lines'][0]['amount_minor'], $parsed['lines'][0]['reference']]);
        self::assertSame('254733344444', $parsed['lines'][1]['phone']);
        self::assertSame(100000, $parsed['lines'][1]['amount_minor']);
        self::assertNull($parsed['lines'][1]['reference']);
        self::assertSame(25050, $parsed['lines'][2]['amount_minor'], 'currency prefixes are ignored');
        self::assertSame('INV-99', $parsed['lines'][2]['reference'], 'a labelled reference in the details text is accepted');
    }

    public function test_amounts_and_times_are_normalised_and_garbage_is_rejected(): void
    {
        self::assertSame(123400, MpesaStatementParser::amountToMinor('1,234'));
        self::assertSame(123450, MpesaStatementParser::amountToMinor('1234.5'));
        self::assertSame(123450, MpesaStatementParser::amountToMinor('1234,50'));
        self::assertSame(123456789, MpesaStatementParser::amountToMinor('KES 1,234,567.89'));
        self::assertNull(MpesaStatementParser::amountToMinor('-'));
        self::assertNull(MpesaStatementParser::amountToMinor(''));
        self::assertSame('2026-03-01 09:30:00', MpesaStatementParser::normaliseTime('2026-03-01T09:30:00+03:00'));
        self::assertSame('2026-03-01 00:00:00', MpesaStatementParser::normaliseTime('01/03/2026'));
        self::assertNull(MpesaStatementParser::normaliseTime('not-a-date'));

        $this->expectException(\InvalidArgumentException::class);
        (new MpesaStatementParser())->parse("hello,world\n1,2\n");
    }
}
