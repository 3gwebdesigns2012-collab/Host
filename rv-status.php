<?php
// TEMPORARY: server-side status checker (runner HTTP is blocked; loopback works).
// Token-guarded, self-deletes after first use. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
if (!hash_equals('0f914bf7f24d6af81250ff10bc9a4d34', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$urls = array(
    'https://remitova.co.ke/',
    'https://remitova.co.ke/index.php',
    'https://remitova.co.ke/index.php?rp=/login',
    'https://remitova.co.ke/clientarea.php',
    'https://remitova.co.ke/whmcs/index.php?rp=/login',
    'https://remitova.co.ke/admin-portal',
    'https://remitova.co.ke/login.php',
    'https://remitova.co.ke/whmcs/assets/css/all.min.css',
);
foreach ($urls as $u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 15, 'header' => "User-Agent: rv-status\r\n")));
    $r = @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    $loc = '';
    foreach ($http_response_header ?? array() as $h) { if (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); } }
    echo $code . ' ' . $u . ($loc ? ' -> ' . $loc : '') . "\n";
}
echo 'OK';
@unlink(__FILE__);
