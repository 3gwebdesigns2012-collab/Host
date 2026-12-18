# Remitova system architecture

Remitova is a tenant-aware Laravel application for digital services and business operations. The public product is built around a service catalogue, project briefs, service orders, client billing and support—not vehicle listings or dealership operations.

## Request and application layers

- `routes/web.php` contains legacy route definitions and shared account/admin endpoints. Global `RemitovaLegacyRouteRedirectMiddleware` retires automotive public/customer/admin workflows before their legacy controllers can run.
- `routes/remitova.php` defines current service catalogue, project, client workspace and operations routes; `routes/remitova-api.php` defines scoped business API routes.
- `IdentifyTenantMiddleware` resolves tenant, locale, timezone and regional defaults. `tenant_currency()` forces KES for `.co.ke`, otherwise honors supported selection, trusted edge geolocation and tenant defaults.
- `PortalController` owns the Remitova home/catalog/client pages. `Admin\\RemitovaOperationsController` handles project briefs, orders, invoices, service instances, support and integrations. `Admin\\RemitovaCatalogController` owns service/package/domain catalog administration.
- `Remitova\\BillingService` records invoice payments with validation and idempotency protections. Gateway collection is separate and remains disabled until configured and tested.

## Data areas

The Remitova migrations add service categories, USD-base services/packages and regional price overrides; service orders and instances; project briefs and attachments; invoices, lines and transactions; domain requests and registered domains; support tickets; servers, tax rules, provider integrations and scoped API credentials. Existing tenancy, users, payment, security, audit, CMS and communication tables are reused where appropriate.

## Customer communication

Seeders maintain tenant-branded email, SMS, WhatsApp and notification-trigger templates for account, service-order, project, billing, domain-request and support events. Legacy marketplace templates are overwritten/disabled while their event keys remain available only for compatibility.

## Legacy isolation

Automotive schemas and historical records are retained for migration/audit, but seeders retire their public copy and active state, route middleware redirects their URLs, and server rewrite rules deny selected legacy static assets. Do not expose an old controller merely because it is still present in the source tree.

## Integration boundary

Payment gateways, registrars, hosting panels, DNS, AI, SEO/SMM and monitoring systems are external dependencies. Provider credentials must be stored using the application's secret-handling facilities, scoped to a tenant, audited and tested before activation. A screen or database row alone is not evidence of a live integration.

Hosting automation is currently implemented for cPanel/WHM only. An administrator must test the WHM API connection and explicitly enable automatic provisioning on the server. A fully-paid order then queues `ProvisionPaidHostingOrder`, which creates eligible accounts and stores one-time reveal credentials encrypted. Manual/unsupported modules remain pending for staff; Plesk, DirectAdmin, Hostinger hPanel and generic partner APIs are not yet production adapters. The ISP billing platform in `muthomingugi/netflow-isp-platform` is a separate Laravel application with its own identity, data model and router/payment contracts; it has been inspected but not merged wholesale because it requires a deliberate tenant, currency, authentication and migration integration plan.
