# Additional payment aggregators (feature 7.13)

Besides the first-class SnapCashPay and M-Pesa Daraja integrations, the platform ships **config-described adapters**
for five more Kenyan aggregators. An adapter is a profile in `config/aggregators.php` — base URL per environment,
authentication, request-body template, response reference lookup, callback signature scheme and payload field
paths — consumed by two small services:

| Piece | Role |
|---|---|
| `App\Services\Payments\AggregatorProfile` | pure helpers: credentials lookup, required keys, body/header rendering, dotted-path lookup, status mapping, callback verification, callback URL, readiness |
| `App\Services\Payments\AggregatorClient` | sends the STK-push style collection request (`Http`), including the OAuth2 client-credentials exchange Kopo Kopo needs; returns the provider reference |
| `App\Services\Payments\AggregatorWebhook` | authenticates the callback per profile, normalises it to one canonical event (`state`, `reference`, `amount_minor`, `receipt`, `phone`), records it in `webhook_inbox` (idempotent), then runs the **same** state machine SnapCashPay uses (`ProcessSnapCashEvent::handleFor`) |

The rule shared with every other provider on the platform: **an accepted push is never a payment.** The checkout
creates a `billing_payments` row in `processing`; access is activated only when a verified callback (or a status
check) reports success **and** the amount matches the package price.

## Providers

| Code | Collection endpoint | Auth | Callback authentication | Channels |
|---|---|---|---|---|
| `payhero` | `POST https://backend.payhero.co.ke/api/v2/payments` (`amount`, `phone_number` 07…, `channel_id`, `provider: m-pesa`, `external_reference`, `callback_url`) | HTTP Basic, token as username | `x-payhero-signature` = HMAC-SHA256 of raw body (`webhook_secret`); Daraja-shaped payload (`ResultCode`, `Amount`, `MpesaReceiptNumber`, `PhoneNumber`, `ExternalReference`) | M-Pesa |
| `paystack` | `POST https://api.paystack.co/charge` (`email`, `amount` in minor units, `currency`, `reference`, `mobile_money: {phone, provider: mpesa\|atl}`) → `data.status: pay_offline` | Bearer `secret_key` | `x-paystack-signature` = HMAC-SHA512 of raw body with the **secret key**; `event: charge.success`, `data.{reference,amount,status}` | M-Pesa, Airtel Money |
| `intasend` | `POST https://payment.intasend.com/api/v1/payment/mpesa-stk-push/` (`amount`, `phone_number`, `api_ref`); sandbox `https://sandbox.intasend.com` | Bearer `secret_key` | shared `callback_token` in the URL (`&token=…`) — IntaSend's signature scheme is not documented publicly, so unsigned callbacks are refused | M-Pesa |
| `iotec` | `POST {base}/v1/payments/stk` | Bearer `api_token` | shared `callback_token` in the URL (as above) | M-Pesa |
| `kopokopo` | `POST https://api.kopokopo.com/api/v2/incoming_payments` (`payment_channel: M-PESA STK Push`, `till_number`, `subscriber`, `amount: {currency, value}`, `metadata.reference`, `_links.callback_url`) → `201` + `Location`; OAuth2 client-credentials token from `/api/v1/oauth/token` (cached 25 min); sandbox `https://sandbox.kopokopo.com` | OAuth2 (`client_id`, `client_secret`) | `X-KopoKopo-Signature` = HMAC-SHA256 hex of raw body with the **client secret**; topics `stk_payment_received_webhook`, `buygoods_transaction_received` | M-Pesa |

Sources: PayHero developer docs (`docs.payhero.co.ke`, "Initiate MPESA STK Push"), Paystack payment-channels and
Kenya mobile-money docs, Kopo Kopo API guides ("Receive funds via MPESA stk", "Validating webhooks"), IntaSend
payments API page. IntaSend and iotec callback authentication could not be verified from public documentation;
those profiles therefore require a callback token and must be validated with the provider before go-live.

## Enabling an aggregator

1. **Platform admin** enables the catalogue entry (`PUT /api/admin/payment-methods/{id}/switch` for the
   `payhero` / `paystack` / `intasend` / `iotec` / `kopokopo` row). The seeder creates them globally disabled.
2. **Reseller** opens *Payment methods → More aggregators* on the dashboard. The panel shows, per provider, the
   channels, which keys are required, the callback URL to register with the provider and whether the stored
   credentials are complete (`GET /api/reseller/payment-aggregators` → `ready`, `missing`).
3. Register the callback URL with the provider (dashboard or API), e.g.
   `https://<host>/api/webhooks/paystack?provider=paystack&scope=<reseller-slug>` (for IntaSend/iotec the URL
   ends in `&token=<callback_token>`).
4. Store the credentials (`PUT /api/reseller/payment-methods/{code}` with `{credentials: {...}}`; encrypted at
   rest, never echoed back — the listing only shows key names).
5. Customers choose the method on the portal (`POST /api/portal/{slug}/checkout` with `method` = the code).
   Checkout refuses the method until every required key **and** the callback secret/token are present.

## Adding a provider without new code

Add an entry to `config/aggregators.php` with `environments`, `collection` (`path`, `auth`, `body`,
`reference_key` / `reference_header`, `status_key`, `accepted_status`, `amount_units`) and `webhook`
(`signature` = `hmac_sha256_body` | `hmac_sha512_body` | `callback_token`, `status_path`, `status_map`,
`reference_path`, `amount_path`, `amount_units`, optional `receipt_path`, `phone_path`), run the catalog seeder
so the row exists, then enable it as above. If the provider's signature scheme is not one of the three, extend
`AggregatorProfile::verifyCallback()`.

## Limits

- Callbacks are reseller-scoped: a payload for `scope=<slug>` is only matched against that reseller's payments.
- The operator-initiated checkout (`POST /api/reseller/clients/{id}/checkout`) stays on SnapCashPay; aggregator
  adapters are exposed on the customer portal, where the callback flow is the activation path.
- Amount units differ per provider and are declared per profile (Paystack: minor units both ways; the others:
  major units).

## SnapCashPay contract (feature 7.05)

SnapCashPay ("Snap Pay") is a first-class provider (not config-described). Its **Merchant API v1** (`https://snapcashpay.com/docs`, API version `2026-11-19`) lives on `https://snapcashpay.com/api/v1` (live, keys `sk_live_…`) and `https://uat.snapcashpay.com/api/v1` (sandbox, keys `sk_test_…`); a key only works on its own host. The host is derived from the reseller's saved `environment`, never from a hard-coded list. A `base_url` saved by an earlier release is migrated to the right host (`api.snapcashpay.com` → live, `sandbox-api.snapcashpay.com` → sandbox — those WooCommerce "platform API" hosts do not resolve and answered the 404 customers saw); a support-issued `base_url` is honoured only when it is HTTPS on a `*.snapcashpay.com` host.

| Step | Call | Notes |
| --- | --- | --- |
| Checkout | `POST collections` with `Idempotency-Key` (8–64 chars `[A-Za-z0-9_-]`, sanitised by `SnapCashPayClient::idempotencyKey()`) | Body from `SnapCashPayClient::collectPayload()`: `amount` (**whole shillings**, integer — prices with cents are refused 422 before any request), `currency`, `phone` (2547…), `network` (`mpesa_ke`/`airtel_ke` — Telkom Money is not a Snap Pay network and is shown as unavailable), `client_reference` (`NB-…`, our reference, echoed on every webhook), `description` (≤120 chars), `notify_url` (`/detect.php?provider=snapcashpay&scope={slug}`). Answers **202** with the collection object (`reference SNP-…`, `status processing|succeeded|failed|expired|reversed`, `failure_code`, `failure_reason`). |
| Status | `GET collections/{ref}` | Used to verify a success callback that carries no amount before anything is credited. |
| Wallet | `GET balance` | `{currency, balance, balance_minor, balances[{currency, balance, available}]}` — the reseller console's *SnapCashPay balance* button shows every currency. |
| Lookup | `POST accounts/lookup {phone, country, network?}` | Reseller console *Check number*. |
| Rates | `GET rates?from&to&amount` | Reseller console. |
| Transactions | `GET collections` / `GET transactions` | Reseller console (paginated). |

Credentials per reseller: `api_key`, `webhook_secret`, `environment` (`sandbox`|`live`). A key that does not match the environment (`sk_test_…` on live, `sk_live_…` on sandbox) is refused when saved and by *Test connection*, in plain words.

**The answer decides the message.** A 4xx from `collections`, or a **202 whose collection is already `failed`** (the network refused the prompt: `insufficient_funds`, `not_registered`, `wrong_pin`, `payer_rejected`…), is definitive: the `billing_payments` row is set to `failed` with `provider_error` stored, and checkout answers **502 `{status: "failed", message: "No payment prompt was sent and nothing has been charged. SnapCashPay refused the request (HTTP 422 · validation_failed): <provider message>. Try again or choose another payment method."}`** — the provider's text is stripped of HTML (its non-API 404 is an HTML page) and the portal shows it, then clears the idempotency key so a retry or another method gets a fresh key. A 429 (three prompts in ten minutes / ten per day per number) is definitive too and quotes the provider's `Retry-After`. A timeout, DNS failure or 5xx is ambiguous (the prompt may have been pushed): the row stays `processing`, checkout answers 202 with a "could not confirm … may not have been sent" message, and the normal callback/expiry path finishes it. Nothing is ever retried automatically.

**Callbacks.** `POST /detect.php?provider=snapcashpay&scope={slug}` (or `/api/webhooks/snapcashpay?scope={slug}`). Snap Pay signs every delivery with `X-Snap-Signature-V2: t=<unix>,v1=<hex HMAC-SHA256 of "t" + "." + raw body>` (a second `v1` while the signing secret is being rolled — either may match) and, for older integrations, `X-Snap-Signature: sha256=<hex HMAC-SHA256 of the raw body>`; both are accepted, a `t` older than **5 minutes** is a replay and refused 401, and the signature is verified against the raw body before the JSON is parsed. The envelope is `{event, event_id, created_at, occurred_at, livemode, merchant, data:{object:"collection", reference (Snap Pay's, SNP-…), client_reference (ours, NB-…), status, event_status, amount (decimal string), currency, fee, net, network, failure_code, failure_reason, network_receipt, channel}}`; `X-Snap-Event-Id` is kept in `webhook_inbox` so retries are acknowledged without side effects. Events `payment.pending|processing|succeeded|failed|expired|reversed` (and the earlier `transaction.*` names) drive the payment state machine; the payment is matched on `client_reference` first, then `merchant_reference`, `transaction_ref`, `reference`, `order_id`, `order_key` (top-level, `data`, `payment` or `transaction`). A success must carry `amount` (or `amount_minor`) equal to the expected amount and the same currency, or the amount is fetched from `collections/{ref}`; otherwise nothing is credited and the row is left for expiry/reconciliation. **`expired` is not final:** Snap Pay may deliver a late `payment.succeeded` (or `payment.failed`) for an expired prompt, and the session is activated (or closed) accordingly; a record is never moved back from `succeeded|failed|reversed`. Access is enabled only after a verified callback for the exact amount; the answer is 2xx within seconds so the provider does not retry. Reconciliation (`GET collections/{ref}`) also runs from the console's payment page and the `?cron` expiry sweep.
