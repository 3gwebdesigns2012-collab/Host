<?php
// TEMPORARY one-shot: whmadmin login.php identity + direct codes.
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(90);
if (!hash_equals('6aa108a0415f51d9ed050bcf8b679762', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$dir = __DIR__ . '/whmcs/whmadmin/';
foreach (glob($dir . 'login*') as $f) {
    echo basename($f) . ' size=' . filesize($f) . ' head=' . substr(file_get_contents($f), 0, 80) . "\n";
}
function hop($u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 15, 'header' => "User-Agent: rv-diag3\r\n")));
    $r = @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    $loc = '';
    foreach ($http_response_header ?? array() as $h) { if (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); } }
    return $code . ($loc ? ' -> ' . $loc : '') . ' len=' . strlen((string) $r) . ' body=' . substr((string) $r, 0, 140);
}
echo 'A /whmadmin/login.php: ' . hop('https://remitova.co.ke/whmadmin/login.php') . "\n";
echo 'B /whmcs/whmadmin/login.php: ' . hop('https://remitova.co.ke/whmcs/whmadmin/login.php') . "\n";
echo 'C /whmadmin/index.php?rp=/admin/login: ' . hop('https://remitova.co.ke/whmadmin/index.php?rp=/admin/login') . "\n";
echo 'D /whmcs/whmadmin/index.php?rp=/admin/login: ' . hop('https://remitova.co.ke/whmcs/whmadmin/index.php?rp=/admin/login') . "\n";
echo 'OK';
@unlink(__FILE__);
