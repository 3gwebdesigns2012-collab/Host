<?php

declare(strict_types=1);

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Laravel 12 and the bundled production dependencies require PHP 8.3+.
if (PHP_VERSION_ID < 80300) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><title>RemitOva setup required</title><h1>PHP 8.3 or newer is required</h1><p>This server is running PHP '.PHP_VERSION.'. Select PHP 8.3 (or newer) in the hosting control panel, then reload this page.</p>';
    exit;
}

// The domain document root is this public/ directory; keep the Laravel project root one level above it.
$base = dirname(__DIR__);
if (!is_file($base.'/vendor/autoload.php') || !is_file($base.'/bootstrap/app.php')) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><title>RemitOva setup required</title><h1>RemitOva is not installed yet</h1><p>Deploy the Laravel application and Composer dependencies outside the web root, configure the environment, and then reload this page.</p>';
    exit;
}

if (is_file($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';
$app = require_once $base.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
