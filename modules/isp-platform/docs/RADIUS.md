# RADIUS integration (feature 8.06)

NetBill is a Laravel application served over HTTPS; it does not open UDP sockets or run a daemon. RADIUS
authentication for WLAN (PPPoE / IPoE via Mikrotik or a FreeRADIUS box) and hotspot (CoovaChilli, Mikrotik
Hotspot, Aradial) is therefore delivered as a **router-side proxy**: the RADIUS server that terminates UDP on
the router or NAS forwards each request to NetBill over HTTPS through FreeRADIUS' `rlm_rest` module, and
NetBill answers with the attribute lists FreeRADIUS needs. The decision itself is the same rule the captive
portal uses (`App\Services\Access\AccessGate`): a session is authorised only when its payment succeeded, the
client is active, the reseller is active or trialing and the bundle has not expired.

## Endpoints

All three are `POST`, JSON body, authenticated with the shared bridge token:

```
Authorization: Bearer <ACCESS_CONTROL_TOKEN>
```

`ACCESS_CONTROL_TOKEN` is the same value the router heartbeat and the `/api/radius/accounting` bridge use
(`config/services.php` → `services.access_control_token`). Keep it at least 32 random characters.

| Endpoint | FreeRADIUS section | Purpose |
|---|---|---|
| `POST /api/radius/authorize` | `recv Access-Request` | Verify `User-Name` + `User-Password`, return `control` (Auth-Type Accept/Reject) and `reply` attributes (`Session-Timeout`, `Idle-Timeout`, `Mikrotik-Rate-Limit`, `WISPR-Bandwidth-Max-Up/Down`, `Mikrotik-Total-Limit`, `Reply-Message`). |
| `POST /api/radius/post-auth` | `send Post-Auth-Type` | Bind the session to the router that served it (`Called-Station-Id` / `NAS-IP-Address` matched against `isp_routers.host`) and record the framed IP address. |
| `POST /api/radius/acct` | `recv Accounting-Request` | Standard attribute names (`Acct-Status-Type`, `Acct-Input-Octets`, `Acct-Output-Octets`, `Framed-IP-Address`) → session byte counters, expiry on `Stop`, revocation when the underlying payment is no longer valid, fair-usage throttling check. Replies `disconnect_required: true` when the NAS must drop the session. |

`POST /api/radius/accounting` (older captive-portal bridge that takes the raw session token) remains available.

## Credentials seen by the NAS

| Field | Value |
|---|---|
| `User-Name` | `nb-s{session_id}` — e.g. `nb-s4318` |
| `User-Password` | first 20 hex chars of `HMAC-SHA256(username . "|" . sha256(session_token), APP_KEY)` — `App\Services\Routeros\RouterUserCredentials::password()` |

The password is derived, never stored, and the portal can show it for manual login (the same pair is
provisioned as the Mikrotik PPP/hotspot user). CHAP/MS-CHAP is not supported because the platform only ever
holds an HMAC of the token; configure the NAS to use PAP inside the trusted link between NAS and FreeRADIUS.

If `Calling-Station-Id` is present and the session is locked to a MAC (`client_sessions.mac_address`), the
authorize call rejects a different device with `Reply-Message: "This bundle is locked to the device that
bought it."`.

## FreeRADIUS 3 configuration

`mods-enabled/rest`:

```conf
rest {
    connect_uri = "https://netbill.example.co.ke"
    tls { ca_file = /etc/ssl/certs/ca-certificates.crt }
    authorize {
        uri = "${..connect_uri}/api/radius/authorize"
        method = post
        body = json
        tls = tls
        header = "Authorization: Bearer REPLACE_WITH_ACCESS_CONTROL_TOKEN"
        tls_require_client_cert = no
    }
    post-auth {
        uri = "${..connect_uri}/api/radius/post-auth"
        method = post
        body = json
        header = "Authorization: Bearer REPLACE_WITH_ACCESS_CONTROL_TOKEN"
    }
    accounting {
        uri = "${..connect_uri}/api/radius/acct"
        method = post
        body = json
        header = "Authorization: Bearer REPLACE_WITH_ACCESS_CONTROL_TOKEN"
    }
}
```

`sites-enabled/default` — inside the `authorize {}` block add `rest` (before `pap`, after `preprocess`), and
inside `post-auth {}` and `accounting {}` add `rest`. Remove or keep `files`/`pap` as you prefer; when `rest`
sets `control:Auth-Type := Accept` FreeRADIUS skips the remaining checks. The `Accept`/`Reject` decisions come
from the `control` list NetBill returns; the `reply` list is merged into the Access-Accept.

FreeRADIUS' `rlm_rest` JSON mode posts the request attributes as a JSON object with the standard attribute
names (`User-Name`, `User-Password`, `Calling-Station-Id`, …). NetBill also accepts the lower-case
`username`/`password` form for gateways that translate them.

### Mikrotik as NAS

```
/radius add service=ppp,hotspot address=<freeradius-ip> secret="<radius secret>" timeout=3s
/radius incoming set accept=yes
/ppp profile set *0 use-radius=yes
/ip hotspot profile set *0 use-radius=yes
```

Mikrotik rate-limit attributes (`Mikrotik-Rate-Limit`, `Mikrotik-Total-Limit`) are honoured directly by RouterOS;
`WISPR-Bandwidth-Max-*` is included for CoovaChilli-based hotspots. The vendor dictionary must be present on the
FreeRADIUS box (`share/freeradius/dictionary/dictionary.mikrotik`).

### CoovaChilli hotspot

`/etc/chilli/config`: `HS_RADIUS=<freeradius-ip>`, `HS_RADIUS2=<freeradius-ip>`, `HS_UAMSECRET`, `HS_RADSECRET`
set to the RADIUS secret. The captive portal flow (`/hotspot/{slug}` and `/api/portal/{slug}/checkout`) remains
the primary way customers buy bundles; RADIUS only carries the authentication.

### The client dashboard is hotspot-only

`/client/dashboard` and `/client/billing` are not public pages: `App\Support\HotspotNetwork` decides whether the
calling device is on a customer network, and `client.hotspot` (`EnsureClientOnHotspot`) keeps the dashboard closed
for anything else — an off-network visitor gets the "connect to your network" panel, never a dashboard or a
directory of customer networks (`GET /api/portal/networks` answers 403 off-network). "On the network" means one of:

1. the router's captive redirect just landed on `/connect/{slug}` (`?login=…&mac=…&ip=…`), which makes the portal
   set the `netbill_hotspot` cookie (12 h) for that network;
2. that cookie is still valid for an active sales point;
3. a live `client_sessions` row (RADIUS accounting) holds the caller's IP or MAC.

A device that is on the network but has no client session yet is sent to its network's captive portal to sign in
and pay; the portal's "Open customer dashboard" link then lands on the dashboard for that connection.

## Disconnect (CoA / Disconnect-Request)

`vendor/radius/Radius.php` (pure PHP, no dependencies) sends a standard RFC 5176 Disconnect-Request to the NAS
when a router with a `radius_secret` is configured. `RadiusController::forceDisconnect` currently marks the
session revoked in NetBill and reports `router_disconnect_sent: false`; wiring the packet send is a follow-up
once the NAS secret is stored on the router record.

## Operational notes

- Every endpoint is throttled per IP (`throttle:600,1`): a busy NAS may retry, a misconfigured one cannot flood.
- Password mismatches are logged as `radius.password_mismatch` with the session id only (no credential material).
- Accounting writes are idempotent: byte counters only ever increase, `Stop` is applied once.
- The bridge token is a deployment secret. Rotate it in `.env` and in the FreeRADIUS `rest` module together.
