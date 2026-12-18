<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantBranding extends Model
{
    protected $table = 'tenant_branding';

    protected $fillable = [
        'tenant_id', 'brand_name', 'tagline', 'logo_path', 'logo_dark_path', 'favicon_path', 'og_image_path',
        'primary_color', 'secondary_color', 'accent_color', 'flag_gradient_css', 'font_family', 'theme_key',
        'header_style', 'footer_style', 'hero_style', 'hero_headline', 'hero_subtitle', 'brand_voice',
        'email_header_html', 'email_footer_html', 'email_sender_name', 'email_sender_address',
        'email_signature_html', 'sms_sender_id', 'whatsapp_number', 'support_phone', 'support_email',
        'physical_address', 'postal_address', 'legal_entity_name', 'registration_number', 'tax_pin',
        'social_links_json', 'logo_svg_custom', 'version_history_json', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'social_links_json' => 'array',
            'version_history_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Save a version snapshot (up to 15 snapshots) before applying brand edits.
     */
    public function pushVersionSnapshot(?int $userId = null): void
    {
        $history = (array) ($this->version_history_json ?? []);
        array_unshift($history, [
            'saved_at' => now()->toIso8601String(),
            'user_id' => $userId,
            'brand_name' => $this->brand_name,
            'tagline' => $this->tagline,
            'primary_color' => $this->primary_color,
            'secondary_color' => $this->secondary_color,
            'accent_color' => $this->accent_color,
            'font_family' => $this->font_family,
            'theme_key' => $this->theme_key,
            'header_style' => $this->header_style,
            'footer_style' => $this->footer_style,
            'hero_style' => $this->hero_style,
            'logo_path' => $this->logo_path,
            'logo_dark_path' => $this->logo_dark_path,
        ]);
        $this->version_history_json = array_slice($history, 0, 15);
    }
}
