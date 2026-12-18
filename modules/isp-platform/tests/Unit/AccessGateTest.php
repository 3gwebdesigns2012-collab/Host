<?php

namespace Tests\Unit;

use App\Services\Access\AccessGate;
use PHPUnit\Framework\TestCase;

class AccessGateTest extends TestCase
{
    public function test_empty_tokens_fail_closed_without_a_database_lookup(): void
    {
        self::assertFalse((new AccessGate())->allowed(''));
    }

    public function test_overlong_tokens_fail_closed_without_a_database_lookup(): void
    {
        self::assertFalse((new AccessGate())->allowed(str_repeat('x', 513)));
    }
}
