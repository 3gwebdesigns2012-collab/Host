<?php

namespace App\Http\Controllers;

use App\Services\Platform\BrandedEmail;
use App\Services\Platform\PlatformSettings;
use App\Support\SiteContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

final class EmailUnsubscribeController extends Controller
{
    public function show(string $token)
    {
        $email = $this->emailFromToken($token);
        abort_unless($email, 404);
        $hash = hash('sha256', mb_strtolower($email));
        $done = DB::table('email_unsubscribes')->where('email_hash', $hash)->exists();
        return view('emails.unsubscribe', ['token' => $token, 'done' => $done, 'brand' => SiteContent::all()['brand'], 'accentColor' => BrandedEmail::accentColor((string)PlatformSettings::value('email_branding', 'accent_color', '#f1a33a'))]);
    }

    public function store(Request $request, string $token)
    {
        $email = $this->emailFromToken($token);
        abort_unless($email, 404);
        $hash = hash('sha256', mb_strtolower($email));
        DB::table('email_unsubscribes')->updateOrInsert(['email_hash' => $hash], ['unsubscribed_at' => now(), 'created_at' => now()]);
        return view('emails.unsubscribe', ['token' => $token, 'done' => true, 'brand' => SiteContent::all()['brand'], 'accentColor' => BrandedEmail::accentColor((string)PlatformSettings::value('email_branding', 'accent_color', '#f1a33a'))]);
    }

    private function emailFromToken(string $token): ?string
    {
        try {
            $encoded = strtr($token, '-_', '+/');
            $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
            $cipher = base64_decode($encoded, true);
            if ($cipher === false) { return null; }
            $email = mb_strtolower(trim(Crypt::decryptString($cipher)));
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        } catch (Throwable) {
            return null;
        }
    }
}
