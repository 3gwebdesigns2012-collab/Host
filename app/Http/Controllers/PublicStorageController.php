<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zero-symlink safe public media fallback for legacy `/storage/{path}` URLs.
 *
 * When Hostinger/shared hosting serves from Apache without `public/storage` symlink
 * (or when `symlink()` is disabled), non-existent `/storage/...` requests fall through
 * to Laravel and are streamed securely from `storage/app/public/` (never private storage,
 * logs, configs, `.env`, or executable scripts).
 */
class PublicStorageController extends Controller
{
    /**
     * Strictly allowlisted public media extensions (zero executable or config types).
     *
     * @var array<string, string>
     */
    private const ALLOWED_MIME_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
        'm4v' => 'video/x-m4v',
        'pdf' => 'application/pdf',
    ];

    public function serve(string $path): BinaryFileResponse|Response
    {
        $clean = ltrim(str_replace('\\', '/', rawurldecode($path)), '/');

        // Reject empty paths, null bytes, traversal segments, or hidden dotfiles (.env, .htaccess, .git)
        if (
            $clean === ''
            || str_contains($clean, "\0")
            || str_contains($clean, '..')
            || preg_match('#(^|/)\.#', $clean) === 1
            || preg_match('#^(app|framework|logs|installed\.lock)(/|$)#i', $clean) === 1
        ) {
            abort(403, 'Access denied.');
        }

        // Reject double executable extensions like shell.php.jpg
        if (preg_match('#\.ph(p[3-8]?|tml|ar)(\.|$)#i', $clean) === 1) {
            abort(403, 'Access denied.');
        }

        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        if ($ext === '' || ! isset(self::ALLOWED_MIME_TYPES[$ext])) {
            abort(403, 'File type not permitted.');
        }

        $candidateRoots = array_filter([
            realpath(storage_path('app/public')),
            realpath(public_path('uploads')),
        ]);

        foreach ($candidateRoots as $root) {
            $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
            $resolved = realpath($rootPrefix.str_replace('/', DIRECTORY_SEPARATOR, $clean));
            if ($resolved !== false && str_starts_with($resolved, $rootPrefix) && is_file($resolved) && is_readable($resolved)) {
                $headers = [
                    'Content-Type' => self::ALLOWED_MIME_TYPES[$ext],
                    'Content-Disposition' => 'inline; filename="'.basename($resolved).'"',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'public, max-age=31536000, immutable',
                ];
                if ($ext === 'svg') {
                    $headers['Content-Security-Policy'] = "default-src 'none'; sandbox";
                }

                return response()->file($resolved, $headers);
            }
        }

        abort(404);
    }
}
