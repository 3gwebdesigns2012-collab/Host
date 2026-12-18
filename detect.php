<?php
/**
 * Remitova — Root Entry Wrapper for detect.php
 *
 * Delegates directly to public/detect.php so /detect.php works whether your
 * Hostinger document root points to the project root or to public/.
 *
 * Pure PHP — zero Node.js dependencies. MySQL / MariaDB only.
 */
require __DIR__.'/public/detect.php';
