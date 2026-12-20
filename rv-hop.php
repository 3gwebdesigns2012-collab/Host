<?php
// rv-hop v10 — reader + hook-loader recon for the WHMCS config one-shot.
// DELETE at cleanup together with whmcs/hooks/rv-setup.php.
ob_start(); ob_end_clean();
header('Content-Type: text/plain');
$q = $_GET;
$tok = '45d93604f3adb1b4ee3fad42781f31ec';
if (!isset($q['k']) || $q['k'] !== $tok) {
    http_response_code(404);
    echo "not found\n";
    exit;
}
echo '== recon: hook-ish files ==';
$dirs = [__DIR__ . '/whmcs/hooks', __DIR__ . '/hooks', __DIR__ . '/whmcs/hook'];
foreach ($dirs as $d) {
    echo "\n{$d}: " . (is_dir($d) ? 'DIR' : 'missing');
    if (is_dir($d)) {
        foreach (glob($d . '/*.php') ?: [] as $f) {
            echo "\n   " . basename($f) . ' (' . filesize($f) . 'b)';
        }
    }
}
echo "\n== /tmp markers ==";
$loaded = sys_get_temp_dir() . '/rv-setup.loaded';
echo "\nloaded: " . (is_file($loaded) ? "\n" . file_get_contents($loaded) : '(absent — file never included by WHMCS)');
$result = sys_get_temp_dir() . '/rv-setup.result';
echo "\nresult: " . (is_file($result) ? "\n" . file_get_contents($result) : '(absent — stage never ran)');
