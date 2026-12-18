#!/usr/bin/env bash
# ==============================================================================
# Remitova — Hostinger Subsequent Deployment Script
#
# Run this after uploading / pulling new code on Hostinger SSH or Git Deploy.
# - First time (no storage/installed.lock): visit https://yourdomain.com/install
# - Subsequent deploys (already installed): NEVER asks for DB details again;
#   automatically migrates new tables & seeds missing core data idempotently!
# ==============================================================================
set -euo pipefail

PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"

echo "==> Installing production PHP dependencies..."
$COMPOSER_BIN install --no-dev --prefer-dist --no-interaction --optimize-autoloader

echo "==> Ensuring storage, upload & cache directories exist..."
mkdir -p \
    storage/app/public \
    storage/app/private/imports \
    storage/framework/{cache/data,sessions,views} \
    storage/logs \
    bootstrap/cache \
    public/uploads/{listings,avatars,videos,gateways}
chmod -R 775 storage bootstrap/cache
chmod 750 storage/logs storage/app/private storage/app/private/imports || true
chmod -R 755 public/uploads || true

if [ ! -f .env ] && [ -f .env.example ]; then
    echo "==> Creating initial .env from .env.example..."
    cp .env.example .env
fi

if [ -f .env ]; then
    echo "==> Hardening .env file permissions (chmod 600 — owner read/write only)..."
    chmod 600 .env || true
    if grep -qE "^APP_DEBUG\s*=\s*true" .env 2>/dev/null && grep -qE "^APP_ENV\s*=\s*production" .env 2>/dev/null; then
        echo "WARNING: APP_DEBUG=true detected in production .env! Consider setting APP_DEBUG=false."
    fi
fi

# Harden .htaccess files (read-only for group, unreadable/unwritable for others where supported)
for ht in .htaccess public/.htaccess public/uploads/.htaccess storage/.htaccess storage/app/public/.htaccess storage/app/private/.htaccess storage/logs/.htaccess bootstrap/cache/.htaccess; do
    [ -f "$ht" ] && chmod 644 "$ht" || true
done

if [ -f .env ] && grep -qE "^APP_KEY=\s*$" .env; then
    echo "==> Generating initial APP_KEY..."
    $PHP_BIN artisan key:generate --force
fi

# Recreate public/storage symlink cleanly if missing or dangling (zero-symlink route fallback also active)
if [ -L public/storage ] && [ ! -e public/storage ]; then
    rm -f public/storage
fi
if [ ! -e public/storage ]; then
    $PHP_BIN artisan storage:link || true
fi

if [ -f storage/installed.lock ] || grep -q "^APP_INSTALLED=true" .env 2>/dev/null; then
    echo "==> Existing installation detected (skipping DB setup wizard)."
    echo "==> Running automatic pending migrations & idempotent core seeders..."
    $PHP_BIN artisan app:auto-upgrade --force-seed

    if [ -f modules/isp-platform/.env ]; then
        echo "==> Updating the mounted ISP module (shared database, isp_ table prefix)..."
        if ! grep -qE '^DB_TABLE_PREFIX="?isp_"?$' modules/isp-platform/.env; then
            echo "ERROR: modules/isp-platform/.env must set DB_TABLE_PREFIX=isp_ to protect Remitova tables."
            exit 1
        fi
        $COMPOSER_BIN install --working-dir=modules/isp-platform --no-dev --prefer-dist --no-interaction --optimize-autoloader
        chmod 600 modules/isp-platform/.env || true
        (
            cd modules/isp-platform
            if grep -qE '^APP_KEY=[[:space:]]*$' .env; then
                $PHP_BIN artisan key:generate --force
            fi
        )
        MAIN_APP_KEY="$(sed -n 's/^APP_KEY=//p' .env | head -n 1 | tr -d '"')"
        ISP_APP_KEY="$(sed -n 's/^APP_KEY=//p' modules/isp-platform/.env | head -n 1 | tr -d '"')"
        if [ -z "$ISP_APP_KEY" ] || [ "$MAIN_APP_KEY" = "$ISP_APP_KEY" ]; then
            echo "ERROR: ISP APP_KEY must be set and distinct from the main Remitova APP_KEY."
            exit 1
        fi
        (
            cd modules/isp-platform
            $PHP_BIN artisan migrate --force
            $PHP_BIN artisan db:seed --class='Database\Seeders\PlatformResellerSeeder' --force
        )
        mkdir -p public/isp/assets
        cp -a modules/isp-platform/public/assets/. public/isp/assets/
    else
        echo "WARNING: ISP module environment is not configured; its migrations, central workspace, and mounted assets were not deployed."
        echo "         Configure modules/isp-platform/.env with the main database credentials and DB_TABLE_PREFIX=isp_, then rerun this script."
    fi

    echo "==> Refreshing Laravel caches..."
    $PHP_BIN artisan optimize:clear
    $PHP_BIN artisan config:cache
    $PHP_BIN artisan route:cache
    $PHP_BIN artisan view:cache
    echo "==> Deployment complete! Live site updated without re-entering DB credentials."
else
    echo "==> First-time install detected."
    echo "==> Open https://YOUR-DOMAIN/install in your browser to complete installation."
fi
