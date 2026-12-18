<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;

class SalesAgentBannerTemplate extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name', 'slug', 'theme', 'platform', 'size_key', 'width', 'height',
        'headline', 'subheadline', 'cta_text', 'bg_primary', 'bg_secondary', 'accent_color',
        'suggested_caption', 'suggested_caption_sw', 'hashtags',
        'image_path', 'downloads_count', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'width' => 'integer',
        'height' => 'integer',
        'downloads_count' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
