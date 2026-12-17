# Universal Deployment Guide — NetFlow ISP

RemitOva is a Laravel 12 application for PHP 8.3+. Keep the Laravel project root private and serve either its conventional `public/` directory or the shared-hosting `public_html/` directory. The Hostinger FTPS workflow has a preserve-and-clean install mode for repairing an existing app without replacing its database, plus an incremental updater. Its legacy `confirm_replace=YES` mode is disabled to prevent a production database reset.

---

## 0. Hostinger FTPS workflow (no terminal)

> The project can serve from `<application-root>/public` or `<application-root>/public_html`; see [README-HOSTINGER.md](README-HOSTINGER.md). The workflow installs the private Laravel project root plus both web-root payloads. Preserve modes require hPanel's document root to be exactly one of those app-root children; the workflow cannot change it.

Dispatch `.github/workflows/deploy-hostinger.yml` from **Actions → Deploy Laravel to Hostinger → Run workflow** on the branch to deploy:

- **`clean_preserve=YES`** — clean reinstall only after confirming the FTP target is the existing private Laravel application root and hPanel already points to that root's `public/` or `public_html/` directory. Requires the existing `.env`, stages and validates the new release before removing old application files, preserves `.env`, `storage/`, upload directories, `.well-known/`, and local SQLite DB files, then runs pending migrations only. It never runs `migrate:fresh` or seeders. FTPS preflight verifies the target and checks for `.env` without reading/logging its contents; the installer refuses account-home paths and symlinked `public/`, `public_html/`, or `database/` directories.
- **`incremental=YES`** — overlay a canonical release, keeping `.env`, `storage/`, and database files. It removes only stale files listed in the prior release manifest, then runs pending migrations and clears compiled views/events.
- **`confirm_replace=YES`** — disabled and fails closed. The legacy installer replaces `.env` and runs `migrate:fresh` plus seeders, so production database reset is not permitted by this workflow.
- **`bootstrap_admin=YES`** — create/reset the platform administrator without replacing the application or database. Prefer the configured secrets; dispatch inputs are visible on the run page.

The `ftp_dir` input / `HOSTINGER_FTP_DIR` variable is relative to the FTP account's starting directory and must point to the private Laravel application root (the directory containing `.env`) for preserve modes; there is deliberately no guessed default. `./` is correct only when the FTP account starts there. Preserve modes also require `confirmed_document_root` to match the absolute `<application-root>/public` or `<application-root>/public_html` path already shown in hPanel; this is an explicit human confirmation, not a change the workflow can make. For `public_html`, that real directory must be nested inside the selected app root. `site_url` overrides `SITE_URL` for the post-deploy homepage and health checks, so the workflow can target another domain. The runner installs Composer dependencies, builds a chunked SHA-256-verified archive, uses strict FTPS with per-file retry/size checks, and uploads a short-lived bearer-token installer. On a successful deployment it verifies the homepage returns HTTP 200 and `/api/health` reports `status: ok` and `database: ok`.

Required repository **Settings → Secrets and variables → Actions** entries:

| Name | Kind | Example | Purpose |
| --- | --- | --- | --- |
| `HOSTINGER_FTP_SERVER` | secret preferred; variable supported | `srv1234.hstgr.io` | Bare FTP host from hPanel → Websites → FTP accounts. **Not an IP or the website domain**: Hostinger's FTP endpoint presents a `*.hstgr.io` certificate. The canonical secret takes precedence over older variables. |
| `HOSTINGER_FTP_USERNAME` | secret preferred; variable supported | `u123456789` | FTP user |
| `HOSTINGER_FTP_PASSWORD` | secret | — | FTP password |
| `HOSTINGER_FTP_PORT` | secret preferred; variable supported | `21` | Explicit FTPS port; canonical secret takes precedence over older variables |
| `HOSTINGER_FTP_DIR` | variable (optional) | `./` (when FTP starts in the private application root) | FTP-relative Laravel application-root path for preserve modes; overridden by the optional `ftp_dir` workflow input |
| `SITE_URL` | variable | `https://example.co.ke` | Public origin used for homepage and Laravel/database health verification |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` | variables | `localhost`, `3306`, `u123456789_netbill`, `u123456789_user` | Not required by preserve modes; existing database settings remain in `.env` |
| `DB_PASSWORD` | secret | — | Not required by preserve modes; existing database settings remain in `.env` |
| `APP_KEY` | variable (optional) | `base64:…` | Preserve modes keep the existing key in `.env` unchanged |
| `BOOTSTRAP_ADMIN_EMAIL`, `BOOTSTRAP_ADMIN_PASSWORD` | secrets (optional) | — | Platform admin (12+ character password), used only by `bootstrap_admin`; this mode does not seed or reset the application database |

The host must run **PHP 8.3+** (hPanel → PHP configuration). The shared-host reconciliation cron described in README.md step 6 uses `CRON_TOKEN` from the application-root `.env`; `clean_preserve` keeps the existing `.env` (and its current cron token) unchanged.

---

## 1. cPanel / Hostinger shared hosting

Use PHP 8.3+ and set the domain document root to `<application-root>/public` or `<application-root>/public_html`, not the Laravel project root. The current app is Laravel; the legacy `/installer/migrate.php` browser installer is not the deployment path. The GitHub `clean_preserve` and `incremental` workflow modes support both web-root layouts; `confirm_replace` is disabled and fails closed to prevent a database reset.

Keep the Laravel app, `.env`, `vendor/`, `storage/`, and `bootstrap/` in the private application root. The selected `public/` or `public_html/` directory must contain `index.php`, `.htaccess`, `detect.php`, and `assets/`; each front controller loads the app from its parent and sets Laravel's public path for that web root. Do not copy private files into the web root. Run `php artisan storage:link` to create links for public uploads. See [README-HOSTINGER.md](README-HOSTINGER.md) for the exact layout and 403 checks.

Create a MySQL database/user, configure `.env`, install Composer dependencies for PHP 8.3, then run `php artisan migrate --force` from the private app root. Only seed a newly created database when the initial administrator/bootstrap data is intentionally required. In cPanel **Cron Jobs**, schedule `php artisan platform:cron` from that app root every minute (see `docs/OPERATIONS.md` for the supported scheduler setup).

---

## 2. Linux VPS (Ubuntu / Debian LAMP/LEMP)
1. Clone the repository into `/var/www/netflow`.
2. Configure your Nginx or Apache virtual host pointing document root to `/var/www/netflow/public` (or root with `.htaccess`).
3. Run the CLI installer:
   ```bash
   php installer/migrate_cli.php
   ```
4. Set permissions:
   ```bash
   chown -R www-data:www-data /var/www/netflow/logs /var/www/netflow/uploads
   ```
5. Add the cron jobs to `crontab -e -u www-data`:
   ```bash
   * * * * * php /var/www/netflow/cron/expire_subscriptions.php >/dev/null 2>&1
   ```

---

## 3. Netlify & Static Fallback
- For static previews and CDN hosting, Netlify automatically deploys from `public/` using `netlify.toml`.
- For full PHP execution, run locally or on any PHP 8.1+ host using:
  ```bash
  php -S 0.0.0.0:8889 -t public
  ```

---

## 4. Railway / Render / Docker
Create a standard PHP 8.1+ environment or Dockerfile using `php:8.1-apache`:
```dockerfile
FROM php:8.1-apache
RUN docker-php-ext-install pdo pdo_mysql
COPY . /var/www/html/
RUN a2enmod rewrite headers
EXPOSE 80
```
Run `php installer/migrate_cli.php` on container startup.
