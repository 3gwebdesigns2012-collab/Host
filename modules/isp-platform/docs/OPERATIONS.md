# Operations runbook

What an operator has to do on the live installation beyond deploying the code. Each section names the go-live
blocker it closes (`docs/GO-LIVE-AUDIT.md`).

## 1. Scheduler (B4)

Nothing expires, syncs, invoices or notifies unless the scheduler runs every minute. Everything in this section
runs on the Hostinger account itself; no GitHub Action is needed for the scheduler.

- **Host cron (preferred).** In hPanel -> Advanced -> Cron Jobs, add one entry that runs every minute:

  ```
  * * * * * cd /home/<account>/apps/remitova && /opt/alt/php83/usr/bin/php artisan platform:cron >/dev/null 2>&1
  ```

  The `cd` path is the private Laravel application root (the parent of the configured `public/` or `public_html/` document root), not the web root. `<account>` is the hosting account's home directory, as shown at the top of hPanel's File Manager. Use the PHP 8.3 command-line binary of the account:
  `/opt/alt/php83/usr/bin/php` when the site's PHP is alt-PHP 8.3 (Hostinger shared hosting), `/usr/bin/php` when
  that one already is 8.3. `platform:cron` runs the Laravel schedule for the minute and records that the cron
  entry itself is alive. `routes/console.php` then runs `platform:reconcile`, `invoices:run --reminders`
  and `notifications:run` every minute, `router:sync` every five minutes, `router:snapshots` at 02:30 and
  `platform:backup` at 03:15 (all `withoutOverlapping()`).
- **Request-driven fallback (on by default).** Until the cron entry exists, the first request of each minute starts
  one pass in the background (`App\Services\Platform\SchedulerSelfTick`): a detached `php artisan platform:tick`,
  or, when no command-line PHP can be found, a call to this site's own `POST /api/system/scheduler`. The visitor
  never waits for it. It does nothing once `schedule:run` keeps the proof-of-life file fresh;
  `PLATFORM_SELF_TICK=false` in `.env` turns it off. A pass runs the same commands as the cron, with the daily jobs
  inside a window and once a day (snapshots 02:30-03:00 UTC, backup 03:15-04:00 UTC), so a trigger that arrives
  less often than every minute cannot miss them.
- **By hand, over SSH.** `php artisan platform:tick` runs one pass; `--backup` and `--snapshots` run the daily
  jobs right now.
- **HTTP entry point.** `POST https://<site>/api/system/scheduler` with `Authorization: Bearer <CRON_TOKEN>` (the
  token is in `.env`; a replacement deploy sets it to the deploy token). `?backup=1` / `?snapshots=1` run the
  daily jobs right now. Passes never overlap, whichever entry point starts them (`scheduler.tick` lock).
- **Verify.** `GET /detect.php?health=1` returns `scheduler_last_run` (written by `platform:reconcile`, whichever
  trigger ran it) and `cron_last_run` (written only by `platform:cron`, i.e. by the hPanel entry itself). A fresh
  `cron_last_run` proves the cron works and the scheduler no longer depends on visitors; if it stays absent, the
  PHP binary in the command is wrong or older than 8.3. The `smoke-live` workflow warns when either is missing
  or older than 15 minutes.

The `Host scheduler tick` workflow (`.github/workflows/host-tick.yml`) is no longer part of the runbook; it may be
deleted or left disabled.

Scheduled work: `platform:reconcile` (1/min), `router:sync` (5/min), `invoices:run --reminders` (1/min),
`notifications:run` (1/min), `router:snapshots` (02:30), `platform:backup` (03:15).

## 2. Router heartbeat agent (B1)

A router's health is no longer a gate for provisioning (the push is attempted whatever the last heartbeat said;
a dead router is caught by the connection breaker), but the heartbeat is still what shows health and telemetry
in the console and what marks a router offline.

RouterOS scripting cannot compute an HMAC, so the agent authenticates with the router's heartbeat secret as a
bearer token over HTTPS and sends a random nonce, which the server stores to block a replay.

1. Register the router (`POST /api/reseller/routers`, or rotate with
   `POST /api/reseller/routers/{id}/rotate-credentials` and `rotate_heartbeat_token: true`).
2. **One-click install (recommended).** Console -> Router tools -> choose the router -> *Install heartbeat agent*.
   The server connects to the router over its RouterOS API and replaces the script and the scheduler entry named
   `netbill-heartbeat` (`POST /api/reseller/routers/{id}/heartbeat-agent`, manager only). It needs the same
   reachability as provisioning: the server must be able to open the router's API port (8728 by default). A router
   that cannot be reached answers 502; a router that refuses the script answers 422 with the router's own message.
3. **Manual install.** The register/rotate response is shown **once** and contains `heartbeat_token`,
   `heartbeat_script` (paste into System -> Scripts -> `netbill-heartbeat` -> Source) and `heartbeat_import` (save
   as `netbill-heartbeat.rsc` and run `/import file-name=netbill-heartbeat.rsc`). The import replaces an older
   agent and adds the scheduler entry.
4. Check: `/system/scheduler print` shows `netbill-heartbeat` (1 minute); `/system/script run netbill-heartbeat`
   returns without an error; the console shows the router online within a minute.

A request is `POST /api/router-heartbeat/{id}` with `Authorization: Bearer <token>` and `X-Router-Nonce: <random>`.
Signed JSON agents (`X-Router-Timestamp` + `X-Router-Signature`) keep working.

## 3. RADIUS (B3)

- Set `ACCESS_CONTROL_TOKEN` (any long random string, 32 characters or more) in the live `.env`
  (hPanel -> File Manager -> private Laravel application root -> `.env`); the FreeRADIUS `rlm_rest` bridge must send the same value as
  `Authorization: Bearer …`. Without it the bridge answers 401. The `.env` file is read on every request; if
  `bootstrap/cache/config.php` exists, run `php artisan config:clear` once. The deploy workflow writes the same key
  from the GitHub secret of that name when one is set, but the server's `.env` alone is enough.
- `scripts/configure-production.sh` sets this and the settings of §4–5 in one go (run it where `gh` is signed in
  to this repository); it prints the generated token so it can be copied into the FreeRADIUS configuration.
- The SQL mirror exports **paid (`active`) sessions only**. A session whose payment prompt is still open is not
  accepted by FreeRADIUS.
- `WISPr-Redirection-URL` points at the portal of the router's sales point (on the reseller's own domain when it
  has one), not at the platform's generic `/connect`.

## 4. Mail (B5)

Password resets, receipts and reminders need a real mailer. Add these GitHub secrets/variables, then deploy:

| GitHub name | `.env` key | Example |
| --- | --- | --- |
| `MAIL_MAILER` (variable) | `MAIL_MAILER` | `smtp` |
| `MAIL_HOST` (variable) | `MAIL_HOST` | `smtp.hostinger.com` |
| `MAIL_PORT` (variable) | `MAIL_PORT` | `465` |
| `MAIL_SCHEME` (variable) | `MAIL_SCHEME` | `smtps` (leave empty for STARTTLS on 587) |
| `MAIL_USERNAME` (variable) | `MAIL_USERNAME` | `no-reply@yourdomain` |
| `MAIL_PASSWORD` (secret) | `MAIL_PASSWORD` | mailbox password |
| `MAIL_FROM_ADDRESS` (variable) | `MAIL_FROM_ADDRESS` | `no-reply@yourdomain` |
| `MAIL_EHLO_DOMAIN` (variable) | `MAIL_EHLO_DOMAIN` | `yourdomain` |

## 5. SnapCashPay (B5)

The host is chosen by the environment saved with the keys, not by `.env` (Merchant API v1,
<https://snapcashpay.com/docs>):

| Environment | Base URL | Key |
|---|---|---|
| Sandbox | `https://uat.snapcashpay.com/api/v1` | `sk_test_…` |
| Live | `https://snapcashpay.com/api/v1` | `sk_live_…` |

- **Your customers' payments:** reseller console → Billing → Payment methods → SnapCashPay. Paste the API key and
  the webhook signing secret, choose Sandbox or Live, save, then press **Test** (it checks the keys against the
  real merchant API). The form shows the webhook (callback) URL to paste into the SnapCashPay dashboard
  (Business → Settings → WooCommerce & API → Webhooks); SnapCashPay issues a key only after that URL is saved.
- **Resellers paying for their package:** admin console → Payment gateways → SnapCashPay, same fields.
- A test key on Live, or a live key on Sandbox, is refused before any request is made.
- `SNAPCASHPAY_BASE_URL` in `.env` is only the default a replacement deploy writes; the checkout does not read it.
  `https://api.snapcashpay.com/api/v1`, the address older releases used, is migrated to the live host above.

## 6. Backups (B5)

`platform:backup` runs at 03:15 and writes `storage/app/backups/db-YYYYMMDD-HHMMSS-xxxx.sql.gz` (compressed
`mysqldump`, one dump per day, newest seven kept; `--force` writes another one, `--binary=` and `--path=` override
the program and the directory). A missing `mysqldump` binary, or a host that disables `proc_open`, makes the command
fail loudly in the log.

With the cron entry of §1 in place the dump is written on the server every day at 03:15.

**A dump on the same host is not a backup.** The `Off-host database backup` workflow
(`.github/workflows/host-backup.yml`) runs every day at 04:07 UTC: it downloads the newest dump over FTPS and stores
it as the workflow artifact `db-backup-db-YYYYMMDD-HHMMSS-xxxx` (14-day retention; download it from the Actions run).
The run fails when the host holds no dump or the newest one is more than 23 hours old, so a scheduler that stopped
taking backups is noticed the same day. These artifacts contain the production database, so anyone with read access
to this private repository can download them. To keep the dumps elsewhere, replace the last step of that workflow
with an upload to your own storage (S3, Backblaze, …) and keep the credentials in GitHub secrets. To take one
immediately, run the workflow manually with `query` set to `backup=1` (writes a dump now, then copies it).

Without GitHub: download the newest `storage/app/backups/db-*.sql.gz` through hPanel's File Manager (or SFTP)
from time to time and keep it elsewhere. The workflow above is optional and is the only part of the runbook that
still depends on GitHub.

## 7. Shaping profiles (B6)

- "Sync profiles" writes kilobits (`10000k/2000k`, not `10000M/…`) and sends each profile to the table of its
  kind: `/ip/hotspot/user/profile`, `/ppp/profile`. A `simple` queue is reported as skipped because it needs a
  target address.
- To make customers use a profile, link it to a package: package form → *Shaping profile*, or
  `PUT /api/reseller/packages/{id}` with `shaping_profile_id`. Provisioning then assigns `rva-<profile name>` to
  that package's hotspot (or PPPoE) customers. A profile of the wrong kind is ignored and the package speed is
  used.

## 8. Text areas (TinyMCE 6.8.3)

- Every text area in the consoles and on the public forms (contact, privacy request, hotspot support ticket) is a
  TinyMCE 6.8.3 editor, loaded from jsDelivr (`https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js`, MIT
  licence, no API key). The file is checked against the npm release hash, so a changed file is not run. The CSP
  allows jsDelivr only on the pages that load `assets/rich-text.js`; nothing is downloaded on a page without a text
  area. If jsDelivr cannot be reached the text areas stay ordinary text boxes and nothing else changes.
- The mode is set per field with `data-rich`:
  - default (`plain`): the editor holds plain text and the saved value is the text, line breaks included (SMS
    bodies, plain-text e-mail, notes, templates, campaign messages).
  - `on`: the saved value is HTML (knowledge-base article, walled-garden page, portal splash).
  - `off`: the text box is left alone (code, secrets, JSON, CSS, IP / phone lists, "one per line" values).
- Public forms load the editor only when a visitor first uses a text box.
- Dark mode is followed automatically (`oxide-dark` skin).

## 9. Deploy settings reference

A **replacement** deploy writes these into a fresh `.env`. An **incremental** deploy keeps the live `.env` and
patches only the keys the workflow was given (non-empty secrets/variables above plus `SNAPCASHPAY_BASE_URL`),
then clears the config cache; everything else, including `APP_KEY` and the database credentials, is untouched.
Empty values are never written, so an unset secret cannot blank a working setting.
