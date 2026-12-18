# Admin invoice CSV export

The Billing operations screen provides a streaming tenant invoice CSV export. It requires the admin role and exports only rows where both the invoice and its customer belong to the active tenant. It includes invoice references/status/dates, customer name/email, currency, subtotal/tax/total/paid/balance, and line descriptions; it excludes payment credentials and other provider secrets. Each export writes a tenant-scoped `invoice.csv_export_requested` audit event.

Text cells are prefixed with an apostrophe if they begin with whitespace/control characters followed by `=`, `+`, `-`, or `@`, reducing spreadsheet formula injection risk. Currency amounts are emitted as two-decimal numeric strings. Responses are streamed, private/no-store, and marked `nosniff` to avoid collecting the full export in application memory or caches.

Feature coverage: `tests/Feature/RemitovaInvoiceCsvExportTest.php`. PHP/Composer are unavailable in the current environment; execute the tests in CI before release.
