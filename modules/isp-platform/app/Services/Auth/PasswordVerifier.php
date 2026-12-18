<?php
namespace App\Services\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Throwable;

/**
 * Password verification that tolerates hashes made with a different algorithm than the configured
 * one. Laravel's Hash::check() throws ("This password does not use the Argon2i algorithm.") when a
 * stored hash was produced by another algorithm — e.g. an administrator bootstrapped with bcrypt while
 * the application verifies with argon2i — which surfaced as a 500 on the admin sign-in page.
 *
 * check() verifies natively in that case and upgrade() transparently re-hashes the stored password
 * with the configured driver on the next successful sign-in, so the account converges to one algorithm.
 */
final class PasswordVerifier
{
    public static function check(string $plain, ?string $hash): bool
    {
        if ($hash === null || $hash === '' || $plain === '') { return false; }
        try {
            return Hash::check($plain, $hash);
        } catch (RuntimeException) {
            // Foreign algorithm (or malformed hash): fall back to PHP's own verification.
            return password_verify($plain, $hash);
        }
    }

    /** True when the stored hash is not in the configured algorithm/cost and should be replaced. */
    public static function needsUpgrade(string $hash): bool
    {
        if ($hash === '') { return false; }
        try {
            $hasher = Hash::driver();
            if (method_exists($hasher, 'needsRehash') && $hasher->needsRehash($hash)) { return true; }
        } catch (Throwable) {
            return true;
        }
        return !self::isConfiguredAlgorithm($hash);
    }

    private static function isConfiguredAlgorithm(string $hash): bool
    {
        $driver = (string)config('hashing.driver', 'argon');
        return match ($driver) {
            'bcrypt' => str_starts_with($hash, '$2'),
            'argon2id' => str_starts_with($hash, '$argon2id$'),
            default => str_starts_with($hash, '$argon2i$'),
        };
    }

    /** Re-hash a just-verified password with the configured driver and store it. */
    public static function upgrade(int $userId, string $plain, string $hash): void
    {
        if (!self::needsUpgrade($hash)) { return; }
        DB::table('users')->where('id', $userId)->where('password', $hash)->update(['password' => Hash::make($plain), 'updated_at' => now()]);
    }
}
