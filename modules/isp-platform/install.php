<?php
/**
 * NetFlow ISP - Root Install Redirector
 * Redirects to /installer/migrate.php if .installed lockfile is missing,
 * otherwise redirects to application home.
 */

$rootDir = __DIR__;
$lockFile = $rootDir . '/.installed';

if (!file_exists($lockFile)) {
    header("Location: installer/migrate.php");
    exit;
}

header("Location: public/index.php");
exit;
