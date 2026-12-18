<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\User;
use App\Support\QrSvgGenerator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Part 31: Pure-PHP RFC 6238 TOTP Two-Factor Authentication Engine.
 * Zero external Composer packages needed — Hostinger shared-hosting ready.
 */
class TotpService
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(int $length = 16): string
    {
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }

        return $secret;
    }

    public function getCode(string $base32Secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
    {
        $key = $this->base32Decode($base32Secret);
        $counter = (int) floor(($timestamp ?? time()) / $period);
        $binCounter = pack('N*', 0).pack('N*', $counter);
        $hash = hash_hmac('sha1', $binCounter, $key, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );
        $mod = 10 ** $digits;

        return str_pad((string) ($truncated % $mod), $digits, '0', STR_PAD_LEFT);
    }

    public function verifyCode(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $clean = preg_replace('/\D+/', '', $code) ?? '';
        if (strlen($clean) !== 6) {
            return false;
        }
        $ts = $timestamp ?? time();
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals($this->getCode($base32Secret, $ts + ($i * 30)), $clean)) {
                return true;
            }
        }

        return false;
    }

    public function otpAuthUri(string $issuer, string $accountEmail, string $secret): string
    {
        $label = rawurlencode($issuer.':'.$accountEmail);

        return "otpauth://totp/{$label}?secret={$secret}&issuer=".rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }

    public function qrDataUri(string $issuer, string $accountEmail, string $secret, int $size = 180): string
    {
        return QrSvgGenerator::dataUri($this->otpAuthUri($issuer, $accountEmail, $secret), $size);
    }

    /**
     * Generate 10 human-readable single-use backup codes & their bcrypt hashes.
     *
     * @return array{plain:list<string>,hashed:list<string>}
     */
    public function generateBackupCodes(int $count = 10): array
    {
        $plain = [];
        $hashed = [];
        for ($i = 0; $i < $count; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(2)).'-'.bin2hex(random_bytes(2)));
            $plain[] = $raw;
            $hashed[] = Hash::make($raw);
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    public function decryptUserSecret(User $user): ?string
    {
        if (empty($user->two_factor_secret)) {
            return null;
        }
        try {
            return Crypt::decryptString((string) $user->two_factor_secret);
        } catch (Throwable) {
            return (string) $user->two_factor_secret;
        }
    }

    public function verifyAndConsumeBackupCode(User $user, string $input): bool
    {
        $clean = strtoupper(trim($input));
        $hashes = json_decode((string) $user->two_factor_backup_codes, true);
        if (! is_array($hashes)) {
            return false;
        }

        foreach ($hashes as $idx => $hash) {
            if (is_string($hash) && Hash::check($clean, $hash)) {
                unset($hashes[$idx]);
                $user->forceFill(['two_factor_backup_codes' => json_encode(array_values($hashes))])->save();

                return true;
            }
        }

        return false;
    }

    protected function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';
        $len = strlen($secret);
        for ($i = 0; $i < $len; $i++) {
            $val = strpos(self::ALPHABET, $secret[$i]);
            if ($val === false) {
                continue;
            }
            $buffer = ($buffer << 5) | $val;
            $bitsLeft += 5;
            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
