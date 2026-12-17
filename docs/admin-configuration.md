# Remitova administration and configuration

This guide describes current administration entry points. Provider screens and configuration records do not imply that a provider is connected or production-ready.

## Core consoles

- **Service catalogue:** `/admin/remitova/catalog` — manage published digital services, USD-base packages and domain price records.
- **Operations:** `/admin/remitova/operations` — review project briefs, orders, invoices/payments, service instances, servers, tax rules, support tickets, API credentials and configured integrations.
- **Digital specialists:** `/admin/settings/professionals` — manage specialist profile and verification workflows.
- **Communications:** `/admin/settings/triggers`, `/admin/settings/emails`, and the SMS/WhatsApp template consoles — review event copy and channel settings.
- **Tenant settings:** `/admin/tenants` — manage regional domains, currencies, languages, branding, legal pages and gateways.
- **Security and platform settings:** admin security, audit-log, messaging, SEO-file, provider and performance consoles.

## Pricing and tax

Catalogue and package values are stored in USD. The `.co.ke` public storefront displays KES; supported tenant currencies and trusted geolocation can select other regional display currencies. Review exchange rates before publishing. Quotes and invoices store the actual amount and currency payable; display conversion is not a payment conversion guarantee.

Tax rules are region-specific and must be reviewed by qualified staff. Do not assume a seeded rate is legal advice or an up-to-date tax determination.

## External services

Payment gateways, hosting control panels, registrars, DNS, AI, monitoring, messaging and SEO/SMM providers should remain disabled until credentials are configured securely, callback URLs are verified, and a test transaction or test provisioning flow passes. Restrict API scopes and IPs where supported. Never expose credentials in logs or customer messages.

## Retired modules

Automotive administration routes redirect to the Remitova catalog, specialist settings or operations console. Historical records may remain in the database for audit/migration; do not restore old modules to navigation or public routes.
