<?php
namespace App\Services\Routeros;

use DateTimeInterface;

/**
 * Router-side account for a platform session, derived deterministically so no extra secret has to be stored:
 * the portal can recover the same pair for auto-login and re-provisioning after a deploy is idempotent.
 */
final class RouterUserCredentials
{
    public const PREFIX = 'nb-s';

    public static function username(int $sessionId): string
    {
        return self::PREFIX . $sessionId;
    }

    public static function password(int $sessionId, string $tokenHash): string
    {
        return substr(hash_hmac('sha256', self::username($sessionId) . '|' . $tokenHash, (string) config('app.key')), 0, 20);
    }

    /** @return array{username:string,password:string} */
    public static function forSession(object $session): array
    {
        return ['username' => self::username((int)$session->id), 'password' => self::password((int)$session->id, (string)$session->session_token_hash)];
    }

    /** RouterOS duration for `limit-uptime`: "HH:MM:SS" or "DdHH:MM:SS"; never below one second. */
    public static function uptime(DateTimeInterface $until, ?DateTimeInterface $from = null): string
    {
        $seconds = max(1, $until->getTimestamp() - ($from ?? new \DateTimeImmutable())->getTimestamp());
        $days = intdiv($seconds, 86400);
        $rest = $seconds % 86400;
        $hms = sprintf('%02d:%02d:%02d', intdiv($rest, 3600), intdiv($rest % 3600, 60), $rest % 60);
        return $days > 0 ? $days . 'd' . $hms : $hms;
    }

    /**
     * Rate limit for a shaping profile. The profile stores kilobits per second, so the words keep the "k" suffix
     * (10 000 kbps is 10000k, not 10000M). Burst is optional: "rate burst burst-time".
     */
    public static function shapingRate(int $downKbps, int $upKbps, ?int $burstDownKbps = null, ?int $burstUpKbps = null): string
    {
        $rate = $downKbps . 'k/' . $upKbps . 'k';
        if ($burstDownKbps && $burstUpKbps) { $rate .= ' ' . $burstDownKbps . 'k/' . $burstUpKbps . 'k ' . $burstDownKbps . 'k/' . $burstUpKbps . 'k 8/8'; }
        return $rate;
    }

    /** Rate limit "up/down" for a package speed in Mbps; RouterOS accepts the M suffix. */
    public static function rateLimit(?int $speedMbps): string
    {
        $m = max(1, (int)$speedMbps);
        return $m . 'M/' . $m . 'M';
    }
}
