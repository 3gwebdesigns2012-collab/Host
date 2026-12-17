<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class ImageEnhancementSetting extends Model
{
    protected $fillable = [
        'slug', 'provider', 'api_key_encrypted', 'endpoint_url', 'cloud_name',
        'is_enabled', 'auto_enhance_on_upload', 'auto_orient_strip_exif',
        'auto_tone_balance', 'denoise_enabled', 'sharpen_enabled',
        'apply_bottom_left_watermark', 'convert_to_webp',
        'webp_quality', 'watermark_opacity', 'max_width_px',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'auto_enhance_on_upload' => 'boolean',
        'auto_orient_strip_exif' => 'boolean',
        'auto_tone_balance' => 'boolean',
        'denoise_enabled' => 'boolean',
        'sharpen_enabled' => 'boolean',
        'apply_bottom_left_watermark' => 'boolean',
        'convert_to_webp' => 'boolean',
        'webp_quality' => 'integer',
        'watermark_opacity' => 'integer',
        'max_width_px' => 'integer',
    ];

    public static function current(): self
    {
        return self::query()->firstOrCreate(['slug' => 'default'], [
            'provider' => 'gd',
            'is_enabled' => true,
            'auto_orient_strip_exif' => true,
            'auto_tone_balance' => true,
            'sharpen_enabled' => true,
            'apply_bottom_left_watermark' => true,
            'convert_to_webp' => true,
            'webp_quality' => 84,
            'watermark_opacity' => 85,
            'max_width_px' => 1600,
        ]);
    }

    public function setPlainApiKey(?string $key): void
    {
        $clean = trim((string) $key);
        if ($clean === '') {
            return;
        }
        $this->api_key_encrypted = Crypt::encryptString($clean);
    }

    public function getPlainApiKey(): string
    {
        if (empty($this->api_key_encrypted)) {
            return '';
        }
        try {
            return Crypt::decryptString((string) $this->api_key_encrypted);
        } catch (Throwable) {
            return '';
        }
    }
}
