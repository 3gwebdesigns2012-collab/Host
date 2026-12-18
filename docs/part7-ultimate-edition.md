# Remitova operations and integration reference

Remitova operations are centered on verified client requests and explicit service delivery rather than marketplace automation.

## Operational surfaces

- `/admin/remitova/catalog` — services, packages and domain catalog controls.
- `/admin/remitova/operations` — project briefs, orders, invoices and payments, service instances, servers, support tickets, tax rules, API credentials and provider configuration.
- `/portal` and `/portal/{section}` — client service, order, billing, hosting, domain and support workspace.
- `/api/v1/remitova` — scoped health, client, transaction, order, ticket and email endpoints.

## Integration checklist

For each provider, document its owner, scope, secret location, sandbox/production endpoints, webhook verification, supported currencies, failure handling, retry/idempotency behavior and rollback plan. Enable only after a real test succeeds. Do not describe inactive configuration stubs as live integrations.
