<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\Setting;
use App\Support\BrandingConfig;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Upload-Only Video Processing Service.
 * - Strictly rejects external video URLs (YouTube/Vimeo/TikTok/direct links).
 * - Enforces tight server-space caps: default 10 MB max file size & 3 minutes (180s) max duration.
 * - Probes duration via ffprobe when present, with pure-PHP MP4/MOV/M4V (mvhd atom) & WebM (EBML) fallback
 *   so duration limits work reliably even on shared hosting without ffprobe.
 * - Removes duplicate raw originals after successful ffmpeg processing to prevent wasting disk space.
 */
class VideoProcessingService
{
    public const ALLOWED_EXTENSIONS = ['mp4', 'mov', 'webm', 'm4v'];

    public const DEFAULT_MAX_MB = 10;

    public const DEFAULT_MAX_DURATION_SECONDS = 180;

    public function maxUploadMb(): int
    {
        $pkgSetting = Setting::getValue('packages.max_video_size_mb', null);
        $raw = $pkgSetting !== null && $pkgSetting !== ''
            ? (int) $pkgSetting
            : (int) Setting::getValue('media.video_max_mb', self::DEFAULT_MAX_MB);

        if ($raw <= 0) {
            $raw = self::DEFAULT_MAX_MB;
        }

        return max(1, min(250, $raw));
    }

    public function maxDurationSeconds(): int
    {
        $raw = (int) Setting::getValue('packages.max_video_duration_seconds', self::DEFAULT_MAX_DURATION_SECONDS);
        if ($raw <= 0) {
            $raw = self::DEFAULT_MAX_DURATION_SECONDS;
        }

        return max(15, min(1800, $raw));
    }

    public function maxDurationLabel(): string
    {
        $secs = $this->maxDurationSeconds();
        if ($secs % 60 === 0) {
            $mins = (int) ($secs / 60);

            return $mins === 1 ? '1 minute' : "{$mins} minutes";
        }
        if ($secs > 60) {
            $mins = (int) floor($secs / 60);
            $rem = $secs % 60;

            return "{$mins}m {$rem}s";
        }

        return "{$secs} seconds";
    }

    public function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $mins = (int) floor($seconds / 60);
        $rem = $seconds % 60;

        return sprintf('%d:%02d', $mins, $rem);
    }

    public function isExternalUrl(string $value): bool
    {
        return (bool) preg_match('#^(https?:)?//|youtube\.com|youtu\.be|vimeo\.com|tiktok\.com#i', trim($value));
    }

    /**
     * Validate a single uploaded video file against extension, max MB (default 10 MB),
     * and max duration (default 3 minutes / 180 seconds) BEFORE permanently storing it.
     *
     * @return array{valid:bool,error:?string,duration_seconds:?int}
     */
    public function validateUploadedVideo(UploadedFile $file, ?float $declaredDurationSeconds = null): array
    {
        $name = $file->getClientOriginalName() ?: 'video';
        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return [
                'valid' => false,
                'error' => "Supported video formats: MP4, MOV, WebM, M4V only (\"{$name}\" rejected).",
                'duration_seconds' => null,
            ];
        }

        $maxMb = $this->maxUploadMb();
        $maxBytes = $maxMb * 1024 * 1024;
        $sizeBytes = (int) ($file->getSize() ?: 0);
        if ($sizeBytes > $maxBytes) {
            $actualMb = number_format($sizeBytes / (1024 * 1024), 1);

            return [
                'valid' => false,
                'error' => "Video \"{$name}\" is {$actualMb} MB, which exceeds the {$maxMb} MB maximum per video to conserve server space.",
                'duration_seconds' => null,
            ];
        }

        $maxSecs = $this->maxDurationSeconds();
        $realPath = $file->getRealPath();
        $probed = ($realPath && is_file($realPath)) ? $this->probeDuration($realPath) : null;

        if ($probed !== null && $probed > $maxSecs) {
            return [
                'valid' => false,
                'error' => "Video \"{$name}\" is {$this->formatDuration($probed)} long, exceeding the {$this->maxDurationLabel()} ({$maxSecs}s) maximum per video.",
                'duration_seconds' => $probed,
            ];
        }

        if ($declaredDurationSeconds !== null && is_finite($declaredDurationSeconds) && $declaredDurationSeconds > 0) {
            $declaredInt = (int) ceil($declaredDurationSeconds);
            if ($declaredInt > $maxSecs) {
                return [
                    'valid' => false,
                    'error' => "Video \"{$name}\" is {$this->formatDuration($declaredInt)} long, exceeding the {$this->maxDurationLabel()} ({$maxSecs}s) maximum per video.",
                    'duration_seconds' => $declaredInt,
                ];
            }
            if ($probed === null) {
                $probed = $declaredInt;
            }
        }

        return [
            'valid' => true,
            'error' => null,
            'duration_seconds' => $probed,
        ];
    }

    public function hasFfmpeg(): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (in_array('proc_open', $disabled, true)) {
            return false;
        }

        $proc = @proc_open('command -v ffmpeg', [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            return false;
        }
        $out = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        return $code === 0 && $out !== '';
    }

    /**
     * Store an uploaded video file, auto-enhance if ffmpeg is installed, and stamp
     * the company logo at the bottom-left corner. Removes duplicate raw originals after processing.
     *
     * @return array{path:string,original_path:string,enhanced:bool,watermarked:bool,duration_seconds:?int,size_bytes:int,processor:string}
     */
    public function processUpload(UploadedFile $file, string $labelPrefix = 'video', ?float $declaredDurationSeconds = null): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'mp4');
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            $ext = 'mp4';
        }

        $origDir = public_path('uploads/videos/originals');
        $procDir = public_path('uploads/videos/processed');
        if (! is_dir($origDir)) {
            @mkdir($origDir, 0755, true);
        }
        if (! is_dir($procDir)) {
            @mkdir($procDir, 0755, true);
        }

        $baseName = Str::slug(Str::limit($labelPrefix, 40, '')) ?: 'video';
        $unique = $baseName.'-'.date('YmdHis').'-'.Str::lower(Str::random(6));
        $origFilename = $unique.'.'.$ext;

        $file->move($origDir, $origFilename);
        $origAbs = $origDir.DIRECTORY_SEPARATOR.$origFilename;
        $origRel = '/uploads/videos/originals/'.$origFilename;

        $probedDuration = $this->probeDuration($origAbs);
        if ($probedDuration === null && $declaredDurationSeconds !== null && $declaredDurationSeconds > 0) {
            $probedDuration = (int) ceil($declaredDurationSeconds);
        }
        $maxSecs = $this->maxDurationSeconds();
        if ($probedDuration !== null && $probedDuration > $maxSecs) {
            @unlink($origAbs);
            throw new \RuntimeException("Video duration ({$this->formatDuration($probedDuration)}) exceeds the {$this->maxDurationLabel()} limit.");
        }

        $maxBytes = $this->maxUploadMb() * 1024 * 1024;
        $origSize = is_file($origAbs) ? (int) filesize($origAbs) : 0;
        if ($origSize > $maxBytes) {
            @unlink($origAbs);
            throw new \RuntimeException("Video exceeds the {$this->maxUploadMb()} MB size limit.");
        }

        $shouldEnhance = filter_var(Setting::getValue('media.video_auto_enhance', '1'), FILTER_VALIDATE_BOOLEAN);
        $shouldWatermark = filter_var(Setting::getValue('media.video_watermark_bottom_left', '1'), FILTER_VALIDATE_BOOLEAN);

        if (! $this->hasFfmpeg() || (! $shouldEnhance && ! $shouldWatermark)) {
            return [
                'path' => $origRel,
                'original_path' => $origRel,
                'enhanced' => false,
                'watermarked' => false,
                'duration_seconds' => $probedDuration,
                'size_bytes' => $origSize,
                'processor' => 'direct-upload-with-player-logo-overlay',
            ];
        }

        $procFilename = $unique.'-enhanced.mp4';
        $procAbs = $procDir.DIRECTORY_SEPARATOR.$procFilename;
        $logoAbs = $shouldWatermark ? $this->resolveLogoAbsolutePath() : null;

        $enhancedApplied = false;
        $watermarkApplied = false;

        $cmdParts = ['ffmpeg', '-y', '-i', escapeshellarg($origAbs)];
        $vfChain = [];

        if ($shouldEnhance) {
            $vfChain[] = 'eq=contrast=1.06:brightness=0.02:saturation=1.12';
            $vfChain[] = 'unsharp=5:5:0.75:3:3:0.35';
            $vfChain[] = 'scale=trunc(iw/2)*2:trunc(ih/2)*2';
            $enhancedApplied = true;
        }

        if ($logoAbs && is_file($logoAbs)) {
            $cmdParts[] = '-i';
            $cmdParts[] = escapeshellarg($logoAbs);
            $baseFilter = ! empty($vfChain) ? '[0:v]'.implode(',', $vfChain).'[base]' : '[0:v]null[base]';
            // Stamp company logo cleanly in the BOTTOM-LEFT corner (20px padding from left & bottom)
            $complex = $baseFilter.';[1:v]scale=130:-1,format=rgba,colorchannelmixer=aa=0.88[wm];[base][wm]overlay=20:main_h-overlay_h-20[outv]';
            $cmdParts[] = '-filter_complex';
            $cmdParts[] = escapeshellarg($complex);
            $cmdParts[] = '-map';
            $cmdParts[] = escapeshellarg('[outv]');
            $cmdParts[] = '-map';
            $cmdParts[] = escapeshellarg('0:a?');
            $watermarkApplied = true;
        } elseif (! empty($vfChain)) {
            $cmdParts[] = '-vf';
            $cmdParts[] = escapeshellarg(implode(',', $vfChain));
        }

        $cmdParts = array_merge($cmdParts, [
            '-t', (string) $maxSecs,
            '-c:v', 'libx264', '-preset', 'fast', '-crf', '24',
            '-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart',
            escapeshellarg($procAbs),
        ]);

        $proc = @proc_open(implode(' ', $cmdParts), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $ok = false;
        if (is_resource($proc)) {
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $ok = proc_close($proc) === 0 && is_file($procAbs) && filesize($procAbs) > 0;
        }

        if ($ok) {
            $procDuration = $this->probeDuration($procAbs) ?? $probedDuration;
            $procSize = (int) filesize($procAbs);
            // Delete duplicate raw original to save server storage space
            if (is_file($origAbs)) {
                @unlink($origAbs);
            }

            return [
                'path' => '/uploads/videos/processed/'.$procFilename,
                'original_path' => '/uploads/videos/processed/'.$procFilename,
                'enhanced' => $enhancedApplied,
                'watermarked' => $watermarkApplied,
                'duration_seconds' => $procDuration,
                'size_bytes' => $procSize,
                'processor' => 'ffmpeg',
            ];
        }

        if (is_file($procAbs)) {
            @unlink($procAbs);
        }

        return [
            'path' => $origRel,
            'original_path' => $origRel,
            'enhanced' => false,
            'watermarked' => false,
            'duration_seconds' => $probedDuration,
            'size_bytes' => $origSize,
            'processor' => 'fallback-direct-upload',
        ];
    }

    /**
     * Safely delete an uploaded video stored under public/uploads/videos/.
     */
    public function deleteStoredVideo(?string $relativePath): bool
    {
        $rel = ltrim(str_replace('\\', '/', (string) $relativePath), '/');
        if ($rel === '' || ! str_starts_with($rel, 'uploads/videos/') || str_contains($rel, '..')) {
            return false;
        }

        $abs = public_path($rel);
        if (is_file($abs)) {
            return @unlink($abs);
        }

        return false;
    }

    private function resolveLogoAbsolutePath(): ?string
    {
        $logoRel = BrandingConfig::site()['logo_path'] ?? '';
        if ($logoRel === '') {
            return null;
        }
        $candidate = public_path(ltrim($logoRel, '/'));
        if (is_file($candidate) && is_readable($candidate)) {
            return $candidate;
        }

        return null;
    }

    /**
     * Determine video duration in seconds via ffprobe, with pure-PHP binary MP4/MOV/M4V & WebM fallbacks.
     */
    public function probeDuration(string $absPath): ?int
    {
        if (! is_file($absPath) || ! is_readable($absPath)) {
            return null;
        }

        $ffprobeDuration = $this->probeViaFfprobe($absPath);
        if ($ffprobeDuration !== null) {
            return $ffprobeDuration;
        }

        $mp4Duration = $this->parseMp4DurationSeconds($absPath);
        if ($mp4Duration !== null) {
            return $mp4Duration;
        }

        return $this->parseWebmDurationSeconds($absPath);
    }

    private function probeViaFfprobe(string $absPath): ?int
    {
        if (! function_exists('proc_open')) {
            return null;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (in_array('proc_open', $disabled, true)) {
            return null;
        }

        $cmd = 'ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 '.escapeshellarg($absPath);
        $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            return null;
        }
        $out = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($code === 0 && is_numeric($out) && (float) $out > 0) {
            return (int) ceil((float) $out);
        }

        return null;
    }

    /**
     * Pure-PHP ISO-BMFF (MP4 / MOV / M4V) `moov` -> `mvhd` box parser.
     * Supports both 32-bit (v0) and 64-bit (v1) movie header atoms and faststart or trailing moov boxes.
     */
    private function parseMp4DurationSeconds(string $absPath): ?int
    {
        $fp = @fopen($absPath, 'rb');
        if (! $fp) {
            return null;
        }

        try {
            $fileSize = (int) filesize($absPath);
            if ($fileSize < 32) {
                return null;
            }

            $offset = 0;
            $iterations = 0;
            while ($offset + 8 <= $fileSize && $iterations < 512) {
                $iterations++;
                if (fseek($fp, $offset) !== 0) {
                    break;
                }
                $hdr = fread($fp, 8);
                if ($hdr === false || strlen($hdr) < 8) {
                    break;
                }
                $unpacked = unpack('Nsize/a4type', $hdr);
                if (! $unpacked) {
                    break;
                }
                $boxSize = (int) $unpacked['size'];
                $boxType = (string) $unpacked['type'];
                $headerLen = 8;

                if ($boxSize === 1) {
                    $ext = fread($fp, 8);
                    if ($ext === false || strlen($ext) < 8) {
                        break;
                    }
                    $extParts = unpack('Nhi/Nlo', $ext);
                    $boxSize = ($extParts['hi'] * 4294967296) + $extParts['lo'];
                    $headerLen = 16;
                } elseif ($boxSize === 0) {
                    $boxSize = $fileSize - $offset;
                }

                if ($boxSize < $headerLen || $offset + $boxSize > $fileSize + 1) {
                    break;
                }

                if ($boxType === 'moov') {
                    $innerStart = $offset + $headerLen;
                    $innerEnd = min($fileSize, $offset + $boxSize);
                    $dur = $this->findMvhdDuration($fp, $innerStart, $innerEnd);
                    if ($dur !== null) {
                        return $dur;
                    }
                    break;
                }

                $offset += $boxSize;
            }
        } finally {
            fclose($fp);
        }

        return null;
    }

    /**
     * Scan direct children of `moov` for `mvhd` and return duration in whole seconds (ceiling).
     *
     * @param  resource  $fp
     */
    private function findMvhdDuration($fp, int $start, int $end): ?int
    {
        $pos = $start;
        $steps = 0;
        while ($pos + 8 <= $end && $steps < 256) {
            $steps++;
            if (fseek($fp, $pos) !== 0) {
                return null;
            }
            $hdr = fread($fp, 8);
            if ($hdr === false || strlen($hdr) < 8) {
                return null;
            }
            $u = unpack('Nsize/a4type', $hdr);
            if (! $u) {
                return null;
            }
            $size = (int) $u['size'];
            $type = (string) $u['type'];
            if ($size < 8) {
                return null;
            }

            if ($type === 'mvhd') {
                $payload = fread($fp, min(36, $size - 8));
                if ($payload === false || strlen($payload) < 20) {
                    return null;
                }
                $version = ord($payload[0]);
                if ($version === 0 && strlen($payload) >= 20) {
                    $m = unpack('Ntimescale/Nduration', substr($payload, 12, 8));
                    $ts = (float) ($m['timescale'] ?? 0);
                    $dur = (float) ($m['duration'] ?? 0);
                    if ($ts > 0 && $dur > 0) {
                        return (int) ceil($dur / $ts);
                    }
                } elseif ($version === 1 && strlen($payload) >= 32) {
                    $m = unpack('Ntimescale/Ndhi/Ndlo', substr($payload, 20, 12));
                    $ts = (float) ($m['timescale'] ?? 0);
                    $dur = ((float) ($m['dhi'] ?? 0) * 4294967296.0) + (float) ($m['dlo'] ?? 0);
                    if ($ts > 0 && $dur > 0) {
                        return (int) ceil($dur / $ts);
                    }
                }

                return null;
            }

            $pos += $size;
        }

        return null;
    }

    /**
     * Pure-PHP lightweight WebM / Matroska EBML header duration scanner (reads up to first 64 KB).
     */
    private function parseWebmDurationSeconds(string $absPath): ?int
    {
        $fp = @fopen($absPath, 'rb');
        if (! $fp) {
            return null;
        }
        $chunk = fread($fp, 65536);
        fclose($fp);

        if ($chunk === false || strlen($chunk) < 16 || ! str_starts_with($chunk, "\x1A\x45\xDF\xA3")) {
            return null;
        }

        // Default Matroska TimestampScale is 1,000,000 ns (1 ms per tick)
        $scaleNs = 1000000.0;
        $scalePos = strpos($chunk, "\x2A\xD7\xB1");
        if ($scalePos !== false && $scalePos + 4 < strlen($chunk)) {
            $lenByte = ord($chunk[$scalePos + 3]);
            $len = $lenByte & 0x7F;
            if ($len >= 1 && $len <= 8 && $scalePos + 4 + $len <= strlen($chunk)) {
                $val = 0.0;
                for ($i = 0; $i < $len; $i++) {
                    $val = ($val * 256.0) + ord($chunk[$scalePos + 4 + $i]);
                }
                if ($val > 0) {
                    $scaleNs = $val;
                }
            }
        }

        // Duration element ID is 0x4489 followed by size 0x84 (4-byte float) or 0x88 (8-byte double)
        $durPos = strpos($chunk, "\x44\x89");
        if ($durPos === false || $durPos + 3 >= strlen($chunk)) {
            return null;
        }
        $sizeMarker = ord($chunk[$durPos + 2]);
        $ticks = 0.0;
        if ($sizeMarker === 0x84 && $durPos + 7 <= strlen($chunk)) {
            $u = unpack('Gval', substr($chunk, $durPos + 3, 4));
            $ticks = (float) ($u['val'] ?? 0);
        } elseif ($sizeMarker === 0x88 && $durPos + 11 <= strlen($chunk)) {
            $u = unpack('Eval', substr($chunk, $durPos + 3, 8));
            $ticks = (float) ($u['val'] ?? 0);
        }

        if ($ticks <= 0) {
            return null;
        }

        $seconds = ($ticks * $scaleNs) / 1000000000.0;

        return $seconds > 0 && $seconds < 86400 ? (int) ceil($seconds) : null;
    }
}
