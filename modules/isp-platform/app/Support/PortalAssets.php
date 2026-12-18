<?php
namespace App\Support;

/**
 * Versioned URLs for the captive-portal shell (stylesheet + scripts) under public/assets/portal.
 *
 * Two things keep a release visible on a phone's very next visit. The shell lives under /assets/portal/, a path that
 * no earlier service worker answers from its cache: workers up to v6 served /assets/hotspot.css and /assets/hotspot.js
 * by path, so a phone that had installed one of them kept showing the release it first opened the portal with. And
 * every page view asks for the file as ?v=<content hash>, so a changed file is a new URL for the browser cache and for
 * the current worker, which is network first.
 */
final class PortalAssets
{
    /** @var array<string,string> hashes computed once per request */
    private static array $versions = [];

    /** Short content hash of public/assets/<file>; "dev" when the file is not on disk. */
    public static function version(string $file): string
    {
        if (isset(self::$versions[$file])) { return self::$versions[$file]; }
        $path = public_path('assets/'.$file);
        $hash = is_file($path) ? hash_file('crc32b', $path) : false;
        return self::$versions[$file] = $hash !== false ? substr($hash, 0, 8) : 'dev';
    }

    /** Root-relative URL of public/assets/<file> with its version, e.g. url('portal/hotspot.css'). */
    public static function url(string $file): string
    {
        return '/assets/'.$file.'?v='.self::version($file);
    }
}
