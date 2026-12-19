<?php
// TEMPORARY diagnostic — delete after the PHP 8.2 / ionCube check.
header('Content-Type: text/plain');
echo 'PHP_VERSION=' . PHP_VERSION . "\n";
echo 'SAPI=' . php_sapi_name() . "\n";
echo 'ini_loaded=' . (string) php_ini_loaded_file() . "\n";
echo 'ini_scanned=' . (string) php_ini_scanned_files() . "\n";
echo 'cfg_file=' . (string) get_cfg_var('cfg_file_path') . "\n";
echo 'extensions=' . implode(',', get_loaded_extensions()) . "\n";
echo 'ioncube_ext=' . (extension_loaded('ionCube') ? 'yes' : 'no') . "\n";
echo 'opcache_ext=' . (extension_loaded('Zend OPcache') ? 'yes' : 'no') . "\n";
echo 'zend_ext_ini=' . (string) ini_get('zend_extension') . "\n";
$ic = @ini_get_all('ioncube');
echo 'ioncube_ini=' . json_encode($ic === false ? 'unavailable' : $ic) . "\n";
$edir = (string) ini_get('extension_dir');
echo 'extension_dir=' . $edir . "\n";
echo 'extdir_matches=' . json_encode(array_merge(@glob($edir . '/*ioncube*') ?: [], @glob($edir . '/*ionCube*') ?: [])) . "\n";
$ui = __DIR__ . '/.user.ini';
echo 'userini=' . (is_file($ui) ? str_replace("\n", ' | ', (string) file_get_contents($ui)) : 'none') . "\n";
foreach (array_filter(array_map('trim', explode(',', (string) php_ini_scanned_files()))) as $f) {
    if (is_file($f)) {
        echo 'SCAN ' . $f . ' :: ' . str_replace("\n", ' | ', (string) @file_get_contents($f)) . "\n";
    }
}
foreach (['/opt/alt', '/opt/cpanel', '/usr/local/lsws', '/etc/php.d', '/etc/php5/conf.d', '/etc/php.d'] as $base) {
    foreach ((array) @glob($base . '/**/*.ini') as $f) {
        $c = (string) @file_get_contents($f);
        if (stripos($c, 'ioncube') !== false || stripos(basename($f), 'ioncube') !== false) {
            echo 'IONINI ' . $f . ' :: ' . str_replace("\n", ' | ', $c) . "\n";
        }
    }
}
foreach (['/usr/local/lib/php/extensions', '/usr/lib/php/extensions', '/opt/alt/php*/*/extensions'] as $g) {
    foreach ((array) @glob($g . '/*') as $d) {
        foreach ((array) @glob($d . '/*ioncube*') as $ff) {
            echo 'SO ' . $ff . ' size=' . (int) @filesize($ff) . "\n";
        }
    }
}
echo 'phpinfo_head=' . "\n";
ob_start();
phpinfo(INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES);
$pi = ob_get_clean();
echo substr(preg_replace('/\s+/', ' ', strip_tags($pi)), 0, 3500) . "\n";
