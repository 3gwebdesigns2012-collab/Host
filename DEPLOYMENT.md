# Remitova deployment guide

## Requirements

- PHP 8.3+ and Composer
- MySQL 8 / MariaDB 10.6+
- `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`, `tokenizer`, `xml`, `ctype`, `json`, and `bcmath` PHP extensions
- A domain you control, with DNS and HTTPS configured before accepting customers

This is a Laravel/Blade application. There is no Node.js, npm, or frontend build step.

## Initial deployment

1. Create an empty MySQL/MariaDB database and a database user with permissions limited to that database.
2. Copy `.env.example` to `.env`. Set a strong `APP_KEY` using `php artisan key:generate`, database credentials, `APP_URL`, and `REMITOVA_PRIMARY_DOMAIN`. The checked-in domain values are proposed placeholders only.
3. Install Composer packages with `composer install --no-dev --optimize-autoloader` and ensure `storage/` and `bootstrap/cache/` are writable by PHP.
4. Point the web document root to `public/` where possible. If the hosting plan requires the repository root, review the bundled `.htaccess` before publishing.
5. Visit `/install` and use the existing Laravel installer to migrate, seed, and create the initial administrator. Alternatively, use CLI migrations/seeders and provision an administrator with a strong `SUPPORT_ADMIN_PASSWORD` environment secret.
6. Review the regional tenant domains. DNS and SSL verification intentionally remain pending until you verify ownership and configure them.
7. Configure SMTP, backups, logging, rate limits and operational monitoring. Keep provider credentials out of Git and browser-side JavaScript.

## Data and provider safety

- `php artisan db:seed --force` seeds the Remitova business catalog, regional profiles, navigation and disabled provider records. Legacy automotive demo-data seeders are not included in the active seed profile.
- The catalog seeder generates up to 10,000 indicative service entries. Review and replace these entries with approved commercial offerings and prices before public sale.
- Payment, registrar, server provisioning, SEO/SMM and AI integrations are disabled until separately configured and tested. No live payment or provisioning flow is currently claimed by this application.
- Test migrations and seeders against a disposable database before upgrading any installation that contains production data.

## Updates and rollback

Back up the database and `storage/` before deployment. Deploy code to the existing branch/release process, run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, and verify core pages and logs. Avoid automatically running the full seeder over manually curated catalog data; use a reviewed, repeatable seed plan for production.

### ISP module deployment

The ISP app is mounted at `/isp` and uses the same physical database with `DB_TABLE_PREFIX=isp_`. Configure `modules/isp-platform/.env` from its example with the root database credentials, a distinct `APP_KEY`, the main HTTPS host plus `/isp` as `APP_URL` and `ASSET_URL`, and a session cookie scoped to `/isp`. The subsequent-deploy script installs its Composer dependencies, applies module migrations, idempotently seeds the central Remitova ISP reseller, and refreshes the public mount assets when this environment file exists. The root migration adds the main-site SSO ticket/link tables. Do not point the nested app at a separate database or run it with an empty table prefix.
