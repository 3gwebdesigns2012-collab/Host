#!/usr/bin/env bash
# Sets the production settings of the live site (mail, SnapCashPay, RADIUS bridge token) as GitHub
# secrets/variables and redeploys in place. The deploy patches exactly these keys into the live .env
# and leaves APP_KEY, the database credentials and everything else alone.
#
# Run it on a machine where `gh` is signed in to this repository with permission to manage secrets:
#   bash scripts/configure-production.sh
# Secret values are read without echo and are never written to disk. Press Ctrl-C to skip a prompt.
set -euo pipefail
cd "$(dirname "$0")/.."

command -v gh >/dev/null || { echo 'Install the GitHub CLI (https://cli.github.com) and run: gh auth login' >&2; exit 1; }
gh auth status >/dev/null 2>&1 || { echo 'gh is not signed in. Run: gh auth login' >&2; exit 1; }

read -r -p 'Set the production settings and redeploy the live site? [y/N] ' go
case "$go" in [yY]*) ;; *) echo 'Nothing changed.'; exit 0 ;; esac

# The SMTP EHLO domain defaults to the host in the public APP_URL; mailbox addresses must be real accounts on MAIL_HOST.
mail_ehlo_domain="${MAIL_EHLO_DOMAIN:-}"
if [[ -z "$mail_ehlo_domain" ]]; then
  app_url="${APP_URL:-${SITE_URL:-}}"
  if [[ -z "$app_url" ]]; then
    read -r -p 'Main website URL (APP_URL, e.g. https://example.com): ' app_url
  fi
  if ! mail_ehlo_domain="$(python3 - "$app_url" <<'PY'
import sys
from urllib.parse import urlsplit
url = urlsplit(sys.argv[1].strip())
if url.scheme not in {"http", "https"} or not url.hostname:
    sys.exit(1)
print(url.hostname)
PY
)"; then
    echo 'Set APP_URL or SITE_URL to the public main website URL, or provide MAIL_EHLO_DOMAIN explicitly.' >&2
    exit 1
  fi
fi
mail_username="${MAIL_USERNAME:-}"
if [[ -z "$mail_username" ]]; then
  read -r -p 'Existing SMTP mailbox username (MAIL_USERNAME): ' mail_username
fi
if [[ -z "$mail_username" ]]; then
  echo 'MAIL_USERNAME must be the username of an existing mailbox on MAIL_HOST.' >&2
  exit 1
fi
mail_from_address="${MAIL_FROM_ADDRESS:-$mail_username}"

random_token() {
  if command -v openssl >/dev/null; then openssl rand -hex 32; else python3 -c 'import secrets; print(secrets.token_hex(32))'; fi
}

# RADIUS bridge: the shared token FreeRADIUS (rlm_rest) must send as "Authorization: Bearer <token>".
token="$(random_token)"
gh secret set ACCESS_CONTROL_TOKEN --body "$token"
echo "ACCESS_CONTROL_TOKEN set. Configure FreeRADIUS with:  Authorization: Bearer $token"

# SnapCashPay: the live API and the keys from the SnapCashPay dashboard.
gh variable set SNAPCASHPAY_BASE_URL --body "${SNAPCASHPAY_BASE_URL:-https://snapcashpay.com/api/v1}"
gh secret set SNAPCASHPAY_API_KEY
gh secret set SNAPCASHPAY_WEBHOOK_SECRET

# Mail: use a real mailbox on the configured host (Hostinger: smtp.hostinger.com, port 465, smtps).
gh variable set MAIL_MAILER --body "${MAIL_MAILER:-smtp}"
gh variable set MAIL_HOST --body "${MAIL_HOST:-smtp.hostinger.com}"
gh variable set MAIL_PORT --body "${MAIL_PORT:-465}"
gh variable set MAIL_SCHEME --body "${MAIL_SCHEME:-smtps}"
gh variable set MAIL_USERNAME --body "$mail_username"
gh variable set MAIL_FROM_ADDRESS --body "$mail_from_address"
gh variable set MAIL_EHLO_DOMAIN --body "$mail_ehlo_domain"
gh secret set MAIL_PASSWORD

# Redeploy in place (keeps .env, storage and the database; runs pending migrations).
gh workflow run deploy-hostinger.yml --ref main -f confirm_replace=NO -f bootstrap_admin=NO -f incremental=YES
echo
echo 'Deployment started. Follow it with:  gh run watch'
echo 'The reseller webhook secret of SnapCashPay stays in the console (reseller settings).'
