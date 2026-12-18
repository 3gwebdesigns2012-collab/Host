<?php
namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class PublicWebRootTest extends TestCase
{
    public function test_laravel_cli_defaults_to_the_conventional_public_web_root(): void
    {
        self::assertSame(realpath(base_path('public')), realpath($this->app->publicPath()));

        foreach (['index.php', '.htaccess', 'detect.php', 'hotspot-manifest.webmanifest', 'hotspot-sw.js', 'assets/site.css', 'assets/portal/hotspot.js', 'assets/hotspot-themes/classic-blue.svg'] as $path) {
            self::assertFileExists(public_path($path), 'Missing from Laravel public root: '.$path);
        }
    }

    public function test_each_front_controller_selects_the_web_root_that_served_the_request(): void
    {
        foreach (['public', 'public_html'] as $webRoot) {
            $entrypoint = (string) file_get_contents(base_path($webRoot.'/index.php'));
            self::assertStringContainsString('$app->usePublicPath(__DIR__);', $entrypoint, $webRoot.' front controller must set Laravel public_path()');
            self::assertStringContainsString("\$maintenance = \$base.'/storage/framework/maintenance.php'", $entrypoint);
            self::assertFileExists(base_path($webRoot.'/.htaccess'));
            self::assertFileExists(base_path($webRoot.'/detect.php'));
        }
    }

    public function test_public_storage_links_are_configured_and_created_for_both_web_roots(): void
    {
        $filesystems = (string) file_get_contents(base_path('config/filesystems.php'));
        self::assertStringContainsString("public_path('storage') => storage_path('app/public')", $filesystems);
        self::assertStringContainsString("base_path('public_html/storage') => storage_path('app/public')", $filesystems);

        foreach (['.github/deploy/deploy-clean-preserve.php', '.github/deploy/deploy-update.php'] as $installerPath) {
            $installer = (string) file_get_contents(base_path($installerPath));
            self::assertStringContainsString("foreach (['public/storage', 'public_html/storage'] as \$relative)", $installer);
        }
    }

    public function test_public_html_assets_are_synchronized_with_the_conventional_public_assets(): void
    {
        $publicHtmlAssets = base_path('public_html/assets');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($publicHtmlAssets, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $source) {
            if (!$source->isFile()) {
                continue;
            }

            $relative = substr($source->getPathname(), strlen($publicHtmlAssets) + 1);
            $destination = public_path('assets/'.$relative);
            self::assertFileExists($destination, 'Missing public asset: '.$relative);
            self::assertSame(
                hash_file('sha256', $source->getPathname()),
                hash_file('sha256', $destination),
                'Stale public asset: '.$relative
            );
        }
    }

    public function test_public_web_root_rewrites_routes_to_laravel_and_blocks_other_php_files(): void
    {
        $rules = (string) file_get_contents(public_path('.htaccess'));
        self::assertStringContainsString('DirectoryIndex index.php', $rules);
        self::assertStringContainsString('RewriteRule ^ index.php [L,QSA]', $rules);
        self::assertStringContainsString('RewriteRule ^(?!index\\.php$|detect\\.php$|deploy-once\\.php$).+\\.php$ - [F,L,NC]', $rules);
        self::assertStringContainsString('$base = dirname(__DIR__);', (string) file_get_contents(public_path('index.php')));
        self::assertStringContainsString("is_file(\$base.'/public/index.php')", (string) file_get_contents(public_path('detect.php')));
    }

    public function test_public_html_web_root_routes_requests_and_only_serves_storage_through_a_symlink(): void
    {
        $rules = (string) file_get_contents(base_path('public_html/.htaccess'));
        self::assertStringContainsString('DirectoryIndex index.php', $rules);
        self::assertStringContainsString('Require all denied', $rules);
        self::assertStringContainsString('RewriteRule ^ index.php [L,QSA]', $rules);
        self::assertStringContainsString('E=HTTP_AUTHORIZATION:%{HTTP:Authorization}', $rules);
        self::assertStringContainsString('RewriteCond %{DOCUMENT_ROOT}/storage !-l', $rules);
        self::assertStringContainsString('RewriteRule ^storage(?:/|$) - [F,L,NC]', $rules);
        self::assertStringContainsString('RewriteRule ^(?!index\\.php$|detect\\.php$|deploy-once\\.php$)', $rules);
        self::assertStringContainsString('|phtml|phar)', $rules);
        self::assertStringContainsString('RewriteRule ^(?:app|bootstrap|config|database|docs|resources|routes|tests|vendor', $rules);
    }

    public function test_project_root_fallback_routes_requests_into_public_without_exposing_private_files(): void
    {
        $rules = (string) file_get_contents(base_path('.htaccess'));
        self::assertStringContainsString('<FilesMatch', $rules);
        self::assertStringContainsString('Require all denied', $rules);
        self::assertStringContainsString('RewriteRule ^[.]netbill-stage-[^/]+(?:/|$) - [F,L]', $rules);
        self::assertStringContainsString('RewriteRule ^deploy-once[.]php$ - [L]', $rules);
        self::assertStringContainsString('RewriteRule ^(?!deploy-once[.]php$).+[.]php$ - [F,L,NC]', $rules);
        self::assertStringContainsString('RewriteCond %{DOCUMENT_ROOT}/public/index.php -f', $rules);
        self::assertStringContainsString('RewriteCond %{REQUEST_URI} !^/public(?:/|$) [NC]', $rules);
        self::assertStringContainsString('RewriteRule ^(.*)$ public/$1 [L]', $rules);
        self::assertStringContainsString('RewriteCond %{DOCUMENT_ROOT}/public_html/index.php -f', $rules);
        self::assertStringContainsString('RewriteRule ^(.*)$ public_html/$1 [L]', $rules);
    }

    public function test_hostinger_cms_preflight_accepts_a_complete_manual_schema_before_migration_history_is_recorded(): void
    {
        $installer = (string) file_get_contents(base_path('.github/deploy/deploy-update.php'));
        self::assertStringContainsString('// Allow an operator to create the complete site_pages schema manually', $installer);
        self::assertStringContainsString("if (\$baseRecorded && (! \$sitePagesExists || ! \$unsubscribesExist))", $installer);
        self::assertStringContainsString("\$baseSitePageColumns = [", $installer);
        self::assertStringContainsString("if (\$contentRecorded && (! \$categoryExists || ! \$keywordsExist))", $installer);
        self::assertStringContainsString("if (\$blogBatchRecorded && ! \$blogBatchColumnsExist)", $installer);
        self::assertStringNotContainsString("! \$baseRecorded && (\$sitePagesExists || \$unsubscribesExist)", $installer);
    }

    public function test_hostinger_clean_reinstall_keeps_environment_and_does_not_reset_the_database(): void
    {
        $installer = (string) file_get_contents(base_path('.github/deploy/deploy-clean-preserve.php'));
        self::assertStringContainsString('$root.\'/.env\'', $installer);
        self::assertStringContainsString('str_starts_with($relative, \'storage/\')', $installer);
        self::assertStringContainsString('str_starts_with($relative, \'uploads/\')', $installer);
        self::assertStringContainsString('str_starts_with($relative, \'public/uploads/\')', $installer);
        self::assertStringContainsString('isDatabaseFile($relative)', $installer);
        self::assertStringContainsString("foreach (['public/storage', 'public_html/storage'] as \$relative)", $installer);
        self::assertStringContainsString("\$compatName === 'storage' && !is_link", $installer);
        self::assertStringContainsString('$name === \'uploads\'', $installer);
        self::assertStringContainsString('$compatName === \'uploads\'', $installer);
        self::assertStringContainsString('Artisan::call(\'migrate\'', $installer);
        self::assertStringNotContainsString('Artisan::call(\'migrate:fresh\'', $installer);
        self::assertStringNotContainsString('Artisan::call(\'db:seed\'', $installer);
    }

    public function test_hostinger_workflow_requires_confirmed_public_root_and_blocks_database_reset(): void
    {
        $workflow = (string) file_get_contents(base_path('.github/workflows/deploy-hostinger.yml'));
        self::assertStringContainsString('confirmed_document_root:', $workflow);
        self::assertStringContainsString('CONFIRMED_DOCUMENT_ROOT', $workflow);
        self::assertStringContainsString('hPanel <app-root>/public', $workflow);
        self::assertStringContainsString('<app-root>/public_html', $workflow);
        self::assertStringContainsString("confirmed_webroot=public_html", $workflow);
        self::assertStringContainsString("CONFIRMED_WEBROOT", $workflow);
        self::assertStringContainsString('Destructive deployment disabled', $workflow);
    }
}
