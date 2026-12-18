<?php

declare(strict_types=1);

namespace App\Services\Orders;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Human-friendly order numbers: ORD-YYYY-NNNNNN (e.g. ORD-2026-000123),
 * unique per year, allocated atomically with retry on collision.
 */
final class OrderNumber
{
    public static function next(?int $year = null): string
    {
        $year = $year ?? (int) now()->year;
        $lockKey = 'remitova-order-number-'.$year;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = Cache::lock($lockKey, 10)->block(5, function () use ($year): string {
                $max = DB::table('remitova_orders')
                    ->where('number', 'like', 'ORD-'.$year.'-%')
                    ->orderByDesc(DB::raw("CAST(SUBSTRING_INDEX(number, '-', -1) AS UNSIGNED)"))
                    ->value('number');
                $sequence = 1;
                if (is_string($max)) {
                    $tail = (int) substr($max, strrpos($max, '-') + 1);
                    $sequence = $tail + 1;
                }

                return sprintf('ORD-%d-%06d', $year, $sequence);
            });

            $exists = DB::table('remitova_orders')->where('number', $number)->exists();
            if (! $exists) {
                return $number;
            }
        }

        throw new RuntimeException('Unable to allocate a unique order number. Retry safely.');
    }
}
