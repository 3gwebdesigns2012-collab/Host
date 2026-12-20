<?php
// rv-hop v9 — reader for the WHMCS config one-shot (loaded marker + result).
// DELETE at cleanup together with whmcs/hooks/rv-setup.php(+.loaded/.result).
ob_start(); ob_end_clean();
header('Content-Type: text/plain');
$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (!isset($q['k']) || $q['k'] !== $tok) {
    http_response_code(404);
    echo "not found\n";
    exit;
}
$base = __DIR__ . '/whmcs/hooks/';
echo 'hook file: ' . (is_file($base . 'rv-setup.php') ? 'yes' : 'no') . "\n";
echo '== loaded marker ==';
if (is_file($base . 'rv-setup.loaded')) {
    echo "\n" . (string) file_get_contents($base . 'rv-setup.loaded');
} else {
    echo " (absent — WHMCS never included the hook file)\n";
}
echo '== result ==';
if (is_file($base . 'rv-setup.result')) {
    echo "\n" . (string) file_get_contents($base . 'rv-setup.result');
} else {
    echo " (absent — hook callback never ran)\n";
}
