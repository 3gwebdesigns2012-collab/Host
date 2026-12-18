<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Part 31: Enterprise Password Policy, History (Last 5 Hashes), HIBP k-Anonymity Check & Generator.
 */
class PasswordPolicyService
{
    /**
     * Validate a plain password against admin DB rules, history of last N passwords, and optional HIBP check.
     *
     * @return list<string> Validation error messages (empty array = valid)
     */
    public function validate(string $plain, ?User $user = null): array
    {
        $errors = [];
        $minLen = max(6, (int) Setting::getValue('security.password_min_length', 8));
        $reqUpper = (bool) Setting::getValue('security.password_require_upper', true);
        $reqNum = (bool) Setting::getValue('security.password_require_number', true);
        $reqSym = (bool) Setting::getValue('security.password_require_symbol', false);
        $histCount = max(0, (int) Setting::getValue('security.password_history_count', 5));

        if (strlen($plain) < $minLen) {
            $errors[] = "Password must be at least {$minLen} characters long.";
        }
        if ($reqUpper && ! preg_match('/[A-Z]/', $plain)) {
            $errors[] = 'Password must include at least one uppercase letter.';
        }
        if ($reqNum && ! preg_match('/[0-9]/', $plain)) {
            $errors[] = 'Password must include at least one number.';
        }
        if ($reqSym && ! preg_match('/[^A-Za-z0-9]/', $plain)) {
            $errors[] = 'Password must include at least one special symbol.';
        }

        if ($user && $histCount > 0 && Schema::hasTable('password_histories')) {
            if (! empty($user->password) && Hash::check($plain, (string) $user->password)) {
                $errors[] = "You cannot reuse any of your last {$histCount} passwords.";
            } else {
                $prev = DB::table('password_histories')
                    ->where('user_id', $user->id)
                    ->orderByDesc('id')
                    ->limit($histCount)
                    ->pluck('password_hash');

                foreach ($prev as $h) {
                    if (Hash::check($plain, (string) $h)) {
                        $errors[] = "You cannot reuse any of your last {$histCount} passwords.";
                        break;
                    }
                }
            }
        }

        if ((bool) Setting::getValue('security.password_hibp_check', false) && $this->isPwned($plain)) {
            $errors[] = 'This password appeared in a known public data breach. Please choose a unique password.';
        }

        return $errors;
    }

    public function recordPasswordHash(User $user, string $hashed): void
    {
        if (! Schema::hasTable('password_histories')) {
            return;
        }
        $keep = max(5, (int) Setting::getValue('security.password_history_count', 5));
        DB::table('password_histories')->insert([
            'user_id' => $user->id,
            'password_hash' => $hashed,
            'created_at' => now(),
        ]);

        $idsToKeep = DB::table('password_histories')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit($keep)
            ->pluck('id');

        DB::table('password_histories')
            ->where('user_id', $user->id)
            ->whereNotIn('id', $idsToKeep)
            ->delete();
    }

    /**
     * Have I Been Pwned k-anonymity check (sends only first 5 SHA-1 hex characters).
     */
    public function isPwned(string $plain): bool
    {
        try {
            $sha1 = strtoupper(sha1($plain));
            $prefix = substr($sha1, 0, 5);
            $suffix = substr($sha1, 5);
            $res = Http::timeout(4)
                ->withHeaders(['Add-Padding' => 'true'])
                ->get("https://api.pwnedpasswords.com/range/{$prefix}");
            if (! $res->successful()) {
                return false;
            }
            foreach (explode("\n", $res->body()) as $line) {
                [$hashSuffix, $count] = array_pad(explode(':', trim($line)), 2, '0');
                if (hash_equals($suffix, strtoupper($hashSuffix)) && (int) $count > 0) {
                    return true;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    public function generateStrongPassword(int $length = 16): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%&*?+-';
        $all = $upper.$lower.$digits.$symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];
        for ($i = 4; $i < max(12, $length); $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        shuffle($chars);

        return implode('', $chars);
    }
}
