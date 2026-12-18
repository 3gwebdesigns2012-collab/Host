<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$basePath = dirname(__DIR__);
// CLI commands and tests default to Laravel's conventional public/ directory. The public and
// public_html front controllers override this with their own directory before handling a request.
$publicPath = is_dir($basePath.'/public')
    ? $basePath.'/public'
    : (is_dir($basePath.'/public_html') ? $basePath.'/public_html' : $basePath);

$app = Application::configure(basePath: $basePath)
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        // The one-use handoff is protected by its 256-bit ticket and database replay lock; it cannot use the main app's CSRF cookie.
        $middleware->validateCsrfTokens(except: ['sso/consume']);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->appendToGroup('api', [\App\Http\Middleware\RequireRemitovaIdentity::class]);
        // Add-on domains: binds a request on a reseller's own domain to that reseller and serves their portal from the root.
        $middleware->append(\App\Http\Middleware\ServeCustomDomain::class);
        // Shared hosting without a cron entry yet: the first request of each minute runs the scheduler in the background.
        $middleware->append(\App\Http\Middleware\RunSchedulerIfDue::class);
        $middleware->alias([
        'reseller.role' => \App\Http\Middleware\EnsureResellerRole::class,
        'main.admin' => \App\Http\Middleware\EnsureMainAdmin::class,
        'token.ability' => \App\Http\Middleware\EnsureTokenAbility::class,
        'block.enrolment' => \App\Http\Middleware\BlockEnrolmentOnlyTokens::class,
        'client.hotspot' => \App\Http\Middleware\EnsureClientOnHotspot::class,
    ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Production reporting is configured through Laravel logging channels.
    })->create();
$app->usePublicPath($publicPath);
return $app;
