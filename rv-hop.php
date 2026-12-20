<?php
// rv-hop v4 — find the working WHMCS 9 domain-search route + read entry logic.
ob_start(); ob_end_clean();
header('Content-Type: text/plain');
echo "HOP4-ALIVE\n";
$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (!isset($q['k']) || $q['k'] !== $tok) { echo "bad token\n"; exit; }

// --- local file reads (diagnosis only) ---
foreach (['whmcs/.htaccess', 'whmcs/domainchecker.php'] as $f) {
    $p = __DIR__ . '/' . $f;
    echo "== FILE {$f} ==";
    if (!is_file($p)) { echo " (missing)\n"; continue; }
    $src = (string) file_get_contents($p);
    echo ' (' . strlen($src) . " bytes)\n";
    echo substr($src, 0, 3000) . "\n";
}
$cfg = (string) @file_get_contents(__DIR__ . '/whmcs/configuration.php');
echo "== CONFIG settings (filtered) ==\n";
foreach (explode("\n", $cfg) as $line) {
    if (preg_match('/RouteUriPathMode|Template|OrderFormTemplate|SystemURL|DomainForwarding|suggest/', $line)) {
        echo trim($line) . "\n";
    }
}

// --- URL probes ---
$targets = [
    '/whmcs/domainchecker.php?sld=probe1&tld=com' => 15,
    '/whmcs/index.php?rp=/domainchecker&step=1' => 15,
    '/whmcs/index.php?rp=/domains' => 15,
    '/cart.php?action=domains' => 15,
    '/whmcs/index.php?rp=/cart&action=domains' => 15,
    '/whmcs/index.php?rp=/order' => 15,
];
foreach ($targets as $t => $to) {
    $ctx = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => "Host: remitova.co.ke\r\nUser-Agent: rv-hop/4\r\nX-Forwarded-Proto: https\r\nConnection: close\r\n",
        'timeout' => $to,
        'follow_location' => 0,
        'ignore_errors' => true,
    ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    $t0 = microtime(true);
    $res = @file_get_contents('https://remitova.co.ke' . $t, false, $ctx);
    $ms = (int) round((microtime(true) - $t0) * 1000);
    echo "== {$t} ({$ms}ms) ==\n";
    if ($res === false) { $e = error_get_last(); echo 'FAILED: ' . ($e['message'] ?? '?') . "\n"; continue; }
    foreach (($http_response_header ?? []) as $h) {
        if (preg_match('#^(HTTP/|Location:)#i', $h)) echo "  {$h}\n";
    }
    $title = '';
    if (preg_match('/<title>([^<]*)<\/title>/i', $res, $m)) $title = trim($m[1]);
    echo '  len=' . strlen($res) . " title={$title}\n";
    if (preg_match('/name=["\']sld|domainchecker|search.?domain|Register a Domain|Find your/i', $res, $m)) {
        echo "  MARKER: {$m[0]}\n";
    }
}
echo "OK\n";
@unlink(__FILE__);
exit;
