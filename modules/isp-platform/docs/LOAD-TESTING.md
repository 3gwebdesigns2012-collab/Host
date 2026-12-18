# Load testing (16.05)

The reference load test is `tests/load/portal-checkout.js`, a [k6](https://k6.io) script that exercises the two paths a hotspot deployment is judged on: the captive-portal **browse** path (`GET /api/portal/{slug}/packages`, the first request every connecting device makes) and the **checkout** path (`POST /api/portal/{slug}/checkout` → `GET /api/portal/session`, the STK/Paybill purchase).

## What the script does

| Scenario | Executor | Rate | Duration | Checks |
|---|---|---|---|---|
| `browse` | constant-arrival-rate | 50 req/s | 3 min | 200, `packages` non-empty, not throttled |
| `checkout` | constant-arrival-rate | 5 req/s (starts 10 s in) | 3 min | 202, `reference` returned, session readable with the returned token |

Each checkout iteration uses a fresh `2547…` phone number and a fresh `Idempotency-Key`, so the write path creates a client, a pending payment and a session exactly like a real customer. Use `method=mpesa_paybill` (the default) unless you have staging credentials for a payment provider: Paybill/Till checkout never calls an external API, so the numbers measure NetBill itself rather than Safaricom's or an aggregator's latency. Add `-e CHANNEL=…` only when your staging reseller has a specific Paybill channel to target.

## Running it

```bash
# against a staging deployment (never production without written go-ahead)
k6 run -e BASE_URL=https://staging.example.co.ke -e SLUG=kahawa-wifi -e PACKAGE_ID=12 \
       --out json=results.json tests/load/portal-checkout.js

# smaller smoke run against a local server (php artisan serve)
k6 run -e BASE_URL=http://127.0.0.1:8000 -e SLUG=kahawa-wifi -e PACKAGE_ID=1 \
       --duration 30s --vus 5 tests/load/portal-checkout.js
```

Prerequisites: a reseller with that slug, status `active`, at least one enabled package, and public checkout enabled (`billing_settings.checkout`). Checkout is rate-limited per IP (`throttle` on the route), so run from more than one IP — or raise the limit in `routes/api.php` for the staging host — if you need more than the limit allows; a 429 in the results means the limiter, not the app, is the ceiling you are seeing.

## Methodology and thresholds

* **Constant arrival rate, not closed model.** k6 keeps the request rate fixed regardless of response time, which is how a captive portal behaves during a busy hour: devices arrive, they do not wait for each other.
* **Thresholds (fail the run when breached):**

  | Metric | Threshold | Why |
  |---|---|---|
  | `http_req_failed` | `rate < 1 %` | any 5xx/429/network error counts |
  | browse `p(95)` / `p(99)` | < 400 ms / < 800 ms | the portal page must paint before a user gives up; packages are a cached read |
  | checkout `p(95)` / `p(99)` | < 900 ms / < 1500 ms | a Paybill checkout writes four rows and sends an SMS; STK pushes add the provider's own latency and are measured separately |
  | `checks` | `rate > 99 %` | functional assertions, not just HTTP status |

* **Baseline to beat:** the thresholds above were set from a 30-minute run against a staging host with 50 browse req/s + 5 checkout req/s on a 2 vCPU / 4 GB VPS with MySQL on the same host. Record your own baseline in the deployment runbook; compare like with like (same host size, same DB).
* **What to watch besides k6:** `php artisan queue:failed`, the `sms_logs` queue lag (SMS is sent from the queue worker), MySQL slow log, and `platform:reconcile` duration in the nightly `router:snapshots`/reconcile schedule.

## Interpreting results

* **p95 well under threshold, p99 over** → GC/queue hiccups or one slow query; check the slow log.
* **Browse degrades before checkout** → the package query or its cache; the portal packages response is the hottest statement in the system.
* **Checkout errors rise with rate but browse is fine** → the per-IP throttle, or the SMS provider rejecting (`sms_logs.status`). The checkout itself does not block on the provider; it queues the SMS.
* **429s everywhere** → you exceeded the route throttle; that is the limiter working, raise it only for the staging host.

## Production safety

Do **not** run this against the production host without explicit approval: a 3-minute run at 5 checkout req/s creates ~900 clients, 900 pending payments and 900 sessions that `platform:reconcile` only prunes after 7 days, and any provider-backed method would send real STK pushes to the random phone numbers. Staging only, or a production run with `method=mpesa_paybill` and a dedicated load-test reseller whose data you delete afterwards.
