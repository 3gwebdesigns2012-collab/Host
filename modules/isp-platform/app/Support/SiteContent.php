<?php
namespace App\Support;

use App\Services\Platform\PlatformSettings;

/**
 * Everything the public website shows that the main admin controls: brand, contact details,
 * website copy and search-engine text, plus the billing packages rendered on the site.
 * Shared with every public view by AppServiceProvider as `$site` / `$billingPackages`.
 */
final class SiteContent
{
    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        $settings = PlatformSettings::all();
        $brand = $settings['brand'];
        $brand['logo_url'] = self::logoUrl((string)($brand['logo_path'] ?? ''));
        $name = (string)($brand['name'] ?? 'RemitOva');
        $accent = (string)($brand['wordmark_accent'] ?? '');
        $position = $accent !== '' ? stripos($name, $accent) : false;
        if ($position !== false && $position !== null) {
            $brand['wordmark'] = ['before' => substr($name, 0, $position), 'accent' => substr($name, $position, strlen($accent)), 'after' => substr($name, $position + strlen($accent))];
        } else {
            $brand['wordmark'] = ['before' => $name, 'accent' => '', 'after' => ''];
        }
        $brand['initial'] = mb_strtoupper(mb_substr($name, 0, 1));
        return ['brand' => $brand, 'contact' => $settings['contact'], 'content' => $settings['content'], 'seo' => $settings['seo'], 'external_code' => $settings['external_code'] ?? []];
    }

    /** Page title in the shared "<page> — RemitOva" form. */
    public static function title(string $page): string
    {
        return $page.' — '.(string)PlatformSettings::value('brand', 'name', 'RemitOva');
    }

    public static function logoUrl(string $path): string
    {
        return route('branding.site.logo').'?v='.($path !== '' ? substr(sha1($path), 0, 8) : 'default');
    }

    /** tel:/https: helpers for the admin-entered contact strings. */
    public static function tel(string $phone): string
    {
        return 'tel:'.preg_replace('/[^+\d]/', '', $phone) ?? '';
    }

    public static function whatsapp(string $phone, string $text = 'Hello RemitOva'): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with($digits, '0') && strlen($digits) === 10) { $digits = '254'.substr($digits, 1); }
        if (str_starts_with($digits, '7') && strlen($digits) === 9) { $digits = '254'.$digits; }
        return 'https://wa.me/'.$digits.'?text='.rawurlencode($text);
    }

    /** Splits a "lines" list into at most $max non-empty items. @return string[] */
    public static function lines(mixed $value, int $max = 4): array
    {
        $items = array_values(array_filter(array_map('strval', is_array($value) ? $value : []), static fn($v) => trim($v) !== ''));
        return array_slice($items, 0, $max);
    }
}
