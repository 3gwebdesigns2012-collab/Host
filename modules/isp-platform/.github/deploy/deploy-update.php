<?php
/**
 * Incremental (non-wipe) deployment installer for hosts without a terminal — feature 2.05.
 *
 * Uploaded (by the deploy workflow) next to the chunked, randomly named archive of the complete
 * Laravel application, exactly like deploy-once.php. Protected by POST + Bearer token; all
 * placeholders are substituted by the workflow. It reassembles and verifies the archive, then
 * overlays the release onto the live application root WITHOUT replacing persistent state: .env,
 * storage/, uploads/, .well-known/ and SQLite database files are never touched (bootstrap/cache/
 * is regenerated from the release), files that a previous platform release installed and that
 * are no longer part of this release are removed (tracked in .netbill-manifest.json), and compiled
 * views are cleared. Normal updates run pending migrations only. The explicitly gated CMS mode
 * verifies the live database before extraction, runs only selected CMS migrations, and invokes
 * PublicContentSeeder; it never resets the database, modifies .env, or calls another seeder.
 */
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const TOKEN_HASH = '__TOKEN_HASH__';
const ARCHIVE_NAME = '__ZIP_NAME__';
const CHUNK_COUNT = __CHUNK_COUNT__;
const ARCHIVE_SIZE = __ARCHIVE_SIZE__;
const ARCHIVE_SHA256 = '__ARCHIVE_SHA256__';
const MANIFEST = '.netbill-manifest.json';
/** base64 of a JSON object {KEY: value}: the settings the workflow was given, applied to the live .env. */
const ENV_PATCH_B64 = '__ENV_PATCH_B64__';
/** Paths that always belong to the live installation and are never overwritten or removed. */
const PROTECTED_PATHS = ['.env', 'storage/', 'uploads/', '.well-known/', 'public/.well-known/', 'public/uploads/', 'public_html/.well-known/', 'public_html/uploads/', '.netbill-manifest.json'];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ignore_user_abort(true);
@set_time_limit(900);
ini_set('memory_limit', '512M');

function isProtected(string $relative): bool
{
    foreach (PROTECTED_PATHS as $prefix) {
        if ($relative === rtrim($prefix, '/') || str_starts_with($relative, $prefix)) {
            return true;
        }
    }
    // Keep SQLite databases and their live WAL/SHM sidecars even if an archive is misconfigured.
    return preg_match('~^database/[^/]+[.](?:sqlite3?|db)(?:-(?:wal|shm))?$~i', $relative) === 1;
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (iterator_to_array(new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS), false) as $item) {
        removeTree($item->getPathname());
    }
    @rmdir($path);
}

/** Create the two supported public-storage links without replacing existing user paths. */
function ensurePublicStorageLinks(string $root): void
{
    $target = $root.'/storage/app/public';
    foreach (['public/storage', 'public_html/storage'] as $relative) {
        $link = $root.'/'.$relative;
        if (is_link($link)) {
            if (realpath($link) !== realpath($target)) {
                error_log('RemitOva storage-link warning: '.$relative.' is an existing symlink to an unexpected target; it was left unchanged.');
            }
            continue;
        }
        if (file_exists($link)) {
            error_log('RemitOva storage-link warning: '.$relative.' already exists and is not a symlink; it was left unchanged.');
            continue;
        }
        if (!@symlink($target, $link)) {
            error_log('RemitOva storage-link warning: could not create '.$relative.'; run php artisan storage:link after deployment if public uploads are needed.');
        }
    }
}

/** Remove directories that became empty after deleting stale files, walking upwards but never beyond $root. */
function pruneEmptyDirs(string $dir, string $root): void
{
    $root = rtrim($root, '/');
    while (strlen($dir) > strlen($root) && str_starts_with($dir, $root)) {
        $entries = @scandir($dir);
        if ($entries === false || count($entries) > 2) { // '.' and '..'
            return;
        }
        if (!@rmdir($dir)) {
            return;
        }
        $dir = dirname($dir);
    }
}

/**
 * Set exactly the keys of ENV_PATCH_B64 in the live .env (values are written double-quoted and escaped like the
 * generated .env of a replacement deploy). Everything else, including APP_KEY and the database credentials, stays.
 *
 * @return string[] the keys that were set
 */
function applyEnvPatch(string $root): array
{
    $raw = base64_decode(ENV_PATCH_B64, true);
    $patch = $raw === false || $raw === '' ? null : json_decode($raw, true);
    if (!is_array($patch) || $patch === []) {
        return [];
    }
    $path = $root.'/.env';
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('cannot read .env');
    }
    $applied = [];
    foreach ($patch as $key => $value) {
        if (!is_string($key) || !preg_match('/^[A-Z][A-Z0-9_]*$/', $key) || !is_string($value) || trim($value) === '') {
            continue;
        }
        $line = $key.'="'.str_replace(['\\', '"', '$', "\n"], ['\\\\', '\\"', '\\$', '\\n'], $value).'"';
        $found = false;
        foreach ($lines as $index => $existing) {
            if (preg_match('/^\s*'.preg_quote($key, '/').'\s*=/', $existing)) {
                $lines[$index] = $line;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $lines[] = $line;
        }
        $applied[] = $key;
    }
    if ($applied === []) {
        return [];
    }
    $temporary = $path.'.deploy-tmp';
    if (@file_put_contents($temporary, implode("\n", $lines)."\n") === false) {
        throw new RuntimeException('cannot write .env');
    }
    @chmod($temporary, 0600);
    if (!@rename($temporary, $path)) {
        @unlink($temporary);
        throw new RuntimeException('cannot replace .env');
    }
    return $applied;
}

/** Fail closed on a migration-history/schema mismatch rather than guessing how to repair it. */
function assertCmsMigrationState(): void
{
    if (! Schema::hasTable('migrations')) {
        throw new RuntimeException('CMS migration/seed refused: Laravel migration history table is missing.');
    }
    if (! Schema::hasTable('users')) {
        throw new RuntimeException('CMS migration/seed refused: the base users table required by the CMS foreign keys is missing.');
    }

    $baseMigration = '2026_12_10_000001_public_site_and_email_unsubscribe';
    $baseRecorded = DB::table('migrations')->where('migration', $baseMigration)->exists();
    $sitePagesExists = Schema::hasTable('site_pages');
    $unsubscribesExist = Schema::hasTable('email_unsubscribes');
    // Allow an operator to create the complete site_pages schema manually before Laravel has
    // recorded the base migration. The migration is idempotent and will create missing indexes
    // and email_unsubscribes. Do not adopt a partial pre-existing table that the migration
    // cannot repair, and still reject recorded history whose tables have gone missing.
    if ($baseRecorded && (! $sitePagesExists || ! $unsubscribesExist)) {
        throw new RuntimeException('CMS migration/seed refused: base CMS tables and migration history disagree; inspect the schema before proceeding.');
    }
    if ($sitePagesExists) {
        $baseSitePageColumns = [
            'id', 'slug', 'title', 'nav_label', 'summary', 'content', 'image_url', 'seo_title',
            'seo_description', 'seo_image_url', 'canonical_url', 'is_blog_post', 'show_in_nav',
            'published', 'published_at', 'sort_order', 'created_by', 'updated_by', 'created_at', 'updated_at',
        ];
        $missingBaseSitePageColumns = array_values(array_filter(
            $baseSitePageColumns,
            static fn (string $column): bool => ! Schema::hasColumn('site_pages', $column),
        ));
        if ($missingBaseSitePageColumns !== []) {
            throw new RuntimeException('CMS migration/seed refused: existing site_pages is missing base columns: '.implode(', ', $missingBaseSitePageColumns).'.');
        }
    }
    if ($unsubscribesExists) {
        $unsubscribesColumns = ['email_hash', 'unsubscribed_at', 'created_at'];
        $missingUnsubscribesColumns = array_values(array_filter(
            $unsubscribesColumns,
            static fn (string $column): bool => ! Schema::hasColumn('email_unsubscribes', $column),
        ));
        if ($missingUnsubscribesColumns !== []) {
            throw new RuntimeException('CMS migration/seed refused: existing email_unsubscribes is missing base columns: '.implode(', ', $missingUnsubscribesColumns).'.');
        }
    }

    $contentMigration = '2026_12_10_000003_expand_public_cms_content';
    $contentRecorded = DB::table('migrations')->where('migration', $contentMigration)->exists();
    $navigationRecorded = DB::table('migrations')->where('migration', '2026_12_10_000004_add_seeded_pages_to_navigation')->exists();
    $blogBatchRecorded = DB::table('migrations')->where('migration', '2026_12_10_000005_expand_public_blog_batches')->exists();
    if (($contentRecorded || $navigationRecorded || $blogBatchRecorded) && ! $baseRecorded) {
        throw new RuntimeException('CMS migration/seed refused: a later CMS migration is recorded without the base migration.');
    }
    if (($navigationRecorded || $blogBatchRecorded) && ! $sitePagesExists) {
        throw new RuntimeException('CMS migration/seed refused: a later CMS migration is recorded but site_pages is missing.');
    }
    if ($sitePagesExists) {
        $categoryExists = Schema::hasColumn('site_pages', 'category');
        $keywordsExist = Schema::hasColumn('site_pages', 'seo_keywords');
        if ($contentRecorded && (! $categoryExists || ! $keywordsExist)) {
            throw new RuntimeException('CMS migration/seed refused: CMS expansion columns and migration history disagree; inspect the schema before proceeding.');
        }
        $blogBatchColumnsExist = Schema::hasColumn('site_pages', 'generation_sequence')
            && Schema::hasColumn('site_pages', 'editorial_reviewed')
            && Schema::hasColumn('site_pages', 'editorial_reviewed_by')
            && Schema::hasColumn('site_pages', 'editorial_reviewed_at');
        if ($blogBatchRecorded && ! $blogBatchColumnsExist) {
            throw new RuntimeException('CMS migration/seed refused: blog generation/review columns and migration history disagree; inspect the schema before proceeding.');
        }
    }
}

$authorization = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
    || !hash_equals(TOKEN_HASH, hash('sha256', trim($matches[1])))) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    exit;
}

// The installer is copied to the project root and both supported web roots so it can run under
// whichever document-root setting is active.
$hasRootApplication = is_file(__DIR__.'/artisan') || is_file(__DIR__.'/bootstrap/app.php') || is_file(__DIR__.'/vendor/autoload.php');
$root = $hasRootApplication ? __DIR__ : dirname(__DIR__);
$archivePath = $root.'/'.ARCHIVE_NAME;
$chunkPattern = ARCHIVE_NAME.'.*.part';
$ok = false;
$detail = null;
$copied = 0;
$removed = 0;
$swept = 0;
$previousRelease = null;
$migrations = null;
$envUpdated = [];
$cmsSeeded = false;
$cmsCounts = null;
$cmsSeedMode = array_key_exists('cms_seed', $_GET);

try {
    $chunks = glob($root.'/'.$chunkPattern) ?: [];
    sort($chunks);
    if (count($chunks) !== CHUNK_COUNT) {
        throw new RuntimeException(sprintf('expected %d archive chunks, found %d', CHUNK_COUNT, count($chunks)));
    }
    $handle = fopen($archivePath, 'wb');
    if ($handle === false) {
        throw new RuntimeException('cannot create the archive file');
    }
    foreach ($chunks as $chunk) {
        $input = fopen($chunk, 'rb');
        if ($input === false) {
            fclose($handle);
            throw new RuntimeException('cannot read archive chunk '.basename($chunk));
        }
        stream_copy_to_stream($input, $handle);
        fclose($input);
    }
    fclose($handle);
    clearstatcache(true, $archivePath);
    if (filesize($archivePath) !== ARCHIVE_SIZE) {
        throw new RuntimeException('archive size mismatch after assembling chunks');
    }
    if (!hash_equals(ARCHIVE_SHA256, (string) hash_file('sha256', $archivePath))) {
        throw new RuntimeException('archive checksum mismatch after assembling chunks');
    }
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive is not available on this host');
    }
    $zip = new ZipArchive();
    $code = $zip->open($archivePath);
    if ($code !== true) {
        throw new RuntimeException('cannot open deployment archive (code '.$code.')');
    }
    // Refuse to touch an account home instead of an initialized Laravel application root.
    // public_html/ is a supported web root, not an account-home marker.
    foreach (['domains', '.bashrc', '.cagefs', '.trash', '.ftpquota'] as $marker) {
        if (file_exists($root.'/'.$marker)) {
            throw new RuntimeException('refusing to update a directory that looks like an account home ('.$marker.' present); HOSTINGER_FTP_DIR points at the wrong place');
        }
    }
    foreach (['artisan', 'vendor/autoload.php', 'bootstrap/app.php', '.env'] as $required) {
        if (!file_exists($root.'/'.$required)) {
            throw new RuntimeException('this web root has not been initialised by the platform ('.$required.' missing); run a replacement deployment first');
        }
    }
    foreach (['public', 'database'] as $requiredDir) {
        if (!is_dir($root.'/'.$requiredDir) || is_link($root.'/'.$requiredDir)) {
            throw new RuntimeException($requiredDir.' must be a real directory; refusing to update an ambiguous application layout');
        }
    }
    if (is_link($root.'/public_html')) {
        throw new RuntimeException('public_html/ is a symbolic link; refusing to update an ambiguous web-root layout');
    }
    $requiredEntries = ['artisan', 'vendor/autoload.php', 'bootstrap/app.php', '.htaccess', 'public/index.php', 'public/.htaccess', 'public/detect.php', 'public_html/index.php', 'public_html/.htaccess', 'public_html/detect.php'];
    $entries = [];
    for ($i = 0, $n = $zip->numFiles; $i < $n; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if ($name === '' || str_ends_with($name, '/') || str_contains($name, '..') || str_starts_with($name, '/')) {
            continue;
        }
        $entries[] = $name;
    }
    foreach ($requiredEntries as $required) {
        if (!in_array($required, $entries, true)) {
            throw new RuntimeException('the archive is not a complete Laravel application ('.$required.' missing)');
        }
    }

    // For the CMS-only database operation, verify the current live Laravel connection before
    // extracting any release files. A wrong .env/config-cache target must not change the app first.
    if ($cmsSeedMode) {
        if ((string) ($_GET['cms_seed'] ?? '') !== '1'
            || (string) ($_GET['expected_database'] ?? '') !== 'u546037169_bill') {
            throw new RuntimeException('CMS migration/seed refused: the confirmed database target is missing or unexpected.');
        }
        require_once $root.'/vendor/autoload.php';
        $preflightApp = require $root.'/bootstrap/app.php';
        $preflightApp->make(Kernel::class)->bootstrap();
        $preflightConnection = DB::connection();
        $preflightConfiguredDatabase = (string) $preflightConnection->getDatabaseName();
        $preflightActiveResult = $preflightConnection->selectOne('SELECT DATABASE() AS active_database');
        $preflightActiveDatabase = is_object($preflightActiveResult) ? (string) ($preflightActiveResult->active_database ?? '') : '';
        if (! hash_equals('u546037169_bill', $preflightConfiguredDatabase)
            || ! hash_equals('u546037169_bill', $preflightActiveDatabase)) {
            throw new RuntimeException('CMS migration/seed refused before release extraction: the live Laravel connection is not using the confirmed database.');
        }
        assertCmsMigrationState();
    }

    $install = array_values(array_filter($entries, static fn(string $name): bool => !isProtected($name)));
    // Overlay the release (protected paths are skipped; everything else is overwritten in place).
    if (!$zip->extractTo($root, $install)) {
        $zip->close();
        throw new RuntimeException('extracting the deployment archive failed');
    }
    $zip->close();
    $copied = count($install);
    foreach (['storage/app/public', 'storage/app/private', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
        if (!is_dir($root.'/'.$dir)) {
            @mkdir($root.'/'.$dir, 0755, true);
        }
    }
    ensurePublicStorageLinks($root);
    // Remove what an earlier release installed and this release no longer ships.
    $previous = json_decode((string) @file_get_contents($root.'/'.MANIFEST), true);
    if (is_array($previous) && isset($previous['files']) && is_array($previous['files'])) {
        $previousRelease = $previous['release'] ?? null;
        $stale = array_diff(array_map('strval', $previous['files']), $install);
        foreach ($stale as $relative) {
            if (isProtected($relative)) {
                continue;
            }
            $path = $root.'/'.$relative;
            if (is_file($path) && @unlink($path)) {
                $removed++;
                pruneEmptyDirs(dirname($path), $root);
            }
        }
    }
    $manifest = json_encode(['release' => '__RELEASE__', 'installed_at' => gmdate('c'), 'files' => array_values($install)], JSON_UNESCAPED_SLASHES);
    if ($manifest === false || @file_put_contents($root.'/'.MANIFEST, $manifest."\n") === false) {
        throw new RuntimeException('cannot write '.MANIFEST);
    }

    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if ($cmsSeedMode) {
        // This explicit one-shot mode is restricted to the database the user confirmed in phpMyAdmin.
        // It runs only the CMS migrations and its idempotent seeder; it never calls migrate:fresh.
        $expectedDatabase = 'u546037169_bill';
        $activeConnection = DB::connection();
        $activeConfiguredDatabase = (string) $activeConnection->getDatabaseName();
        $activeResult = $activeConnection->selectOne('SELECT DATABASE() AS active_database');
        $activeDatabase = is_object($activeResult) ? (string) ($activeResult->active_database ?? '') : '';
        if (! hash_equals($expectedDatabase, $activeConfiguredDatabase)
            || ! hash_equals($expectedDatabase, $activeDatabase)) {
            throw new RuntimeException('CMS migration/seed refused: the live Laravel connection changed away from the confirmed database.');
        }
        assertCmsMigrationState();

        $migrationOutputs = [];
        foreach ([
            'database/migrations/2026_12_10_000001_public_site_and_email_unsubscribe.php',
            'database/migrations/2026_12_10_000003_expand_public_cms_content.php',
            'database/migrations/2026_12_10_000004_add_seeded_pages_to_navigation.php',
            'database/migrations/2026_12_10_000005_expand_public_blog_batches.php',
            'database/migrations/2026_12_10_000006_optimize_public_cms_admin_lists.php',
        ] as $path) {
            if (! is_file($root.'/'.$path)) {
                throw new RuntimeException('CMS migration file is missing from the deployed release: '.$path);
            }
            $exit = Artisan::call('migrate', ['--path' => $path, '--force' => true]);
            $output = trim((string) Artisan::output());
            if ($exit !== 0) {
                throw new RuntimeException('CMS migration failed: '.mb_substr($output, -400));
            }
            $migrationOutputs[] = $output !== '' ? $output : $path.': up to date';
        }
        $migrations = implode("\n", $migrationOutputs);

        foreach ([
            'slug', 'title', 'nav_label', 'summary', 'content', 'image_url', 'seo_title',
            'seo_description', 'seo_keywords', 'seo_image_url', 'category', 'canonical_url',
            'is_blog_post', 'show_in_nav', 'published', 'published_at', 'editorial_reviewed', 'editorial_reviewed_by',
            'editorial_reviewed_at', 'sort_order', 'generation_sequence', 'created_at', 'updated_at',
        ] as $column) {
            if (! Schema::hasColumn('site_pages', $column)) {
                throw new RuntimeException('CMS schema is incomplete after migration (missing site_pages.'.$column.').');
            }
        }
        $exit = Artisan::call('db:seed', [
            '--class' => 'Database\\Seeders\\PublicContentSeeder',
            '--force' => true,
        ]);
        $seedOutput = trim((string) Artisan::output());
        if ($exit !== 0) {
            throw new RuntimeException('public content seeding failed: '.mb_substr($seedOutput, -400));
        }
        // Generated posts are intentionally public immediately; editorial_reviewed remains false until a person checks them.
        $cmsCounts = [
            'site_pages' => (int) DB::table('site_pages')->count(),
            'blog_posts' => (int) DB::table('site_pages')->where('is_blog_post', true)->count(),
            'draft_candidates' => (int) DB::table('site_pages')->where('is_blog_post', true)->where('published', false)->whereNotNull('generation_sequence')->count(),
            'published_unreviewed_generated' => (int) DB::table('site_pages')->where('is_blog_post', true)->where('published', true)->whereNotNull('generation_sequence')->where('editorial_reviewed', false)->count(),
            'public_pages' => (int) DB::table('site_pages')->where('is_blog_post', false)->count(),
        ];
        if ($cmsCounts['blog_posts'] < 10100 || $cmsCounts['public_pages'] < 14) {
            throw new RuntimeException('CMS seed completed without the expected minimum of 10,100 blog posts and 14 public pages.');
        }
        $cmsSeeded = true;
    } else {
        $exit = Artisan::call('migrate', ['--force' => true]);
        $migrations = trim((string) Artisan::output());
        if ($exit !== 0) {
            throw new RuntimeException('migration failed: '.mb_substr($migrations, -400));
        }
    }

    // The CMS-only operation must leave the live .env byte-for-byte unchanged, even if
    // deployment secrets are configured for the general incremental-update workflow.
    $envUpdated = $cmsSeedMode ? [] : applyEnvPatch($root);
    if ($envUpdated !== []) {
        Artisan::call('config:clear');
    }
    Artisan::call('view:clear');
    Artisan::call('event:clear');
    $ok = true;
} catch (Throwable $e) {
    $detail = get_class($e).': '.$e->getMessage();
    error_log('RemitOva incremental deployment failed: '.$detail);
} finally {
    foreach (glob($root.'/'.$chunkPattern) ?: [] as $chunk) {
        @unlink($chunk);
    }
    @unlink($archivePath);
    // Leftovers of interrupted earlier runs: payload chunks/archives that were uploaded but never
    // assembled (unreachable through the web server, but still litter) and the installer under
    // its pre-.htaccess-fix name (the web server only lets deploy-once.php execute at the root).
    foreach (array_merge(glob($root.'/payload-*.zip.*.part') ?: [], glob($root.'/payload-*.zip') ?: [], glob($root.'/deploy-update.php') ?: []) as $leftover) {
        if (@unlink($leftover)) {
            $swept++;
        }
    }
    foreach ([$root.'/deploy-once.php', $root.'/public/deploy-once.php', $root.'/public_html/deploy-once.php', __FILE__] as $installer) {
        @unlink($installer);
    }
}

http_response_code($ok ? 200 : 500);
echo json_encode($ok
    ? ['status' => 'updated', 'env_keys_updated' => $envUpdated, 'files_installed' => $copied, 'files_removed' => $removed, 'leftovers_swept' => $swept, 'previous_release' => $previousRelease, 'release' => '__RELEASE__', 'migrations' => $migrations, 'cms_seeded' => $cmsSeeded, 'cms_counts' => $cmsCounts]
    : ['status' => 'failed', 'detail' => $detail]);
