# Deploying to Hostinger

The workflow `.github/workflows/ci-deploy.yml` runs the MariaDB test suite first and only
then deploys, so **a deploy can only run from a push to `main`** (or a manual
*Run workflow*). Pull requests run the tests but never deploy.

## Behaviour

1. `test-and-lint` — PHP 8.3 lint, architecture guardrails, config/route/view cache compile,
   PHPUnit against MariaDB 10.11. If this fails, nothing is deployed.
2. `deploy-hostinger` — prefers SSH when `HOSTINGER_SSH_HOST` is set, otherwise FTP/FTPS.
3. *Ping live site* — hits `/up`, `/`, `/admin/login` and `/api/v1/health/deep` so
   `DeploymentUpgradeService` can run migrations and flush caches.

## Credentials

Set these in **Settings ▸ Secrets and variables ▸ Actions**. The FTP step reads a Secret
first and falls back to a repository **Variable** of the same name.

| Name | Kind | Notes |
| --- | --- | --- |
| `HOSTINGER_FTP_HOST` | Secret or Variable | FTP server name from hPanel, not the website URL |
| `HOSTINGER_FTP_USER` | Secret or Variable | The **FTP account** username, often `u123456789` — not your hPanel email |
| `HOSTINGER_FTP_PASSWORD` | Secret or Variable | Password for that FTP account |
| `HOSTINGER_FTP_PORT` | Secret or Variable | `21` unless hPanel shows otherwise |
| `HOSTINGER_APP_PATH` | Secret or Variable | App root, e.g. `public_html`; auto-detected when unset |

SSH alternative: `HOSTINGER_SSH_HOST`, `HOSTINGER_SSH_USER`, `HOSTINGER_SSH_KEY`,
`HOSTINGER_SSH_PORT` (defaults to `65002`) and `HOSTINGER_APP_PATH`. When SSH is configured
it wins and the FTP steps are skipped.

## Troubleshooting `530 Login incorrect`

The step probes **FTPS and plain passive FTP**, for both Secret and Variable credentials,
and only fails once every combination is rejected. Two outcomes:

- **"login rejected"** — the host answered `530` on the login exchange, so the
  username/password pair is genuinely wrong. Re-check the FTP account in
  hPanel ▸ Files ▸ FTP Accounts, then update the value. The annotation repeats a
  fingerprint (username, host, port, password **length**, stray-whitespace flag) to help
  spot a truncated paste or a trailing newline — the password itself is never printed.
- **"unreachable"** — a timeout or refused connection. That is a host/port problem, not a
  password problem.

A `Secret` cannot be read back once saved, so when a stored password is suspect the fastest
fix is to **add a repository Variable named `HOSTINGER_FTP_PASSWORD`** — the step prefers
the Variable over the Secret, and deleting the Variable restores the previous behaviour.

Hostinger throttles repeated failed logins, so wait about ten minutes before retrying.

## Manual deploy (when CI cannot reach the host)

On the Hostinger SSH terminal:

```bash
cd ~/domains/<your-domain>/public_html   # or the HOSTINGER_APP_PATH directory
git pull origin main
bash deploy-hostinger.sh
```

`deploy-hostinger.sh` installs production Composer dependencies, creates the writable
directories, fixes `.env` permissions, runs migrations/seeders and rebuilds caches.

## What the FTP deploy does and does not touch

It uploads only tracked repository files from `git archive HEAD`. It deliberately preserves
the server's `.env`, `vendor/`, `public/uploads/`, `storage/` runtime data and
`storage/installed.lock`, and deletes stale `bootstrap/cache/*.php` plus compiled Blade views
so changes take effect immediately.
