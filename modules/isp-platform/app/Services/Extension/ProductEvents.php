<?php

namespace App\Services\Extension;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Product analytics (AM.115): one row per console feature use, written by the console itself. The table is a plain
 * log; the feature_adoption insight aggregates it. Never throws - analytics must not break a page.
 */
final class ProductEvents
{
    private static ?bool $ready = null;

    public static function track(?int $resellerId, string $portal, string $feature, string $event = 'open', string $path = ''): void
    {
        try {
            if (self::$ready === null) { self::$ready = Schema::hasTable('product_events'); }
            if (! self::$ready) { return; }
            DB::table('product_events')->insert(['reseller_id' => $resellerId, 'feature' => mb_substr($portal.'.'.$feature, 0, 60), 'event' => mb_substr($event, 0, 60), 'path' => mb_substr($path, 0, 190), 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable) {
            // analytics are best-effort
        }
    }
}
