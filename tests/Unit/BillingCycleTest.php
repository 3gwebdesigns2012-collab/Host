<?php

namespace Tests\Unit;

use App\Services\Remitova\BillingCycle;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class BillingCycleTest extends TestCase
{
    public function test_all_standard_recurring_cycles_round_trip_calendar_boundaries(): void
    {
        $start = Carbon::parse('2025-01-15 00:00:00');
        $expectedEnds = [
            'monthly' => '2025-02-15',
            'quarterly' => '2025-04-15',
            'semiannually' => '2025-07-15',
            'annually' => '2026-01-15',
            'biennially' => '2027-01-15',
            'triennially' => '2028-01-15',
        ];

        foreach ($expectedEnds as $cycle => $expectedEnd) {
            $end = BillingCycle::periodEnd($start, $cycle);

            $this->assertInstanceOf(Carbon::class, $end, $cycle);
            $this->assertSame($expectedEnd, $end->toDateString(), $cycle);
            $this->assertSame($start->toDateString(), BillingCycle::periodStart($end, $cycle)?->toDateString(), $cycle);
            $this->assertTrue(BillingCycle::isRecurring($cycle), $cycle);
        }

        $this->assertFalse(BillingCycle::isRecurring('custom'));
        $this->assertContains('semiannually', BillingCycle::CATALOG);
        $this->assertContains('biennially', BillingCycle::CATALOG);
        $this->assertContains('triennially', BillingCycle::CATALOG);
    }

    public function test_one_time_and_custom_cycles_have_no_automatic_period_boundaries(): void
    {
        $start = Carbon::parse('2025-01-15');

        $this->assertNull(BillingCycle::periodEnd($start, 'one_time'));
        $this->assertNull(BillingCycle::periodEnd($start, 'custom'));
        $this->assertNull(BillingCycle::periodStart($start, 'custom'));
    }
}
