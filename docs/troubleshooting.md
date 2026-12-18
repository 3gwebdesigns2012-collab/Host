# Troubleshooting Guide

## 1. HTTP 419 Page Expired (CSRF Token Mismatch)
- Verify `APP_URL`, `SESSION_DOMAIN`, and `SESSION_SECURE_COOKIE` in `.env` match the served HTTPS domain.
- For multi-tenant custom domains, leave `SESSION_DOMAIN` empty (`null`) so cookies scope automatically to the active tenant host.
- Confirm every `POST`/`PUT`/`PATCH`/`DELETE` Blade form includes `@csrf`.
- Clear stale compiled views: `php artisan view:clear && php artisan config:clear`.

## 2. Config Changes Ignored in Production
- Laravel ignores `.env` edits while `bootstrap/cache/config.php` exists. Run:
  ```bash
  php artisan optimize:clear && php artisan optimize
  ```
- Remember: `app/` code must read `config(...)`, never `env(...)` directly.

## 3. Secondary Tenant Shows Wrong Branding or Unknown Domain Page
- Verify the domain exists in `tenants.primary_domain` or `tenant_domains` with `status = 'active'`.
- Clear the 1-hour tenant domain map cache via Admin → System Tools → Clear Caches (or `TenantManager::clearDomainCache()`).
- Confirm DNS `A` / `CNAME` records point to the Hostinger / Nginx server IP and SSL certificate covers the hostname.

## 4. Webhook Returns HTTP 401
- Check `webhook_secret` stored on the tenant gateway (`tenant_payment_gateways.webhook_secret`) matches the provider dashboard signing key.
- Ensure the provider sends one of the supported headers (`X-Webhook-Signature`, `X-Paystack-Signature`, `X-IntaSend-Signature`, `X-Signature`) computed over the **raw** request body (`HMAC-SHA256` or `HMAC-SHA512`).
- Check `storage/logs/laravel.log` for `Rejected tenant webhook with invalid signature`.

## 5. FX Currency Sync or Messaging Provider Returns "Blocked unsafe outbound URL"
- `App\Support\SsrfGuard` strictly requires **public `https://` URLs** and blocks `http://`, `localhost`, private RFC1918 IPs (`10.x`, `172.16-31.x`, `192.168.x`), loopback (`127.0.0.1`, `::1`), and cloud metadata IPs (`169.254.169.254`).
- Update the endpoint in Admin → API Keys Vault or Messaging Providers to a valid public `https://` URL.

## 6. Post-Deploy Migration / Seeder Errors on Hostinger
- Remember FTPS syncs **files only** — always run over SSH after merging to `main`:
  ```bash
  php artisan migrate --force
  SEED_PROFILE=quick php artisan db:seed --class=<NewSeeder> --force
  php artisan optimize:clear && php artisan optimize
  ```
- Inspect environment health via `public/detect.php` if the host reports PHP version or extension issues (restrict or remove public access after confirming production readiness if policy requires).

## 7. Video Upload / FFmpeg Processing Falls Back to Original
- Verify `ffmpeg` binary is installed and executable (`which ffmpeg`). When unavailable on shared hosting, `VideoProcessingService` safely keeps the validated uploaded MP4 without failing the request.
- Enforce the configured size and duration limits for service-referral videos in `php.ini` (`upload_max_filesize` and `post_max_size`) and verify matching application-level validation.
