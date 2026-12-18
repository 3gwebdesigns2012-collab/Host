# RemitOva platform expansion — feature-gap and delivery plan

This file records the requested WHMCS-style expansion against the current repository. It is an implementation backlog, **not** a claim of WHMCS parity, provider certification, or production readiness. The product name remains RemitOva.

## Existing foundations verified in this checkout

| Area | Current foundation | Limits that remain |
|---|---|---|
| Hosting | Paid-order provisioning queue; cPanel/WHM shared hosting; generic RemitOva-contract `custom_api`; manual fulfillment; plan import/mapping; account inventory; SSO, usage snapshots, lifecycle actions, overdue policies, prorated customer upgrades | No verified Hostinger hPanel, Plesk, DirectAdmin, CyberPanel, VPS-cloud vendor, or dedicated hardware adapter. A generic custom API only works when the reseller implements the documented contract. No provider sandbox certification has been run. |
| Domains | Domain search/order flow, one generic custom registrar contract, contact-data encryption, customer DNS/nameserver/lock/EPP actions for supported custom API domains | The generic custom registrar contract now supports paid registration and opt-in, pre-expiry renewal invoicing; full-paid renewals invoke `RenewDomain` with stable idempotency, and failures require explicit audited operator retry. No verified eNom, Namecheap, GoDaddy, OpenSRS, ResellerClub or other named registrar module exists; transfer, registry expiry/status sync, and all provider operations need provider-specific contracts and real sandbox tests. |
| Billing and payments | Orders, invoices, payment recording, configured gateway selection, credit ledger, tax rules, quotes and recurring service records | This is not the requested complete WHMCS financial system: draft/published invoice lifecycle, immutable invoice adjustment notes, broad recurring gateway tokenization, gateway reconciliation/refunds, e-invoicing, coupons/cart, and complete recurring billing need separate implementation and tests. |
| Customer/admin portal | Tenant-scoped operations, client service/invoice/support screens, audit logging, API credentials and role middleware | No complete parity for contacts/subaccounts, client groups, admin granular roles, full client impersonation, dashboard widget builder, full reporting/export suite, setup wizard, or all requested ticket/KB/download/announcement capabilities. |
| SEO | Twenty deterministic free tools at `/seo/tools/free`, scoped SEO projects, portal section and service catalog foundations | They are local text/HTML utilities, not Ahrefs/Semrush data products. MoneyRobot, paid rank/backlink ingestion, scheduled site crawls, exports, API entitlements, and verified third-party integrations are not established. |
| SMM | Public section and integration configuration foundations exist | No complete SMM provider service import, markup catalog, paid order dispatch, order status/refill/cancel sync, or reseller API dashboard is established. No named SMM vendor has been API-tested. |
| AI / GitHub / monitoring | Generic integration settings and some platform foundations | The requested model orchestration, usage/cost accounting, customer AI tools, GitHub repository workflows, and paid rapid-ping monitoring are not complete end-to-end products. |
| ISP billing | A separately bootstrapped Laravel ISP app is mounted at `/isp`; selected catalog, portal summary, SSO, reseller-plan fulfillment and central hotspot checkout/access paths now use a signed HMAC service boundary and can use an independent database | The complete ISP application is not a complete WHMCS-equivalent product. PHP/Composer tests, separate-database staging, payment sandbox, tenant isolation, router/RADIUS operation and full end-to-end recovery still require validation. See `docs/REMITOVA_ISP_INTEGRATION.md`. |

## Delivery sequence

### 1. Close and verify the hosting/domain lifecycle

- Keep the implemented adapter scope explicit: cPanel/WHM, the generic RemitOva API contract, and manual handling until more adapters are verified.
- Run the Laravel feature suite and migrations against disposable MySQL/SQLite environments as supported by the app; test duplicate payment callbacks, queue retries, provider timeouts, cross-tenant access, stale provisioning, cancellation/refund races, and credential reveal.
- Finish the remaining synchronous admin provider-action transaction/reconciliation review before enabling live mutations.
- Add provider-contract conformance tests for any new adapter before marking its module selectable.

### 2. Define integration contracts before selling third-party services

For each SEO/SMM/registrar/server vendor, record supported operations, authentication, sandbox, rate limits, idempotency, webhook signatures, failure semantics, data retention, and verified test results. Import services only after connection checks; store secrets encrypted; never show upstream credentials to clients. Build one generic adapter contract where appropriate, but do not label it compatible with a vendor until its actual API has been mapped and tested.

### 3. ISP platform integration

- The separately bootstrapped ISP application is bundled under `modules/isp-platform` from inspected upstream commit `5a86d0099dc964e655b2c3469b9e963b190779ae` and mounted at `/isp`; each app has its own migrations, key and database configuration.
- The main app now calls a narrow, timestamped HMAC API for readiness, catalogs, selected portal data, SSO tickets, plan fulfillment and central hotspot bundle intent/fulfillment/access checks. It must not query the ISP database directly. Keep the ISP app database isolated; use the configured `isp_` table prefix if needed for a legacy shared database.
- Main-site SSO tickets are created and consumed in the ISP app's own schema, with signed identity snapshots, one-use 90-second tickets, and membership rechecks. Root RemitOva payment confirmation remains authoritative for purchases initiated on `/portal/isp`.
- Run both applications' migrations and PHP feature suites, then verify the service boundary, callback signature handling, tenant scope, queue retry, captive portal, router/RADIUS and outage recovery in a disposable deployment before production.

### 4. WHMCS-style business modules

Prioritize immutable invoicing/credit-debit notes, recurring billing and dunning, product groups/options/addons/coupons, quotes, domain renewal/transfer sync, ticket departments/SLAs/internal notes/KB/downloads, action-based API coverage, webhooks/hooks, client subaccounts, affiliate reporting, and administrator role/2FA controls. Each module needs tenant-scoped authorization, audit events, reversible migrations, and feature tests.

### 5. SEO, SMM, AI, GitHub and monitoring products

Implement these as separately permissioned products with public discovery and authenticated dashboards, but only charge for data/actions that a configured provider can actually supply. Add provider sync jobs, order state machines, usage limits, reporting and explicit fallback/manual states. Seed service catalogs as editable categories and packages; do not claim thousands of live vendor-backed services merely because catalog rows can be generated.

## Delivery status — 2026-12-17 work session

Landed in this branch (feature-tested in CI; unverified provider behaviour stays labelled unverified):

| Item | Status |
|---|---|
| Installer lock / zero-touch upgrades | **Landed.** `CheckInstalledMiddleware` + `DeploymentUpgradeService`: after first install, later deployments run only additive migrations and the idempotent `coreSeederSpecs()` registry — no reinstall prompt, no DB overwrite. New seeders (admin credentials, action-API credentials, company/service CMS pages, navigation, service+ISP newsroom articles) are registered for upgrade backfill. |
| Primary administrator account | **Landed.** `AdminCredentialsSeeder` seeds `qualityessayswriters@gmail.com` idempotently (operator password); never touches other user rows. |
| WHMCS-style action API | **Landed.** `POST/GET /api.php` with identifier+secret (settings `api.action_*`, editable in Admin → Settings → API Credentials Vault, optional IP allowlist). Commands: `GetClients`, `GetClientsDetails`, `GetInvoices`, `GetTransactions`, `AddOrder` (idempotency key), `OpenTicket` (idempotency key), `SendEmail`. WHMCS response shape (`result`/`errorcode`/`message`). |
| CyberPanel hosting adapter | **Landed, unverified until Test Connection passes.** `cyberpanel` module: health check (`getUsers`), `createCPUser` provisioning, suspend/unsuspend/terminate/change-password lifecycle, account inventory sync, admin select/eligibility wiring. Package import, SSO and usage metrics are explicitly unavailable in this adapter — no unsupported behaviour is represented as working. |
| Unified blog (ISP + main) | **Landed.** `/isp/blog*` 301-redirects to the main `/blog`; the shared newsroom now carries ISP billing/operations topics (vouchers, PPPoE scaling, pricing, hotspot billing, MikroTik QoS, churn portals, edge hardening, onboarding automation) alongside all service topics. |
| Per-page og:image + watermark | **Landed.** `/og/page/{slug}.jpg` falls back to the CmsPage title/subtitle when no SeoSetting exists; CMS seeders point `og_image` at the generated branded cards (1200×630, ETag-cached). `ImageWatermarkService` stamps logo **and** the "RemitOva" name at the bottom-left on every watermarked image. |
| Admin CRUD: pages, menus, tabs | **Landed.** Pages add/edit/delete with editable `og_image`; menu admin manages **header, drawer and footer** locations with drag ordering, per-item location moves, groups, badges and visibility. Header carries the concise important tabs, drawer carries the full list, footer carries the low-traffic directory. |

Still open (tracked, not claimed): named-registrar adapters, Plesk/DirectAdmin, Hostinger hPanel SSO/usage/lifecycle (read-only order adapter today), SMM vendor dispatch, paid SEO data products, AI/GitHub/monitoring end-to-end products, and live sandbox certification of every adapter.

## Delivery status — 2026-12-17 order flow, catalog & brand session

| Item | Status |
|---|---|
| Order tables (doc Part 3/8) | **Landed.** `remitova_order_items` (backfilled from immutable invoice lines; written at creation on all four order entry points), `remitova_order_status_history`, `remitova_order_fulfillments`, `remitova_entitlements`; `remitova_orders` gains `paid_at` / `activated_at` / `cancelled_at` / `source` + status index. |
| Order state machine (doc Part 7) | **Landed.** `App\Services\Orders\OrderLifecycle`: 12 doc statuses (`processing` = provisioning alias kept for existing flows), validated transition map, terminal `cancelled/refunded/terminated`; every hop atomically writes history **and** `remitova_audit_logs` with actor_type/id/label, reason, metadata, timestamp. Wired at creation (storefront, domain, API, action-API), payment capture (`pending → paid → processing`), provisioning success (`→ active`), overdue policy (`→ suspended / active / terminated`). |
| Order numbers | **Landed.** `OrderNumber::next()` → `ORD-YYYY-NNNNNN` (unique, lock-guarded, collision-retried) at every creation site. |
| Fulfillment queue (doc Part 5) | **Landed.** Ledger rows with unique idempotency keys (`hosting_provision:order:{id}`, `domain_register:order:{id}`), backoff **1m/5m/30m/2h/12h**, dead-letter after 5 attempts (+ audit event), `remitova:fulfillments-retry` every-minute scheduler, admin **Retry now** on dead letters (`/admin/remitova/orders`). Job `failed()` handlers re-dispatch on the backoff schedule. |
| Post-payment visibility (doc Part 9) | **Landed.** Client My Orders gains per-order status-history timeline; `/portal/downloads` lists entitlements with signed, owner-scoped, day-bound download links; invoices/transactions/services/domains/reseller pages pre-existing. |
| Customer-scoped API (doc 6.5) | **Landed.** Action API commands `GetOrders`, `GetOrder`, `GetInvoice`, `GetClientsProducts`, `GetDomains`, `GetEntitlements` — `clientid` required, cross-client reads rejected (feature-tested). |
| Admin order centre | **Landed.** `/admin/remitova/orders`: status chips + search, order detail (line items, invoices, fulfillment ledger, full history), dead-letter panel with manual retry, sidebar entry. Audit viewer pre-existing (`/admin/audit-log`). |
| Digital product delivery (doc Part 11) | **Landed (engine).** Paid orders carrying a `download_path` line item issue idempotent entitlements (license key auto-generated for license types); consume/revoke/refund-revocation + signed download streaming with audit events. Storefront digital-product packaging ships via `Digital products` catalog group. |
| Catalog taxonomy (doc Part 1) | **Landed.** `RemitovaSeeder` taxonomy now covers all 10 sale groups (hosting, domains, security, email, AI, digital products, marketing, developer, business, reseller programs) as editable categories × offerings × price tiers — combinatorial packaging for 2,000+ SKU rows without fake vendor claims. |
| ISP control centre wiring | **Landed.** `RemitovaIspClient` resolves base URL/secret from runtime admin settings (secret encrypted) with `.env` fallback and same-host `/isp` default; the ISP admin page shows a **Connect the ISP platform** form so a fresh install wires itself without .env edits. |
| Brand wave + logo | **Landed.** Footer decorative wave is TLD-aware: Kenya flag colours (black/white/red/white/green) on `.co.ke`, brand colours elsewhere; redesigned RemitOva mark replaces the light/dark PNG logos, wordmark SVG and favicon in place (header, footer, watermark, og and email paths unchanged). |
| Retention/backup (doc Part 15) | **Documented practice.** History/audit/transaction/entitlement rows are append-only; DB backups remain the host-level responsibility — see `DEPLOYMENT.md` backup step; no automated purge runs against financial or audit tables. |

## Delivery status — 2026-12-18 role-based portal architecture session

| Feature | Status |
|---|---|
| RBAC engine (`{portal}.{module}.{action}` keys, `config/permissions.php` catalog, `role_user` pivot, role-union evaluation, legacy `users.role` fallback) | **Landed.** `User::hasPermission()` / `hasAnyPermission()` / `accessiblePortals()`; `perm:` middleware alias logs `access.denied` to `audit_logs`. |
| Default roles (spec §1.3: Super Admin → Sub-Admin, 17 roles) with allow/deny wildcard grants | **Landed.** `RbacSeeder` seeds roles, permissions, `role_permission` grants and backfills `role_user` from legacy role strings; wired into `DatabaseSeeder`. |
| 9 portals with distinct menus/privileges (Admin, Client, Sales, Technician, Reseller, ISP, Affiliate, Vendor, Sub-Admin) | **Landed (framework + menus + dashboards).** Admin & Client tabs live in the shared drawers; Sales portal pre-existing; `/portals` hub + `/portals/{technician,reseller,affiliate,vendor}` dashboards render real tickets/fulfillments/server/order counters with honest empty states; Sub-Admin = dynamic RBAC-filtered admin menu. |
| Admin drawer shows only admin portal tabs; external pages hidden for admins | **Landed.** `AdminPortalMenu::groups()` shared by `layouts/admin` and the `layouts/app` drawer (`data-admin-tab` branch); clients get pinned `data-portal-tab` portal tabs; guests keep the public fallback. |
| Per-portal session timeout + portal selector | **Landed.** `portal.session` middleware (config minutes; disabled in tests) + `/portals` selector page with access badges. |
| Admin cannot self-order — orders only on behalf of a client (order + invoice under the client account) | **Landed.** `POST /orders` requires `client_id` for admins (non-admin clients only), order/instance/invoice `user_id` = client, lifecycle metadata `on_behalf_of_client`, success redirects to the admin order flow; storefront forms render the client selector for admins. |
| Order notifications to BOTH client and platform admins on every order instance | **Landed.** `OrderNotificationService` fires `order_created` (client) + `order_created_admin` (admins) from all four creation points: storefront, domain request, API `AddOrder`, Action API. Templates seeded active. |
| Storefront packages displayed in their respective tabs | **Landed.** `/packages` category tab bar (`?tab=slug`) with counts + filtered grids. |
| ISP portal right tabs/routes (overview, operator plans, internet packages, my access, wholesale billing) | **Landed.** `?tab=` routing on `/portal/isp`; billing tab explains the reseller model (Remitova invoices the ISP; the ISP charges its own subscribers with its own workspace payment methods) and lists platform invoices. |
| Sensitive-action guards, denied-access audit, API `PERMISSION_DENIED` | **Landed** for portal/permission gates (403 + `access.denied` audit + JSON `error_code`). Re-authentication flows for refunds/terminations remain tracked under the WHMCS module sequence above. |

Honest gaps (gated with real empty states, not fake data): reseller storefront provisioning, vendor product moderation/payout ledgers and affiliate marketing assets render "not yet provisioned" panels until their modules land; ISP subscriber/KYC/equipment CRUD lives in the ISP reseller workspace application (`modules/isp-platform`), not the main client portal.

## Integration and release gates

- No unsupported named panel, registrar, payment, SEO or SMM adapter is represented as live.
- Gateway visibility follows the admin's active configuration and currency/product restrictions.
- A payment marks an invoice settled idempotently; provisioning/registration is dispatched only after full payment and uses a stable idempotency key where the provider contract supports it.
- External API responses are validated and sanitized before storage or display; tenant IDs and user ownership are checked at every boundary.
- Migrations, feature tests, queue/scheduler behavior, callback signatures, tenant isolation and provider sandbox results must pass before enabling live operations.
- Merging is a separate release action: use the active work branch and an explicitly identified pull request after the acceptance gates pass. This roadmap does not assert that the requested feature set is complete.
