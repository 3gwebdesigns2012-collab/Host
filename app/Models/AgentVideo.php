<?php
namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgentVideo extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'agent_id', 'template_id', 'share_token', 'title', 'headline_text',
        'subheadline_text', 'banner_tag', 'aspect_ratio', 'duration_sec', 'language_code',
        'bg_removal_mode', 'video_ai_enhanced', 'voice_ai_enhanced', 'referral_badge_side',
        'referral_code_shown', 'export_format', 'export_preset_slug', 'video_path',
        'thumbnail_path', 'script_text', 'status', 'is_demo', 'views_count',
        'downloads_count', 'shares_count', 'clicks_count', 'conversions_count', 'attributed_revenue',
    ];

    protected $casts = [
        'video_ai_enhanced' => 'boolean',
        'voice_ai_enhanced' => 'boolean',
        'is_demo' => 'boolean',
        'attributed_revenue' => 'decimal:2',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(VideoTemplate::class, 'template_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }

    public function shareEvents(): HasMany
    {
        return $this->hasMany(VideoShareEvent::class, 'agent_video_id');
    }
}
