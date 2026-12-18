# RemitOva ISP service integration

The ISP workspace is a separate Laravel application mounted at `/isp`. The root RemitOva app owns main-site identity and payment confirmation; this ISP app owns ISP users, resellers, hotspot packages, billing records, sessions, routers and RADIUS operation. Their databases may be separate. Never rely on shared SQL tables or a shared SQLite file for cross-application features.

## Internal service API

The root app calls the signed internal endpoints registered in `routes/api.php` under `/api/internal/remitova/v1`. `VerifyRemitovaServiceRequest` verifies a five-minute timestamp and HMAC-SHA256 bound to method, local API path, idempotency key and raw body. It rejects invalid signatures and payloads above 64 KiB. The endpoints are not authenticated by browser sessions or Sanctum tokens.

Configure private environments:

- ISP app: `REMITOVA_ISP_SHARED_SECRET` and its independent `APP_KEY`, DB credentials and prefix.
- Main RemitOva app: `REMITOVA_ISP_SHARED_SECRET` (same random value) and `REMITOVA_ISP_BASE_URL=https://<host>/isp`.
- Keep both values out of source control, require HTTPS outside local/test environments, and rotate the shared secret on both sides together.

`GET /api/internal/remitova/v1/health` reports whether the ISP schema is ready. Catalog, portal-summary, catalog writes, SSO tickets, reseller plan fulfillment, hotspot checkout intent, bundle fulfillment and active-access checks are handled on this app's own database. Main-site transaction fulfillment uses a stable transaction idempotency key. ISP gateway callbacks continue to use the ISP application's own verified callback machinery.

## Schema and deploy

1. Install Composer dependencies from this directory and prepare a private ISP `.env` with its own DB. `DB_TABLE_PREFIX=isp_` is recommended to isolate this app's table names even when a dedicated database is used.
2. Run this app's `php artisan migrate --force` from `modules/isp-platform`, then run its `DatabaseSeeder` to create the central `remitova-isp` reseller and baseline data.
3. Deploy the root RemitOva app and run its migrations separately. Do not run either app's migrations from the other app's bootstrap.
4. Set and verify the matching service secret and main-app base URL; call the signed health check before enabling the ISP storefront.
5. Keep `modules/isp-platform/.env`, `vendor/`, logs, runtime storage, generated caches and any local database outside public snapshots. Keep the module app key different from the main app key.

The old main-app `isp_main_*` tables and same-database instructions were compatibility-era groundwork. They are no longer the authoritative store for SSO, catalog data or ISP fulfillment under the service boundary. Do not remove historical tables without a separate data-retention and rollback plan.
