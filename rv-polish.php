<?php
// TEMPORARY one-shot: CompanyName=Remitova + render markers for login/clientarea/store.
// Token-guarded, self-deletes. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
set_time_limit(120);
if (!hash_equals('819e17af6f7707fd0efe6eacf5289af1', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$cfg = __DIR__ . '/whmcs/configuration.php';
if (!is_file($cfg)) { echo 'NOCONFIG'; exit; }
require $cfg;
$pdo = new PDO('mysql:host=' . $db_host . ';dbname=' . $db_name, $db_username, $db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$st = $pdo->prepare('INSERT INTO tblconfiguration (setting, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
$st->execute(['CompanyName', 'Remitova', 'Remitova']);
echo "CompanyName=Remitova\n";
function grab($u) {
    $ctx = stream_context_create(array('http' => array('follow_location' => 0, 'timeout' => 20, 'header' => "User-Agent: rv-polish\r\n")));
    $r = @file_get_contents($u, false, $ctx);
    $code = '000';
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) { $code = $m[1]; }
    return array($code, (string) $r);
}
function report($label, $u) {
    list($code, $body) = grab($u);
    $markers = array();
    foreach (array('rv-site-link' => 'nav', 'Plus+Jakarta' => 'font', 'remitova' => 'brand', 'custom.css' => 'themecss', '<title>([^<]*)</title>' => 'title') as $needle => $name) {
        if ($needle[0] === '<') { $markers[] = $name . '=' . (preg_match($needle, $body, $m) ? $m[1] : 'NO'); }
        else { $markers[] = $name . '=' . (strpos($body, $needle) !== false ? 'Y' : 'N'); }
    }
    echo $label . ' ' . $code . ' [' . implode(' ', $markers) . '] len=' . strlen($body) . "\n";
}
report('login ', 'https://remitova.co.ke/whmcs/index.php?rp=/login');
report('client', 'https://remitova.co.ke/whmcs/index.php?rp=/clientarea');
report('store ', 'https://remitova.co.ke/whmcs/index.php?rp=/store');
report('domains', 'https://remitova.co.ke/domains.php');
echo 'OK';
@unlink(__FILE__);
