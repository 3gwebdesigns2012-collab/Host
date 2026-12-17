# Remitova platform roadmap

This plan describes the RemitOva digital-services and business-operations product. The approved platform expansion is tracked in [REMITOVA_PLATFORM_EXPANSION.md](docs/REMITOVA_PLATFORM_EXPANSION.md); the full WHMCS-style, hosting, domain, SEO/SMM, ISP, AI, GitHub, monitoring and regional scope is a staged program, not a completed feature claim. Provider-dependent work is gated on configuration, security review and end-to-end validation.

## Current scope

- Publish USD-base service categories and packages, with regional display currency (`.co.ke` uses KES).
- Let individuals and organizations create accounts, submit a scoped project brief, request a service, and track work in a client workspace.
- Give staff one operations console for project review, order status, invoices, payments, service instances and support.
- Keep customer communications consistent across email, SMS and WhatsApp triggers.
- Preserve reusable capabilities from the source application where they support IT delivery—identity checks, secure documents, payments, notifications, customer communications, referral partners, SEO, AI, and multi-tenancy.
- Retire or redirect vehicle sales, vehicle imports, auctions, dealer inventory, automotive parts, mechanics, and automotive financing/insurance workflows from public and administrative entry points.

## Delivery sequence

1. **Transformation verification:** run migrations and seeders on a disposable database; audit active routes, rendered copy, notification triggers and legacy records; test that old automotive URLs cannot expose marketplace workflows.
2. **Core client lifecycle:** exercise registration, project-brief review, written scope/quote, service order, invoice, payment confirmation, support and completion notifications.
3. **Regional pricing:** verify USD base amounts, `.co.ke` KES display, trusted geolocation fallback, tenant currency configuration, and explicit invoice currency.
4. **Provider integrations:** configure and test one provider at a time for payments, registrar/DNS, hosting panels, email/SMS/WhatsApp, monitoring, AI and growth services. Keep integrations disabled until each is verified.
5. **Operational hardening:** validate permissions, secrets, backups, audit trails, rate limits, data retention, accessibility, performance and recovery procedures.

The transformation baseline is complete enough to begin the approved expansion, but provider adapters and WHMCS-equivalent workflows remain incomplete. Track their acceptance criteria and release gates in `docs/REMITOVA_PLATFORM_EXPANSION.md`.

## Release criteria

A feature is not considered ready merely because a route, screen, schema or seeded row exists. Release requires a tested end-to-end workflow, correct customer-facing copy, permission checks, safe failure behavior and an operational runbook. External services must be tested with their actual configured provider before being advertised as available.
