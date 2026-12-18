<?php

namespace App\Services\Extension;

/**
 * Merge-field rendering for message templates (AP.237 Template library): "{name}" -> client name.
 * A merge field that is not in the variables is reported, never silently emptied; the caller decides whether to send.
 */
final class TemplateRenderer
{
    /** @return array{body:string, missing:string[], fields:string[]} */
    public static function render(string $template, array $vars): array
    {
        $fields = []; $missing = [];
        preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $template, $m);
        foreach (array_unique($m[1]) as $f) { $fields[] = $f; if (! array_key_exists($f, $vars) || $vars[$f] === null || $vars[$f] === '') { $missing[] = $f; } }
        $body = preg_replace_callback('/\{([a-zA-Z0-9_]+)\}/', static fn ($x) => array_key_exists($x[1], $vars) && $vars[$x[1]] !== null && $vars[$x[1]] !== '' ? (string) $vars[$x[1]] : '{'.$x[1].'}', $template);
        return ['body' => $body, 'missing' => $missing, 'fields' => $fields];
    }

    /** Standard variables every reseller message can use. */
    public static function baseVars(int $resellerId): array
    {
        $settings = (array) (json_decode((string) (\Illuminate\Support\Facades\DB::table('resellers')->where('id', $resellerId)->value('settings') ?? ''), true) ?: []);
        return ['business' => (string) ($settings['business_name'] ?? 'RemitOva'), 'support_phone' => (string) ($settings['support_phone'] ?? ''), 'portal_url' => \App\Support\CustomDomain::portalUrl(null, (string) (\Illuminate\Support\Facades\DB::table('resellers')->where('id', $resellerId)->value('slug') ?? ''), '', $resellerId), 'date' => now()->format('j M Y')];
    }
}
