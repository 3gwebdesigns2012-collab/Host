# Go-live audit: routers, hotspot / PPPoE clients, automatic payment → internet

Scope: `main` at `a21402b` (PR #58 merged). Code review of the router stack, the client access paths and the
payment-to-access chain, with the tests and the deploy configuration as evidence. Nothing here was tried against a
physical MikroTik router: the RouterOS wire client (`app/Services/Routeros/RouterOsClient.php`) has no test, every
feature test runs against `tests/Support/FakeRouterGateway.php`.

## Verdict

| Area | Verdict | Why |
| --- | --- | --- |
| Automatic payment → internet (M-Pesa STK, SnapCashPay, vouchers) | **Go, with two prerequisites** | The chain is complete and tested, but the first payment only provisions instantly when the router heartbeat is running and the scheduler cron is installed. Paybill/Till is manual by design. |
| Hotspot clients (RouterOS local users) | **Go for time-based packages; no-go for data-capped packages** | Time is enforced by the router (`limit-uptime`) and by the platform. Data caps and fair usage never trigger on the RouterOS path, and extend/pause are not pushed to the router. |
| PPPoE clients | **No-go for automatic cut-off** | A secret carries no time limit and removing it does not drop the live session; nothing removes `/ppp/active`. An expired PPPoE customer stays online. |
| RADIUS-backed networks | **No-go until fixed** | Unpaid (`pending`) sessions are mirrored as valid for 60 s and can be renewed; the redirect points at the platform, not the tenant portal; the bridge token is not set on the live site. |
| Router management console | **Go for provisioning; the "Sync profiles" tool is broken** | Users, profiles, walled garden and the captive-portal redirect are pushed correctly. WLAN, DHCP, NAT and the hotspot server itself are never created, and the shaping-profile tool writes wrong rates. |

## What already works end to end

1. **Pay → session → router account.** `PublicCheckoutController::checkout` creates the payment and a `pending`
   session; the provider's answer activates it and pushes the account at once
   (`MpesaController::callback` → `RouterProvisioner::syncSessions`, `ProcessSnapCashEvent`, `VoucherController::redeem`).
2. **Callbacks cannot be forged.** M-Pesa needs a per-payment 64-character callback token, the stored
   `CheckoutRequestID`, the exact amount, the payer's phone and a receipt number
   (`MpesaController.php:54-88`). SnapCashPay webhooks need the reseller's HMAC secret (`SnapCashWebhook::verify`)
   plus the callback IP gate; aggregators are authenticated per profile (`AggregatorWebhook`). All of them are
   idempotent through `webhook_inbox`.
3. **The router account is deterministic and revocable.** `nb-s<session id>` with an HMAC-derived password, profile
   `nb-pkg-<package id>` carrying the package speed, `limit-uptime` = validity, comment `netbill:<router id>`;
   `router:sync` (5 min) and `platform:reconcile` (1 min) delete every account that no longer has a valid session.
4. **Hotspot time is enforced twice**: by RouterOS (`limit-uptime`) and by the platform (session revoked at
   `paid_until`, account removed, device kicked by MAC on an explicit end).
5. **The client portal hands the device to the router**: `POST /api/portal/router-login` returns the credentials and
   the login URL, and `public/assets/portal/hotspot.js` posts them as HTTP-PAP.

## Blockers: fix before go-live
## Resolution (2026-12-04, branch `arena/2d527e0f-netflow-isp-platform`)

Every blocker below is fixed in code; what is left for the operator is listed in `docs/OPERATIONS.md`.

| # | Fixed in code | Operator step |
| --- | --- | --- |
| B1 | Provisioning no longer refuses a router because of a stale heartbeat (the breaker protects against dead routers). `POST /api/router-heartbeat/{id}` accepts the RouterOS agent's bearer token + nonce; router creation/rotation return a ready-to-paste script and an importable `.rsc`. | Install the agent on each router (runbook §2). |
| B2 | Revoking, expiring, pausing or extending a session now also ends live `/ip/hotspot/active` and `/ppp/active` sessions, by MAC and by account name; the five-minute sync drops them for the accounts it deletes; a rewritten allowance resets the uptime counter. | none |
| B3 | The RADIUS mirror exports `active` sessions only and redirects to the sales point's portal (tenant domain when it has one). The deploy writes `ACCESS_CONTROL_TOKEN`. | Set the GitHub secret and configure FreeRADIUS (runbook §3). |
| B4 | `platform:reconcile` writes a proof-of-life file; `detect.php?health=1` reports `scheduler_last_run`; `smoke-live` warns when the scheduler is missing or stale. The scheduler now also runs without any cron entry: the first request of each minute starts one pass in the background (`SchedulerSelfTick`), and the console installs the heartbeat agent on a router with one click. | Add the cron entry anyway (runbook §1); it is the only trigger that works without visitors. |
| B5 | The deploy takes mail, SnapCashPay (live URL by default) and the access token from GitHub secrets/variables; an incremental deploy patches only those keys in the live `.env`. `platform:backup` dumps the database nightly. | Set the secrets, copy backups off the host (runbook §4–6). |
| B6 | "Sync profiles" writes kilobits to the table of each profile's kind; a package can be linked to a profile and provisioning then assigns it. | Link profiles to packages (runbook §7). |

**B1. The heartbeat agent is a hard prerequisite for instant activation, and none is shipped.**
`platform:reconcile` marks every enabled router `offline` two minutes after its last heartbeat
(`ReconcilePlatformCommand.php:52`); only `POST /api/router-heartbeat/{id}` sets it back to `online`; and
`RouterProvisioner::syncSession()` refuses an offline router (`RouterProvisioner.php:39`, asserted by
`RouterProvisioningTest.php:141-142`). Without an agent every first payment skips the immediate push, the portal
still returns credentials (`ClientPortalController.php:36-45`, `provisioned: false`), the router rejects them, and
the customer waits up to five minutes for `router:sync`. `docs/ROUTEROS.md` mentions "the heartbeat agent" but
contains no script. *Fix:* ship a RouterOS scheduler script that POSTs the heartbeat with
`X-Router-Timestamp` and `X-Router-Signature = HMAC-SHA256(secret, ts . '.' . body)`, or stop treating a missing
heartbeat as "do not provision" (the 30-second breaker already protects against dead routers).

**B2. PPPoE customers are never disconnected.** `pppSecretWords()` (`RouterProvisioner.php:235-243`) sets no time
limit, and expiry only removes `/ppp/secret`, which leaves the live session running. `SessionLifecycleService::kick()`
removes `/ip/hotspot/active` by MAC only (`SessionLifecycleService.php:49-62`). *Fix:* also remove matching
`/ppp/active` entries (by `name` = `nb-s<id>`) on revoke, expiry and pause, or add a `limit-uptime`-equivalent
(`/ppp/secret` has none; use a scheduler on the router or RADIUS `Session-Timeout`).

**B3. The RADIUS mirror exports unpaid sessions.** `FeatureService::radiusSqlSync()` selects
`status IN ('active','pending')` (`FeatureService.php:502`) and gives a pending session
`Session-Timeout = 60` (`:511`). A customer whose prompt is still open can authenticate for 60 seconds at a time
until the payment resolves — five minutes for a card prompt, up to seven days for a Paybill payment.
*Fix:* export `active` only. Also point `WISPr-Redirection-URL` at the tenant portal instead of `siteUrl().'/connect'`
(`:518`), and set `ACCESS_CONTROL_TOKEN` on the live site (the deploy writes none, so the bridge answers 401).

**B4. The scheduler must be running on the host.** Without `php artisan schedule:run` every minute (or
`POST /api/system/scheduler` with `CRON_TOKEN`) there is no reconciliation, no router sync, no expiry, no invoices
and no notifications. The deploy workflow only prints the token; the Hostinger cron entry has not been verified.

**B5. Production configuration.** The deploy writes `MAIL_MAILER=log` (no password reset, receipts or reminders),
`SNAPCASHPAY_BASE_URL=https://uat.snapcashpay.com/api/v1` (the sandbox) and no `ACCESS_CONTROL_TOKEN`
(`.github/workflows/deploy-hostinger.yml:281-294`). There is no backup code in the application; database backups
must come from the host and have not been verified.

**B6. "Sync profiles" writes wrong rates and is never used.** `shaping_profiles.download_kbps` is in kilobits, but
`ResellerOperationsController::syncProfiles()` pushes `download_kbps . 'M/' . upload_kbps . 'M'`
(`ResellerOperationsController.php:429-431`): 10 000 kbps becomes `10000M/…`. The profiles it creates (`rva-<name>`)
are also not the ones clients get — provisioning uses `nb-pkg-<package id>` from the package speed. *Fix:* divide by
1000 (or use `k`/`M` correctly) and either link shaping profiles to packages or remove the tool from the console.

## Risks to accept or fix soon

- **The router link is plaintext.** `RouterOsClient` uses `fsockopen()` on TCP 8728; there is no API-SSL. Router
  credentials are encrypted at rest but travel in clear text unless the site uses the WireGuard option in
  `docs/ROUTEROS.md` §2. Routers behind CGNAT cannot be reached at all.
- **Routers must be prepared by hand.** The platform creates users, package profiles, static bindings, the walled
  garden and the captive-portal redirect (RouterOS ≥ 7.9), but never the WLAN/SSID, hotspot server, DHCP or NAT.
- **Hotspot validity is wall-clock, router time is connected time.** `limit-uptime` is set once to the package
  validity and the platform revokes at `paid_until`; a customer who pays first and connects later loses the
  difference. `reset-counters` is never sent, so `SessionLifecycleService::extend()` and `resume()` only change the
  database: the router keeps the original limit. `pause()` kicks the device, but the account is only removed by the
  next `router:sync`.
- **Data caps and fair usage do not apply to RouterOS hotspot.** `bytes_in`/`bytes_out` are only updated by RADIUS
  accounting, and `applyFairUsage()` is only called from `RadiusController`.
- **No auto-renew.** `auto_renew` is stored and never acted on; only reminders are sent.
- **Paybill/Till is manual.** The session waits up to seven days for a statement import
  (`StatementReconciliationService`); this is intended, but it is not "automatic payment → internet".
- **No history in the console.** `router_sync_runs` and `router_remote_commands` are written but not shown.
- **Documentation drift.** `docs/ROUTEROS.md` says `router:sync` skips routers whose heartbeat reports them offline;
  `SyncRoutersCommand`/`syncRouter()` only check `enabled`. `docs/RADIUS.md` calls `ACCESS_CONTROL_TOKEN` the
  heartbeat secret, but the heartbeat uses a per-router secret.
- **Social sign-in needs mail.** Accounts created through a provider get a random password; "Forgot password" is
  the only way to set one, which makes B5 (SMTP) a prerequisite for resellers who use it.

## Pre-flight checklist

1. Install the heartbeat script on every router and confirm `health = online` in the console.
2. Install the one-minute scheduler cron; confirm `platform:reconcile` and `router:sync` appear in the log.
3. Enter the live SnapCashPay keys in the console (reseller console → Billing → Payment methods; admin console → Payment gateways), set `ACCESS_CONTROL_TOKEN` if RADIUS is used, configure SMTP.
4. Verify a database backup and a restore.
5. Run one real purchase per channel (STK, SnapCashPay, voucher) on a test router and confirm the device is online
   within seconds, and that it is cut off at `paid_until`.
6. For PPPoE and RADIUS sites, do not enable them until B2/B3 are fixed.

## Evidence index

| Claim | Where |
| --- | --- |
| Immediate push skipped for an offline router | `app/Services/Routeros/RouterProvisioner.php:32-46`, `:127-138` |
| Routers marked offline after 2 min without a heartbeat | `app/Console/Commands/ReconcilePlatformCommand.php:52`, `public/detect.php:37` |
| Heartbeat is telemetry only | `app/Http/Controllers/Api/NetworkController.php:255-276` |
| Hotspot user words (`limit-uptime`, profile) | `app/Services/Routeros/RouterProvisioner.php:246-254` |
| PPPoE secret has no time limit | `app/Services/Routeros/RouterProvisioner.php:235-243` |
| `router:sync` adds/removes but does not update | `app/Services/Routeros/RouterProvisioner.php:77-124` |
| Kick is hotspot-only | `app/Services/Extension/SessionLifecycleService.php:49-62` |
| Extend/resume change the database only | `app/Services/Extension/SessionLifecycleService.php:79-99` |
| RADIUS mirror includes pending sessions | `app/Services/Platform/FeatureService.php:499-544` |
| M-Pesa callback validation | `app/Http/Controllers/Api/MpesaController.php:54-88` |
| SnapCashPay signature check | `app/Services/Payments/SnapCashWebhook.php`, `app/Http/Controllers/Api/WebhookController.php` |
| Paybill waits for a statement import | `app/Console/Commands/ReconcilePlatformCommand.php:19-23`, `app/Services/Payments/StatementReconciliationService.php` |
| Shaping-profile unit bug | `app/Http/Controllers/Api/ResellerOperationsController.php:420-441` |
| Plaintext RouterOS API | `app/Services/Routeros/RouterOsClient.php:26`, `app/Services/Routeros/RouterGatewayFactory.php:24-31` |
| Production `.env` written by the deploy | `.github/workflows/deploy-hostinger.yml:281-294` |
| Schedule | `routes/console.php` |
