<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantVideoBranding extends Model
{
    protected $fillable = [
        'tenant_id', 'studio_enabled', 'primary_color', 'secondary_color', 'accent_color',
        'flag_stripe_colors_json', 'default_banner_badge', 'logo_position', 'default_language',
        'legal_disclaimer', 'monthly_video_quota', 'max_duration_sec', 'max_upload_mb',
        'watermark_enabled', 'allow_ai_voiceover', 'allow_bg_removal',
        'enabled_platforms_json', 'script_system_prompt',
    ];

    protected $casts = [
        'studio_enabled' => 'boolean',
        'flag_stripe_colors_json' => 'array',
        'enabled_platforms_json' => 'array',
        'watermark_enabled' => 'boolean',
        'allow_ai_voiceover' => 'boolean',
        'allow_bg_removal' => 'boolean',
    ];

    public static function forTenant(int $tenantId): self
    {
        $row = self::query()->where('tenant_id', $tenantId)->first();
        if ($row) {
            return $row;
        }

        return new self([
            'tenant_id' => $tenantId,
            'studio_enabled' => true,
            'primary_color' => '#0b1325',
            'secondary_color' => '#15803d',
            'accent_color' => '#dc2626',
            'flag_stripe_colors_json' => ['#000000', '#dc2626', '#ffffff', '#15803d'],
            'default_banner_badge' => 'BEST MOTOR SITE IN AFRICA',
            'logo_position' => 'top-left',
            'default_language' => 'en',
            'monthly_video_quota' => 50,
            'max_duration_sec' => 60,
            'max_upload_mb' => 32,
            'watermark_enabled' => true,
            'allow_ai_voiceover' => true,
            'allow_bg_removal' => true,
            'enabled_platforms_json' => ['whatsapp', 'tiktok', 'instagram', 'facebook', 'x', 'linkedin', 'youtube', 'telegram', 'pinterest', 'email'],
        ]);
    }
}
