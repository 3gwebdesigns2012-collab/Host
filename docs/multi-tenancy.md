# Remitova multi-tenancy and regional behavior

Remitova reuses the application's tenant-aware, single-database architecture for regional storefronts and client operations.

## Tenant resolution

`IdentifyTenantMiddleware` resolves the requested host to an active tenant, applies tenant timezone and locale, and prevents unknown domains from silently presenting another tenant's identity. Administrative tenant switching must not rewrite the operator's host unexpectedly.

## Regional currencies

- Service/package amounts are stored in USD as the common base.
- Hosts ending in `.co.ke` display KES.
- Other tenant storefronts use their configured currency; a supported trusted edge country signal may select a visitor's currency when no explicit selection takes precedence.
- Exchange-rate rows are configuration data and require review. A quote/invoice records the actual payable currency and amount.

## Tenant-owned data

Keep catalog, orders, service instances, project requests, invoices, tickets, branding, currencies, language and integration settings tenant-scoped where the schema supports it. Test both tenant hostnames and preview/unknown hosts. Never use a public host header as authority for an integration callback without validation.

## Domain readiness

A seeded domain or tenant is not proof of DNS ownership, SSL readiness, registrar availability or production activation. Verify DNS, TLS and tenant routing before publication.
