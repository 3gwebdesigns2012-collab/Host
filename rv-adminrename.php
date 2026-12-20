<?php
// TEMPORARY one-shot: rename whmcs/admin -> whmcs/whmadmin + set $customadminpath
// in configuration.php (WHMCS-sanctioned admin-dir rename; avoids Laravel /admin collision).
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(60);
if (!hash_equals('f489b3bab9b939881fae1b2cfc526126', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$root = __DIR__ . '/whmcs/';
$cfg = $root . 'configuration.php';
$old = $root . 'admin';
$new = $root . 'whmadmin';
if (!is_file($cfg)) { echo 'NOCONFIG'; exit; }
$src = file_get_contents($cfg);
if (strpos($src, '$customadminpath') === false) {
    $line = '$customadminpath = "whmadmin";';
    $close = strrpos($src, '?>');
    if ($close !== false) {
        $src = substr($src, 0, $close) . $line . "\n" . substr($src, $close);
    } else {
        $src = rtrim($src) . "\n" . $line . "\n";
    }
    if (file_put_contents($cfg, $src) === false) { echo 'CFGWRITE-FAIL'; exit; }
    echo "config: customadminpath added\n";
} else {
    echo "config: customadminpath already present\n";
}
if (is_dir($new)) {
    echo 'rename: target already exists' . "\n";
} elseif (is_dir($old)) {
    if (!rename($old, $new)) { echo 'rename: FAILED'; exit; }
    echo "rename: whmcs/admin -> whmcs/whmadmin OK\n";
} else {
    echo "rename: no whmcs/admin dir (already renamed?)\n";
}
$ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 20, 'header' => "User-Agent: rv-adminrename\r\n")));
$r = @file_get_contents('https://remitova.co.ke/admin-portal', false, $ctx);
$code = '000';
if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
echo 'admin-portal=' . $code . "\n";
echo 'OK';
@unlink(__FILE__);
