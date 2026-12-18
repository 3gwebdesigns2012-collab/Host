# Legacy custom-PHP to Laravel migration map

This document records the legacy implementation still present in the repository and prevents a Laravel cutover from implying feature parity before each capability has been ported and tested. The legacy PHP controllers and templates are retained under `app/controllers/` and `app/views/`, but are unrouted. Laravel supports `public/index.php` and `public_html/index.php` as alternate web-root front controllers; both load the parent application and set the active public path. The legacy destructive FTP mode is disabled.

## Laravel capabilities already implemented

| Legacy capability | Laravel destination | Notes |
|---|---|---|
| Registration, login, OTP, password reset, MFA | `RegistrationController`, `PasswordResetController`, `TwoFactorController` | API-backed Laravel auth replaces the old PHP session controller. |
| Reseller dashboard, client onboarding, packages, vouchers | `ResellerController`, `VoucherController`, Laravel dashboard | Tenant and membership authorization are applied; the Laravel schema uses new tables. |
| Router/sales point inventory and heartbeat | `NetworkController` | HMAC/timestamp/replay checks are stricter than the legacy optional-signature router endpoints. |
| Payment checkout and callbacks | `PublicCheckoutController`, `CheckoutController`, `MpesaController`, `SnapCashPayController`, `WebhookController` | Provider sandbox and live callback validation still need external proof. |
| SMS, reports, billing, support, privacy | Laravel API controllers and customer/reseller screens | The integration and behavior use Laravel schema and are not drop-in compatible with old PHP tables. |
| Public marketing and client account pages | Laravel Blade views | The current homepage includes broadband and hotspot service areas; customer dashboard and billing pages use client-session APIs. |

## Legacy screen aliases

`routes/web.php` keeps old marketing, reseller, and administrator URL paths working by redirecting them to the Laravel homepage, dashboard, or administrator console. `/privacy` and `/terms` now have Laravel views. These aliases preserve navigability, not every old page-specific workflow or layout.

## Still requiring a feature port before retiring legacy files

- Portal theme catalog, reseller theme selection/custom branding, and admin theme management; legacy CSS assets are still retained under `public/assets/css/themes/`.
- Legacy gateway management for all providers and migration of saved provider credentials/configuration.
- Legacy reseller-specific settings/profile workflows, richer package fields (data caps/device limits/featured ordering), and any workflows not represented by the current Laravel API.
- Legacy admin fraud views, theme administration, user administration, and full audit/report parity beyond the current Laravel admin APIs.
- Router sync/connect/disconnect API compatibility. Do not expose the old optional-HMAC endpoints as-is; migrate callers to the timestamped, replay-protected Laravel heartbeat/access model and independently test router enforcement.
- Schema/data migration from old tables (`resellers`, `packages`, `payments`, `routers`, `hotspot_sessions`, portal theme/settings tables, and user accounts) to Laravel tables (`resellers`, `internet_packages`, `billing_payments`, `isp_routers`, `client_sessions`, `users`, etc.). Identical names do not imply identical columns or safe in-place compatibility.

## Production cutover requirement

Keep legacy sources and assets until a reviewed import maps each live record, preserves account identifiers/payment history, reconciles provider credentials safely, and has a tested backup/restore and rollback path. A successful Laravel CI run validates a clean Laravel database; it does **not** validate migration of the live legacy database or authorize replacing the running site.
