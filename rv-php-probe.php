<?php
// TEMPORARY diagnostic — delete after the PHP 8.2 / ionCube check.
header('Content-Type: text/plain');
echo 'PHP_VERSION=' . PHP_VERSION . "\n";
echo 'ioncube_loaded=' . (extension_loaded('ionCube') ? 'yes' : 'no') . "\n";
echo 'zend_extension=' . (string) ini_get('zend_extension') . "\n";
echo 'extensions=' . implode(',', array_filter(['ionCube', 'sodium', 'curl', 'gd', 'mbstring', 'mysqli', 'pdo_mysql'], 'extension_loaded')) . "\n";
if (function_exists('ioncube_loader_esp')) { echo 'ioncube_fn=yes'; } else { echo 'ioncube_fn=no'; }
