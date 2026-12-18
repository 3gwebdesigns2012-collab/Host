# RemitOva ISP integration — service boundary and current delivery

**Decision:** RemitOva and the ISP platform remain separately deployable Laravel applications with independent databases. Main-site routes must not query the ISP application's tables. The ISP side owns its users, reseller memberships, internet packages, payments, sessions, router/RADIUS data and local SSO state. RemitOva owns the customer's main identity, payment transaction and payment confirmation.

## Source and code boundary

- Upstream repository inspected at `5a86d0099dc964e655b2c3469b9e963b190779ae`: `https://github.com/muthomingugi/netflow-isp-platform`.
- This repository contains the separately bootstrapped ISP app under `modules/isp-platform`; it has its own Composer project, Laravel bootstrap, routes, migrations, prefix-aware database access and public mount at `/isp`.
- The ISP app may use its own database. Its existing `DB_TABLE_PREFIX=isp_` can be retained whether the ISP DB is separate or shared; it namespaces the ISP app's internal tables. Sharing a database is no longer required for the service boundary.
- Main-app compatibility/bridge tables from earlier releases are retained in the main app. They are not authoritative for new remote fulfillment and must not be used as evidence that the two apps share data.

## Implemented internal API

The ISP app exposes a narrow internal API at `/api/internal/remitova/v1/*`. The main application calls it through `App\Services\Remitova\RemitovaIspClient`.

- Requests use HTTPS in non-local environments, bounded 3-second connect / 8-second total timeouts, a timestamp, and HMAC-SHA256 over the exact method, path, idempotency key and raw request body. ISP rejects missing/invalid signatures, requests older than five minutes, malformed signatures and bodies larger than 64 KiB. Do not log request bodies or the shared secret.
- Set `REMITOVA_ISP_BASE_URL` in the main app to the ISP URL including the mount path (for example, `https://example.co.ke/isp`), and set the **same high-entropy random** `REMITOVA_ISP_SHARED_SECRET` in both apps. The module consumes the same secret from its private environment. Production secrets must not be checked into Git.
- `GET /health` reports required ISP schema readiness without returning credentials.
- `GET /catalog` returns bounded reseller-plan and central hotspot-package catalogue data. Admin plan/package creates and updates go through signed endpoints, and the ISP app records an audit event with the main admin identity snapshot.
- `POST /portal-summary` returns public plans/packages and, for a verified main identity, tenant-scoped reseller subscription and the main account's active central hotspot sessions.
- `POST /sso-tickets` validates administrator or verified reseller eligibility in the ISP database. It issues an opaque, 90-second, one-use ticket. Only a SHA-256 ticket hash is used for consumption; an encrypted copy is retained temporarily to make an identical signed retry idempotent, cleared on consumption, and nulled after expiry by an hourly cleanup. Consumption rechecks module-side membership and role. The ISP app no longer reads the RemitOva `users` table; signed identity snapshots are stored with the ticket.
- `POST /reseller-plan-fulfillments` is called only after RemitOva has locked and re-read a currently successful payment. The ISP side checks the selected plan's current code/price/currency, provisions or resolves the ISP identity and reseller owner membership, activates the subscription, records an ISP invoice and immutable main-transaction mapping. The transaction ID is a stable idempotency key. Remote failures can be queued for retry; retry never changes the main payment state.
- `POST /customer-checkout-intents` validates the central package in the ISP database and creates/resolves a linked ISP client without granting access. RemitOva then starts payment only through an administrator-enabled gateway.
- `POST /customer-bundle-fulfillments` mirrors only a locked, confirmed RemitOva payment into an idempotent ISP payment/session record. It stores a hash of the device token, not the raw token. `POST /customer-bundle-access` checks that the corresponding payment/session is still active and unexpired before RemitOva reveals the encrypted credential to its authenticated owner.

This is an internal integration API, not a public ISP API. It has no browser login, does not accept gateway callback claims directly, and does not replace the ISP app's reseller storefront or its own payment callbacks.

## Safe deployment sequence

1. Back up both databases and deploy code to a staging environment first. Install Composer dependencies for each Laravel app separately.
2. Configure a private database for the ISP app (or a separately permissioned ISP schema), `DB_TABLE_PREFIX=isp_`, a distinct ISP `APP_KEY`, and the service secret. Do not point one app's SQLite file or production DB credentials at the other app.
3. Run the root RemitOva migrations from the repository root and the ISP migrations from `modules/isp-platform` using their own app bootstraps. Seed the ISP `remitova-isp` central workspace and plans in the ISP app as needed.
4. Set the same generated service secret in both private environments. Configure the root `REMITOVA_ISP_BASE_URL` to the mounted HTTPS origin and verify the signed `/health` call before enabling ISP checkout links.
5. Configure payment methods in RemitOva, verify callback signatures and settlement behavior in each gateway sandbox, and then run the purchase/SSO flow in a staging environment.
6. Ensure the root queue worker is running for retryable ISP fulfillment. On a synchronous queue, transient ISP outages are logged and access can retry fulfillment when an owner requests the paid bundle; reseller-plan fulfillment requires the payment flow to be retried or an operator reconciliation.
7. Monitor audit records, queue failures and ISP health. Never mark an invoice paid or provision access from a browser redirect.

## Test coverage and limitations

- Main-app feature tests cover HMAC generation, signed SSO handoff, customer access ownership, stale payment rejection and the signed plan-fulfillment request. ISP-app feature tests cover invalid signatures, a signed admin SSO ticket, and idempotent SSO-ticket retries.
- Runtime configuration: `RemitovaIspClient` resolves its base URL from admin-saved settings (`isp.base_url`, group `integration`) → `REMITOVA_ISP_BASE_URL` → the same-host `/isp` mount, and its shared secret from the encrypted `isp.shared_secret` setting → `REMITOVA_ISP_SHARED_SECRET`. The ISP control centre page (`/admin/remitova/isp`) shows a **Connect the ISP platform** form when the service is unreachable, so a fresh install links itself without editing `.env`; the secret must match the ISP app's `.env` exactly.
- PHP and Composer are unavailable in this workspace, so neither app's migration nor PHPUnit suite has been executed here. Run both suites in PHP-enabled CI before production rollout.
- No real ISP server, database separation, gateway sandbox, payment-to-router/RADIUS path or production DNS/TLS configuration was exercised in this session. The existing ISP platform still requires its own deployment configuration and operational credentials.
- The integration covers selected plan/catalog, portal summary, SSO, central bundle, and payment fulfillment paths. It does not claim complete WHMCS parity or complete functional parity across every ISP operation. Remaining service boundary work should be tracked as separate endpoint slices with contract tests and outage/reconciliation coverage.
