<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\Setting;
use Throwable;

/**
 * Pure-PHP GD Image Processing, Bottom-Left Logo Watermarking & Diagonal SOLD Ribbon Overlay.
 * Works on standard Hostinger shared hosting (PHP GD extension) with zero Node.js required.
 */
class ImageWatermarkService
{
    public function isWatermarkEnabled(): bool
    {
        return (bool) Setting::getValue('images.watermark_enabled', true);
    }

    public function resolveLogoFilePath(): ?string
    {
        $candidates = array_filter([
            (string) Setting::getValue('images.watermark_logo_path', ''),
            (string) Setting::getValue('email_branding.logo_path', ''),
            (string) Setting::getValue('general.logo_path', ''),
            'images/logo.png',
        ]);

        foreach ($candidates as $rel) {
            $clean = ltrim(trim($rel), '/');
            foreach ([public_path($clean), storage_path('app/public/'.preg_replace('#^storage/#', '', $clean))] as $abs) {
                if (is_file($abs) && is_readable($abs)) {
                    $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
                    if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                        return $abs;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Stamp the configured company logo (or a Remitova brand badge if no PNG is uploaded)
     * strictly into the BOTTOM-LEFT corner of an image file.
     */
    public function stampBottomLeftLogo(string $absoluteImagePath, int $opacity = 85): bool
    {
        if (! extension_loaded('gd') || ! is_file($absoluteImagePath) || ! is_writable($absoluteImagePath)) {
            return false;
        }

        try {
            $info = @getimagesize($absoluteImagePath);
            if (! $info) {
                return false;
            }
            [$imgW, $imgH, $mime] = [$info[0], $info[1], $info['mime'] ?? ''];
            $canvas = $this->loadGdImage($absoluteImagePath, $mime);
            if (! $canvas) {
                return false;
            }

            imagealphablending($canvas, true);
            imagesavealpha($canvas, true);

            $pad = max(10, (int) round(min($imgW, $imgH) * 0.025));
            $logoPath = $this->resolveLogoFilePath();
            $logoPlaced = false;
            $logoRightEdge = 0;
            $logoMidY = 0;

            if ($logoPath) {
                $lInfo = @getimagesize($logoPath);
                $logo = $lInfo ? $this->loadGdImage($logoPath, $lInfo['mime'] ?? '') : null;
                if ($logo && $lInfo[0] > 0 && $lInfo[1] > 0) {
                    $targetW = max(64, min((int) round($imgW * 0.22), 260));
                    $targetH = (int) round($targetW * ($lInfo[1] / $lInfo[0]));
                    if ($targetH > (int) round($imgH * 0.18)) {
                        $targetH = max(28, (int) round($imgH * 0.18));
                        $targetW = (int) round($targetH * ($lInfo[0] / $lInfo[1]));
                    }

                    $dstX = $pad;
                    $dstY = max($pad, $imgH - $targetH - $pad);

                    // Subtle dark backing plate for logo legibility on varied image backgrounds
                    $bgColor = imagecolorallocatealpha($canvas, 11, 19, 37, 52);
                    imagefilledrectangle($canvas, max(0, $dstX - 6), max(0, $dstY - 5), min($imgW, $dstX + $targetW + 6), min($imgH, $dstY + $targetH + 5), $bgColor);

                    $resized = imagecreatetruecolor($targetW, $targetH);
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    $trans = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                    imagefilledrectangle($resized, 0, 0, $targetW, $targetH, $trans);
                    imagecopyresampled($resized, $logo, 0, 0, 0, 0, $targetW, $targetH, $lInfo[0], $lInfo[1]);
                    imagecopy($canvas, $resized, $dstX, $dstY, 0, 0, $targetW, $targetH);
                    imagedestroy($resized);
                    imagedestroy($logo);

                    $logoPlaced = true;
                    $logoRightEdge = $dstX + $targetW + 6;
                    $logoMidY = $dstY + (int) ($targetH / 2);
                }
            }

            if ($logoPlaced) {
                // "Remitova" name stamped beside the logo, bottom-left corner.
                $brand = (string) Setting::getValue('general.site_name', 'REMITOVA');
                $font = $imgW >= 900 ? 5 : ($imgW >= 500 ? 3 : 2);
                $textW = imagefontwidth($font) * strlen($brand);
                $textH = imagefontheight($font);
                $tx = min($imgW - $textW - 14, $logoRightEdge + 12);
                $ty = max(4, min($imgH - $textH - 8, $logoMidY - (int) ($textH / 2)));
                $alpha = max(0, min(127, (int) round(127 - ($opacity * 1.1))));
                $plate = imagecolorallocatealpha($canvas, 11, 19, 37, $alpha);
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefilledrectangle($canvas, max(0, $tx - 7), max(0, $ty - 5), min($imgW, $tx + $textW + 7), min($imgH, $ty + $textH + 5), $plate);
                imagestring($canvas, $font, $tx, $ty, $brand, $white);

                return $this->saveGdImage($canvas, $absoluteImagePath, $mime, (int) Setting::getValue('images.quality', 85));
            }

            // Crisp built-in GD bottom-left Remitova badge fallback
            $brand = strtoupper((string) Setting::getValue('general.site_name', 'REMITOVA'));
            $font = $imgW >= 900 ? 5 : ($imgW >= 500 ? 3 : 2);
            $textW = imagefontwidth($font) * strlen($brand);
            $textH = imagefontheight($font);
            $boxW = $textW + 24;
            $boxH = $textH + 14;
            $dstX = $pad;
            $dstY = max($pad, $imgH - $boxH - $pad);

            $alpha = max(0, min(127, (int) round(127 - ($opacity * 1.1))));
            $bg = imagecolorallocatealpha($canvas, 11, 19, 37, $alpha);
            $red = imagecolorallocate($canvas, 220, 38, 38);
            $green = imagecolorallocate($canvas, 21, 128, 61);
            $white = imagecolorallocate($canvas, 255, 255, 255);

            imagefilledrectangle($canvas, $dstX, $dstY, $dstX + $boxW, $dstY + $boxH, $bg);
            imagefilledrectangle($canvas, $dstX, $dstY, $dstX + 5, $dstY + (int) ($boxH / 2), $red);
            imagefilledrectangle($canvas, $dstX, $dstY + (int) ($boxH / 2), $dstX + 5, $dstY + $boxH, $green);
            imagestring($canvas, $font, $dstX + 12, $dstY + 7, $brand, $white);

            return $this->saveGdImage($canvas, $absoluteImagePath, $mime, (int) Setting::getValue('images.quality', 85));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Strip EXIF metadata and fix JPEG orientation via GD re-encode.
     */
    public function stripExifAndAutoOrient(string $absoluteImagePath): bool
    {
        if (! extension_loaded('gd') || ! is_file($absoluteImagePath) || ! is_writable($absoluteImagePath)) {
            return false;
        }

        $info = @getimagesize($absoluteImagePath);
        if (! $info) {
            return false;
        }
        $mime = $info['mime'] ?? '';
        $canvas = $this->loadGdImage($absoluteImagePath, $mime);
        if (! $canvas) {
            return false;
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($absoluteImagePath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $rotated = match ($orientation) {
                3 => imagerotate($canvas, 180, 0),
                6 => imagerotate($canvas, -90, 0),
                8 => imagerotate($canvas, 90, 0),
                default => null,
            };
            if ($rotated) {
                imagedestroy($canvas);
                $canvas = $rotated;
            }
        }

        return $this->saveGdImage($canvas, $absoluteImagePath, $mime, (int) Setting::getValue('images.quality', 85));
    }

    protected function loadGdImage(string $path, string $mime): mixed
    {
        return match ($mime) {
            'image/jpeg', 'image/jpg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
            'image/gif' => @imagecreatefromgif($path),
            default => null,
        };
    }

    protected function saveGdImage(mixed $canvas, string $path, string $mime, int $quality = 85): bool
    {
        $q = max(40, min(98, $quality));
        $ok = match ($mime) {
            'image/jpeg', 'image/jpg' => @imagejpeg($canvas, $path, $q),
            'image/png' => @imagepng($canvas, $path, (int) round((100 - $q) / 11)),
            'image/webp' => function_exists('imagewebp') ? @imagewebp($canvas, $path, $q) : false,
            'image/gif' => @imagegif($canvas, $path),
            default => false,
        };
        imagedestroy($canvas);

        return (bool) $ok;
    }
}
