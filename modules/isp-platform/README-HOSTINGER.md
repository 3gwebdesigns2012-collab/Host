# Shared hosting — Laravel `public/` or `public_html/` web root

This release supports both Laravel's conventional `public/` directory and the standard shared-hosting `public_html/` directory as the domain document root. **Preferred layout:** keep the Laravel application root private, one level above the configured web root, so `.env`, `vendor/`, `storage/`, and source files are not in the served directory. Both front controllers load the parent application and set Laravel's `public_path()` to the directory actually serving the request.

## Expected directory layout

```text
/home/<account>/apps/example-app/           # private Laravel application root
├── .env
├── artisan
├── app/
├── bootstrap/
├── config/
├── database/
├── routes/
├── storage/
├── vendor/
├── public/                                  # optional/conventional web root
│   ├── .htaccess
│   ├── index.php
│   ├── detect.php
│   └── assets/
└── public_html/                             # standard shared-hosting web root (supported)
    ├── .htaccess
    ├── index.php
    ├── detect.php
    └── assets/
```

For the `public_html/` layout, set the domain's document root to the exact `<application-root>/public_html` path shown in hPanel/cPanel. The `public_html/index.php` front controller loads the Laravel application from its parent and makes Laravel's filesystem helpers use `public_html/`. Do not point the domain at an empty directory, and do not leave `.env` in the served `public_html/` directory. If the host only permits installing the full project inside `public_html`, its protective `.htaccess` is a fallback—not as safe as keeping the private application root outside the web root.

## Manual setup

1. Put the Laravel project root outside the served directory where the host permits it. Install Composer dependencies for PHP 8.3+ there, and configure `.env` with the target domain, production settings, and database credentials. Never commit or expose `.env`.
2. Upload the repository's `public_html/` tree as the domain's web-root contents, or point hPanel/cPanel at the project root's existing `public_html/` directory. Alternatively, use `public/` as the document root; both entrypoints are supported.
3. Confirm the selected web root contains `.htaccess`, `index.php`, `detect.php`, and the complete `assets/` tree. It must be alongside the private application root, whose `vendor/autoload.php` and `bootstrap/app.php` the front controller loads.
4. Select PHP 8.3 or newer. Allow PHP to write to the private app's `storage/` and `bootstrap/cache/` directories. Run `php artisan storage:link` from the app root; this release configures links for both `public/` and `public_html/`. If the host disables symlinks, public-disk uploads need a host-specific alternative.
5. Back up the database before any schema change. Run pending migrations from the app root with `php artisan migrate --force`; do not run a fresh install or seed against an existing database unless that is explicitly intended.
6. Configure the one-minute scheduler from the app root (see [`docs/OPERATIONS.md`](docs/OPERATIONS.md)). The public helper is `https://<your-domain>/detect.php?cron=1`; send `CRON_TOKEN` as a Bearer header, not a query parameter.

## Automated Hostinger preserve deployment

The `clean_preserve=YES` and `incremental=YES` modes in `.github/workflows/deploy-hostinger.yml` target the private Laravel application root (the directory containing the existing `.env`). Before using either mode, verify the FTP-relative app-root path and confirm hPanel already points to exactly `<application-root>/public` **or** `<application-root>/public_html`; the workflow cannot change hPanel's setting. It refuses to continue if the selected `public_html/` web-root directory is missing or ambiguous. The release includes both web-root payloads, creates the two public-storage links when possible, preserves `.env`, storage/uploads, `.well-known`, and local SQLite files, and runs pending migrations only—never `migrate:fresh` or seeders. These preserve modes require an existing application and `.env`; they are not a fresh-install workflow.

## 403 checklist

For a 403 on `/`, `/login`, or `/api/health`:

1. Verify the active document root in hPanel/cPanel. It should be the app root's `public/` **or** `public_html/` directory—not an unrelated parent, nested duplicate, or empty folder.
2. In the active web root, verify `.htaccess` and `index.php` sit together and `assets/` is alongside them. Avoid an extra unaccounted directory level.
3. Verify the private parent still contains `vendor/autoload.php` and `bootstrap/app.php`; keep private `storage/` and `bootstrap/cache/` writable by PHP. For public uploads, verify the `storage/` path in the active web root is a symlink to the app's `storage/app/public`.
4. Check the host is using PHP 8.3+ and that files/directories are readable (commonly files `0644`, directories `0755`).
5. Check the host error log for a specific `.htaccess`, PHP, or access-control error. Do not remove private-file protections to work around a 403.

Direct requests for private files such as `.env`, `/vendor/`, or application source must not be served. The active `index.php` routes application requests through Laravel; the bundled `.htaccess` allows static assets, blocks unapproved PHP scripts, and protects private paths.
