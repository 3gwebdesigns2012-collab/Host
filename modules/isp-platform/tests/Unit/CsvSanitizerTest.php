<?php
namespace Tests\Unit;

use App\Support\CsvSanitizer;
use PHPUnit\Framework\TestCase;

final class CsvSanitizerTest extends TestCase
{
    public function test_prefixes_spreadsheet_formulas_and_control_whitespace(): void
    {
        foreach(['=1+1','+SUM(A1:A2)','-1+2','@SUM(A1:A2)',"\t=1+1","\0=1+1"] as $value) {
            self::assertSame("'".$value,CsvSanitizer::value($value));
        }
    }

    public function test_leaves_plain_values_and_nulls_unchanged(): void
    {
        self::assertSame('Kenya',CsvSanitizer::value('Kenya'));
        self::assertSame('',CsvSanitizer::value(null));
        self::assertSame(['Kenya',''],CsvSanitizer::row(['Kenya',null]));
    }
}
