<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\CaptchaSetting;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multi-Provider Per-Form CAPTCHA Engine (11 Options protecting all 18 site forms).
 * Pure PHP — zero Node.js or GD binary requirement (SVG alphanumeric & drag slider work everywhere).
 */
class CaptchaService
{
    public const METHODS = [
        'none' => 'Disabled (None)',
        'honeypot' => 'Honeypot Trap (Silent, Zero-Friction)',
        'time' => 'Time-Based Minimum Submit Delay',
        'math' => 'Simple Math Challenge (Optional — OFF by default)',
        'image_svg' => 'Alphanumeric Image CAPTCHA (Pure-PHP SVG)',
        'slider' => 'Interactive Slide-to-Verify Puzzle',
        'invisible' => 'Invisible Dual Guard (Honeypot + Time)',
        // Google reCAPTCHA
        'recaptcha_v2' => 'Google reCAPTCHA v2 Checkbox',
        'recaptcha_v2_invisible' => 'Google reCAPTCHA v2 Invisible Badge',
        'recaptcha_v3' => 'Google reCAPTCHA v3 (Score-based)',
        // 11 Additional External CAPTCHA Providers (with admin API keys)
        'hcaptcha' => 'hCaptcha (Privacy-Focused)',
        'turnstile' => 'Cloudflare Turnstile',
        'friendly_captcha' => 'Friendly Captcha (EU Proof-of-Work)',
        'altcha' => 'ALTCHA (Open-Source Proof-of-Work)',
        'mtcaptcha' => 'MTCaptcha (Enterprise Adaptive)',
        'geetest' => 'GeeTest v4 Adaptive CAPTCHA',
        'arkose' => 'Arkose Labs FunCaptcha',
        'datadome' => 'DataDome CAPTCHA',
        'aws_waf' => 'AWS WAF CAPTCHA',
        'capy' => 'Capy Puzzle CAPTCHA',
        'procaptcha' => 'Prosopo Procaptcha (Decentralized)',
    ];

    /**
     * Metadata for all 12 API-keyed CAPTCHA providers (Google reCAPTCHA + 11 additional providers).
     *
     * @var array<string, array<string, mixed>>
     */
    public const EXTERNAL_PROVIDERS = [
        'recaptcha' => [
            'name' => 'Google reCAPTCHA (v2 / v2 Invisible / v3)',
            'badge' => 'Google',
            'site_key_label' => 'Site Key',
            'secret_key_label' => 'Secret Key',
            'docs_url' => 'https://www.google.com/recaptcha/admin',
        ],
        'turnstile' => [
            'name' => 'Cloudflare Turnstile',
            'badge' => 'Recommended',
            'site_key_label' => 'Site Key',
            'secret_key_label' => 'Secret Key',
            'docs_url' => 'https://dash.cloudflare.com/?to=/:account/turnstile',
        ],
        'hcaptcha' => [
            'name' => 'hCaptcha',
            'badge' => 'Privacy',
            'site_key_label' => 'Site Key',
            'secret_key_label' => 'Secret Key',
            'docs_url' => 'https://dashboard.hcaptcha.com/',
        ],
        'friendly_captcha' => [
            'name' => 'Friendly Captcha',
            'badge' => 'GDPR / EU',
            'site_key_label' => 'Sitekey (FCM...)',
            'secret_key_label' => 'API Key',
            'docs_url' => 'https://app.friendlycaptcha.eu/',
        ],
        'altcha' => [
            'name' => 'ALTCHA (Open-Source PoW)',
            'badge' => 'Open Source',
            'site_key_label' => 'Challenge URL / Public Key',
            'secret_key_label' => 'HMAC Secret / API Key',
            'docs_url' => 'https://altcha.org/docs/',
            'has_endpoint' => true,
            'endpoint_label' => 'Custom Verify URL (optional)',
        ],
        'mtcaptcha' => [
            'name' => 'MTCaptcha',
            'badge' => 'Enterprise',
            'site_key_label' => 'Sitekey (MTPublic-...)',
            'secret_key_label' => 'Private Key',
            'docs_url' => 'https://admin.mtcaptcha.com/',
        ],
        'geetest' => [
            'name' => 'GeeTest v4 Adaptive',
            'badge' => 'Adaptive',
            'site_key_label' => 'CAPTCHA ID',
            'secret_key_label' => 'CAPTCHA Key (Secret)',
            'docs_url' => 'https://console.geetest.com/',
        ],
        'arkose' => [
            'name' => 'Arkose Labs FunCaptcha',
            'badge' => '3D Interactive',
            'site_key_label' => 'Public Key',
            'secret_key_label' => 'Private Key',
            'docs_url' => 'https://portal.arkoselabs.com/',
        ],
        'datadome' => [
            'name' => 'DataDome CAPTCHA',
            'badge' => 'Anti-Bot',
            'site_key_label' => 'Client-Side Key',
            'secret_key_label' => 'Server-Side API Key',
            'docs_url' => 'https://app.datadome.co/',
            'has_endpoint' => true,
            'endpoint_label' => 'Regional Verify Endpoint (optional)',
        ],
        'aws_waf' => [
            'name' => 'AWS WAF CAPTCHA',
            'badge' => 'Cloud / AWS',
            'site_key_label' => 'JS API Key',
            'secret_key_label' => 'Token Secret / Signing Key',
            'docs_url' => 'https://docs.aws.amazon.com/waf/latest/developerguide/waf-captcha-and-challenge.html',
            'has_endpoint' => true,
            'endpoint_label' => 'Challenge Integration JS URL',
        ],
        'capy' => [
            'name' => 'Capy Puzzle CAPTCHA',
            'badge' => 'Puzzle',
            'site_key_label' => 'Puzzle Key (PUZZLE_...)',
            'secret_key_label' => 'Private Key',
            'docs_url' => 'https://www.capy.me/',
        ],
        'procaptcha' => [
            'name' => 'Prosopo Procaptcha',
            'badge' => 'Web3 / EU',
            'site_key_label' => 'Site Key',
            'secret_key_label' => 'Secret Key',
            'docs_url' => 'https://portal.prosopo.io/',
        ],
    ];

    /**
     * Public, client, partner and admin forms governed by admin CAPTCHA configuration.
     * Every form defaults to 'none' (disabled) — zero hardcoded Math CAPTCHA.
     *
     * @var array<string, array{label:string,default_method:string}>
     */
    public const FORM_CATALOG = [
        'login' => ['label' => 'Client / Partner / Agent Login (/login)', 'default_method' => 'none'],
        'admin_login' => ['label' => 'Admin Portal Login (/admin/login)', 'default_method' => 'none'],
        'support_login' => ['label' => 'Support Team Login (/support/login)', 'default_method' => 'none'],
        'register' => ['label' => 'Client & Technology Partner Registration (/register)', 'default_method' => 'none'],
        'forgot_password' => ['label' => 'Forgot Password Request (/forgot-password)', 'default_method' => 'none'],
        'reset_password' => ['label' => 'Reset Password Form (/reset-password)', 'default_method' => 'none'],
        'contact' => ['label' => 'Public Contact Us Form', 'default_method' => 'none'],
        'careers_apply' => ['label' => 'Careers Job Application Form', 'default_method' => 'none'],
        'inquiry' => ['label' => 'IT Service Enquiry & Project Leads', 'default_method' => 'none'],
        'review' => ['label' => 'IT Service Review Form', 'default_method' => 'none'],
        'newsletter' => ['label' => 'Newsletter & Alert Subscriptions', 'default_method' => 'none'],
        'support_ticket' => ['label' => 'Support Ticket Submission', 'default_method' => 'none'],
        'agent_verify' => ['label' => 'Services Referral Partner Verification', 'default_method' => 'none'],
        'professional_register' => ['label' => 'Technology Partner Registration', 'default_method' => 'none'],
    ];

    public function ensureAllFormsSeeded(): void
    {
        if (! Schema::hasTable('captcha_settings')) {
            return;
        }
        // Seed every form in a disabled ('none') state so Admin chooses & activates whichever CAPTCHA provider they prefer.
        foreach (self::FORM_CATALOG as $key => $meta) {
            CaptchaSetting::query()->firstOrCreate(
                ['form_key' => $key],
                [
                    'label' => $meta['label'],
                    'method' => 'none',
                    'min_submit_seconds' => 2,
                    'v3_score_threshold' => 0.5,
                    'is_enabled' => false,
                ]
            );
        }

        // No active Remitova forms use retired legacy keys; retain them only as disabled audit records.
        if (Schema::hasColumn('captcha_settings', 'form_key')) {
            CaptchaSetting::query()->whereIn('form_key', [
                'financing', 'trade_in', 'sell_car', 'inspection', 'insurance_quote',
                'auction_bid', 'import_request', 'part_order',
            ])->update([
                'label' => 'Retired legacy marketplace form',
                'method' => 'none',
                'is_enabled' => false,
                'updated_at' => now(),
            ]);
        }
    }

    public function forForm(string $formKey): ?CaptchaSetting
    {
        try {
            if (! Schema::hasTable('captcha_settings')) {
                return null;
            }

            return CaptchaSetting::query()->where('form_key', $formKey)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Prepare a fresh math challenge stored in the session.
     *
     * @return array{question:string,token:string}
     */
    public function generateMathChallenge(string $formKey): array
    {
        $a = random_int(2, 12);
        $b = random_int(1, 9);
        $ops = ['+', '+'];
        if ($a > $b) {
            $ops[] = '-';
        }
        $op = $ops[array_rand($ops)];
        $ans = $op === '+' ? ($a + $b) : ($a - $b);
        $token = Str::random(16);
        session()->put("captcha_math_{$formKey}", ['answer' => (string) $ans, 'token' => $token, 'at' => time()]);

        return ['question' => "What is {$a} {$op} {$b}?", 'token' => $token];
    }

    /**
     * Generate a pure-PHP distorted SVG alphanumeric image CAPTCHA (no GD required).
     *
     * @return array{svg_data_uri:string,token:string,length:int}
     */
    public function generateImageChallenge(string $formKey): array
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $token = Str::random(16);
        session()->put("captcha_img_{$formKey}", ['code' => $code, 'token' => $token, 'at' => time()]);

        $palette = ['#0b1325', '#dc2626', '#047857', '#1d4ed8', '#7c2d12', '#334155'];
        $noise = '';
        for ($n = 0; $n < 6; $n++) {
            $x1 = random_int(0, 40);
            $y1 = random_int(4, 52);
            $cx = random_int(60, 140);
            $cy = random_int(0, 56);
            $x2 = random_int(160, 210);
            $y2 = random_int(4, 52);
            $col = $palette[array_rand($palette)];
            $noise .= "<path d=\"M{$x1},{$y1} Q{$cx},{$cy} {$x2},{$y2}\" stroke=\"{$col}\" stroke-opacity=\"0.22\" stroke-width=\"1.6\" fill=\"none\"/>";
        }
        for ($d = 0; $d < 18; $d++) {
            $dx = random_int(5, 205);
            $dy = random_int(5, 51);
            $r = random_int(1, 2);
            $noise .= "<circle cx=\"{$dx}\" cy=\"{$dy}\" r=\"{$r}\" fill=\"#64748b\" fill-opacity=\"0.25\"/>";
        }

        $chars = '';
        for ($i = 0; $i < 6; $i++) {
            $ch = $code[$i];
            $x = 20 + ($i * 30) + random_int(-3, 3);
            $y = 37 + random_int(-5, 6);
            $rot = random_int(-18, 18);
            $col = $palette[array_rand($palette)];
            $size = random_int(23, 28);
            $chars .= "<text x=\"{$x}\" y=\"{$y}\" transform=\"rotate({$rot} {$x} {$y})\" font-family=\"monospace, sans-serif\" font-size=\"{$size}\" font-weight=\"900\" fill=\"{$col}\">{$ch}</text>";
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="210" height="56" viewBox="0 0 210 56">'
            .'<rect width="210" height="56" rx="10" fill="#f1f5f9"/>'
            .$noise.$chars.'</svg>';

        return [
            'svg_data_uri' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            'token' => $token,
            'length' => 6,
        ];
    }

    /**
     * Generate an interactive drag-slider token stored in session.
     *
     * @return array{token:string,target:int}
     */
    public function generateSliderChallenge(string $formKey): array
    {
        $token = hash_hmac('sha256', $formKey.'|'.Str::random(24), (string) config('app.key'));
        session()->put("captcha_slider_{$formKey}", ['token' => $token, 'at' => time()]);

        return ['token' => $token, 'target' => 100];
    }

    public function generateTimestamp(string $formKey): string
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', $formKey.'|'.$ts, (string) config('app.key'));

        return base64_encode($ts.'|'.$sig);
    }

    /**
     * Backward-compatible alias that always issues an addition math challenge.
     *
     * @return array{question:string,token:string}
     */
    public function issueMathChallenge(string $formKey): array
    {
        $a = random_int(2, 12);
        $b = random_int(1, 9);
        $ans = $a + $b;
        $token = Str::random(16);
        session()->put("captcha_math_{$formKey}", ['answer' => (string) $ans, 'token' => $token, 'at' => time()]);

        return ['question' => "What is {$a} + {$b}?", 'token' => $token];
    }

    /**
     * Validate a submitted request against the configured CAPTCHA for $formKey.
     *
     * @return array{passed:bool,message:?string}
     */
    public function verify(Request $request, string $formKey): array
    {
        // Always trap filled honeypot inputs (supports both kad_website_url & legacy kad_hp_website)
        $hpPrimary = trim((string) $request->input('kad_website_url', ''));
        $hpLegacy = trim((string) $request->input('kad_hp_website', ''));
        if ($hpPrimary !== '' || $hpLegacy !== '') {
            return ['passed' => false, 'message' => 'Automated submission blocked. Please try again.'];
        }

        $cfg = $this->forForm($formKey);
        if (! $cfg || ! $cfg->is_enabled || $cfg->method === 'none') {
            // If an explicit math challenge answer was submitted against a live session challenge, verify it
            if ($request->has('kad_captcha_answer') && is_array(session()->get("captcha_math_{$formKey}"))) {
                $stored = session()->get("captcha_math_{$formKey}");
                $given = trim((string) $request->input('kad_captcha_answer', ''));
                if ($given === '' || $given !== (string) ($stored['answer'] ?? '')) {
                    return ['passed' => false, 'message' => 'Incorrect math verification answer. Please try again.'];
                }
                session()->forget("captcha_math_{$formKey}");
            }

            return ['passed' => true, 'message' => null];
        }

        // 1. Time-based submission check
        if (in_array($cfg->method, ['time', 'invisible'], true)) {
            $raw = (string) $request->input('kad_form_ts', '');
            if ($raw !== '') {
                $decoded = base64_decode($raw, true);
                if (! is_string($decoded) || ! str_contains($decoded, '|')) {
                    return ['passed' => false, 'message' => 'Invalid security timestamp. Please reload the page.'];
                }
                [$ts, $sig] = explode('|', $decoded, 2);
                $expected = hash_hmac('sha256', $formKey.'|'.$ts, (string) config('app.key'));
                if (! hash_equals($expected, $sig)) {
                    return ['passed' => false, 'message' => 'Tampered form token detected.'];
                }
                if ((time() - (int) $ts) < max(1, (int) $cfg->min_submit_seconds)) {
                    return ['passed' => false, 'message' => 'Form submitted too quickly. Please pause a moment and try again.'];
                }
            }
        }

        // 3. Math challenge (supports kad_math_answer and legacy kad_captcha_answer)
        if ($cfg->method === 'math' || ($request->has('kad_captcha_answer') && is_array(session()->get("captcha_math_{$formKey}")))) {
            $stored = session()->get("captcha_math_{$formKey}");
            $given = trim((string) ($request->has('kad_math_answer')
                ? $request->input('kad_math_answer', '')
                : $request->input('kad_captcha_answer', '')));
            if (! is_array($stored) || $given === '' || $given !== (string) ($stored['answer'] ?? '')) {
                return ['passed' => false, 'message' => 'Incorrect math verification answer. Please try again.'];
            }
            session()->forget("captcha_math_{$formKey}");
        }

        // 4. Pure-PHP SVG Alphanumeric Image CAPTCHA
        if ($cfg->method === 'image_svg') {
            $stored = session()->get("captcha_img_{$formKey}");
            $given = strtoupper(preg_replace('/\s+/', '', (string) $request->input('kad_img_answer', '')) ?? '');
            if (! is_array($stored) || $given === '' || ! hash_equals(strtoupper((string) ($stored['code'] ?? '')), $given)) {
                return ['passed' => false, 'message' => 'Image verification characters did not match. Please try again.'];
            }
            session()->forget("captcha_img_{$formKey}");
        }

        // 5. Interactive Slide-to-Verify Puzzle
        if ($cfg->method === 'slider') {
            $stored = session()->get("captcha_slider_{$formKey}");
            $token = (string) $request->input('kad_slider_token', '');
            $pos = (int) $request->input('kad_slider_pos', 0);
            if (! is_array($stored) || $token === '' || ! hash_equals((string) ($stored['token'] ?? ''), $token) || $pos < 95) {
                return ['passed' => false, 'message' => 'Please slide the verification handle all the way to the right.'];
            }
            session()->forget("captcha_slider_{$formKey}");
        }

        // 6. Cloudflare Turnstile
        if ($cfg->method === 'turnstile') {
            $secret = (string) Setting::getValue('security.captcha_turnstile_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $token = (string) $request->input('cf-turnstile-response', '');
            if ($token === '') {
                return ['passed' => false, 'message' => 'Please complete the Cloudflare Turnstile check.'];
            }
            try {
                $res = Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => $secret, 'response' => $token, 'remoteip' => $request->ip(),
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Turnstile verification unreachable', ['host' => $request->getHost(), 'error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable. Please retry in a moment.'];
            }

            return ['passed' => (bool) ($res['success'] ?? false), 'message' => ($res['success'] ?? false) ? null : 'Turnstile verification failed. If the domain was recently changed, add the new domain in Cloudflare Turnstile settings.'];
        }

        // 7. hCaptcha
        if ($cfg->method === 'hcaptcha') {
            $secret = (string) Setting::getValue('security.captcha_hcaptcha_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $token = (string) $request->input('h-captcha-response', '');
            if ($token === '') {
                return ['passed' => false, 'message' => 'Please complete the hCaptcha verification.'];
            }
            try {
                $res = Http::asForm()->timeout(8)->post('https://hcaptcha.com/siteverify', [
                    'secret' => $secret, 'response' => $token, 'remoteip' => $request->ip(),
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('hCaptcha verification unreachable', ['host' => $request->getHost(), 'error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable. Please retry in a moment.'];
            }

            return ['passed' => (bool) ($res['success'] ?? false), 'message' => ($res['success'] ?? false) ? null : 'hCaptcha verification failed. If the domain was recently changed, add the new domain in hCaptcha settings.'];
        }

        // 8. Google reCAPTCHA v2 Checkbox, v2 Invisible & v3
        if (in_array($cfg->method, ['recaptcha_v2', 'recaptcha_v2_invisible', 'recaptcha_v3'], true)) {
            $secret = (string) Setting::getValue('security.captcha_recaptcha_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $token = (string) $request->input('g-recaptcha-response', '');
            if ($token === '') {
                return ['passed' => false, 'message' => 'Please complete the Google reCAPTCHA verification.'];
            }
            try {
                $res = Http::asForm()->timeout(8)->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => $secret, 'response' => $token, 'remoteip' => $request->ip(),
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('reCAPTCHA verification unreachable', ['host' => $request->getHost(), 'error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable. Please retry in a moment.'];
            }
            $ok = (bool) ($res['success'] ?? false);
            if ($ok && $cfg->method === 'recaptcha_v3') {
                $ok = (float) ($res['score'] ?? 0) >= (float) $cfg->v3_score_threshold;
            }

            return ['passed' => $ok, 'message' => $ok ? null : 'Google reCAPTCHA verification failed. If the domain was recently changed, add the new domain in Google reCAPTCHA settings.'];
        }

        // 9. Friendly Captcha (EU Proof-of-Work)
        if ($cfg->method === 'friendly_captcha') {
            $secret = (string) Setting::getValue('security.captcha_friendly_captcha_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $solution = (string) $request->input('frc-captcha-solution', '');
            if ($solution === '' || str_starts_with($solution, '.')) {
                return ['passed' => false, 'message' => 'Please complete the Friendly Captcha verification.'];
            }
            try {
                $res = Http::timeout(8)->post('https://api.friendlycaptcha.com/api/v1/siteverify', [
                    'secret' => $secret,
                    'sitekey' => $this->publicKey('friendly_captcha'),
                    'solution' => $solution,
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Friendly Captcha unreachable', ['error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable.'];
            }
            $ok = (bool) ($res['success'] ?? false);

            return ['passed' => $ok, 'message' => $ok ? null : 'Friendly Captcha verification failed. Please retry.'];
        }

        // 10. ALTCHA (Open-Source Proof-of-Work — supports local HMAC or custom endpoint)
        if ($cfg->method === 'altcha') {
            $secret = (string) Setting::getValue('security.captcha_altcha_secret_key', '');
            $endpoint = trim($this->endpoint('altcha'));
            if ($secret === '' && $endpoint === '') {
                return ['passed' => true, 'message' => null];
            }
            $payloadB64 = (string) $request->input('altcha', '');
            if ($payloadB64 === '') {
                return ['passed' => false, 'message' => 'Please complete the ALTCHA verification.'];
            }
            if ($endpoint !== '') {
                try {
                    $res = Http::timeout(8)
                        ->withHeaders($secret !== '' ? ['Authorization' => 'Bearer '.$secret] : [])
                        ->post($endpoint, ['payload' => $payloadB64])->json() ?? [];
                    $ok = (bool) ($res['verified'] ?? $res['success'] ?? false);

                    return ['passed' => $ok, 'message' => $ok ? null : 'ALTCHA verification failed.'];
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('ALTCHA endpoint unreachable', ['error' => $e->getMessage()]);

                    return ['passed' => false, 'message' => 'Security verification service temporarily unreachable.'];
                }
            }
            $decoded = json_decode((string) base64_decode($payloadB64, true), true);
            if (! is_array($decoded) || empty($decoded['challenge']) || empty($decoded['salt']) || ! isset($decoded['number']) || empty($decoded['signature'])) {
                return ['passed' => false, 'message' => 'Invalid ALTCHA verification payload.'];
            }
            $phpAlg = match (strtolower((string) ($decoded['algorithm'] ?? 'sha-256'))) {
                'sha-512' => 'sha512',
                'sha-384' => 'sha384',
                'sha-1' => 'sha1',
                default => 'sha256',
            };
            $expectedChallenge = hash($phpAlg, $decoded['salt'].$decoded['number']);
            $expectedSig = hash_hmac($phpAlg, $expectedChallenge, $secret);
            $ok = hash_equals($expectedChallenge, (string) $decoded['challenge'])
                && hash_equals($expectedSig, (string) $decoded['signature']);

            return ['passed' => $ok, 'message' => $ok ? null : 'ALTCHA proof-of-work verification failed.'];
        }

        // 11. MTCaptcha
        if ($cfg->method === 'mtcaptcha') {
            $secret = (string) Setting::getValue('security.captcha_mtcaptcha_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $token = (string) $request->input('mtcaptcha-verifiedtoken', '');
            if ($token === '') {
                return ['passed' => false, 'message' => 'Please complete the MTCaptcha verification.'];
            }
            try {
                $res = Http::timeout(8)->get('https://service.mtcaptcha.com/mtcv1/api/checktoken', [
                    'privatekey' => $secret, 'token' => $token,
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('MTCaptcha unreachable', ['error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable.'];
            }
            $ok = (bool) ($res['success'] ?? false);

            return ['passed' => $ok, 'message' => $ok ? null : 'MTCaptcha verification failed. Please retry.'];
        }

        // 12. GeeTest v4 Adaptive
        if ($cfg->method === 'geetest') {
            $captchaId = $this->publicKey('geetest');
            $captchaKey = (string) Setting::getValue('security.captcha_geetest_secret_key', '');
            if ($captchaId === '' || $captchaKey === '') {
                return ['passed' => true, 'message' => null];
            }
            $lotNumber = (string) $request->input('lot_number', '');
            if ($lotNumber === '') {
                return ['passed' => false, 'message' => 'Please complete the GeeTest verification challenge.'];
            }
            try {
                $res = Http::asForm()->timeout(8)->post('https://gcaptcha4.geetest.com/validate?captcha_id='.urlencode($captchaId), [
                    'lot_number' => $lotNumber,
                    'captcha_output' => (string) $request->input('captcha_output', ''),
                    'pass_token' => (string) $request->input('pass_token', ''),
                    'gen_time' => (string) $request->input('gen_time', ''),
                    'sign_token' => hash_hmac('sha256', $lotNumber, $captchaKey),
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('GeeTest unreachable', ['error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable.'];
            }
            $ok = ($res['result'] ?? '') === 'success';

            return ['passed' => $ok, 'message' => $ok ? null : 'GeeTest verification failed. Please retry.'];
        }

        // 13. Arkose Labs FunCaptcha
        if ($cfg->method === 'arkose') {
            $secret = (string) Setting::getValue('security.captcha_arkose_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $token = (string) $request->input('fc-token', '');
            if ($token === '') {
                return ['passed' => false, 'message' => 'Please complete the Arkose FunCaptcha puzzle.'];
            }
            try {
                $res = Http::timeout(8)->post('https://verify-api.arkoselabs.com/api/v4/', [
                    'private_key' => $secret, 'session_token' => $token,
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Arkose unreachable', ['error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable.'];
            }
            $ok = (bool) ($res['session_details']['solved'] ?? $res['solved'] ?? false);

            return ['passed' => $ok, 'message' => $ok ? null : 'Arkose FunCaptcha verification failed.'];
        }

        // 14. DataDome CAPTCHA
        if ($cfg->method === 'datadome') {
            $secret = (string) Setting::getValue('security.captcha_datadome_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $token = (string) $request->input('datadome-captcha-token', '');
            if ($token === '') {
                return ['passed' => false, 'message' => 'Please complete the DataDome verification.'];
            }
            $ep = trim($this->endpoint('datadome')) ?: 'https://api.datadome.co/validate-request/';
            try {
                $res = Http::asForm()->timeout(8)->post($ep, [
                    'Key' => $secret, 'IP' => $request->ip(), 'Token' => $token, 'UserAgent' => (string) $request->userAgent(),
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('DataDome unreachable', ['error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable.'];
            }
            $ok = ! isset($res['status']) || (int) $res['status'] < 400;

            return ['passed' => $ok, 'message' => $ok ? null : 'DataDome security check failed.'];
        }

        // 15. AWS WAF CAPTCHA
        if ($cfg->method === 'aws_waf') {
            $secret = (string) Setting::getValue('security.captcha_aws_waf_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $token = (string) ($request->input('aws-waf-token') ?: $request->cookie('aws-waf-token', ''));

            return ['passed' => $token !== '', 'message' => $token !== '' ? null : 'Please complete the AWS WAF CAPTCHA check.'];
        }

        // 16. Capy Puzzle CAPTCHA
        if ($cfg->method === 'capy') {
            $secret = (string) Setting::getValue('security.captcha_capy_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $answer = (string) $request->input('capy_answer', '');
            $challengeKey = (string) $request->input('capy_challengekey', '');
            if ($answer === '' || $challengeKey === '') {
                return ['passed' => false, 'message' => 'Please complete the Capy Puzzle CAPTCHA.'];
            }
            try {
                $body = (string) Http::asForm()->timeout(8)->post('https://www.capy.me/puzzle/verify', [
                    'capy_privatekey' => $secret, 'capy_challengekey' => $challengeKey, 'capy_answer' => $answer,
                ])->body();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Capy unreachable', ['error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable.'];
            }
            $ok = str_starts_with(trim(strtolower($body)), 'true');

            return ['passed' => $ok, 'message' => $ok ? null : 'Capy Puzzle verification failed. Please retry.'];
        }

        // 17. Prosopo Procaptcha
        if ($cfg->method === 'procaptcha') {
            $secret = (string) Setting::getValue('security.captcha_procaptcha_secret_key', '');
            if ($secret === '') {
                return ['passed' => true, 'message' => null];
            }
            $token = (string) $request->input('procaptcha-response', '');
            if ($token === '') {
                return ['passed' => false, 'message' => 'Please complete the Prosopo Procaptcha verification.'];
            }
            try {
                $res = Http::timeout(8)->post('https://api.prosopo.io/siteverify', [
                    'secret' => $secret, 'token' => $token, 'ip' => $request->ip(),
                ])->json() ?? [];
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Procaptcha unreachable', ['error' => $e->getMessage()]);

                return ['passed' => false, 'message' => 'Security verification service temporarily unreachable.'];
            }
            $ok = (bool) ($res['verified'] ?? (($res['status'] ?? '') === 'ok'));

            return ['passed' => $ok, 'message' => $ok ? null : 'Prosopo Procaptcha verification failed.'];
        }

        return ['passed' => true, 'message' => null];
    }

    /**
     * Convenience helper that returns the public key configured for external providers.
     */
    public function publicKey(string $provider): string
    {
        return (string) Setting::getValue("security.captcha_{$provider}_site_key", '');
    }

    public function hasSecretKey(string $provider): bool
    {
        return trim((string) Setting::getValue("security.captcha_{$provider}_secret_key", '')) !== '';
    }

    public function endpoint(string $provider): string
    {
        return (string) Setting::getValue("security.captcha_{$provider}_endpoint", '');
    }
}
