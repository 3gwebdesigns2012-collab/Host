<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoTemplate extends Model
{
    protected $fillable = [
        'tenant_id', 'category_id', 'slug', 'title', 'headline_template',
        'subheadline_template', 'banner_tag', 'cta_template', 'style_preset',
        'backdrop_image', 'default_tone', 'default_duration_sec', 'default_aspect_ratio',
        'referral_badge_position', 'show_live_ticker', 'show_flag_ribbon', 'show_qr_code',
        'allow_text_edit', 'is_featured', 'is_active', 'tags_json',
        'views_count', 'downloads_count', 'shares_count', 'rating_avg', 'version',
    ];

    protected $casts = [
        'show_live_ticker' => 'boolean',
        'show_flag_ribbon' => 'boolean',
        'show_qr_code' => 'boolean',
        'allow_text_edit' => 'boolean',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'tags_json' => 'array',
        'rating_avg' => 'decimal:2',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(VideoTemplateCategory::class, 'category_id');
    }

    /**
     * Resolve dynamic per-tenant & per-agent placeholders cleanly.
     */
    public function interpolate(string $raw, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{'.$k.'}'] = (string) $v;
        }

        return strtr($raw, $map);
    }
}
