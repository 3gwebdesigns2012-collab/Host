<?php
/**
 * Root-based WHMCS admin SSO handler (never a /whmcs URL).
 *
 * Flow: Laravel (/admin/billing, role-gated) issues a signed token
 * (SsoService: b64url(payload).b64url(hmac-sha256)) and redirects here.
 * This handler — plain PHP, no Laravel bootstrapped — validates the token
 * against the shared secret (written by rv-hop envset to /tmp/rv-sso.json,
 * never committed), performs a REAL WHMCS admin login server-side with a
 * cookie jar, replays the session cookies onto the browser response and
 * lands the admin on /whmadmin (root-mounted, internal rewrite to
 * whmcs/whmadmin).
 *
 * Temporary integration glue — delete together with rv-hop.php at cleanup.
 */

header('Cache-Control: no-store');

function rv_sso_fail(string $why): void
{
    @file_put_contents('/tmp/rv-sso.log', json_encode([
        't' => date('c'), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '-', 'ok' => false, 'why' => $why,
    ]) . "\n", FILE_APPEND | LOCK_EX);
    header('Location: /admin/login', true, 302);
    exit;
}

$tok = (string) ($_GET['e'] ?? '');
if ($tok === '' || ! str_contains($tok, '.')) {
    rv_sso_fail('missing token');
}

$cfgRaw = @file_get_contents('/tmp/rv-sso.json');
$cfg = is_string($cfgRaw) ? json_decode($cfgRaw, true) : null;
if (! is_array($cfg) || empty($cfg['secret']) || empty($cfg['user']) || empty($cfg['pass'])) {
    rv_sso_fail('runtime secrets missing (run envset)');
}
$secret = (string) $cfg['secret'];

[$p, $s] = explode('.', $tok, 2);
$payload = @base64_decode(strtr($p, '-_', '+/'), true);
$hmac = @base64_decode(strtr($s, '-_', '+/'), true);
if ($payload === false || $hmac === false || ! hash_equals(hash_hmac('sha256', (string) $payload, $secret), (string) $hmac)) {
    rv_sso_fail('bad hmac');
}
$data = json_decode((string) $payload, true);
if (! is_array($data) || ($data['role'] ?? '') !== 'admin' || (int) ($data['exp'] ?? 0) < time()) {
    rv_sso_fail('bad payload');
}

// --- real WHMCS admin login, server-side (cookie jar) -------------------
$base = rtrim((string) ($cfg['base'] ?? 'https://remitova.co.ke/whmadmin'), '/');
$user = (string) $cfg['user'];
$pass = (string) $cfg['pass'];

$jar = tempnam(sys_get_temp_dir(), 'rvs');
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEJAR       => $jar,
    CURLOPT_COOKIEFILE      => $jar,
    CURLOPT_TIMEOUT         => 25,
    CURLOPT_FOLLOWLOCATION  => false,
    CURLOPT_HEADER          => false,
    CURLOPT_SSL_VERIFYPEER  => true,
    CURLOPT_SSL_VERIFYHOST  => 2,
    CURLOPT_USERAGENT       => 'Mozilla/5.0 (remitova-sso)',
    CURLOPT_REFERER         => $base . '/login.php',
]);

curl_setopt($ch, CURLOPT_URL, $base . '/login.php');
$html = (string) curl_exec($ch);
$getCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$gHop = 0;
while ($getCode >= 300 && $getCode < 400 && $gHop < 3) {
    $gNext = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    if ($gNext === '') {
        break;
    }
    curl_setopt($ch, CURLOPT_URL, $gNext);
    $html = (string) curl_exec($ch);
    $getCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $gHop++;
}
if ($getCode !== 200 || $html === '') {
    curl_close($ch);
    @unlink($jar);
    rv_sso_fail('login page GET ' . $getCode);
}

// Pick the form that holds the password input; resolve its action.
$postUrl = $base . '/login.php';
if (preg_match_all('/<form([^>]*)>(.*?)<\/form>/is', $html, $fms, PREG_SET_ORDER)) {
    foreach ($fms as $fm) {
        if (stripos($fm[2], 'password') === false) {
            continue;
        }
        if (preg_match('/action=["\']([^"\']*)["\']/i', $fm[1], $am)) {
            $a = $am[1];
            if ($a === '') {
                $postUrl = $base . '/login.php';
            } elseif (str_starts_with($a, 'http')) {
                $postUrl = $a;
            } elseif ($a[0] === '/') {
                $postUrl = 'https://remitova.co.ke' . $a;
            } else {
                $postUrl = $base . '/' . $a;
            }
        }
        break;
    }
}

// Collect hidden inputs (incl. CSRF token), then override identity fields.
$fields = [];
if (preg_match_all('/<input[^>]*>/i', $html, $mm)) {
    foreach ($mm[0] as $tag) {
        if (! preg_match('/name=["\']([^"\']+)["\']/i', $tag, $n)) {
            continue;
        }
        $name = $n[1];
        $val = preg_match('/value=["\']([^"\']*)["\']/i', $tag, $vm) ? html_entity_decode($vm[1]) : '';
        $type = preg_match('/type=["\']([^"\']+)["\']/i', $tag, $tm) ? strtolower($tm[1]) : 'text';
        if ($type === 'hidden') {
            $fields[$name] = $val;
        } elseif (stripos($name, 'user') !== false) {
            $fields[$name] = $user;
        } elseif ($type === 'password') {
            $fields[$name] = $pass;
        }
    }
}
if ($fields === []) {
    curl_close($ch);
    @unlink($jar);
    rv_sso_fail('login form not parsed');
}

curl_setopt($ch, CURLOPT_URL, $postUrl);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
$postBody = (string) curl_exec($ch);
$postCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
// Follow the post-login redirect chain with GETs (must not keep POSTing).
curl_setopt($ch, CURLOPT_POST, false);
curl_setopt($ch, CURLOPT_HTTPGET, true);

// Follow the post-login redirect chain (success ends at the admin
// dashboard; failure ends back at the login form).
$chain = ['POST ' . $postCode . ' -> ' . ((string) curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: '(no redirect)')];
$idx = $postBody;
$idxCode = $postCode;
$next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
$hop = 0;
while ($next !== '' && $hop < 6) {
    curl_setopt($ch, CURLOPT_URL, $next);
    $idx = (string) curl_exec($ch);
    $idxCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    $chain[] = 'hop' . ($hop + 1) . ' ' . $idxCode . ' -> ' . ($next ?: '(end)');
    $hop++;
}
curl_close($ch);

$hasPwForm = (stripos($idx, 'type="password"') !== false || stripos($idx, "type='password'") !== false);
$authed = ($idxCode === 200 && ! $hasPwForm && $idx !== '');
$title = preg_match('/<title>([^<]+)<\/title>/i', $idx, $tm) ? trim($tm[1]) : '-';

@file_put_contents('/tmp/rv-sso.log', json_encode([
    't' => date('c'), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '-', 'uid' => $data['uid'] ?? null,
    'email' => $data['email'] ?? null, 'post' => $postCode, 'idx' => $idxCode,
    'title' => $title, 'chain' => $chain, 'ok' => $authed,
]) . "\n", FILE_APPEND | LOCK_EX);

if (! $authed) {
    @unlink($jar);
    rv_sso_fail('whmcs login rejected post=' . $postCode . ' idx=' . $idxCode);
}

// Replay every session cookie from the jar onto THIS response (later
// Set-Cookie wins over anything else), then land on the root admin URL.
$raw = (string) @file_get_contents($jar);
@unlink($jar);
foreach (explode("\n", $raw) as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') {
        continue;
    }
    $parts = explode("\t", $line);
    if (count($parts) < 7) {
        continue;
    }
    [, , , $secure, $expiry, $name, $value] = $parts;
    if ($name === '' || $value === '') {
        continue;
    }
    // Force Path=/ so the browser presents the session cookie to the
    // root-mounted /whmadmin entry (not only to /whmcs/... paths).
    $attrs = '; Path=/';
    if (strtoupper($secure) === 'TRUE') {
        $attrs .= '; Secure';
    }
    $attrs .= '; HttpOnly; SameSite=Lax';
    if ((int) $expiry > 0) {
        $attrs .= '; Expires=' . gmdate('D, d M Y H:i:s T', (int) $expiry);
    }
    header('Set-Cookie: ' . $name . '=' . $value . $attrs, false);
}

header('Location: /whmadmin/', true, 302);
exit;
