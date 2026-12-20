<?php
// rv-hop v5 — verify WHMCS 9 Store renders + how domain search accepts params.
ob_start(); ob_end_clean();
header('Content-Type: text/plain');
echo "HOP5-ALIVE\n";
$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (!isset($q['k']) || $q['k'] !== $tok) { echo "bad token\n"; exit; }

$targets = [
    '/whmcs/index.php?rp=/store' => 20,
    '/whmcs/index.php?rp=/store&sld=hopv5&tld=com' => 20,
    '/whmcs/cart.php' => 15,
    '/whmcs/index.php?rp=/store&register_domain=hopv5.com' => 20,
];
foreach ($targets as $t => $to) {
    $ctx = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => "Host: remitova.co.ke\r\nUser-Agent: rv-hop/5\r\nX-Forwarded-Proto: https\r\nConnection: close\r\n",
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
    // domain-search form anatomy
    if (preg_match_all('/<form[^>]*>/i', $res, $m)) echo '  forms: ' . implode(' | ', array_slice($m[0], 0, 6)) . "\n";
    if (preg_match_all('/<input[^>]*(?:name=["\'](sld|tld|domain[^"\' ]*|keywords?|search[^"\' ]*)["\'])[^>]*>/i', $res, $m)) {
        echo '  inputs: ' . implode(' | ', array_slice($m[0], 0, 8)) . "\n";
    }
    if (preg_match('/<title>[^<]*<\/title>.*?<body[^>]*>/is', $res)) {
        echo '  bodyhead: ' . str_replace("\0", '', substr(preg_replace('/\s+/', ' ', $res), 0, 900)) . "\n";
    }
}
echo "OK\n";
@unlink(__FILE__);
exit;
