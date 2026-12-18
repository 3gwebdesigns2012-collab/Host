# RemitOva API invoice reads

Invoice read endpoints require a credential with the exact `invoices:read` scope:

- `GET /api/v1/remitova/invoices?per_page=20` returns a paginated list (per-page is clamped to 1–100).
- `GET /api/v1/remitova/invoices/{id}` returns one visible invoice or 404.

A non-staff credential can only read invoices owned by its API user. Tenant staff can read customers/invoices/transactions only within their assigned tenant. A global super administrator retains cross-tenant visibility. The API omits invoice internal hashes and provider secrets; invoice lines are decoded to structured JSON and each invoice includes the computed remaining balance. Client and invoice ownership mismatches return 404 to avoid revealing record existence. Missing/deleted API users are rejected with 401 before controller execution.

The same tenant boundary is applied to admin API client reads and transaction searches. This is read-only API coverage; it does not make invoice issuance, payment recording, refunds, or reconciliation available through the API. OpenAPI paths are published at `/api/v1/remitova/openapi.json`.

Feature coverage: `tests/Feature/RemitovaApiInvoiceScopeTest.php`. PHP/Composer are unavailable in the current environment; run the feature suite in CI before release.
