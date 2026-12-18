# Remitova capability map

This document replaces the old automotive feature matrix with a practical view of the current IT-services product. It distinguishes implemented application structure from provider-dependent or unverified functionality.

| Area | Current foundation | Verification needed |
|---|---|---|
| Service catalogue | Categories, service records, USD-base pricing and packages | Seed against disposable DB; verify package/category links and pricing output |
| Regional pricing | KES display for `.co.ke`, tenant/geolocation currency selection and conversion helpers | Test edge geo headers, missing rates, visitor selection and invoice currency |
| Project workflow | Brief submission, file attachments, staff review, estimate/status | Verify upload authorization, status notifications and document retention |
| Orders and billing | Order, service-instance and invoice creation; payment recording with idempotency | Test gateway callbacks, partial/duplicate/overpayment paths and refunds |
| Hosting and domains | Service instances, server records, domain requests and registrar availability checks | Configure and test real control-panel/registrar APIs before activation |
| Customer support | Ticket submission, staff updates and reply notifications | Verify email/SMS/WhatsApp channel preferences and delivery retries |
| Messaging | Tenant email, SMS, WhatsApp and notification-trigger seed profiles | Test credentials, consent, opt-out, placeholder completeness and delivery status |
| Security and audit | Tenant roles, scoped API credentials, audit logs and input validation | Review permissions, secret rotation, rate limits and production configuration |
| SEO and content | Remitova CMS copy, service metadata, sitemaps and regional site identity | Crawl public output and confirm retired automotive pages/assets are unavailable |
| AI and growth integrations | Configuration screens and service placeholders | Configure provider credentials and verify cost, privacy, fallback and output controls |

A database row, route, page or provider setting does not by itself make a feature production-ready. Release each integration only after an end-to-end test and operational review.
