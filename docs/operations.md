# Remitova service operations

## Admin workflow

1. Review an incoming project brief and attached files; record scope questions and assign an owner.
2. Set the brief to reviewing, then provide a written quote/estimate with currency, taxes, deliverables and milestones.
3. Once approved, create or process the associated service order and invoice. A submitted request is not acceptance of work.
4. Record payment only after gateway verification or independently confirmed funds.
5. Provision the service instance manually or through an explicitly configured provider; capture domain/server/account identifiers without exposing secrets.
6. Notify the client through enabled channels, track support requests, and document handover/renewal.

## Client workflow

Clients can explore services and packages, submit briefs, request orders, review invoices, track service instances and contact support from the Remitova workspace. Pending status means staff review is still required; it does not mean payment or provisioning is complete.

## Controls

Apply least privilege, preserve tenant boundaries, audit state changes, validate uploads and URLs, use idempotent payment references, protect one-time credentials, and test provider failure/rollback paths. Historical automotive records are not operational inputs to Remitova delivery.
