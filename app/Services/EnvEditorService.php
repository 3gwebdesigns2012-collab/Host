<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

/**
 * Safe .env file writer for the Hostinger Web Installer and Admin Settings.
 */
class EnvEditorService
{
    public function update(array $pairs): void
    {
        $envPath = base_path('.env');
        if (! file_exists($envPath)) {
            $example = base_path('.env.example');
            if (file_exists($example)) {
                copy($example, $envPath);
            } else {
                file_put_contents($envPath, "APP_NAME=\"Remitova\"\nAPP_ENV=production\nAPP_KEY=\nAPP_DEBUG=false\nAPP_URL=http://localhost\n");
            }
        }

        $contents = (string) file_get_contents($envPath);

        foreach ($pairs as $key => $value) {
            if (! preg_match('/^[A-Z0-9_]+$/', (string) $key)) {
                continue;
            }
            $formatted = $this->formatValue($value);
            $pattern = '/^'.preg_quote((string) $key, '/').'=.*$/m';

            if (preg_match($pattern, $contents)) {
                $contents = (string) preg_replace_callback(
                    $pattern,
                    static fn (): string => "{$key}={$formatted}",
                    $contents,
                    1
                );
            } else {
                $contents = rtrim($contents, "\r\n")."\n{$key}={$formatted}\n";
            }
        }

        file_put_contents($envPath, $contents, LOCK_EX);
    }

    protected function formatValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return '';
        }

        $str = str_replace(["\r", "\n"], '', (string) $value);
        if ($str === '') {
            return '';
        }

        if (preg_match('/[\s#"\'\$\\\]/', $str)) {
            $escaped = str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $str);

            return "\"{$escaped}\"";
        }

        return $str;
    }
}
