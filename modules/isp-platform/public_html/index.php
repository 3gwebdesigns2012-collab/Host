<?php

declare(strict_types=1);

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Shared-host deployments have no terminal or error log access: make an unsupported PHP version
// visible instead of failing inside vendor/ with a blank 500 page.
if (PHP_VERSION_ID < 80300) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><title>RemitOva setup required</title><h1>PHP 8.3 or newer is required</h1><p>This server is running PHP '.PHP_VERSION.'. Select PHP 8.3 (or newer) in the hosting control panel, then reload this page.</p>';
    exit;
}

// Preferred layout: the Laravel application root is the parent of this public_html/ directory.
// Also accept a self-contained release for hosts that only allow files inside the document root.
$base = __DIR__;
if (!is_file($base.'/vendor/autoload.php') || !is_file($base.'/bootstrap/app.php')) {
    $base = dirname(__DIR__);
}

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
// Laravel's filesystem helpers must resolve assets and public uploads against the web root
// actually serving this request, rather than the repository's default public/ directory.
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
