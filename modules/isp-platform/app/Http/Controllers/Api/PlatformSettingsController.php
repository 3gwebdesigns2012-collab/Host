<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformSettings;
use App\Support\ExternalCodePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Platform settings for the main admin: brand, contact details, website copy, sign-in policy and
 * reseller-lifecycle policy. Values are validated against the schema in PlatformSettings::schema(),
 * audited, and served to the public site through the same service.
 */
final class PlatformSettingsController extends Controller
{
    private const LOGO_DISK = 'public';
    private const LOGO_DIR = 'branding';
    private const LOGO_MIME = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'webp' => 'image/webp'];

    public function show(Request $request)
    {
        return response()->json(['settings' => PlatformSettings::all(), 'schema' => PlatformSettings::schema(), 'logo_url' => $this->logoUrl()]);
    }

    public function update(Request $request, string $group)
    {
        $schema = PlatformSettings::schema();
        abort_unless(isset($schema[$group]), 404, 'Unknown settings group.');
        $rules = [];
        foreach ($schema[$group] as $key => $field) {
            $rules[$key] = match ($field['type']) {
                'textarea' => 'sometimes|nullable|string|max:3000',
                'lines' => 'sometimes|required|array|max:12',
                'pairs' => ($group === 'email_branding' && $key === 'footer_links') ? 'sometimes|array|max:12' : 'sometimes|required|array|max:12',
                'boolean' => 'sometimes|required|boolean',
                'number' => 'sometimes|required|integer|min:0|max:100000',
                'logo' => 'prohibited',
                default => 'sometimes|nullable|string|max:600',
            };
            if ($group === 'email_branding' && $key === 'website_url') { $rules[$key] = 'sometimes|nullable|url:http,https|max:255'; }
            if ($group === 'email_branding' && $key === 'accent_color') { $rules[$key] = ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/']; }
            if ($field['type'] === 'lines') { $rules[$key.'.*'] = 'required|string|max:400'; }
            if ($field['type'] === 'pairs') { $rules[$key.'.*'] = 'required|array|min:1|max:3'; $rules[$key.'.*.*'] = 'required|string|max:600'; }
        }
        if ($group === 'external_code') {
            $rules['google_analytics_id'] = ['sometimes', 'nullable', 'string', 'max:32', static function ($attribute, $value, $fail): void {
                if ($value !== null && $value !== '' && ! preg_match('/^G-[A-Z0-9]{4,20}$/i', (string) $value)) { $fail('Enter a GA4 measurement ID such as G-ABC1234567, or leave it blank.'); }
            }];
            foreach (['external_scripts', 'connect_origins', 'frame_origins'] as $key) {
                $rules[$key] = 'sometimes|array|max:12';
                $rules[$key.'.*'] = ['required', 'string', 'max:500', static function ($attribute, $value, $fail) use ($key): void {
                    $valid = $key === 'external_scripts'
                        ? ExternalCodePolicy::httpsUrl((string) $value)
                        : ExternalCodePolicy::normalizeOrigin((string) $value) !== null;
                    if (! $valid) { $fail($key === 'external_scripts' ? 'Use a valid HTTPS script URL.' : 'Use an HTTPS origin only, with no path, query or credentials.'); }
                }];
            }
            foreach (['head_js', 'body_js'] as $key) {
                $rules[$key] = ['sometimes', 'nullable', 'string', 'max:12000', static function ($attribute, $value, $fail): void {
                    if (is_string($value) && preg_match('#</\s*script#i', $value)) { $fail('Do not include a closing script tag in JavaScript code.'); }
                }];
            }
        }
        $input = $request->validate($rules);
        PlatformSettings::put($group, $input, (int)$request->user()->id);
        DB::table('audit_events')->insert(['actor_id' => $request->user()->id, 'event' => 'platform.settings_updated', 'subject_type' => 'platform_settings', 'subject_id' => $group, 'metadata' => json_encode(['fields' => array_keys($input)]), 'ip_address' => $request->ip(), 'created_at' => now()]);
        // Same shape as show(): the full merged map, so the admin form re-renders from one source.
        return response()->json(['group' => $group, 'settings' => PlatformSettings::all(), 'logo_url' => $this->logoUrl()]);
    }

    /** Replace the platform logo (used by the public site header/footer and the hotspot portal fallback). */
    public function uploadLogo(Request $request)
    {
        $data = $request->validate(['logo' => ['required', 'file', 'mimetypes:image/png,image/jpeg,image/svg+xml,image/webp', 'max:2048']]);
        $file = $data['logo'];
        $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
        abort_unless(isset(self::LOGO_MIME[$extension]), 422, 'Logo must be a PNG, JPG, SVG or WebP image.');
        $contents = (string)file_get_contents($file->getRealPath());
        if ($extension === 'svg') { $contents = $this->sanitizeSvg($contents); }
        $name = self::LOGO_DIR.'/logo-'.Str::lower(Str::random(6)).'.'.$extension;
        Storage::disk(self::LOGO_DISK)->put($name, $contents);
        $previous = (string)PlatformSettings::value('brand', 'logo_path', '');
        PlatformSettings::put('brand', ['logo_path' => $name], (int)$request->user()->id);
        if ($previous !== '' && $previous !== $name) { Storage::disk(self::LOGO_DISK)->delete($previous); }
        DB::table('audit_events')->insert(['actor_id' => $request->user()->id, 'event' => 'platform.logo_uploaded', 'subject_type' => 'platform_settings', 'subject_id' => 'brand', 'metadata' => json_encode(['bytes' => strlen($contents), 'type' => $extension]), 'ip_address' => $request->ip(), 'created_at' => now()]);
        return response()->json(['logo_path' => $name, 'logo_url' => $this->logoUrl(), 'settings' => PlatformSettings::get('brand')], 201);
    }

    public function deleteLogo(Request $request)
    {
        $previous = (string)PlatformSettings::value('brand', 'logo_path', '');
        if ($previous !== '') { Storage::disk(self::LOGO_DISK)->delete($previous); }
        PlatformSettings::put('brand', ['logo_path' => ''], (int)$request->user()->id);
        DB::table('audit_events')->insert(['actor_id' => $request->user()->id, 'event' => 'platform.logo_deleted', 'subject_type' => 'platform_settings', 'subject_id' => 'brand', 'ip_address' => $request->ip(), 'created_at' => now()]);
        return response()->json(['logo_path' => '', 'logo_url' => $this->logoUrl()]);
    }

    /** Public: the uploaded logo, or the built-in RemitOva mark when none is set. Cached hard for a day. */
    public function siteLogo(): StreamedResponse
    {
        $path = (string)PlatformSettings::value('brand', 'logo_path', '');
        $disk = Storage::disk(self::LOGO_DISK);
        $upload = $path !== '' && $disk->exists($path);
        $extension = $upload ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : 'svg';
        $mime = self::LOGO_MIME[$extension] ?? 'application/octet-stream';
        $lastModified = $upload ? $disk->lastModified($path) : (file_exists(public_path('assets/remitova-logo.svg')) ? filemtime(public_path('assets/remitova-logo.svg')) : time());
        return response()->stream(function () use ($disk, $upload, $path) {
            if ($upload) { echo $disk->get($path); } else { readfile(public_path('assets/remitova-logo.svg')); }
        }, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400',
            'Last-Modified' => gmdate('D, d M Y H:i:s', $lastModified).' GMT',
            'X-Content-Type-Options' => 'nosniff',
            // Uploaded SVGs may only ever render as images: no scripts, no external loads even if opened directly.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    private function logoUrl(): string
    {
        $path = (string)PlatformSettings::value('brand', 'logo_path', '');
        return route('branding.site.logo').'?v='.($path !== '' ? substr(sha1($path), 0, 8) : 'default');
    }

    /** Remove script/foreign-object/event-handler content from an uploaded SVG. */
    private function sanitizeSvg(string $svg): string
    {
        $svg = (string)preg_replace('#<\?(xml|xml-stylesheet)[^>]*\?>#i', '', $svg);
        $svg = (string)preg_replace('#<(script|foreignObject|iframe|object|embed|audio|video)\b.*?</\1>#is', '', $svg);
        $svg = (string)preg_replace('#<(script|foreignObject|iframe|object|embed)\b[^>]*/>#is', '', $svg);
        $svg = (string)preg_replace('#\s(on[a-z]+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $svg);
        $svg = (string)preg_replace('#(href|xlink:href)\s*=\s*(["\'])\s*(javascript|data)\s*:[^"\']*\2#i', '', $svg);
        $svg = (string)preg_replace('#<use\b[^>]*(href|xlink:href)\s*=\s*(["\'])\s*(https?:)?//[^"\']*\2[^>]*/?>#i', '', $svg);
        if (stripos($svg, '<svg') === false) { abort(422, 'The SVG file is not valid.'); }
        return $svg;
    }
}
