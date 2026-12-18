# Remitova API Reference

The current platform APIs cover identity, blog content, payments, client account reads, service ordering, support tickets, approved email delivery and platform health. The legacy-route middleware returns HTTP 410 for its explicitly matched marketplace API resources; this is not proof that every historical endpoint has been exhaustively retired, so audit `routes/api.php` before relying on a specific old path.

## Authentication

### Mobile/client identity API

Uses Laravel Sanctum bearer tokens. Send `Authorization: Bearer <token>` after registering or signing in.

| Method | Path | Access | Description |
| --- | --- | --- | --- |
| `POST` | `/api/v1/auth/register` | Public, throttled | Create an individual or business client account. |
| `POST` | `/api/v1/auth/login` | Public, throttled | Authenticate and issue a token. |
| `GET` | `/api/v1/auth/me` | Sanctum | Read the signed-in account. |
| `POST` | `/api/v1/auth/logout` | Sanctum | Revoke the current token. |

### Scoped service operations API

Base path: `/api/v1/remitova`. Credentials are issued by an administrator and use `X-Remitova-Identifier` and `X-Remitova-Secret` headers. Each credential is restricted by its configured scopes. API credentials and secrets must be stored server-side and never embedded in browser code.

The OpenAPI document is available at `GET /api/v1/remitova/openapi.json`.

| Method | Path | Scope | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/remitova/health` | Public | Check service API availability. |
| `GET` | `/api/v1/remitova/clients/{id}` | `clients:read` | Read an authorized client summary. |
| `GET` | `/api/v1/remitova/transactions` | `transactions:read` | List transactions available to the credential, with optional invoice/reference filters and pagination. |
| `POST` | `/api/v1/remitova/orders` | `orders:write` | Order an active service or package; creates the order, service instance and first invoice. |
| `POST` | `/api/v1/remitova/tickets` | `tickets:write` | Open a support ticket for the authenticated client. |
| `POST` | `/api/v1/remitova/emails` | `emails:write` | Send an approved account email. Throttled separately. |

Order prices use the USD-based catalog, then apply the supported regional display currency and any configured regional price/tax rules. The issued invoice is authoritative for the amount and currency due.

## Other API routes

| Method | Path | Access | Description |
| --- | --- | --- | --- |
| `GET` | `/api/v1/blog` | Public | Read published editorial content. |
| `POST` | `/api/v1/payments/initiate` | Public, throttled | Start a payment for an eligible active platform transaction. |
| `POST` | `/api/v1/payments/{gateway}/webhook` | Provider callback | Receive a payment provider webhook; signatures and transaction state are verified by the payment gateway manager. |
| `POST` | `/api/v1/gateways/{gateway}/webhook` | Provider callback | Compatibility alias for payment callbacks. |
| `POST` | `/api/v1/payouts/daraja-b2c/result` | Provider callback | Receive a Daraja B2C payout result. |
| `POST` | `/api/v1/payouts/daraja-b2c/timeout` | Provider callback | Receive a Daraja B2C timeout result. |
| `POST` | `/api/v1/newsletter/subscribe` | Public, throttled | Subscribe to service and technology updates. |
| `POST` | `/api/v1/newsletter/unsubscribe` | Public, throttled | Unsubscribe using a valid token. |
| `GET` | `/api/v1/health` | Public | Basic platform health response. |
| `GET` | `/api/v1/health/deep` | Public | Detailed health checks. |

Tenant payment webhooks are available at `POST /api/v1/tenants/{slug}/gateways/{gateway}/webhook`. When configured, the endpoint verifies the supplied HMAC signature using the tenant webhook secret.

## Retired APIs

The middleware's explicit legacy API-resource list includes listings, vehicles, make/model, dealer, auction, import, parts, mechanic, rental, saved-search and related marketplace resources; matched requests return JSON with HTTP 410. Other historical paths must be confirmed against `routes/api.php` and middleware matching before assuming they return 410. Use the Remitova service catalogue and scoped service API for new integrations.

## Errors and rate limits

Laravel validation errors use HTTP 422 and the standard `message` plus `errors` JSON structure. Invalid webhook signatures are rejected. Rate-limited requests return HTTP 429. API credentials should be assigned the minimum scopes needed for the integration.
