<?php
namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Resolves the slug a captive portal lives at (/connect/{slug}) to the reseller whose packages, payment
 * methods and vouchers it shows. A sales point created from the console gets its own slug
 * (e.g. kahawa-mtaani-lfkzz); the public portal API used to look the slug up in resellers only, so those
 * portals rendered but could never load their packages. Sales points win; the reseller's own slug still
 * works so older portals and the tests keep resolving.
 */
final class PortalSlug
{
    /** @return array{0: ?object, 1: ?object} [reseller row or null, sales point row or null] */
    public static function resolve(string $slug): array
    {
        $point = DB::table('sales_points')->where('slug', $slug)->first();
        $reseller = $point ? DB::table('resellers')->where('id', $point->reseller_id)->first() : null;
        $reseller ??= DB::table('resellers')->where('slug', $slug)->first();
        return [$reseller, $point];
    }

    /** Branding JSON saved for the portal at this slug (sales point branding, else none). */
    public static function branding(string $slug): ?array
    {
        [, $point] = self::resolve($slug);
        if (! $point) { return null; }
        $branding = json_decode((string)($point->branding ?: 'null'), true);
        return is_array($branding) ? $branding : null;
    }
}
