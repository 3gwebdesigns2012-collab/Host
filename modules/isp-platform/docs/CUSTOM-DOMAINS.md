# Add-on domains

A reseller attaches their own domain (for example `wifi.kahawamtaani.co.ke`). Once the platform has
verified that the reseller owns it and that it points at the platform, that domain serves **the reseller's
portal from its root** and everything the reseller sells is branded for it.

## What a customer sees on the reseller's domain

| Path | Answered with |
|---|---|
| `/` | The reseller's captive portal (the portal bound to the domain, or their first active portal) |
| `/connect/{slug}` | Only that reseller's own portals |
| `/api/portal/…` | Only that reseller's portals; a customer session token works only for the reseller that issued it |
| `/client/dashboard`, `/client/billing` | The customer account pages, for that reseller's network |
| `/login`, `/dashboard`, `/reseller/…`, `/security`, `/mfa` | The reseller's console, branded with their business name |
| `/privacy`, `/terms` | Legal pages written for the reseller's business |
| `/support` | Who to contact about the service sold on this domain |
| `/hotspot/preview/{template}` | The template picker's sample preview (only while the console is served on reseller domains) |
| `/robots.txt`, assets, branding images, service worker | Served as usual |

The platform's own pages — marketing site, pricing, sign-up, administrator console, public APIs — are **not**
served from a reseller's domain (they answer 404). A domain that is registered but not verified, suspended, or
whose reseller is inactive shows a short notice instead of a portal.

`www.<domain>` is redirected (301) to the registered domain.

## What changes when a domain goes live

The moment a domain has served its portal, the addresses handed to customers use it instead of the platform's:

- the link in every SMS, WhatsApp and e-mail message (`{portal_url}` in the message templates) becomes the domain's front page;
- the QR code for posters and the counter (`/api/reseller/themes/qr`, `/api/reseller/ext/qr/router.svg`) encodes `https://<domain>/`;
- a MikroTik router's captive redirect and the RADIUS / PPPoE `WISPr-Redirection-URL` point at the domain.

**Re-sync the routers after a domain goes live** (console → Routers → *Sync hotspot profiles now*): the redirect page
and its walled-garden entries are written on the router when it is provisioned or synced, so a router that was set up
earlier keeps sending guests to the platform address until it is synced again. A suspended domain, or one that has
not served its portal yet, is never handed out.

## How a reseller sets it up (console → Custom domains)

1. **Add the domain** and choose the portal it serves.
2. **Prove ownership:** create a TXT record for the domain (or for `_remitova.<domain>`) with the value shown,
   then press **Verify**.
3. **Point it at the platform:** create a CNAME for the domain to the target shown in the console
   (`CUSTOM_DOMAIN_CNAME`, by default the host in `APP_URL`). An `A` record for one of the platform's own
   addresses also works but breaks when the address changes.
4. **Press Check.** The platform resolves the domain and then asks `https://<domain>/.well-known/netbill-probe`
   for its marker. When both succeed the domain is **live** and the console links to it.
5. If Check says *waiting for HTTPS*, the domain already points at the platform but the web server has no
   certificate for it yet — see below.

Add-on domains are part of the Growth and Enterprise plans (a plan may set `custom_domain` in its
`platform_plans.limits` JSON; without that flag the plan code decides). A reseller can attach up to
`CUSTOM_DOMAIN_MAX` domains (default 5).

## What the platform owner has to do once: let the web server answer for the domain

The application answers any `Host` it is given, but the web server in front of it has to (a) pass requests for
the domain to the application and (b) have a certificate for it.

- **Pass requests through.** On shared hosting (Hostinger / cPanel) add the domain as an *addon* or *parked*
  domain that points at the same document root as the platform. On a VPS use a catch-all `server_name _;`
  block with the same `root` and front controller.
- **Issue a certificate.** One of:
  - the hosting panel's AutoSSL / Let's Encrypt, after the domain was added in the panel;
  - `acme.sh` or `certbot` with an HTTP-01 hook that stores the answer through the platform (below) before
    validation, so the challenge is served by the application on the custom domain;
  - Caddy with on-demand TLS, using the ask endpoint below.

The application never marks a domain live on DNS alone: it only does so after HTTPS answers with a valid
certificate for that exact name and the platform's marker.

### TLS helpers (need `CUSTOM_DOMAIN_TLS_SECRET`)

Send the secret as `X-Netbill-Tls-Secret` (or as a bearer token). With no secret configured the endpoints
answer 404.

| Endpoint | Purpose |
|---|---|
| `GET /api/internal/tls/allowed?domain=<host>` | `200` when the domain is a verified, unsuspended domain of an active reseller with an active portal, else `404`. Caddy's `on_demand_tls.ask` can call this. |
| `POST /api/internal/acme/challenges` | `{domain, token, key_authorization, expires_in_minutes?}` — store the answer to an HTTP-01 challenge. Only for a **verified** domain. |
| `DELETE /api/internal/acme/challenges/{token}` | Remove an answer. |
| `GET /.well-known/acme-challenge/{token}` | The answer the certificate authority fetches (public). |

Set `APP_URL` to the public main website origin used by the application, without a trailing slash. Export it for the ACME hook and make the same value available to Caddy.

`acme.sh` example:

```sh
# Set this to the platform's public main website URL (the Laravel APP_URL).
export APP_URL=https://your-main-website.example
# --deploy-hook, after the challenge file was written to disk:
curl -fsS -X POST "$APP_URL/api/internal/acme/challenges" \
  -H "X-Netbill-Tls-Secret: $CUSTOM_DOMAIN_TLS_SECRET" -H 'Content-Type: application/json' \
  -d "{\"domain\":\"$Le_Domain\",\"token\":\"$(basename "$Le_Webroot/.well-known/acme-challenge/"*)\",\"key_authorization\":\"$(cat "$Le_Webroot/.well-known/acme-challenge/"*)\"}"
```

Caddy example:

```caddyfile
wifi.kahawamtaani.co.ke {
    tls {
        on_demand
        ask {$APP_URL}/api/internal/tls/allowed
    }
    reverse_proxy 127.0.0.1:8000
}
```

## White label

A reseller with an active `whitelabel_licenses` record that has **Remove “Powered by” badge** switched on gets
a portal footer and a privacy notice without the platform's name. Manage licences in the administrator console
under *Reseller network → White-label licenses*.

## Administration

*Reseller network → Add-on domains* lists every domain with its reseller, portal, DNS and TLS state. The
administrator can **Suspend** a domain (it shows a notice instead of the portal), **Resume** it and re-run the
check. Endpoints: `GET /api/admin/custom-domains`,
`POST /api/admin/custom-domains/{id}/suspend|resume|probe`.

## Configuration

| Variable | Default | Meaning |
|---|---|---|
| `CUSTOM_DOMAIN_CNAME` | host of `APP_URL` | The CNAME target shown to resellers and matched by the DNS check |
| `CUSTOM_DOMAIN_MAX` | `5` | Domains per reseller |
| `CUSTOM_DOMAIN_CACHE_SECONDS` | `60` | How long a host → reseller lookup is cached (changes in the console clear it at once) |
| `CUSTOM_DOMAIN_CONSOLE` | `true` | Serve `/login` and the console from reseller domains as well as the portal |
| `CUSTOM_DOMAIN_TLS_SECRET` | *(empty)* | Shared secret for the TLS helpers; empty keeps them switched off |

## Troubleshooting

| Symptom | Cause |
|---|---|
| “This domain is not connected yet” | The TXT record is not verified yet, the domain is suspended, the reseller is not active, or the reseller has no active portal |
| Check: *No DNS record … yet* | The domain does not resolve; create the CNAME |
| Check: *The CNAME points at …, not at …* | The domain points somewhere else |
| Check: *waiting for HTTPS* | DNS is right; the web server still needs a certificate for the domain |
| Check: *answers over HTTPS, but not from this platform* | Another server answers on that name |
| The portal works on the platform's domain but not on the custom one | The web server does not pass requests for the domain to the application (addon domain / catch-all vhost missing) |
