<?php

declare(strict_types=1);

use Illuminate\Http\Request;

$moduleRoot = dirname(__DIR__, 2).'/modules/isp-platform';
$publicRoot = __DIR__;

if (PHP_VERSION_ID < 80300) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The ISP workspace requires PHP 8.3 or newer.';
    exit;
}

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/isp/'), PHP_URL_PATH) ?: '/isp/';
$storagePrefix = '/isp/storage/';
if (str_starts_with($path, $storagePrefix) && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    $relative = rawurldecode(substr($path, strlen($storagePrefix)));
    $segments = explode('/', $relative);
    if ($relative === '' || in_array('..', $segments, true) || str_contains($relative, "\0")) {
        http_response_code(404);
        exit;
    }

    $storageRoot = realpath($moduleRoot.'/storage/app/public');
    $file = $storageRoot ? realpath($storageRoot.'/'.$relative) : false;
    $blockedExtension = preg_match('/\.(?:php\d*|phtml|phar|cgi|pl|py|sh|bash|exe|dll|bat|cmd|ini|htaccess)$/i', $relative);
    if (! $storageRoot || ! $file || ! str_starts_with($file, $storageRoot.DIRECTORY_SEPARATOR) || ! is_file($file) || $blockedExtension) {
        http_response_code(404);
        exit;
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream';
    header('Content-Type: '.$mime);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf'], true)) {
        header('Content-Disposition: inline');
    } else {
        header('Content-Disposition: attachment; filename="'.rawurlencode(basename($file)).'"');
    }
    header('Content-Length: '.filesize($file));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        readfile($file);
    }
    exit;
}

$autoload = $moduleRoot.'/vendor/autoload.php';
$bootstrap = $moduleRoot.'/bootstrap/app.php';
if (! is_file($autoload) || ! is_file($bootstrap)) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>ISP workspace setup required</title><h1>ISP workspace is not installed yet</h1><p>Install the ISP module Composer dependencies and configure its private environment before enabling this page.</p>';
    exit;
}

if (is_file($maintenance = $moduleRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/isp/');
$queryString = parse_url($requestUri, PHP_URL_QUERY);
$pathInfo = $path === '/isp' ? '/' : substr($path, 4);
$_SERVER['REQUEST_URI'] = ($pathInfo !== '' ? $pathInfo : '/').($queryString !== null ? '?'.$queryString : '');
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $moduleRoot.'/public/index.php';

require $autoload;
$app = require $bootstrap;
$app->usePublicPath($publicRoot);
$app['url']->forceRootUrl(rtrim((string) config('app.url'), '/'));
$app->handleRequest(Request::capture());
