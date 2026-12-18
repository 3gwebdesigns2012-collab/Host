<?php
namespace Tests\Unit;

use App\Services\Auth\BreachedPasswordChecker;
use PHPUnit\Framework\TestCase;

final class BreachedPasswordCheckerTest extends TestCase
{
    public function test_range_lookup_matches_only_the_sha1_suffix(): void
    {
        $suffix='FE5CCB19BA61C4C0873D391E987982FBBD3';
        self::assertTrue(BreachedPasswordChecker::rangeContains($suffix,"{$suffix}:9\r\n"));
        self::assertFalse(BreachedPasswordChecker::rangeContains(str_repeat('A',35),"{$suffix}:9\n"));
        self::assertFalse(BreachedPasswordChecker::rangeContains($suffix,'not-a-valid-range-row'));
    }
}
