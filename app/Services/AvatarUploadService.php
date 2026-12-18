<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\User;
use App\Support\UploadErrorMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Pure-PHP profile avatar uploader stored directly under public/uploads/avatars/
 * (zero php-fileinfo / symlink / Imagick dependency for shared hosting compatibility).
 * Automatically EXIF-orients and resizes large phone selfies to a fast 512px max image via GD.
 */
class AvatarUploadService
{
    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private const MAX_DIMENSION = 512;

    /**
     * Validate, orient, resize (when GD can decode), store a user avatar, delete previous local avatar,
     * and return the public path (/uploads/avatars/...).
     */
    public function store(User $user, UploadedFile $file): string
    {
        if (! $file->isValid()) {
            throw new RuntimeException(UploadErrorMessage::describe($file->getError()));
        }

        @ini_set('memory_limit', '256M');

        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: 'jpg'));
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            $ext = 'jpg';
        }

        $dir = public_path('uploads/avatars');
        if (! File::isDirectory($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Avatar upload directory (public/uploads/avatars) is not writable.');
        }

        $baseName = 'u'.$user->id.'_'.now()->format('YmdHis').'_'.Str::lower(Str::random(6));
        $realPath = $file->getRealPath();
        $savedName = null;

        // Optimize non-GIF images to max 512x512 in memory so 10 MB phone photos become crisp ~40 KB files
        if ($ext !== 'gif' && $realPath && is_file($realPath) && extension_loaded('gd')) {
            try {
                $savedName = $this->saveOptimizedAvatarGd($realPath, $dir, $baseName, $ext);
            } catch (\Throwable) {
                $savedName = null;
            }
        }

        if ($savedName === null) {
            $savedName = "{$baseName}.{$ext}";
            $file->move($dir, $savedName);
        }

        $this->deleteLocal($user->avatar);

        return '/uploads/avatars/'.$savedName;
    }

    /**
     * Return a human-readable error if PHP dropped $_FILES[$field] due to upload_max_filesize / interruption.
     */
    public static function rawPhpUploadError(string $field = 'avatar'): ?string
    {
        if (! isset($_FILES[$field]['error']) || is_array($_FILES[$field]['error'])) {
            return null;
        }
        $code = (int) $_FILES[$field]['error'];
        if ($code === UPLOAD_ERR_OK || $code === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return UploadErrorMessage::describe($code);
    }

    private function saveOptimizedAvatarGd(string $sourcePath, string $dir, string $baseName, string $preferredExt): ?string
    {
        $info = @getimagesize($sourcePath);
        if (! $info || empty($info[0]) || empty($info[1]) || ($info[0] * $info[1]) > 48_000_000) {
            return null;
        }

        $type = $info[2];
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
            default => false,
        };
        if (! $src) {
            return null;
        }

        // Auto-orient smartphone selfies using EXIF
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            try {
                $exif = @exif_read_data($sourcePath);
                $angle = match ((int) ($exif['Orientation'] ?? 1)) {
                    3 => 180,
                    6 => -90,
                    8 => 90,
                    default => 0,
                };
                if ($angle !== 0) {
                    $rot = @imagerotate($src, $angle, 0);
                    if ($rot) {
                        imagedestroy($src);
                        $src = $rot;
                    }
                }
            } catch (\Throwable) {
            }
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1.0, self::MAX_DIMENSION / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        if (! $dst) {
            imagedestroy($src);

            return null;
        }

        $keepAlpha = in_array($type, [IMAGETYPE_PNG, IMAGETYPE_WEBP], true) && in_array($preferredExt, ['png', 'webp'], true);
        if ($keepAlpha) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $trans = imagecolorallocatealpha($dst, 255, 255, 255, 127);
            imagefilledrectangle($dst, 0, 0, $nw, $nh, $trans);
        } else {
            $bg = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $nw, $nh, $bg);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        $outExt = function_exists('imagewebp') ? 'webp' : ($keepAlpha ? 'png' : 'jpg');
        $outName = "{$baseName}.{$outExt}";
        $outAbs = "{$dir}/{$outName}";

        $ok = match ($outExt) {
            'webp' => @imagewebp($dst, $outAbs, 84),
            'png' => @imagepng($dst, $outAbs, 6),
            default => @imagejpeg($dst, $outAbs, 86),
        };
        imagedestroy($dst);

        return ($ok && is_file($outAbs) && filesize($outAbs) > 0) ? $outName : null;
    }

    /**
     * Safely delete an existing local uploaded avatar (leaves external OAuth URLs untouched).
     */
    public function deleteLocal(?string $path): void
    {
        if (! $path || ! str_starts_with($path, '/uploads/avatars/')) {
            return;
        }
        $full = public_path(ltrim($path, '/'));
        if (File::isFile($full)) {
            @File::delete($full);
        }
    }

    public static function validateExtension(UploadedFile $file): bool
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());

        return in_array($ext, self::ALLOWED_EXTENSIONS, true);
    }
}
