# MikroTik RouterOS setup for NetBill automation

NetBill provisions hotspot (and optional PPPoE) accounts on MikroTik routers over the RouterOS API (TCP 8728).
This guide covers RouterOS v6 and v7; the commands are identical unless a difference is noted.

**Other hardware:** automatic provisioning uses the MikroTik RouterOS API; selecting another vendor
name in the console does not add support for that device. Tenda and TP-Link devices can be used as
access points behind a MikroTik hotspot, or with a separately managed captive portal. The platform
does not automatically provision their hotspot accounts.

How it works, end to end:

1. A client connects to the hotspot. The router's `login.html` redirects the browser to the NetBill portal
   (`https://<platform>/connect/<sales-point-slug>`) with `login=$(link-login-only)`, `dst=$(link-orig-esc)`,
   `mac`, and `ip` in the query string. The platform host must be in the hotspot **walled garden**.
2. The client pays (M-Pesa STK / SnapCash / voucher) on the portal. NetBill activates the session and
   immediately creates the router account: `/ip/hotspot/user` named `nb-s<session id>` with a derived password,
   `limit-uptime` equal to the remaining validity, profile `nb-pkg-<package id>` (rate limit = package speed, so
   `speed_mbps = 5` becomes `5M/5M`), comment `netbill:<router id>`. If the router opts in to PPPoE, the same
   name/password is added as a `/ppp/secret` with a matching `/ppp/profile`.
3. The portal calls `POST /api/portal/router-login`, receives those credentials, and submits them as a hidden
   HTTP-PAP form to `link-login-only`. The router binds the device (MAC/IP) and redirects to `dst`.
4. When the session is revoked, expires, the client is suspended, or the reseller's subscription lapses, NetBill
   removes the account. Every change is written to `audit_events`
   (`router.session_provisioned`, `router.session_revoked`, `router.provision_failed`,
   `router.login_credentials_issued`).

Scheduling: activation hooks run inline (payment callbacks, voucher redemption, client suspend, privacy erasure).
`platform:reconcile` (every minute) removes accounts for sessions it revokes, and `router:sync` (every five
minutes) makes every enabled router match the platform: it creates missing accounts and deletes router users that
carry NetBill's comment but no longer have a valid session. Routers whose heartbeat agent reports them offline
are skipped, and a router that refuses the connection is not retried for 30 seconds within one run.

## 1. Create a restricted API user

```
/user add name=netbill group=write comment="NetBill provisioning (API only)" password=<strong-password>
/user set netbill allowed-address=<platform public IP>
/ip service set api disabled=no port=8728
```

`allowed-address` should be the public IP the platform connects from (the hosting server). Keep `write` because
NetBill must add/remove hotspot users; if you prefer a narrower group, create one with `read,write,api` policies
only. Register the same credentials under **Routers → credentials** as
`{"username":"netbill","password":"…","services":"hotspot"}` (add `"pppoe"` to `services`, e.g.
`"hotspot,pppoe"`, to manage PPPoE secrets too). Optional keys: `timeout` (seconds, default 4), `port`,
`login_url` (only when the hotspot login endpoint differs from `http://<host>/login`, e.g. behind NAT).

## 2. Make the API reachable from the platform

NetBill usually runs in the cloud, so the router must be reachable from it:

* LAN-only installs (NetBill hosted on the same network): register the router's LAN IP, nothing else needed.
* Remote sites: forward TCP 8728 from the site's public IP to the router, restrict the forward with
  `/ip firewall filter add chain=input action=accept protocol=tcp dst-port=8728 src-address=<platform IP> place-before=0`
  plus a drop rule for other sources, **or** build a WireGuard tunnel between the platform host and the router and
  register the tunnel IP as the router host.

## 3. Hotspot, login method and walled garden

```
/ip hotspot setup            (wizard: interface, address pool, DNS, name)
/ip hotspot profile set [find] login-by=http-pap,http-chap,cookie
/ip hotspot walled-garden add dst-host=<platform hostname>
/ip hotspot walled-garden ip add action=accept disabled=no dst-host=<platform hostname>
```

`http-pap` is required because the portal posts the credentials to `link-login-only` from the browser
(HTTP-CHAP needs `chap-id`/`chap-challenge` served by the router's own login page). Keep `http-chap` if you also
want to allow manual logins on the router page. Replace `<platform hostname>` with the domain clients are sent to.

## Bypass protection: DNS tunnels, VPNs and spoofed addresses

Hotspot customers are accounted per user only while their traffic passes through the hotspot's own path. The usual escapes are (a) a DNS tunnel to an outside resolver on port 53, (b) a VPN over a port the walled garden or the account allows, and (c) a device that configures a static address outside the hotspot pool so it never meets the hotspot at all. The blocks below close all three. They are written for the wizard defaults (`10.5.50.0/24` on the interface you gave `/ip hotspot setup`) — adjust the pool, interface and router LAN address, then paste them into a terminal. The syntax is the same on RouterOS 6 and 7.

```
# 1. Name the pieces once
/ip firewall address-list
add list=hotspot-pool address=10.5.50.0/24 comment="netbill: hotspot address pool"
add list=router-dns address=<router LAN IP> comment="netbill: the only resolver hotspot clients may use"

# 2. Only the router answers DNS for hotspot clients (closes DNS tunnels to public resolvers)
/ip firewall filter
add chain=forward action=accept connection-state=established,related comment="netbill: established first"
add chain=forward action=drop protocol=udp dst-port=53 src-address-list=hotspot-pool dst-address-list=!router-dns comment="netbill: no external UDP resolvers"
add chain=forward action=drop protocol=tcp dst-port=53 src-address-list=hotspot-pool dst-address-list=!router-dns comment="netbill: no DNS-over-TCP"
add chain=forward action=drop protocol=udp dst-port=53 src-address-list=hotspot-pool packet-size=513-65535 comment="netbill: oversized DNS query = tunnel"
add chain=forward action=log log-prefix=netbill-dnstunnel protocol=udp dst-port=53 src-address-list=hotspot-pool packet-size=400-512 comment="netbill: large DNS queries - watch"

# 3. Drop the usual tunnel / remote-access protocols from the hotspot pool
/ip firewall filter
add chain=forward action=drop protocol=gre src-address-list=hotspot-pool comment="netbill: PPTP/GRE"
add chain=forward action=drop protocol=tcp dst-port=1723,1194,22,3389,1080 src-address-list=hotspot-pool comment="netbill: PPTP, OpenVPN-TCP, SSH, RDP, SOCKS"
add chain=forward action=drop protocol=udp dst-port=1701,500,4500,1194,51820-51830 src-address-list=hotspot-pool comment="netbill: L2TP, IPsec, OpenVPN-UDP, WireGuard"
add chain=forward action=drop protocol=50 src-address-list=hotspot-pool comment="netbill: ESP"
add chain=forward action=log log-prefix=netbill-quic protocol=udp dst-port=443 src-address-list=hotspot-pool comment="netbill: QUIC / DoH candidate - switch to drop to forbid DoH"

# 4. Only pool addresses may talk on the hotspot interface (spoofed or hard-coded addresses)
/ip firewall filter
add chain=input action=accept protocol=udp dst-port=67 in-interface=<hotspot interface> comment="netbill: DHCP renewals"
add chain=input action=drop in-interface=<hotspot interface> src-address-list=!hotspot-pool comment="netbill: no foreign addresses on the hotspot interface"
add chain=forward action=drop in-interface=<hotspot interface> src-address-list=!hotspot-pool comment="netbill: hotspot clients must come from the pool"
/ip settings set rp-filter=strict

# 5. Hand out the router itself as DNS so legitimate clients are not caught by rule 2
/ip dhcp-server network set [find] dns-server=<router LAN IP>
```

* The hotspot's own dynamic rules (the `jump` to the `hotspot` chain that enforces login) always sit above static rules, so authenticated users still pass hotspot accounting before reaching the drops, and unauthenticated users are redirected as before.
* The `packet-size` window 513–65 535 bytes catches tunnels that encode data in long queries; 400–512-byte queries are only logged (`/log print where message~"netbill-"`) because some legitimate resolvers use ~500-byte EDNS messages.
* To ship the log lines off the router: `/system logging action add name=netbill target=remote remote=<syslog host>` then `/system logging add topics=firewall action=netbill`. The heartbeat does not carry them yet.
* VPNs that ride on 443 (WireGuard-over-TLS, SSTP, DoH) cannot be told apart from ordinary web traffic by port. For those, add `/ip hotspot walled-garden ip add action=reject dst-host=<vpn host>` entries, or drop QUIC outright as noted above.
* Remove a rule with `/ip firewall filter remove [find comment~"netbill"]` (and `/ip firewall address-list remove [find comment~"netbill"]`) — every line carries a `netbill` comment so you can find them again.

## 4. Redirect the captive portal to NetBill

Open **Files → hotspot/login.html** on the router and replace its content (keep the MikroTik `$(…)` variables
exactly as written; substitute the platform URL and the sales point slug):

```html
<!doctype html>
<html><head><meta charset="utf-8"><title>Connecting…</title>
<script>
  var portal = 'https://<platform hostname>/connect/<slug>';
  var q = '?mac=$(mac)&ip=$(ip)&dst=$(link-orig-esc)&login=$(link-login-only)';
  var err = '$(error)';
  if (err) q += '&error=' + encodeURIComponent(err);
  location.replace(portal + q);
</script></head>
<body><p>Redirecting to the Wi-Fi portal… If nothing happens, click
<a id="c">Continue</a>.</p>
<script>document.getElementById('c').href = portal + q;</script>
</body></html>
```

Notes:

* `login=$(link-login-only)` is the URL the portal posts the login to (`http://<router ip>/login`). It is stored
  in the browser only for the current tab and is never sent anywhere else.
* When the router rejects a login it serves `login.html` again with `error` set; the portal shows that text and
  offers a **Connect this device to the Wi-Fi** button instead of retrying automatically (no redirect loop).
* `alogin.html` (shown after a successful login) can stay as shipped: it redirects to the original destination.

## 5. Verify

1. **Routers** in the reseller console: the row shows `health = online` once the heartbeat agent reports, and
   `enabled` must be on.
2. Buy the cheapest bundle on the portal. Within a second of the payment confirmation the router shows
   `/ip hotspot user print where comment~"netbill"` → one user `nb-s<id>`, and the browser lands on the
   original destination.
3. Suspend the client in the console (Clients → status). The user disappears from the router immediately.
4. `audit_events` lists `router.session_provisioned` / `router.session_revoked` with the router id.

Troubleshooting:

| Symptom | Check |
|---|---|
| `router.provision_failed` with `unreachable` | API port open from the platform, `allowed-address`, credentials, router not behind CGNAT |
| `RouterOS: failure: already have such name` | A stale user with the same name exists; the next `router:sync` removes it |
| `no such command` on `/ppp/…` | PPP package not installed — drop `pppoe` from `services` |
| Router refused login: `invalid username or password` | HTTP-PAP disabled in the hotspot profile, or the user was removed by a revoke |
| Login works but no internet | `address-pool`/NAT of the hotspot profile; NetBill profiles copy `address-pool` and `shared-users` from the router's `default` profile |

## 6. Running the scheduler without CLI access

Shared hosts that cannot run `php artisan schedule:run` call the scheduler over HTTPS once a minute from any cron
service (hPanel cron, UptimeRobot, cron-job.org …):

```
POST https://<platform hostname>/api/system/scheduler
Authorization: Bearer <CRON_TOKEN>       (same token as detect.php?cron=1, at least 32 characters)
```

The endpoint runs `platform:reconcile` and `router:sync` and returns only exit codes and timing. It answers 404
while `CRON_TOKEN` is unset or shorter than 32 characters, and 401 for any other token.

## Fair Usage Policy: throttling after the data cap

A package may carry a data cap (`data_cap_mb`, MB) and an optional `throttle_speed_mbps` — the speed a customer keeps after using the cap (default: a tenth of the package speed, at least 1 Mbps). The platform compares the session's `bytes_in + bytes_out` (updated by every RADIUS accounting packet) with the cap:

* under the cap the hotspot user / PPPoE secret points at profile `nb-pkg-{id}` (`speed/speed`);
* once the cap is used up the platform creates profile **`nb-pkg-{id}-fup`** (`throttle/throttle`), re-points the account at it, stamps `client_sessions.throttled_at` and writes the audit event `session.fair_usage_throttled`. This happens immediately on the accounting packet that crosses the cap and is re-applied by the five-minute `router:sync` pass;
* the account goes back to the full-speed profile if usage drops below the cap again (e.g. a new bundle).

Sessions are never disconnected by the FUP check — only slowed.

## Why sessions end (disconnection reasons)

`client_sessions.ended_reason` is filled on every path that ends a session and is shown in **Network → live sessions** (`GET /api/sessions/live`): `accounting_stop` (the router sent a RADIUS stop), `payment_or_license_invalid` (accounting for a session whose payment/licence is no longer valid), `admin_disconnect` (**Disconnect** in the dashboard), `expired` (bundle ran out — reconcile pass), `client_suspended` (client suspended), `payment_failed` (M-Pesa / SnapCash reversal or failure) and `personal_data_erased` (privacy erasure).

## Static IP addresses for customers

A client can keep one address across sessions (`isp_clients.static_ip`, unique within the reseller; set it in the dashboard under **Clients → Static IP / MAC** or with `PATCH /api/reseller/clients/{id}`). On the next sync the platform:

* adds a **`/ip/hotspot/ip-binding`** row (`type=regular`, `address=<static ip>`, `mac-address=<client MAC>`, `comment=netbill:static:<client id>`) so the customer's device always receives that address while still logging in through the hotspot — this needs the client's MAC on file (lower-case is fine; the platform stores it upper-case);
* sets **`remote-address`** on the PPPoE secret `/ppp/secret` (`nb-s{session id}`) when the router also runs PPPoE;
* removes the binding again when the IP is cleared or the MAC is dropped, and re-applies all of this on every five-minute pass. Audit events: `router.static_ip_bound`, `router.static_ip_released`.

Addresses must come from a pool the router hands out (hotspot address pool or a routed range); the platform does not validate that, so keep a side record of the range you reserve for static customers.

## Bulk transfer between routers

Every valid session is provisioned on **every** enabled router of the reseller (same `nb-s{id}` credentials), so customers can roam; `client_sessions.isp_router_id` is the *primary* router used by the immediate post-payment hook and by per-router reports. `POST /api/reseller/routers/transfer` repoints that primary router for a batch (`from_router_id`, `client_ids` or `all`, optional `include_ended`) and runs `syncSessionOnRouter` for each session against the target, returning `{transferred, provisioned_on_target, outcomes}`. The next `router:sync` pass (five minutes) reconciles anything the target could not accept.

## Configuration snapshots and rollback (8.07)

`router:snapshots` runs nightly at 02:30 through the scheduler (and can be run by hand with `--force`). For every enabled
router with API credentials it calls `/export hide-sensitive` (RouterOS masks passwords and keys), hashes the text and
stores a new `router_config_snapshots` row **only when the hash differs from the previous snapshot** — so an untouched
router never produces a row, while a change anywhere in the configuration does. The last 20 snapshots per router are kept.

| Endpoint | Who | What |
|---|---|---|
| `GET /api/reseller/routers/{id}/snapshots` | any member | newest-first list with trigger, lines, object counts (ppp secrets, hotspot users, profiles, firewall/NAT rules, leases, queues, VLANs, RADIUS clients) |
| `POST /api/reseller/routers/{id}/snapshots {force?}` | operator+ | capture now; `201` with the snapshot when stored, `200` with `created:false` when nothing changed; `502` when the router is unreachable, `422` when it refuses `/export` |
| `GET /api/reseller/routers/{id}/snapshots/diff?from=&to=` | any member | line-level diff (added / removed / unchanged) between two snapshots |
| `GET /api/reseller/routers/{id}/snapshots/{snapshot}` | any member | the snapshot as a downloadable `.rsc` text file |
| `DELETE /api/reseller/routers/{id}/snapshots/{snapshot}` | manager+ | delete one snapshot |

The restricted API user from section 1 needs the `read`, `write`, `policy` and `api` policies plus the `sensitive` policy
to run `/export` (RouterOS refuses `/export` without `sensitive`; with `hide-sensitive` the output is still masked).
Nothing is pushed back to the router automatically: restoring is a manual, reviewed step — download the `.rsc`, read it,
and either paste it into a terminal session (Winbox → New Terminal) or run it from a script with `/system script`.
Remove the `#` comment lines first if your RouterOS version is older than 6.44.
