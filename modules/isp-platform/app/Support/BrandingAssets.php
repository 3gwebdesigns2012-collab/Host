<?php
namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Reseller logo and header-banner uploads for captive portals. Files live in storage/app/branding (outside the web root) and are streamed by route. */
final class BrandingAssets
{
    public const DISK = 'local';
    public const DIR = 'branding';
    public const MAX_KB = 512;
    public const BANNER_MAX_KB = 1536;
    /** Per-kind limits: a logo is small, a header banner is a wide photo that fills the brand band. */
    public const KINDS = [
        'logo' => ['prefix' => 'sp', 'label' => 'Logo', 'max_kb' => self::MAX_KB, 'max_side' => 2048],
        'banner' => ['prefix' => 'bn', 'label' => 'Banner', 'max_kb' => self::BANNER_MAX_KB, 'max_side' => 4096],
    ];
    /** Raster only: SVG can carry script and is never needed for a hotspot logo or banner. */
    private const EXTENSIONS = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];

    public static function store(UploadedFile $file, int $salesPointId, string $kind = 'logo'): string
    {
        $meta = self::KINDS[$kind] ?? self::KINDS['logo'];
        $ext = strtolower($file->getClientOriginalExtension());
        if (!isset(self::EXTENSIONS[$ext])) {
            throw new RuntimeException($meta['label'] . ' must be a PNG, JPEG or WebP image.');
        }
        if ($file->getSize() > $meta['max_kb'] * 1024) {
            throw new RuntimeException($meta['label'] . ' must be ' . $meta['max_kb'] . ' KB or smaller.');
        }
        $probe = @getimagesize($file->getRealPath());
        if ($probe === false || !in_array($probe['mime'], self::EXTENSIONS, true)) {
            throw new RuntimeException('The file is not a valid image.');
        }
        if ($probe[0] < 32 || $probe[1] < 32 || $probe[0] > $meta['max_side'] || $probe[1] > $meta['max_side']) {
            throw new RuntimeException($meta['label'] . ' dimensions must be between 32×32 and ' . $meta['max_side'] . '×' . $meta['max_side'] . ' pixels.');
        }
        $name = $meta['prefix'] . $salesPointId . '-' . Str::lower(Str::random(12)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        Storage::disk(self::DISK)->putFileAs(self::DIR, $file, $name);
        return '/branding/' . $name;
    }

    /** Returns [absolutePath, mime] for a validated public filename, or null. */
    public static function resolve(string $file): ?array
    {
        if (!preg_match('/^(?:sp|bn)\d+-[a-z0-9]{12}\.(png|jpg|webp)$/', $file)) { return null; }
        $path = Storage::disk(self::DISK)->path(self::DIR . '/' . $file);
        if (!is_file($path)) { return null; }
        return [$path, self::EXTENSIONS[pathinfo($file, PATHINFO_EXTENSION)]];
    }
}
