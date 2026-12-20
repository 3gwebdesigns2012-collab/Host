<?php
// TEMPORARY one-shot: admin-dir diagnostics (files, config, real HTTP codes).
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(60);
if (!hash_equals('52b2eef3ec7c390c4201c887bf368096', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$root = __DIR__ . '/whmcs/';
echo 'admin-dir exists: ' . (is_dir($root.'admin') ? 'YES' : 'no') . "\n";
echo 'whmadmin-dir exists: ' . (is_dir($root.'whmadmin') ? 'YES' : 'no') . "\n";
echo 'whmadmin/index.php: ' . (is_file($root.'whmadmin/index.php') ? 'YES' : 'no') . "\n";
echo 'admin.php root: ' . (is_file($root.'admin.php') ? 'YES' : 'no') . "\n";
if (is_dir($root.'whmadmin')) {
    $entries = array_slice(array_values(array_diff(scandir($root.'whmadmin'), array('.','..'))), 0, 15);
    echo 'whmadmin entries: ' . implode(', ', $entries) . "\n";
}
$cfg = file_get_contents($root.'configuration.php');
preg_match('/\$customadminpath\s*=\s*["\']([^"\']*)["\']/', $cfg, $m);
echo 'customadminpath: ' . ($m[1] ?? 'NOT SET') . "\n";
function chk($u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 15, 'header' => "User-Agent: rv-diag\r\n")));
    @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m2)) { $code = $m2[1]; }
    $loc = '';
    foreach ($http_response_header ?? array() as $h) { if (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); } }
    return $code . ($loc ? ' -> ' . $loc : '');
}
echo 'GET /admin-portal: ' . chk('https://remitova.co.ke/admin-portal') . "\n";
echo 'GET /whmadmin/: ' . chk('https://remitova.co.ke/whmadmin/') . "\n";
echo 'GET /whmadmin/index.php: ' . chk('https://remitova.co.ke/whmadmin/index.php') . "\n";
echo 'GET /whmadmin/index.php?rp=/admin/login: ' . chk('https://remitova.co.ke/whmadmin/index.php?rp=/admin/login') . "\n";
echo 'OK';
@unlink(__FILE__);
