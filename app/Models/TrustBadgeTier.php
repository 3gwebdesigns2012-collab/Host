<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrustBadgeTier extends Model
{
    protected $fillable = [
        'slug', 'name', 'icon', 'color_hex', 'min_points',
        'commission_discount_percent', 'perks', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'min_points' => 'integer',
        'commission_discount_percent' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function resolveForPoints(int $points): ?self
    {
        return self::query()
            ->where('is_active', true)
            ->where('min_points', '<=', $points)
            ->orderByDesc('min_points')
            ->first();
    }
}
