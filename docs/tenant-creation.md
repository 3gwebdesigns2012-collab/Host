# Tenant Provisioning Runbook

Use the tenant workspace in the admin console to provision a regional Remitova IT-services storefront. Tenant provisioning, payment gateways, domain verification, branding, and legal settings are provider- and deployment-dependent; verify each in a staging environment before launch.

## Before You Start

1. Configure the domain and DNS to point to the deployed application, then issue a valid TLS certificate.
2. Confirm the deployment `.env`, database connection, application key, mail transport, queue worker, and storage permissions.
3. Decide the tenant's country, primary domain, language, timezone, supported currencies, and payment methods.
4. Prepare approved company identity, support contacts, privacy/terms copy, and service catalogue content.

## Provisioning Checklist

1. **Identity & domain:** Set the tenant name, slug, country, primary domain, and any alias domains. Verify domain ownership before enabling strict host routing.
2. **Regional defaults:** Set locale, timezone, and local currency. The catalogue uses USD base prices; supported regional display currencies are converted using configured FX rates. Kenya `.co.ke` visitors should resolve to KES.
3. **Branding:** Configure the logo, colours, tagline, support contacts, and email/PDF identity using approved company information.
4. **Payments:** Enable only payment gateways configured for the tenant and its supported invoice currencies. Use test credentials in staging and validate callbacks/webhooks.
5. **Languages & legal:** Enable supported languages and publish reviewed Terms, Privacy, Cookie, and service/refund policies appropriate to the jurisdiction.
6. **Services & packages:** Review published IT services, package scope, pricing, billing cycle, tax treatment, delivery expectations, and support boundaries. Do not advertise unverified outcomes or discounts.
7. **Access control:** Create a tenant-scoped administrator with least privilege and require a password change/MFA where supported.
8. **Communications:** Review email, SMS, WhatsApp, and notification-trigger templates for brand, contact details, links, and accurate service language.
9. **Operational checks:** Verify tenant isolation, storefront and portal navigation, service requests, orders, invoices, supported currency conversion, payment initiation, and support workflows in staging.
10. **Launch:** Review DNS/TLS, backups, monitoring, queue health, error logs, SEO metadata, robots/sitemap output, and rollback procedures before directing production traffic.

## Post-Provisioning

- Keep an audit trail for tenant settings, administrator changes, payment provider configuration, and FX overrides.
- Preserve tenant-owned content and data; avoid running data-mutating seeders against production without a backup and a reviewed migration plan.
- Re-test storefront pricing and invoice currency whenever regional FX rates, tenant defaults, or payment methods change.
