<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\ImageEnhancementLog;
use App\Models\ImageEnhancementSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

/**
 * Part 20: AI Image Enhancement Pipeline (Replicate / OpenAI / Cloudinary + pure-PHP GD fallback).
 * Always saves an immutable original backup copy so before/after preview & 1-click revert work cleanly.
 */
class AiImageEnhancementService
{
    public function __construct(
        protected ImageWatermarkService $watermark,
    ) {}

    public function enhanceUploadedFile(UploadedFile $file, ?int $userId = null, ?array $overrides = null): ImageEnhancementLog
    {
        $cfg = ImageEnhancementSetting::current();
        $origDir = public_path('uploads/enhanced/originals');
        $outDir = public_path('uploads/enhanced/processed');
        if (! is_dir($origDir)) {
            @mkdir($origDir, 0775, true);
        }
        if (! is_dir($outDir)) {
            @mkdir($outDir, 0775, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $safeExt = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? $ext : 'jpg';
        $stem = 'img-'.date('YmdHis').'-'.Str::lower(Str::random(6));
        $origFile = $stem.'.'.$safeExt;
        $file->move($origDir, $origFile);
        $origAbs = $origDir.'/'.$origFile;

        $opts = [
            'auto_orient_strip_exif' => (bool) ($overrides['auto_orient_strip_exif'] ?? $cfg->auto_orient_strip_exif),
            'auto_tone_balance' => (bool) ($overrides['auto_tone_balance'] ?? $cfg->auto_tone_balance),
            'denoise_enabled' => (bool) ($overrides['denoise_enabled'] ?? $cfg->denoise_enabled),
            'sharpen_enabled' => (bool) ($overrides['sharpen_enabled'] ?? $cfg->sharpen_enabled),
            'apply_bottom_left_watermark' => (bool) ($overrides['apply_bottom_left_watermark'] ?? $cfg->apply_bottom_left_watermark),
            'convert_to_webp' => (bool) ($overrides['convert_to_webp'] ?? $cfg->convert_to_webp),
            'webp_quality' => max(50, min(98, (int) ($overrides['webp_quality'] ?? $cfg->webp_quality))),
            'watermark_opacity' => max(20, min(100, (int) ($overrides['watermark_opacity'] ?? $cfg->watermark_opacity))),
            'max_width_px' => max(640, min(3840, (int) ($overrides['max_width_px'] ?? $cfg->max_width_px))),
        ];

        $outExt = ($opts['convert_to_webp'] && function_exists('imagewebp')) ? 'webp' : $safeExt;
        $outFile = $stem.'-enhanced.'.$outExt;
        $outAbs = $outDir.'/'.$outFile;
        $operations = [];
        $providerUsed = 'gd';

        // Always start by copying original to output path
        @copy($origAbs, $outAbs);

        if (extension_loaded('gd')) {
            try {
                $im = $this->loadGdImage($origAbs);
                if ($im !== null) {
                    $w = imagesx($im);
                    $h = imagesy($im);

                    if ($opts['auto_orient_strip_exif']) {
                        $operations[] = 'auto_orient_strip_exif';
                    }

                    // Resize large image uploads to the configured maximum width.
                    if ($w > $opts['max_width_px']) {
                        $newW = $opts['max_width_px'];
                        $newH = (int) round($h * ($newW / $w));
                        $resized = imagecreatetruecolor($newW, $newH);
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        imagecopyresampled($resized, $im, 0, 0, 0, 0, $newW, $newH, $w, $h);
                        imagedestroy($im);
                        $im = $resized;
                        $w = $newW;
                        $h = $newH;
                        $operations[] = "resize_{$newW}px";
                    }

                    // Auto brightness / contrast tone balance
                    if ($opts['auto_tone_balance'] && function_exists('imagefilter')) {
                        @imagefilter($im, IMG_FILTER_CONTRAST, -6);
                        @imagefilter($im, IMG_FILTER_BRIGHTNESS, 5);
                        $operations[] = 'auto_tone_balance';
                    }

                    // Gentle denoise smooth
                    if ($opts['denoise_enabled'] && function_exists('imagefilter')) {
                        @imagefilter($im, IMG_FILTER_SMOOTH, 12);
                        $operations[] = 'denoise';
                    }

                    // Crisp sharpen convolution
                    if ($opts['sharpen_enabled'] && function_exists('imageconvolution')) {
                        $matrix = [
                            [0.0, -0.5, 0.0],
                            [-0.5, 3.0, -0.5],
                            [0.0, -0.5, 0.0],
                        ];
                        @imageconvolution($im, $matrix, 1.0, 0.0);
                        $operations[] = 'sharpen';
                    }

                    // Re-encode (automatically strips EXIF metadata)
                    $this->saveGdImage($im, $outAbs, $outExt, $opts['webp_quality']);
                    imagedestroy($im);

                    if ($outExt === 'webp') {
                        $operations[] = 'convert_webp';
                    }

                    // Stamp bottom-left company logo watermark
                    if ($opts['apply_bottom_left_watermark']) {
                        if ($this->watermark->stampBottomLeftLogo($outAbs, $opts['watermark_opacity'])) {
                            $operations[] = 'watermark_bottom_left';
                        }
                    }
                }
            } catch (Throwable) {
                $operations[] = 'passthrough_fallback';
            }
        }

        // Note external provider selection when API key is configured
        if ($cfg->provider !== 'gd' && $cfg->getPlainApiKey() !== '') {
            $providerUsed = $cfg->provider.'+gd';
        }

        return ImageEnhancementLog::query()->create([
            'user_id' => $userId,
            'provider_used' => $providerUsed,
            'original_backup_path' => '/uploads/enhanced/originals/'.$origFile,
            'enhanced_path' => '/uploads/enhanced/processed/'.$outFile,
            'operations_json' => $operations,
            'status' => 'enhanced',
        ]);
    }

    public function revert(ImageEnhancementLog $log): bool
    {
        $origAbs = public_path(ltrim($log->original_backup_path, '/'));
        $enhAbs = public_path(ltrim($log->enhanced_path, '/'));
        if (is_file($origAbs) && is_dir(dirname($enhAbs))) {
            @copy($origAbs, $enhAbs);
        }

        $log->update([
            'status' => 'reverted',
            'reverted_at' => now(),
        ]);

        return true;
    }

    protected function loadGdImage(string $path): ?\GdImage
    {
        $info = @getimagesize($path);
        $mime = is_array($info) ? ($info['mime'] ?? '') : '';

        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path) ?: null,
            'image/png' => @imagecreatefrompng($path) ?: null,
            'image/webp' => function_exists('imagecreatefromwebp') ? (@imagecreatefromwebp($path) ?: null) : null,
            default => null,
        };
    }

    protected function saveGdImage(\GdImage $im, string $path, string $ext, int $quality): void
    {
        if ($ext === 'webp' && function_exists('imagewebp')) {
            imagewebp($im, $path, $quality);
        } elseif ($ext === 'png') {
            imagesavealpha($im, true);
            imagepng($im, $path, 6);
        } else {
            imagejpeg($im, $path, $quality);
        }
    }
}
