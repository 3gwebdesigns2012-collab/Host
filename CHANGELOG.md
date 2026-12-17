# Remitova changelog

Changes here track the Remitova digital-services platform. Upstream licensing and attribution are preserved in `THIRD_PARTY_NOTICES.md`.

## 2026-12-16 — Remitova transformation foundation

- Reframed the public product around digital services, client projects, service packages, hosting, domains and support.
- Added USD-base service/package catalog data with regional display-currency behavior; `.co.ke` displays KES.
- Added Remitova business tables and operations surfaces for project briefs, orders, invoices, service instances, domains, support and provider setup.
- Replaced customer-facing email, SMS, WhatsApp and trigger copy with Remitova service/account/billing/support language and disabled legacy marketplace notifications.
- Retired automotive public routes and selected legacy assets; kept historical schemas and records for migration/audit.
- Replaced the automotive admin integrations hub with a Remitova integration index and enabled the real `/admin/settings/integrations` route; provider configuration remains in Remitova operations.
- Refined the public IT-specialist directory and profile builder so the adapted professional workflow uses technology-focused language rather than legacy resume/garage wording.
- Expanded legacy route retirement to cover missed booking, request, message, inquiry, inventory, shipping/customs, contract and tracking paths while preserving transactional welcome-email tracking; added route regression coverage.
- Moved the idempotent legacy-content retirement seeder to the end of the master seeding batch and replaced automotive report/AI-agent identifiers with Remitova service equivalents.
- Closed additional unretired legacy route families (including escrow and old import/booking paths), adapted AI administration and referral-partner campaign settings, and hid retired vehicle-provider credentials from the API vault.
- Replaced automotive dealer targeting in admin SMS and bulk email/SMS campaigns with service-provider and client segments backed by provider profiles; client segments include individual and organization accounts, and admin regression coverage checks the new UI.
- Reworded public organization registration as a business customer account for Remitova services and added a regression check for the registration copy.
- Removed demo Apple/Android signing identifiers from fresh Remitova mobile-app configuration and scrubbed exact placeholder values from existing rows without overwriting real administrator credentials.
- Renamed referral commission events to client, service-package, domain and technical-assessment terms; converted source-currency transactions to KES before calculating the KES-denominated referral payout and fail closed when a rate is unavailable.
- Rewrote the public document verification portal for Remitova project, service, invoice, support and professional records, removing old import, parts and vehicle-inspection references.
- Replaced customer support ticket categories with service, hosting/domain, project, billing, privacy and security topics; ticket submission now fires the configured support notification trigger, and the admin support desk uses client-service language.
- Updated support email, SMS and WhatsApp trigger copy to include the request category, with the web, API and portal ticket handlers supplying it.
- Added regression coverage confirming representative legacy automotive public pages redirect into Remitova's service/support surfaces, plus an assertion that seeded service records use USD base pricing.
- Hardened the support-template seeder to archive and overwrite stale automotive replies from existing databases (including legacy category and slug variants), while retaining active service, project, hosting and account response templates.
- Legacy marketplace subscription packages are now deactivated and their public name, description and feature copy is replaced with a neutral retirement notice; historical identifiers and billing values remain for audit/reference.
- Added coverage that the former public listings API returns the legacy-retired response rather than exposing automotive inventory.
- The main seed profile now scrubs and unpublishes legacy automotive testimonials and dealer reviews without inventing Remitova customer endorsements; historical rows remain for audit but no longer retain public marketplace copy.
- Added seed regression coverage for SMS/email/WhatsApp support trigger category placeholders and disabled legacy wishlist notifications.
- Existing automotive ad records are now deactivated and their headline, CTA, destination, image and embedded code are scrubbed; the seeder retains active Remitova service promotions.
- Replaced Kenya-region automotive price/insurance presets with USD-base and KES-display settings plus empty legacy compatibility keys; removed the unreferenced public automotive mock-data scripts.
- Legacy blog rows matching retired marketplace content are now unpublished and their title, body, SEO metadata, tags and image references are replaced with archive-safe Remitova copy while preserving URL slugs. Duplicate-cleanup rewrites now archive old boilerplate instead of generating auto-focused articles.
- Updated tenant administration and error-page copy to Remitova workspaces and service catalogs.
- WHMCS and other deferred integrations remain out of scope until the transformation is verified.
- Added an early compatibility route layer for legacy automotive storefront, finance, import, dealer, auction, rental, parts, escrow and FAQ paths: safe reads redirect to the Remitova service catalog, while obsolete form mutations return HTTP 410. Retired vehicle/dealer sitemaps now point to the service sitemap, and the old listings feed points to the blog feed.
- Legacy admin inventory, dealer CRM, auction, import, mechanic, parts, escrow and marketplace-operations pages redirect to Remitova operations; unsafe submissions to retired web workflows now return HTTP 410. Added route regression coverage for guest and admin flows.
- Routed the old `/admin` landing page into the access-controlled Remitova console; sent legacy admin reports, SEO, testimonial and fraud pages to current operations/settings surfaces.
- Reworked the active security console for service messages, project briefs, domains and payment links; removed plate/VIN identifiers from the UI and validation, deactivated their old risk-list entries, and stopped showing inactive historical identifiers.
- Removed retired vehicle-purge counters from the hosting cron console, changed the referral payout copy to service language, and revised admin payment-purpose choices and reconciliation grouping so multi-currency USD/KES totals are labeled accurately.
- Retired the legacy automotive `/api/v1` inventory, finance, import, dealer, parts, mechanic, auction, marketplace and partner API surfaces with HTTP 410 responses; retained platform identity, payments, communications, health checks and the scoped Remitova API.
- Redirected account dashboard and automotive buyer history pages into relevant Remitova client-workspace sections, simplified account-profile fields for international IT customers, and changed data export to include Remitova service, order, invoice, ticket and project records.
- Retired public mechanic/professional/vendor listing routes and administrative provider-package screens; old client account entry points now resolve to services, projects, support or billing. The retained professional operations workflows are being reviewed separately.
- Updated the shared payment-method selector to use the active tenant/location currency when available, with the configured USD base as a safe fallback and explicit checkout currency taking precedence.
- Transformation is still in progress: legacy controllers, templates, seed content, retained automotive images and data require review before the copy can be considered complete.

## Verification status

The foundation still requires a disposable-database migration/seeder run, Laravel/PHPUnit tests, browser route checks, Apache/LiteSpeed rewrite checks, and end-to-end tests for any external provider before production use.
