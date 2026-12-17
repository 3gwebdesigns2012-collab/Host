# Invoice PDF downloads

Customers can download their own invoices from the portal using **Download PDF**. Tenant administrators can download invoices from RemitOva Operations; global super-admins retain cross-tenant access. The portal endpoint is `GET /portal/invoices/{id}/pdf`; the operations endpoint is `GET /admin/remitova/operations/invoices/{id}/pdf`. Both require authentication and are rate-limited.

The generated A4 PDF is a rendered copy of the stored invoice: invoice number/status/dates, bill-to name and email, stored line descriptions and amounts, subtotal, tax, total, paid amount, and remaining balance. The template escapes ordinary values and does not fetch remote images or user-provided HTML. The filename is sanitized from the stored invoice number.

Downloading a PDF does not issue, seal, amend, pay, or otherwise change an invoice. Draft invoices can be downloaded and retain their draft status. This is a presentation copy only; it is not an e-invoice, tax authority submission, payment receipt, signature, or proof of payment. Payment must be recorded and verified separately.

Feature coverage: `tests/Feature/RemitovaInvoicePdfTest.php`. DomPDF is declared in `composer.json`; run the feature tests and PDF checks in PHP/Composer-enabled CI before release.
