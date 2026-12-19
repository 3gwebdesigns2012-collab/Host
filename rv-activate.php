<?php
// TEMPORARY one-shot: flip WHMCS Template/OrderFormTemplate to remitova.
// Token-guarded, self-deletes after first use. Remove with its .htaccess rule in cleanup.
header('Content-Type: text/plain');
if (!hash_equals('ea9daea4e4d172f939a30ccee5731167', (string) ($_GET['t'] ?? ''))) { http_response_code(403); exit('FORBIDDEN'); }
$cfg = __DIR__ . '/whmcs/configuration.php';
if (!is_file($cfg)) { echo 'NOCONFIG'; exit; }
require $cfg;
try {
    $pdo = new PDO('mysql:host=' . $db_host . ';dbname=' . $db_name, $db_username, $db_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $a = $pdo->exec("UPDATE tblconfiguration SET value='remitova' WHERE setting='Template'");
    $b = $pdo->exec("UPDATE tblconfiguration SET value='remitova' WHERE setting='OrderFormTemplate'");
    echo "OK Template,OrderFormTemplate rows=" . $a . "," . $b;
} catch (Throwable $e) { echo 'ERR:' . $e->getMessage(); }
@unlink(__FILE__);
