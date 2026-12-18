# Remitova integration status

Remitova includes database placeholders for payment gateways and external platform integrations. The current code deliberately seeds all providers disabled and does not claim live payment, hosting, registrar, AI, SEO or social functionality.

## Current storage

- `remitova_gateway_settings`: tenant, driver, label, credentials, configuration, supported currencies, sandbox flag and enablement state.
- `remitova_integrations`: tenant, provider, secret payload, provider configuration and enablement state.
- `remitova_api_credentials`: API identifier, hashed secret, allowed IP list, scopes, expiry and last-use timestamp.

These records are setup data only. An administrator-facing credential editor with encryption/key-rotation controls and provider health validation still needs implementation. Do not activate a provider by editing `is_enabled` directly in production; the corresponding authorization, webhook verification, idempotency, error handling and audit flows are not yet complete.

## API authentication

The read/write endpoints currently exposed under `/api/v1/remitova` require `X-Remitova-Identifier` and `X-Remitova-Secret` headers, enforce stored scopes and optional IP allowlists, and update `last_used_at`. API credentials must be generated out-of-band, stored as a password hash, scoped narrowly, and rotated/revoked securely. Do not send credentials to browser code.

Available endpoint surface:

| Method | Path | Required scope |
|---|---|---|
| GET | `/api/v1/remitova/health` | Public health response |
| GET | `/api/v1/remitova/clients/{id}` | `clients:read` |
| GET | `/api/v1/remitova/transactions` | `transactions:read` |
| POST | `/api/v1/remitova/orders` | `orders:write` |
| POST | `/api/v1/remitova/tickets` | `tickets:write` |

## Required work before connecting a provider

1. Implement an admin-only configuration screen that encrypts secrets at rest and masks them after save.
2. Implement provider-specific signing, timeout/retry policies, idempotency keys and structured audit events.
3. Verify callbacks/webhooks cryptographically and persist immutable transaction state.
4. Add sandbox and live-mode tests for success, failure, duplicate callbacks, refunds and reconciliation.
5. Keep the provider disabled until independent security review and production credentials are explicitly approved.

Never commit API keys, signing secrets, OAuth tokens, customer data or live provider credentials to the repository.
