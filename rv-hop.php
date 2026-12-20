<?php
// rv-hop v8 — persistent reader for whmcs/hooks/rv-setup.result (config one-shot output).
// DELETE at cleanup together with whmcs/hooks/rv-setup.php + rv-setup.result.
ob_start(); ob_end_clean();
header('Content-Type: text/plain');
$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (!isset($q['k']) || $q['k'] !== $tok) {
    http_response_code(404);
    echo "not found\n";
    exit;
}
$p = __DIR__ . '/whmcs/hooks/rv-setup.result';
if (!is_file($p)) {
    echo "NO RESULT FILE (hook not triggered yet)\n";
    echo "hook exists: " . (is_file(__DIR__ . '/whmcs/hooks/rv-setup.php') ? 'yes' : 'no') . "\n";
    exit;
}
echo (string) file_get_contents($p);
