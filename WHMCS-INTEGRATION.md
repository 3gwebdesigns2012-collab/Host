# WHMCS × Remitova — Integration Architecture

> Status: blueprint for implementation. One website, one login, one database server, zero duplicated functions.

## 1. Goals

- **Laravel = the website** (design, blog, registration/login, ISP billing, portals, marketing pages).
- **WHMCS = the business backend** (hosting, domains, SSL, provisioning, product catalog, cart, orders, invoices, credit, support tickets).
- WHMCS is **redesigned to Remitova's design** — client area, cart, orderforms, and admin all use our CSS/design system.
- **No duplication**: every function has exactly one owner (map in §5).
- **One account experience**: one login, one database server, synchronized user records.
- SSO: logging into Laravel logs the user into WHMCS transparently (no second login, no separate tab).

## 2. Layout on the server

```
<app-root>/
├── public/                  # Laravel web root (unchanged)
│   ├── index.php …          # Laravel front controller
│   └── isp/                 # ISP module front controller (existing)
├── whmcs/                   # FULL WHMCS application (private, tracked as overlay)
│   ├── index.php, cart.php, clientarea.php, admin/, templates/, includes/, …
│   └── configuration.php    # generated at install; NEVER committed
├── modules/isp-platform/    # existing ISP billing app (stays Laravel)
└── app/…                    # Laravel
```

**Hard requirement (user): no visible `/whmcs/…` URLs anywhere.** The only standalone section path allowed is `/isp` (existing). Every WHMCS-powered page must live under a natural Laravel-style URL.

- Physical mount: WHMCS lives privately at `<app-root>/whmcs/`; root `.htaccess` routes `^whmcs/(.*)$` → `whmcs/$1` **for server-side proxying only**. Direct browser access to `/whmcs/…` is denied (allow-list: payment-gateway callback endpoints that external providers must POST to, plus loopback/proxy requests) — nothing user-facing links there.
- **WHMCS `SystemURL = https://remitova.co.ke` (site root)** so every URL WHMCS *generates* — pages, links, and **invoice/service emails** — is root-relative with no `/whmcs` segment.
- **Laravel is the only public router.** Natural Laravel routes proxy to the WHMCS entry points:

  | Public URL (Laravel, the only URLs users see) | Upstream (private) |
  |---|---|
  | `/hosting`, `/hosting/{any}` | `whmcs/cart.php` (grid hosting) |
  | `/domains`, `/domains/{any}` | `whmcs/cart.php?a=register` / `domainchecker.php` |
  | `/cart`, `/cart/{any}` | `whmcs/cart.php` |
  | `/checkout/{any}` | `whmcs/cart.php?a=checkout` |
  | `/support/{any}`, `/tickets/{any}` | `whmcs/submitticket.php` / `supporttickets.php` |
  | `/knowledgebase` | `whmcs/knowledgebase.php` |
  | `/invoices`, `/invoices/{any}` | `whmcs/viewinvoice.php` |
  | `/account/billing`, `/account/services` | `whmcs/clientarea.php` |
  | `/billing/assets/*`, `/templates/*` (assets) | WHMCS template assets, rewritten to Laravel paths |

  The proxy streams the WHMCS response, rewrites WHMCS-generated root entry links (`/cart.php…`, `/viewinvoice.php…`, `/clientarea.php…`) onto the natural route aliases above, and injects our layout chrome so the page *is* our site. WHMCS emails therefore also carry only natural URLs (root SystemURL + rewrite rules in mail output).
- **Admin**: Laravel admin → WHMCS admin via one-time signed SSO handoff (no `/whmcs/admin` navigation; the WHMCS admin folder is renamed at install to something non-descriptive and is never linked — entry happens only through the Laravel handoff).
- Exception, by design: `/isp` (existing ISP module) stays as-is — it is the only accepted standalone section.

## 3. One database, one user record

- **Same MySQL database** for both apps. WHMCS tables (`tbl*`) and Laravel tables coexist; `DB_TABLE_PREFIX` stays empty for Laravel, WHMCS uses its own `tbl` names — no name collisions. One database to back up, one server, one set of credentials (both `.env` files point at the same DB).
- **Identity owner = Laravel `users`.** WHMCS's core is ionCube-encoded, so `tblclients` cannot be replaced by `users` without forking WHMCS (not possible). Instead:
  - Laravel is the **only registration/login surface** (WHMCS registration links point back to Laravel).
  - On user create/update, a `UserWhmcsSync` observer calls the WHMCS **Local API** (`AddClient` / `UpdateClient`) keyed by email → `tblclients` is a *mirror*, never a second place users are created by hand.
  - Password changes in Laravel are pushed (`UpdateClient` password field) — WHMCS never mails its own reset for mirrored clients (hook disables it; resets route to Laravel).
  - Result: one email = one account everywhere; nobody ever creates a second record.
- Webhooks/callbacks: WHMCS owns `/whmcs/modules/gateways/callback/…`; Laravel keeps `/checkout/callback/…` (ISP). No overlap.

## 4. SSO

- **Client SSO (Laravel → WHMCS):** `GET /account/whmcs` (auth middleware) → WHMCS Local API single-sign-on for the email-matched `tblclients` id → redirect to WHMCS client area with a one-time signed session. Menu items ("My services", "Invoices", "Support") use this endpoint — the user is *already logged in* when WHMCS renders.
- **Admin SSO (Laravel admin → WHMCS admin):** Laravel admin "Open billing panel" → `/whmcs/admin/…` via a one-time HMAC handoff (short TTL, single-use, bound to the WHMCS admin username mapped from the Laravel admin email). Implemented as a tiny WHMCS-side module endpoint; no shared passwords.
- **Logout:** Laravel logout also terminates the WHMCS session (best-effort redirect through a WHMCS logout endpoint).

## 5. Function ownership (no repetition)

| Function | Owner | Notes |
|---|---|---|
| Hosting, domains, SSL, provisioning, server status | **WHMCS** | Laravel pages are proxies/read-only displays fed by WHMCS Local API |
| Product catalog & pricing for hosting/domains | **WHMCS** | Laravel hosting catalog code retired → proxied |
| Cart, orders, invoices, credit, refunds | **WHMCS** | |
| Hosting/domain payments | **WHMCS gateways** | Stripe/PayPal/etc enabled in WHMCS; callbacks under `/whmcs/…` |
| ISP billing, reseller plans, hotspot, access | **Laravel** (existing ISP module) | WHMCS does not duplicate ISP products |
| ISP/paystack-style payments | **Laravel** (existing) | Separate callback paths; no gateway configured twice for the same product |
| Blog | **Laravel** | WHMCS templates link out to `/blog` (no WHMCS blog) |
| Registration, login, password reset, profile | **Laravel** | WHMCS mirrors client records (§3) |
| Support tickets | **WHMCS** | Laravel "Contact/Support" menu → proxied WHMCS ticket system (single ticket store) |
| RBAC portals, admin-only drawer, notifications | **Laravel** | Unchanged |
| Emails | both, disjoint | WHMCS: invoices/services; Laravel: account/marketing. Distinct templates, same sender domain |

Retirement list (Laravel side, replaced by proxies): hosting order flow, domain search/register pages, Laravel-side hosting invoices/quotes for hosting SKUs. ISP flow untouched.

## 6. Theming (WHMCS redesigned to our design)

- Custom WHMCS template **`templates/remmitova/`** (fork of the default `six`): `header.tpl`, `footer.tpl`, `pageheader.tpl`, `login.tpl`, `register.tpl`, `clientarea.tpl`, `affiliates.tpl`, `supporttickets.tpl`, `viewinvoice.tpl`, … plus orderform theme **`templates/orderforms/remmitova/`** (grid/newcart).
- Design tokens ported from `public/css/*` + `resources/views/layouts/app.blade.php`: colors (`#0b1325`, `#15803d`, `#dc2626`), Plus Jakarta Sans/Inter stack, button/card radii, Tailwind-equivalent utility CSS compiled into `templates/remmitova/css/remmitova.css`.
- Admin area: WHMCS admin template override (`admin/templates/…` css injection via `AdminAreaHeadOutput` hook) — our palette, same functionality.
- Smarty variables remain WHMCS-native; we only replace markup/CSS so upgrades stay cheap (re-apply template folder on upgrade).
- Laravel pages already own the marketing design; themed WHMCS pages must visually match (shared header/footer markup copied from `layouts/app.blade.php` structure).

## 7. Installation & environment

- WHMCS requires **PHP ≥ 8.1 (8.3 recommended), ionCube Loader, MySQL** on the host — verified by the installer.
- **Non-interactive install** using the official CLI (docs.whmcs.com → "Install on the Command Line"):
  `php -f bin/installer.php -- -n -i -c config.json`
  with `config.json` carrying DB (same DB as Laravel), admin user, **SystemURL `https://remitova.co.ke` (site root — never `/whmcs`)**, license key. Run once on the server (SSH step in CI once `HOSTINGER_SSH_*` secrets exist; otherwise a one-shot guarded script executed via hPanel terminal and then deleted).
- Post-install: remove/disable `install/`, set `configuration.php` perms 644, enable "SSL/TLS", force template `remmitova`, set SystemURL, create admin role mapping.
- The browser wizard (`install.php`) is left in place only until the CLI install succeeds; afterwards it is removed in the deploy.

## 8. Delivery & rollout

1. **Phase 0 — intake**: WHMCS source in repo (`whmcs/`), version confirmed, ionCube confirmed on host. *(Blocked on file transfer: Drive zip is 117 MB > 100 MiB connector limit.)*
2. **Phase 1 — mount & install**: `.htaccess` routing, CLI install against shared DB, `configuration.php` via secrets, health check `whmcs/admin/` 200.
3. **Phase 2 — Laravel integration layer**: `config/services.whmcs.php` (API identifier + access hash from `.env`), `App\Services\Whmcs\LocalApiClient`, `WhmcsSsoController`, `UserWhmcsSync` observer, proxy controller + routes, retirement redirects. Feature tests with Laravel HTTP fakes (no live WHMCS in CI).
4. **Phase 3 — theming**: `templates/remmitova/` + orderform + admin CSS; visual QA against `layouts/app.blade.php`.
5. **Phase 4 — payments & harmonization**: enable WHMCS gateways, verify callback URLs, ticket ownership switch, register/login redirection, blog links.
6. **Phase 5 — hardening**: install dir removal, secret rotation, `.gitignore` for `whmcs/configuration.php`, CI lint additions, deploy via CI (once FTP/SSH secrets are configured).

## 9. Risks & mitigations

| Risk | Mitigation |
|---|---|
| ionCube missing on host | Installer/health check fails early; hPanel PHP ext toggle documented |
| Duplicate products created in both systems | Ownership map (§5); Laravel hosting catalog code retired, not duplicated |
| Password drift between systems | Push-on-change sync + WHMCS reset disabled for mirrored clients |
| Template breakage on WHMCS upgrade | Custom template folder only; no core file edits (hooks + templates) |
| Proxy link leakage (`/whmcs/` in HTML) | Response rewriter in proxy + `SystemURL` for non-page output |
| Two payment systems double-charging | Distinct product scopes (hosting=WHMCS, ISP=Laravel) and distinct callback routes |

## 10. Session log & decisions (2026-12-19)

- **SystemURL = site root.** Emails, invoices, gateway callbacks and every
  generated link carry no `/whmcs` segment; the root `.htaccess` proxies the
  user-facing names and native WHMCS endpoints into `./whmcs` (see §2 map).
- **Mount gates.** Every `.htaccess` mount is conditioned on the target file
  existing (`%{DOCUMENT_ROOT}/whmcs/<entry>.php -f`), so Laravel keeps serving
  its own pages until WHMCS is actually installed — deploying the proxy before
  the install does not break anything.
- **Trimmed mounts (conflict avoidance).** Only `/hosting`, `/cart` (exact),
  `/domains` (exact) and `/admin-portal` are WHMCS-mounted. Laravel keeps
  `/checkout` (UnifiedCheckout 3DS flows), `/support`, `/tickets`,
  `/invoices`, `/account`, `/knowledgebase`, `/affiliates`, `/announcements`.
  WHMCS in-app navigation uses its native root endpoints instead
  (`clientarea.php`, `supporttickets.php`, … are proxied). Sub-paths such as
  `/hosting/services/{id}/*` and `/domains/search|{id}/*` remain Laravel
  (mount regexes are anchored to the exact path).
- **`/whmcs` browser deny** keys on `%{THE_REQUEST}` (original request), so
  internal rewrite targets to `whmcs/*` are never self-blocked.
- **Source import status**: Drive upload dead (117 MB > 100 MiB connector
  limit); workflow must live on `main` to be dispatchable (branch dispatch →
  404). Import attempts: (1) probe-only run found no source (ambiguously —
  concurrent FTP sessions were saturating the account), (2) hardened run
  pending with canary + summary diagnostics + artifact upload.
  **Job logs are only downloadable after the job completes** (Azure blob EOF
  while running) — diagnostics must go to step summary/artifacts, never only
  logs.
- **Integration batch 1–2 landed** (all fail-soft pre-install, tests green):
  `config/whmcs.php`, `users.whmcs_client_id` migration,
  `App\Services\Whmcs\WhmcsCatalog`, `SsoService` (HMAC tokens),
  `WhmcsClientSync` (tblclients identity mirror), root `.htaccess` proxy.
- **Integration batch 3 landed**: `LocalApiClient` (Local API, fail-soft),
  `WhmcsSsoController` with `GET /account/whmcs` (client SSO) and
  `GET /admin/billing` (admin straight-SSO — role middleware, never a folder
  navigation), `UserWhmcsSyncObserver` (identity mirror on create/name/email
  change, `saveQuietly` to avoid recursion), config/env for API credentials
  and SSO entry points (empty entry ⇒ soft-land on Laravel until the
  WHMCS-side handler ships with the imported source).
- **Password push dropped by design**: mirrored users reach WHMCS only via
  SSO (§4), so `tblclients.password` stays the random creation-time value and
  is never a login path — no plaintext capture, no hashing-format coupling.
- **CI serialisation**: `ci-deploy.yml` now has a per-ref `concurrency` group
  — overlapping FTP deploys were starving each other and any concurrent FTP
  job (import probes failed under contention).
- **Source import SUCCEEDED** (run 50481577590): 10 parts × ≤25 MB published
  as git blobs; manifest via `::notice::` annotations. **Gotcha**: the
  workflow masked the FTP port (`::add-mask::21`), so GitHub redacted every
  `21` inside annotation messages (`26214400` → `26***4400`, two SHAs
  partially masked) — reconstruct by substituting `21` back and verify by
  downloading each blob (length must match the annotated size). Source
  extracted to gitignored `whmcs-src/whmcs-src/` (392 MB; nested WHMCS.zip /
  includes.zip / resources.zip deleted as redundant).
- **WHMCS = 8.8.0** (8.8.0-release.1), ionCube-encoded core, NOT installed
  (no `configuration.php`). CLI installer lives at `install/bin/installer.php`.
  Schema facts: `tblclients.password` is TEXT (bcrypt-compatible),
  `tblconfiguration` keys `Template`=`default` + `OrderFormTemplate`=
  `standard_cart` (flip both to `remitova` post-install).
- **BLOCKER — ionCube Loader disabled on Hostinger**: every WHMCS entry
  point renders the loader-error page (proven via fetch_page on
  `/billing-setup` and `/clientarea.php`). Enable in hPanel → PHP
  Configuration → Extensions → ionCube Loader, then re-dispatch
  `install-whmcs.yml`. Note: Laravel requires PHP ^8.3 (composer) while
  WHMCS 8.8 targets ≤8.2 — try 8.3 first (installer will reject if
  unsupported); fallback is relaxing composer to `^8.2` (Laravel 12
  supports 8.2) and switching the domain to 8.2.
- **Install workflow** (`.github/workflows/install-whmcs.yml`): preflight
  (ionCube/PHP detection with `::error::`), FTP `.env` → masked DB creds,
  generic python wizard-walker (form parser, cookie jar, step log), outcome
  as `::notice::` annotations (summaries are NOT fetchable by the agent —
  job page HTML has no summary content and fragment endpoints 404/empty),
  post-install probes. Entry: root `/billing-setup` mount (temporary,
  self-inerts when `install/` is removed).
- **`.htaccess` latent-bug fix**: route-all had no `!^/whmcs/` guard —
  every WHMCS mount would have 404'd into `public/whmcs/...` once the `-f`
  gates turned true. Deny split into two pure-AND rules (non-install `/whmcs`
  always 403; `/whmcs/install/*` allowed only while `install/` exists).
- **Theming landed** (PR #22): tracked overlay = `whmcs/templates/remitova/`
  (fork of six + `css/custom.css` design layer + Google Fonts + header site
  links + Remitova footer), `whmcs/templates/orderforms/remitova/`
  (standard_cart fork + cart/domain/checkout design layer),
  `whmcs/hooks/remitova.php` (AdminAreaHeadOutput admin palette). Runtime
  paths gitignored. Blueprint's folder spelling `remmitova` corrected to
  **`remitova`** (brand spelling) — folder name is arbitrary to WHMCS.
- **Deploy ZIP publish** moved to ≤25 MB split blobs: the Git blob API
  HTTP 422s large request bodies ("your input was too large", observed at
  ~56 MB JSON); parts announced as `ZIPPART <name> <sha> <size>` notices.
- **Client SSO = transparent form-POST** (batch 4): WHMCS login form has NO
  CSRF token (verified in `templates/six/login.tpl`), so `/account/whmcs`
  renders an auto-submitting form POSTing `username`+`password` to the
  root-mounted `/login.php`. Credential: generated once by
  `WhmcsClientSync`, stored `users.whmcs_password` (encrypted cast) and
  bcrypt-hashed into `tblclients.password` (TEXT) — only written when
  generated, never clobbered by identity refreshes. Pre-install (no
  `tblclients`) soft-lands on `/account` with a notice. Admin SSO still
  waits on the post-install custom admin dir.
