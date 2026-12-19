<?php
$t = '7cf5f4d773e6a382dae4d8ff77e52393';
if (($_GET['t'] ?? '') !== $t) { http_response_code(403); exit('forbidden'); }
$cfg = dirname(__FILE__) . '/whmcs/configuration.php';
if (!is_readable($cfg)) { http_response_code(500); exit('no configuration'); }
$src = file_get_contents($cfg);
preg_match('/\$db_(\w+)\s*=\s*["\']([^"\']*)["\']/', $src, $m);
if (count($m) < 3) { http_response_code(500); exit('no db creds'); }
$ph = array();
foreach ([1 => 'host', 2 => 'user', 3 => 'pass', 4 => 'name'] as $i => $k) {
    $val = null;
    if (isset($m[$i])) { $val = $m[$i]; }
    elseif ($k === 'host') { preg_match('/\$db_(?:host|hostname)\s*=\s*["\']([^"\']*)["\']/', $src, $h); $val = $h[1] ?? null; }
    elseif ($k === 'user') { preg_match('/\$db_(?:username|user)\s*=\s*["\']([^"\']*)["\']/', $src, $h); $val = $h[1] ?? null; }
    elseif ($k === 'pass') { preg_match('/\$db_(?:password|pass)\s*=\s*["\']([^"\']*)["\']/', $src, $h); $val = $h[1] ?? null; }
    elseif ($k === 'name') { preg_match('/\$db_(?:name|dbname|database)\s*=\s*["\']([^"\']*)["\']/', $src, $h); $val = $h[1] ?? null; }
    $ph[$k] = $val;
}
if (!$ph['host'] || !$ph['user'] || !$ph['name']) { http_response_code(500); exit('incomplete db creds'); }
$pdo = new PDO('mysql:host=' . $ph['host'] . ';dbname=' . $ph['name'], $ph['user'], $ph['pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$vals = [
    'SystemURL'        => 'https://remitova.co.ke/',
    'SiteURL'          => 'https://remitova.co.ke/',
    'RouteUriPathMode' => 'basic',
];
$st = $pdo->prepare('INSERT INTO tblconfiguration (setting, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
foreach ($vals as $k => $v) {
    $st->execute([$k, $v, $v]);
    echo $k . " ok
";
}
echo 'OK\n';
@unlink(__FILE__);
