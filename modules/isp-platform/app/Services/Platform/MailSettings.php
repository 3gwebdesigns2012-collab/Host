<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The SMTP server the platform sends its e-mail through, managed by the administrator in the console.
 *
 * One row in `mail_settings`. With `enabled` on, every e-mail the application sends (password resets, verification
 * codes, invoice reminders, reseller notifications, the test message) goes through these settings; with it off the
 * values from the server's .env file apply, exactly as before. The password is stored encrypted, is never returned
 * to the browser and a blank field on save keeps the stored one.
 */
final class MailSettings
{
    public const MAILERS = [
        'smtp' => 'SMTP server (recommended)',
        'sendmail' => 'Sendmail on this server (/usr/sbin/sendmail)',
        'log' => 'Write to the log only — nothing is sent (testing)',
    ];

    public const SCHEMES = [
        '' => 'Automatic — STARTTLS when the server offers it (port 587)',
        'smtps' => 'Implicit TLS (port 465)',
        'tls' => 'STARTTLS (port 587)',
    ];

    private const CACHE_KEY = 'platform.mail_settings';
    private static mixed $row = false;

    /** The stored row, or null when the administrator has not saved anything yet. Cached for a minute. */
    public static function row(): ?object
    {
        if (self::$row !== false) { return self::$row; }
        try {
            $row = Cache::remember(self::CACHE_KEY, 60, static fn () => DB::table('mail_settings')->where('id', 1)->first() ?: 0);
        } catch (Throwable) {
            try { $row = DB::table('mail_settings')->where('id', 1)->first() ?: 0; } catch (Throwable) { $row = 0; }
        }
        return self::$row = ($row instanceof \stdClass ? $row : null);
    }

    public static function flush(): void
    {
        self::$row = false;
        try { Cache::forget(self::CACHE_KEY); } catch (Throwable) {}
    }

    private static function password(?object $row): ?string
    {
        if (! $row || empty($row->password_encrypted)) { return null; }
        try { return Crypt::decryptString((string) $row->password_encrypted); } catch (Throwable) { return null; }
    }

    /** What the console shows: the saved values (never the password), the .env values and what is in use right now. */
    public static function describe(): array
    {
        $row = self::row();
        $env = [
            'mailer' => (string) config('mail.default'),
            'host' => (string) (config('mail.mailers.smtp.host') ?? ''),
            'port' => (int) (config('mail.mailers.smtp.port') ?? 0),
            'scheme' => (string) (config('mail.mailers.smtp.scheme') ?? ''),
            'username' => (string) (config('mail.mailers.smtp.username') ?? ''),
            'from_address' => (string) (config('mail.from.address') ?? ''),
            'from_name' => (string) (config('mail.from.name') ?? ''),
        ];
        $saved = [
            'enabled' => (bool) ($row->enabled ?? false),
            'mailer' => (string) ($row->mailer ?? 'smtp'),
            'host' => (string) ($row->host ?? ''),
            'port' => ($row->port ?? null) ? (int) $row->port : null,
            'scheme' => (string) ($row->scheme ?? ''),
            'username' => (string) ($row->username ?? ''),
            'from_address' => (string) ($row->from_address ?? ''),
            'from_name' => (string) ($row->from_name ?? ''),
            'ehlo_domain' => (string) ($row->ehlo_domain ?? ''),
            'password_set' => ! empty($row->password_encrypted),
            'last_test_at' => $row->last_test_at ?? null,
            'last_test_result' => $row->last_test_result ?? null,
            'updated_at' => $row->updated_at ?? null,
        ];
        return [
            'settings' => $saved,
            'env' => $env,
            'mailers' => self::MAILERS,
            'schemes' => self::SCHEMES,
            'in_use' => $saved['enabled'] ? 'console' : 'env',
        ];
    }

    /**
     * Save the administrator's values. Only the keys present in $input are touched; a blank password keeps the
     * stored one and `clear_password` removes it.
     */
    public static function save(array $input, ?int $actorId = null): array
    {
        $row = self::row();
        $current = [
            'enabled' => (bool) ($row->enabled ?? false),
            'mailer' => (string) ($row->mailer ?? 'smtp'),
            'host' => (string) ($row->host ?? ''),
            'port' => ($row->port ?? null) ? (int) $row->port : null,
            'scheme' => (string) ($row->scheme ?? ''),
            'username' => (string) ($row->username ?? ''),
            'from_address' => (string) ($row->from_address ?? ''),
            'from_name' => (string) ($row->from_name ?? ''),
            'ehlo_domain' => (string) ($row->ehlo_domain ?? ''),
        ];
        foreach (['mailer', 'host', 'scheme', 'username', 'from_address', 'from_name', 'ehlo_domain'] as $key) {
            if (array_key_exists($key, $input)) { $current[$key] = trim((string) $input[$key]); }
        }
        if (array_key_exists('port', $input)) { $current['port'] = $input['port'] === null || $input['port'] === '' ? null : (int) $input['port']; }
        if (array_key_exists('enabled', $input)) { $current['enabled'] = (bool) $input['enabled']; }

        $password = $row->password_encrypted ?? null;
        if (! empty($input['clear_password'])) {
            $password = null;
        } elseif (isset($input['password']) && $input['password'] !== '') {
            $password = Crypt::encryptString((string) $input['password']);
        }
        if ($current['enabled'] && $current['mailer'] === 'smtp' && ($current['host'] === '' || ! $current['port'])) {
            abort(422, 'An SMTP host and port are required before the console settings can be switched on.');
        }
        if ($current['enabled'] && $current['from_address'] === '') {
            abort(422, 'A From address is required before the console settings can be switched on.');
        }

        DB::table('mail_settings')->updateOrInsert(['id' => 1], [
            'enabled' => $current['enabled'],
            'mailer' => $current['mailer'],
            'host' => $current['host'] !== '' ? $current['host'] : null,
            'port' => $current['port'],
            'scheme' => $current['scheme'] !== '' ? $current['scheme'] : null,
            'username' => $current['username'] !== '' ? $current['username'] : null,
            'password_encrypted' => $password,
            'from_address' => $current['from_address'] !== '' ? $current['from_address'] : null,
            'from_name' => $current['from_name'] !== '' ? $current['from_name'] : null,
            'ehlo_domain' => $current['ehlo_domain'] !== '' ? $current['ehlo_domain'] : null,
            'updated_by' => $actorId,
            'updated_at' => now(),
            'created_at' => now(),
        ]);
        AuditHashChain::record(['actor_id' => $actorId, 'event' => 'platform.mail_settings_updated', 'subject_type' => 'mail_settings', 'subject_id' => '1',
            'metadata' => json_encode(['enabled' => $current['enabled'], 'mailer' => $current['mailer'], 'host' => $current['host'], 'password_changed' => $password !== ($row->password_encrypted ?? null)])]);
        self::flush();
        return self::describe();
    }

    /**
     * Put the saved settings into the mail configuration of this request. Called once per request from
     * AppServiceProvider; a missing table (before the migration ran) simply leaves the .env values in place.
     */
    public static function apply(): void
    {
        $row = self::row();
        if (! $row || ! $row->enabled) { return; }
        $mailer = in_array((string) $row->mailer, ['smtp', 'sendmail', 'log'], true) ? (string) $row->mailer : 'smtp';
        $config = [
            'mail.default' => $mailer,
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.host' => (string) $row->host,
            'mail.mailers.smtp.port' => (int) $row->port,
            'mail.mailers.smtp.scheme' => $row->scheme === 'tls' ? 'smtp' : ($row->scheme ?: null),
            'mail.mailers.smtp.username' => $row->username,
            'mail.mailers.smtp.password' => self::password($row),
        ];
        if ($row->ehlo_domain) { $config['mail.mailers.smtp.local_domain'] = (string) $row->ehlo_domain; }
        if ($row->from_address) { $config['mail.from.address'] = (string) $row->from_address; }
        if ($row->from_name) { $config['mail.from.name'] = (string) $row->from_name; }
        if ($mailer === 'sendmail' && ! config('mail.mailers.sendmail')) {
            $config['mail.mailers.sendmail'] = ['transport' => 'sendmail', 'path' => '/usr/sbin/sendmail -bs'];
        }
        config($config);
    }

    /** Send one message through the settings in use right now and remember the outcome. */
    public static function sendTest(string $to): array
    {
        $result = 'sent';
        $ok = true;
        try {
            Mail::raw("This is a test message from ".config('app.name').".\n\nIf you are reading it, the platform can send e-mail through the settings that are switched on right now.\n\nSent ".now()->toDateTimeString().' (UTC).',
                static fn ($m) => $m->to($to)->subject('Test e-mail from '.config('app.name')));
        } catch (Throwable $e) {
            $ok = false;
            $result = 'failed: '.mb_substr(trim($e->getMessage()) ?: class_basename($e), 0, 200);
        }
        try {
            DB::table('mail_settings')->updateOrInsert(['id' => 1], ['last_test_at' => now(), 'last_test_result' => $result, 'updated_at' => now(), 'created_at' => now()]);
            self::flush();
        } catch (Throwable) {}
        return ['ok' => $ok, 'result' => $result, 'to' => $to, 'mailer' => (string) config('mail.default')];
    }
}
