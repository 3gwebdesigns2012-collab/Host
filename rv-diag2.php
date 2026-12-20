<?php
// TEMPORARY one-shot: admin mount diag v2 (chains + deployed .htaccess excerpt).
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(90);
if (!hash_equals('5bdf0cfe0adbd1e25c5014527b0aeec2', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$ht = file_get_contents(__DIR__ . '/.htaccess');
echo 'htaccess bytes: ' . strlen($ht) . ' has R307: ' . (strpos($ht, 'R=307') !== false ? 'Y' : 'N') . ' has admin-portal -d: ' . (preg_match('/whmadmin -d\n\s*RewriteRule \^admin-portal/', $ht) ? 'Y' : 'N') . "\n";
$lines = explode("\n", $ht);
foreach ($lines as $i => $ln) {
    if (strpos($ln, 'admin-portal') !== false || strpos($ln, 'R=307') !== false || (strpos($ln, 'whmadmin') !== false && strpos($ln, 'Rewrite') !== false)) {
        echo '  L' . ($i + 1) . ': ' . trim($ln) . "\n";
    }
}
$root = __DIR__ . '/whmcs/';
echo 'whmadmin -d: ' . (is_dir($root.'whmadmin') ? 'Y' : 'N') . ' login.php -f: ' . (is_file($root.'whmadmin/login.php') ? 'Y' : 'N') . ' index.php -f: ' . (is_file($root.'whmadmin/index.php') ? 'Y' : 'N') . "\n";
if (is_file($root.'whmadmin/.htaccess')) { echo 'whmadmin/.htaccess EXISTS: ' . substr(file_get_contents($root.'whmadmin/.htaccess'), 0, 200) . "\n"; }
else { echo "whmadmin/.htaccess: none\n"; }
function hop($u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 15, 'header' => "User-Agent: rv-diag2\r\n")));
    $r = @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    $loc = '';
    foreach ($http_response_header ?? array() as $h) { if (stripos($h, 'Location:') === 0) { $loc = trim(substr($h, 9)); } }
    return $code . ($loc ? ' -> ' . $loc : '') . ' len=' . strlen((string) $r);
}
echo '/whmadmin/: ' . hop('https://remitova.co.ke/whmadmin/') . "\n";
echo '/whmadmin/index.php: ' . hop('https://remitova.co.ke/whmadmin/index.php') . "\n";
echo '/admin-portal: ' . hop('https://remitova.co.ke/admin-portal') . "\n";
echo '/clientarea.php: ' . hop('https://remitova.co.ke/clientarea.php') . "\n";
echo 'OK';
@unlink(__FILE__);
