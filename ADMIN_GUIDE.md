# Remitova operations guide

## Initial administrator access

Use the `/install` wizard to create the first administrator with a unique, high-entropy password. The database migration does not install a shared default password. For unattended provisioning only, set `SUPPORT_ADMIN_EMAIL` and a strong `SUPPORT_ADMIN_PASSWORD` in the server environment; never commit either secret.

The Remitova operations overview is `/admin/remitova` and is restricted to authenticated administrators. It reports high-level client, order, invoice and ticket counts and shows which providers still need setup.

## Customer-facing areas

- `/services` — Remitova service catalog and category filters
- `/projects` — project brief intake
- `/orders`, `/invoices`, `/billing`, `/quotes` — authenticated account activity
- `/support` — support ticket intake
- `/developers` — scoped API reference

Service requests currently create a pending order and draft invoice. Payment collection, quote issuance, order fulfillment and provider-backed services are not active workflows yet.

## Seeded data

The Remitova seeder creates regional tenant profiles, branding, navigation, service categories and up to 10,000 indicative catalog entries. It creates payment and integration records as disabled/setup-required. Generated service descriptions and starting prices are examples, not approved public offers. Curate them before enabling sales.

The seeder updates the six Remitova tenant profile slugs/domains and business settings. Confirm the primary domain in `REMITOVA_PRIMARY_DOMAIN`, verify DNS/SSL manually, and review records before rerunning seeders on production.

## Access and credentials

API credentials use hashed secrets in `remitova_api_credentials`. Assign least-privilege scopes and IP restrictions. Do not place API secrets in Blade views or client-side JavaScript. Provider secrets in `remitova_integrations` and `remitova_gateway_settings` must be stored/managed securely before any provider activation interface is exposed.

## Not yet available in the admin UI

Full CRUD for catalog items, clients, invoices, integrations, domains, DNS, servers, monitoring, SEO, social campaigns, tax rules and audit review remains to be built and tested. Provider activation, payment refunds/webhooks and provisioning actions must stay disabled until these controls and corresponding server-side flows exist.
