<?php

namespace App\Services\Remitova;

use Illuminate\Support\Carbon;

/** Canonical billing-cycle rules shared by checkout, APIs, upgrades, and recurring invoicing. */
final class BillingCycle
{
    public const RECURRING = ['monthly', 'quarterly', 'semiannually', 'annually', 'biennially', 'triennially'];

    public const CATALOG = ['one_time', ...self::RECURRING, 'custom'];

    public static function isRecurring(string $cycle): bool
    {
        return in_array($cycle, self::RECURRING, true);
    }

    /** Return the exclusive end of a cycle, preserving calendar-day boundaries without overflow. */
    public static function periodEnd(Carbon $periodStart, string $cycle): ?Carbon
    {
        $start = $periodStart->copy();

        return match ($cycle) {
            'monthly' => $start->addMonthNoOverflow(),
            'quarterly' => $start->addMonthsNoOverflow(3),
            'semiannually' => $start->addMonthsNoOverflow(6),
            'annually' => $start->addYearNoOverflow(),
            'biennially' => $start->addYearsNoOverflow(2),
            'triennially' => $start->addYearsNoOverflow(3),
            default => null,
        };
    }

    /** Return the start boundary for the cycle ending at the supplied exclusive end. */
    public static function periodStart(Carbon $periodEnd, string $cycle): ?Carbon
    {
        $end = $periodEnd->copy();

        return match ($cycle) {
            'monthly' => $end->subMonthNoOverflow(),
            'quarterly' => $end->subMonthsNoOverflow(3),
            'semiannually' => $end->subMonthsNoOverflow(6),
            'annually' => $end->subYearNoOverflow(),
            'biennially' => $end->subYearsNoOverflow(2),
            'triennially' => $end->subYearsNoOverflow(3),
            default => null,
        };
    }
}
