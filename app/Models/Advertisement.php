<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Advertisement extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name', 'slug', 'slot', 'ad_type', 'image_path', 'headline', 'cta_text',
        'target_url', 'open_in_new_tab', 'code_snippet', 'device_scope', 'page_scope',
        'priority', 'impressions', 'clicks', 'starts_at', 'ends_at', 'is_active',
    ];

    protected $casts = [
        'open_in_new_tab' => 'boolean',
        'priority' => 'integer',
        'impressions' => 'integer',
        'clicks' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function scopeLiveForSlot(Builder $q, string $slot): Builder
    {
        $now = now();

        return $q->where('slot', $slot)
            ->where('is_active', true)
            ->where(fn ($sub) => $sub->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($sub) => $sub->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderByDesc('priority')
            ->orderBy('id');
    }

    public function ctrPercent(): float
    {
        if ($this->impressions <= 0) {
            return 0.0;
        }

        return round(($this->clicks / $this->impressions) * 100, 2);
    }
}
